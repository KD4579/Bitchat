#!/usr/bin/env node
'use strict';

/**
 * CLI tool for PHP to derive a BSC deposit address for a given user.
 * Usage: node derive-address.js <userId>
 *
 * PHP runs as the web user, which must NOT be able to read .env (seed phrase,
 * hot wallet key). So addresses are derived from the extended PUBLIC key in
 * xpub.txt (create it once, as root: node export-xpub.js). It gives the same
 * addresses as the seed but cannot spend anything.
 * Falls back to HD_SEED_PHRASE from .env only when run by a user who can read it.
 *
 * Outputs JSON: { "address": "0x...", "derivation_index": N, "created": true/false }
 */

process.env.LOG_QUIET = '1';

const fs = require('fs');
const path = require('path');

try { require('dotenv').config({ path: __dirname + '/.env' }); } catch (e) { /* unreadable for web user */ }

const { getOrCreateAddress } = require('./address-manager');
const { closeDb } = require('./config');

function loadDeriver() {
    const xpubFile = path.join(__dirname, 'xpub.txt');
    let xpub = process.env.HD_XPUB || '';
    if (!xpub) {
        try { xpub = fs.readFileSync(xpubFile, 'utf8').trim(); } catch (e) { /* missing */ }
    }
    if (xpub) return { xpub };

    const seedPhrase = process.env.HD_SEED_PHRASE;
    if (seedPhrase && !seedPhrase.includes('replace with actual')) return { seedPhrase };
    return null;
}

async function main() {
    const userId = parseInt(process.argv[2]);

    if (!userId || isNaN(userId)) {
        console.log(JSON.stringify({ error: 'Usage: node derive-address.js <userId>' }));
        process.exit(1);
    }

    const deriver = loadDeriver();
    if (!deriver) {
        console.log(JSON.stringify({ error: 'Deposit key not configured (xpub.txt missing)' }));
        process.exit(1);
    }

    try {
        const result = await getOrCreateAddress(deriver, userId);
        console.log(JSON.stringify(result));
    } catch (e) {
        console.log(JSON.stringify({ error: e.message }));
        process.exitCode = 1;
    } finally {
        await closeDb();
    }
}

main();
