'use strict';

const fs = require('fs');
const path = require('path');

const LOG_DIR = path.join(__dirname, 'logs');
try { if (!fs.existsSync(LOG_DIR)) fs.mkdirSync(LOG_DIR, { recursive: true }); } catch (e) { /* not writable */ }

function ts() {
    return new Date().toISOString();
}

function getLogFile() {
    const date = new Date().toISOString().slice(0, 10);
    return path.join(LOG_DIR, `deposit-${date}.log`);
}

function write(level, msg, data) {
    const line = `[${ts()}] [${level}] ${msg}` + (data ? ' ' + JSON.stringify(data) : '') + '\n';
    // LOG_QUIET: CLI callers (derive-address.js) print JSON on stdout for PHP
    if (!process.env.LOG_QUIET) process.stdout.write(line);
    try { fs.appendFileSync(getLogFile(), line); } catch (e) { /* e.g. web user can't write root-owned logs/ */ }
}

module.exports = {
    info:  (msg, data) => write('INFO',  msg, data),
    warn:  (msg, data) => write('WARN',  msg, data),
    error: (msg, data) => write('ERROR', msg, data),
};
