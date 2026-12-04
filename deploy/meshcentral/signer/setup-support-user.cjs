'use strict';

/*
 * One-time setup of the restricted "mbunie-support" account used by in-app remote
 * support. Run it on the VPS, inside the MeshCentral container:
 *
 *   docker exec -i meshcentral sh -c 'cat > /tmp/setup.cjs' < setup-support-user.cjs
 *   docker exec meshcentral node /tmp/setup.cjs
 *
 * The account gets a random password and a random authenticator secret that are
 * thrown away at once: nobody can sign in with them. The only way in is a token
 * from signer.cjs. Its rights: remote control of the "Support" device group, no
 * server administration, no account settings, no new groups, no login tokens.
 * Safe to run again.
 */

const fs = require('fs');
const crypto = require('crypto');

const ROOT = '/opt/meshcentral/meshcentral';
const DATA = '/opt/meshcentral/meshcentral-data';
const WebSocket = require(`${ROOT}/node_modules/ws`);
const otplib = require(`${ROOT}/node_modules/otplib`);

const SERVER = process.env.MESH_URL || 'wss://remote.mbuniehub.com';
const OWNER = process.env.MESH_OWNER || 'user//mbunietech';
const GROUP = process.env.MESH_GROUP || 'Support';
const NAME = 'mbunie-support';
const USER = `user//${NAME}`;

const REMOTE_CONTROL = 8;
const NO_AMT = 2048;
const MESH_RIGHTS = REMOTE_CONTROL | NO_AMT;

const NO_NEW_GROUPS = 64;
const NO_TOOLS = 128;
const LOCK_SETTINGS = 1024;
const NO_NEW_DEVICES = 4096;
const SITE_RIGHTS = NO_NEW_GROUPS | NO_TOOLS | LOCK_SETTINGS | NO_NEW_DEVICES;

function records() {
    return fs.readFileSync(`${DATA}/meshcentral.db`, 'utf8').split('\n').filter(Boolean)
        .map((line) => { try { return JSON.parse(line); } catch (error) { return null; } })
        .filter(Boolean);
}

// The database file is append-only: the last line for an id is the current one.
function record(id) {
    return records().filter((r) => r._id === id).pop() || null;
}

const keyRecord = record('LoginCookieEncryptionKey');
if (keyRecord == null) { throw new Error('MeshCentral login key not found'); }
const loginKey = Buffer.from(keyRecord.key, 'hex');

function authCookie(userid) {
    const iv = crypto.randomBytes(12);
    const cipher = crypto.createCipheriv('aes-256-gcm', loginKey.subarray(0, 32), iv);
    const body = JSON.stringify({ userid, domainid: '', time: Math.floor(Date.now() / 1000) });
    const encrypted = Buffer.concat([cipher.update(body, 'utf8'), cipher.final()]);

    return Buffer.concat([iv, cipher.getAuthTag(), encrypted]).toString('base64').replace(/\+/g, '@').replace(/\//g, '$');
}

function connect(userid) {
    return new Promise((resolve, reject) => {
        const socket = new WebSocket(`${SERVER}/control.ashx?auth=${authCookie(userid)}`);
        const waiting = [];

        socket.on('message', (raw) => {
            let message;
            try { message = JSON.parse(raw.toString()); } catch (error) { return; }
            if (message.action === 'close') { reject(new Error(`server closed the connection: ${message.cause} ${message.msg}`)); return; }
            if (message.action === 'userinfo') {
                resolve({
                    close: () => socket.close(),
                    ask(command, matches) {
                        return new Promise((done, fail) => {
                            const timer = setTimeout(() => fail(new Error(`no answer to ${command.action}`)), 15000);
                            waiting.push({ matches, done: (value) => { clearTimeout(timer); done(value); } });
                            socket.send(JSON.stringify(command));
                        });
                    },
                });
            }
            const index = waiting.findIndex((w) => w.matches(message));
            if (index >= 0) { waiting.splice(index, 1)[0].done(message); }
        });
        socket.on('error', reject);
        setTimeout(() => reject(new Error(`could not sign in as ${userid}`)), 20000).unref();
    });
}

const answered = (id) => (message) => message.responseid === id;

async function expectOk(connection, command) {
    const reply = await connection.ask(command, answered(command.responseid));
    if (reply.result !== 'ok') { throw new Error(`${command.action} failed: ${reply.result}`); }
}

async function main() {
    const group = records().filter((r) => r.type === 'mesh' && r.name === GROUP && !r.deleted).pop();
    if (group == null) { throw new Error(`device group ${GROUP} not found`); }

    const owner = await connect(OWNER);

    if (record(USER) == null) {
        await expectOk(owner, {
            action: 'adduser', responseid: 'add', username: NAME,
            pass: `${crypto.randomBytes(48).toString('base64')}Aa1!`,
        });
        console.log('account created');
    } else {
        console.log('account already there');
    }

    const reply = await owner.ask(
        { action: 'addmeshuser', responseid: 'mesh', meshid: group._id, userids: [USER], meshadmin: MESH_RIGHTS },
        answered('mesh'));
    console.log(`group rights: ${reply.result}`);

    await new Promise((resolve) => setTimeout(resolve, 2000));

    if (!record(USER).otpsecret) {
        // A second factor nobody keeps: satisfies force2factor and closes the password door.
        await expectOk(owner, { action: 'edituser', responseid: 'open', userid: USER, siteadmin: 0 });
        const self = await connect(USER);
        const request = await self.ask({ action: 'otpauth-request' }, (m) => m.action === 'otpauth-request');
        if (typeof request.secret !== 'string') { throw new Error(`authenticator request refused (${request.err})`); }
        const token = await otplib.generate({ secret: request.secret });
        const setup = await self.ask({ action: 'otpauth-setup', secret: request.secret, token }, (m) => m.action === 'otpauth-setup');
        self.close();
        if (setup.success !== true) { throw new Error('authenticator setup failed'); }
        console.log('authenticator set and discarded');
    }

    await expectOk(owner, { action: 'edituser', responseid: 'lock', userid: USER, siteadmin: SITE_RIGHTS });
    owner.close();

    await new Promise((resolve) => setTimeout(resolve, 2000));
    const user = record(USER);
    console.log(JSON.stringify({
        user: user._id,
        siteadmin: user.siteadmin,
        authenticator: Boolean(user.otpsecret),
        groups: Object.entries(user.links || {}).map(([id, link]) => ({ group: id === group._id ? GROUP : id, rights: link.rights })),
    }));
    process.exit(0);
}

main().catch((error) => { console.error(error.message); process.exit(1); });
