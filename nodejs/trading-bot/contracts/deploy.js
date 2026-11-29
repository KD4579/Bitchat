// Deploy TrdcArb from the bot wallet (BOT_PRIVATE_KEY in ../.env), so the bot wallet is its owner.
// Usage (on the server, in nodejs/trading-bot):  node contracts/deploy.js
// Prints the address; then set it as bot_arb_contract in the admin panel (Trading Bot settings).
'use strict';
require('dotenv').config({ path: __dirname + '/../.env' });
const { ethers } = require('ethers');
const { CONTRACTS, loadBotConfig, closeDb } = require('../config');
const ARB = require('./TrdcArb.json');

(async () => {
    const cfg = await loadBotConfig();
    const provider = new ethers.JsonRpcProvider(cfg.bot_rpc_url, 56, { staticNetwork: true });
    const wallet = new ethers.Wallet(process.env.BOT_PRIVATE_KEY, provider);
    const pools = [cfg.bot_pool_trdc_wbnb, cfg.bot_pool_trdc_usdt];
    console.log('Deployer / owner:', wallet.address);
    console.log('Pools:', pools.join(', '));
    const gasPrice = (await provider.getFeeData()).gasPrice;
    const f = new ethers.ContractFactory(ARB.abi, ARB.bytecode, wallet);
    const c = await f.deploy(CONTRACTS.TRDC, pools, { gasPrice });
    console.log('Deploy tx:', c.deploymentTransaction().hash);
    await c.waitForDeployment();
    const addr = await c.getAddress();
    const owner = await c.owner();
    if (owner.toLowerCase() !== wallet.address.toLowerCase()) throw new Error('owner mismatch');
    for (const p of pools) if (!(await c.allowedPool(p))) throw new Error('pool not allowed: ' + p);
    console.log('TrdcArb deployed at:', addr);
    await closeDb();
})().catch(e => { console.error(e.shortMessage || e.message); process.exit(1); });
