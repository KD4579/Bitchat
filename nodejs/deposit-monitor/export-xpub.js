#!/usr/bin/env node
'use strict';

/**
 * One-time setup, run as root (the only user that can read .env):
 *   node export-xpub.js
 * Writes xpub.txt (extended PUBLIC key at m/44'/60'/0'/0) so the web user can
 * derive deposit addresses without access to the seed phrase. Verifies every
 * existing DB address re-derives identically before writing. Prints no secrets.
 */

require('dotenv').config({ path: __dirname + '/.env' });
const fs = require('fs');
const path = require('path');
const { ethers } = require('ethers');
const { getDbPool, closeDb } = require('./config');

async function main() {
    const seed = process.env.HD_SEED_PHRASE;
    if (!seed) throw new Error('HD_SEED_PHRASE not readable — run as root');

    const node = ethers.HDNodeWallet.fromPhrase(seed, '', "m/44'/60'/0'/0");
    const xpub = node.neuter().extendedKey;
    const pub = ethers.HDNodeWallet.fromExtendedKey(xpub);

    for (let i = 0; i < 20; i++) {
        if (node.deriveChild(i).address !== pub.deriveChild(i).address) throw new Error('xpub mismatch at index ' + i);
    }
    const [rows] = await getDbPool().execute('SELECT user_id, address, derivation_index FROM Wo_Deposit_Addresses');
    for (const r of rows) {
        if (pub.deriveChild(r.derivation_index).address.toLowerCase() !== r.address.toLowerCase()) {
            throw new Error('Existing address for user ' + r.user_id + ' does not match xpub derivation');
        }
    }

    fs.writeFileSync(path.join(__dirname, 'xpub.txt'), xpub + '\n', { mode: 0o644 });
    console.log('OK: xpub.txt written; verified 20 indexes + ' + rows.length + ' existing DB address(es).');
}

main().catch(e => { console.error('ERROR: ' + e.message); process.exitCode = 1; }).finally(() => closeDb());
