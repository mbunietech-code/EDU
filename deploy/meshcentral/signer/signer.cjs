'use strict';

/*
 * Token signer for in-app remote support.
 *
 * MbunieHub runs on shared hosting, so the MeshCentral master key must not live
 * there. This small service stays on the VPS next to MeshCentral and hands out a
 * login token that works once, for two minutes, and only for the restricted
 * "mbunie-support" account (which sees the Support device group and nothing else).
 *
 * A caller proves itself with an HMAC over the time, a random nonce and the body,
 * so the shared secret never travels and a captured request cannot be replayed.
 *
 *   POST /token   X-Timestamp, X-Nonce, X-Signature
 *                 {"admin": 12, "code": "AB12CD"}
 *   GET  /health
 */

const http = require('http');
const crypto = require('crypto');
const fs = require('fs');

const MAX_BODY = 2048;
const CLOCK_SKEW_SECONDS = 60;
const TOKENS_PER_MINUTE = 30;
const TOKEN_MINUTES = 2;

function encodeCookie(object, key, now = Date.now()) {
    // Same format as MeshCentral's encodeCookie(): iv(12) + tag(16) + ciphertext.
    const data = Object.assign({}, object, { time: Math.floor(now / 1000) });
    const iv = crypto.randomBytes(12);
    const cipher = crypto.createCipheriv('aes-256-gcm', key.subarray(0, 32), iv);
    const encrypted = Buffer.concat([cipher.update(JSON.stringify(data), 'utf8'), cipher.final()]);

    return Buffer.concat([iv, cipher.getAuthTag(), encrypted])
        .toString('base64').replace(/\+/g, '@').replace(/\//g, '$');
}

function sign(secret, timestamp, nonce, body) {
    return crypto.createHmac('sha256', secret).update(`${timestamp}\n${nonce}\n${body}`).digest('hex');
}

function createSigner({ key, secret, userId, clock = () => Date.now(), log = console.log }) {
    if (!Buffer.isBuffer(key) || key.length !== 80) { throw new Error('login key must be 80 bytes'); }
    if (typeof secret !== 'string' || secret.length < 32) { throw new Error('shared secret is too short'); }
    // This service can only ever speak for the restricted account.
    if (userId !== 'user//mbunie-support') { throw new Error('refusing to sign for ' + userId); }

    const nonces = new Map(); // nonce -> forget after (ms)
    let issued = [];

    function handle(method, url, headers, body) {
        if (method === 'GET' && url === '/health') { return { status: 200, json: { ok: true } }; }
        if (method !== 'POST' || url !== '/token') { return { status: 404, json: { error: 'not found' } }; }

        const now = clock();
        const timestamp = String(headers['x-timestamp'] || '');
        const nonce = String(headers['x-nonce'] || '');
        const signature = String(headers['x-signature'] || '');

        if (!/^\d{10}$/.test(timestamp) || !/^[a-f0-9]{32}$/.test(nonce) || !/^[a-f0-9]{64}$/.test(signature)) {
            return { status: 401, json: { error: 'unauthorized' } };
        }
        if (Math.abs(Math.floor(now / 1000) - Number(timestamp)) > CLOCK_SKEW_SECONDS) {
            return { status: 401, json: { error: 'unauthorized' } };
        }
        const expected = Buffer.from(sign(secret, timestamp, nonce, body), 'hex');
        if (!crypto.timingSafeEqual(expected, Buffer.from(signature, 'hex'))) {
            return { status: 401, json: { error: 'unauthorized' } };
        }

        for (const [old, until] of nonces) { if (until < now) { nonces.delete(old); } }
        if (nonces.has(nonce)) { return { status: 401, json: { error: 'unauthorized' } }; }
        nonces.set(nonce, now + (CLOCK_SKEW_SECONDS * 2 * 1000));

        issued = issued.filter((at) => at > now - 60000);
        if (issued.length >= TOKENS_PER_MINUTE) { return { status: 429, json: { error: 'too many requests' } }; }

        let request;
        try { request = JSON.parse(body); } catch (error) { return { status: 400, json: { error: 'bad request' } }; }
        const admin = Number(request && request.admin);
        const code = String((request && request.code) || '');
        if (!Number.isInteger(admin) || admin < 1 || !/^[A-Z0-9]{1,12}$/.test(code)) {
            return { status: 400, json: { error: 'bad request' } };
        }

        issued.push(now);
        const token = encodeCookie({
            u: userId,
            a: 3,                                          // web login cookie
            once: crypto.randomBytes(16).toString('hex'),  // usable a single time
            expire: TOKEN_MINUTES,
        }, key, now);

        log(`${new Date(now).toISOString()} token issued admin=${admin} code=${code}`);

        return { status: 200, json: { token, expires_in: TOKEN_MINUTES * 60 } };
    }

    return { handle };
}

function serve(signer, port) {
    const server = http.createServer((req, res) => {
        const chunks = [];
        let size = 0;
        req.on('data', (chunk) => {
            size += chunk.length;
            if (size > MAX_BODY) { req.destroy(); return; }
            chunks.push(chunk);
        });
        req.on('end', () => {
            let result;
            try {
                result = signer.handle(req.method, req.url, req.headers, Buffer.concat(chunks).toString('utf8'));
            } catch (error) {
                console.error('signer error:', error.message);
                result = { status: 500, json: { error: 'server error' } };
            }
            res.writeHead(result.status, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' });
            res.end(JSON.stringify(result.json));
        });
    });
    server.requestTimeout = 10000;
    server.listen(port);

    return server;
}

if (require.main === module) {
    const dir = process.env.SIGNER_DIR || __dirname;
    serve(createSigner({
        key: Buffer.from(fs.readFileSync(`${dir}/login.key`, 'utf8').trim(), 'hex'),
        secret: fs.readFileSync(`${dir}/shared.secret`, 'utf8').trim(),
        userId: 'user//mbunie-support',
    }), Number(process.env.SIGNER_PORT || 8088));
    console.log('signer listening');
}

module.exports = { createSigner, encodeCookie, sign, serve };
