// Compile TrdcArb.sol into TrdcArb.json (abi + bytecode). Needs solc 0.8.24:
//   npm i --no-save solc@0.8.24 && node contracts/compile.js
// The compiled TrdcArb.json is committed, so the server never needs solc.
'use strict';
const fs = require('fs');
const path = require('path');
const solc = require('solc');

const src = fs.readFileSync(path.join(__dirname, 'TrdcArb.sol'), 'utf8');
const input = {
    language: 'Solidity',
    sources: { 'TrdcArb.sol': { content: src } },
    settings: {
        optimizer: { enabled: true, runs: 1000 },
        evmVersion: 'paris',
        outputSelection: { '*': { '*': ['abi', 'evm.bytecode.object'] } },
    },
};
const out = JSON.parse(solc.compile(JSON.stringify(input)));
const errors = (out.errors || []).filter(e => e.severity === 'error');
for (const e of out.errors || []) console.error(e.formattedMessage);
if (errors.length) process.exit(1);
const c = out.contracts['TrdcArb.sol'].TrdcArb;
fs.writeFileSync(path.join(__dirname, 'TrdcArb.json'), JSON.stringify({
    compiler: solc.version(),
    abi: c.abi,
    bytecode: '0x' + c.evm.bytecode.object,
}, null, 2) + '\n');
console.log('Wrote contracts/TrdcArb.json', solc.version(), (c.evm.bytecode.object.length / 2) + ' bytes');
