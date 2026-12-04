'use strict';

// Run: node deploy/meshcentral/signer/signer.test.cjs

const assert = require('assert');
const crypto = require('crypto');
const { createSigner, sign } = require('./signer.cjs');

const key = crypto.randomBytes(80);
const secret = crypto.randomBytes(32).toString('hex');
let now = 1800000000000;
const signer = createSigner({ key, secret, userId: 'user//mbunie-support', clock: () => now, log: () => {} });

function request(body = '{"admin":7,"code":"AB12CD"}', overrides = {}) {
    const timestamp = String(Math.floor(now / 1000));
    const nonce = crypto.randomBytes(16).toString('hex');
    return {
        body,
        headers: Object.assign({ 'x-timestamp': timestamp, 'x-nonce': nonce, 'x-signature': sign(secret, timestamp, nonce, body) }, overrides),
    };
}

const send = ({ headers, body }) => signer.handle('POST', '/token', headers, body);

// A signed request gets a single-use, short-lived token for the restricted user only.
const good = request();
const answer = send(good);
assert.strictEqual(answer.status, 200);
const raw = Buffer.from(answer.json.token.replace(/@/g, '+').replace(/\$/g, '/'), 'base64');
const decipher = crypto.createDecipheriv('aes-256-gcm', key.subarray(0, 32), raw.subarray(0, 12));
decipher.setAuthTag(raw.subarray(12, 28));
const cookie = JSON.parse(Buffer.concat([decipher.update(raw.subarray(28)), decipher.final()]).toString('utf8'));
assert.strictEqual(cookie.u, 'user//mbunie-support');
assert.strictEqual(cookie.a, 3);
assert.strictEqual(cookie.expire, 2);
assert.match(cookie.once, /^[a-f0-9]{32}$/);
assert.strictEqual(cookie.time, Math.floor(now / 1000));

// Replays, bad signatures, tampering and stale requests are refused.
assert.strictEqual(send(good).status, 401);
assert.strictEqual(send(request(undefined, { 'x-signature': 'a'.repeat(64) })).status, 401);
const tampered = request();
assert.strictEqual(send({ headers: tampered.headers, body: '{"admin":8,"code":"AB12CD"}' }).status, 401);
const stale = request();
now += 120000;
assert.strictEqual(send(stale).status, 401);
assert.strictEqual(send({ headers: {}, body: '' }).status, 401);

// The caller cannot choose who the token is for.
assert.strictEqual(send(request('{"admin":7,"code":"AB12CD","u":"user//mbunietech"}')).status, 200);
assert.strictEqual(send(request('{"admin":"x","code":"AB12CD"}')).status, 400);
assert.strictEqual(send(request('not json')).status, 400);
assert.throws(() => createSigner({ key, secret, userId: 'user//mbunietech' }), /refusing/);

// Rate limit.
now += 120000;
let limited = 0;
for (let i = 0; i < 40; i++) { if (send(request()).status === 429) { limited++; } }
assert.strictEqual(limited, 10);

assert.strictEqual(signer.handle('GET', '/health', {}, '').status, 200);
assert.strictEqual(signer.handle('GET', '/token', {}, '').status, 404);

console.log('signer tests passed');
