'use strict';

/**
 * Fast, one-transaction arbitrage through the TrdcArb contract (contracts/TrdcArb.sol).
 *
 *  - fastCheck():  reads all three pool prices + the WBNB pool's liquidity in ONE RPC call
 *                  (Multicall3), so the monitor can look every ~1s without hammering the RPC.
 *  - sendContractTx(): simulates first (a trade that is no longer profitable is never sent),
 *                  then sends through the private RPC when configured, else the public one.
 *  - alignEmptyPool(): when the TRDC/WBNB pool has no liquidity in range, keeps its price at
 *                  the fair price for ~free, so liquidity added later doesn't open a gap for
 *                  outside bots.
 */

const { ethers } = require('ethers');
const log = require('./logger');
const { CONTRACTS } = require('./config');

const ARB = require('./contracts/TrdcArb.json');
const arbIface = new ethers.Interface(ARB.abi);
const poolIface = new ethers.Interface([
    'function slot0() view returns (uint160,int24,uint16,uint16,uint16,uint32,bool)',
    'function liquidity() view returns (uint128)',
]);
const MULTICALL3 = '0xcA11bde05977b3631167028862bE2a173976CA11';
const multicallAbi = ['function aggregate3((address target, bool allowFailure, bytes callData)[] calls) view returns ((bool success, bytes returnData)[])'];
const WBNB_USDT_POOL = '0x172fcd41e0913e95784454622d1c3724f546f849'; // token0 USDT, token1 WBNB

const Q96 = 2 ** 96;
const priceFromSqrt = s => (Number(s) / Q96) ** 2; // token1 per token0 (all tokens 18 decimals)

/** One RPC call: prices of all three pools and the WBNB pool's active liquidity. */
async function fastCheck(provider, cfg) {
    const mc = new ethers.Contract(MULTICALL3, multicallAbi, provider);
    const slot = poolIface.encodeFunctionData('slot0');
    const liq = poolIface.encodeFunctionData('liquidity');
    const res = await mc.aggregate3.staticCall([
        { target: cfg.bot_pool_trdc_usdt, allowFailure: false, callData: slot },
        { target: cfg.bot_pool_trdc_wbnb, allowFailure: false, callData: slot },
        { target: WBNB_USDT_POOL,         allowFailure: false, callData: slot },
        { target: cfg.bot_pool_trdc_wbnb, allowFailure: false, callData: liq },
    ]);
    const sU = poolIface.decodeFunctionResult('slot0', res[0].returnData)[0];
    const sW = poolIface.decodeFunctionResult('slot0', res[1].returnData)[0];
    const sB = poolIface.decodeFunctionResult('slot0', res[2].returnData)[0];
    const wbnbLiquidity = poolIface.decodeFunctionResult('liquidity', res[3].returnData)[0];

    const priceUsdt = priceFromSqrt(sU);           // USDT per TRDC
    const priceWbnb = priceFromSqrt(sW);           // WBNB per TRDC
    const bnbUsd = 1 / priceFromSqrt(sB);          // USDT per WBNB
    const viaWbnb = priceWbnb * bnbUsd;
    const spread = Math.abs(priceUsdt - viaWbnb) / Math.min(priceUsdt, viaWbnb);
    return { priceUsdt, priceWbnb, bnbUsd, viaWbnb, spread, wbnbLiquidity, wbnbSqrtPrice: sW };
}

const privProviders = new Map();
function privateProvider(url) {
    if (!privProviders.has(url)) privProviders.set(url, new ethers.JsonRpcProvider(url, 56, { staticNetwork: true }));
    return privProviders.get(url);
}

/**
 * Simulate, then send a call to the TrdcArb contract.
 * Returns { ok, simFailed, reason, receipt, txHash, gasUsed, gasPrice, viaPrivate }.
 */
async function sendContractTx(wallet, cfg, method, args, gasPriceWei) {
    const to = cfg.bot_arb_contract;
    const data = arbIface.encodeFunctionData(method, args);

    // Simulation: if the trade would revert ("unprofitable", price moved), don't send it.
    let gasEstimate;
    try {
        gasEstimate = await wallet.provider.estimateGas({ from: wallet.address, to, data });
    } catch (e) {
        return { ok: false, simFailed: true, reason: e.shortMessage || e.reason || e.message };
    }

    // Use the gas price the profit check was based on, so the real cost matches the estimate.
    const gasPrice = gasPriceWei || (await wallet.provider.getFeeData()).gasPrice || ethers.parseUnits("0.05", "gwei");
    const nonce = await wallet.getNonce('pending');
    const signed = await wallet.signTransaction({
        to, data, nonce, gasPrice, chainId: 56, type: 0,
        gasLimit: gasEstimate * 13n / 10n,
    });

    let txHash = null, viaPrivate = false;
    const privUrl = (cfg.bot_private_rpc_url || '').trim();
    if (privUrl) {
        try {
            txHash = await privateProvider(privUrl).send('eth_sendRawTransaction', [signed]);
            viaPrivate = true;
        } catch (e) {
            log.warn(`Private RPC rejected the transaction (${e.shortMessage || e.message}); sending publicly.`);
        }
    }
    if (!txHash) txHash = (await wallet.provider.broadcastTransaction(signed)).hash;

    let receipt = null;
    try {
        receipt = await wallet.provider.waitForTransaction(txHash, 1, 45000);
    } catch (e) { /* timeout */ }
    if (!receipt) {
        return { ok: false, pending: true, txHash, viaPrivate, reason: 'not mined within 45s' };
    }
    return {
        ok: receipt.status === 1, receipt, txHash, viaPrivate,
        gasUsed: receipt.gasUsed, gasPrice: receipt.gasPrice || gasPrice,
        reason: receipt.status === 1 ? null : 'reverted on-chain',
    };
}

/** Sum of a token amount actually received by `who` in a receipt (ERC-20 Transfer logs). */
function receivedInReceipt(receipt, token, who) {
    const topic = ethers.id('Transfer(address,address,uint256)');
    const toTopic = ethers.zeroPadValue(who.toLowerCase(), 32);
    let sum = 0n;
    for (const l of receipt.logs) {
        if (l.address.toLowerCase() === token.toLowerCase() && l.topics[0] === topic && l.topics[2].toLowerCase() === toTopic.toLowerCase()) {
            sum += BigInt(l.data);
        }
    }
    return sum;
}

/** Make sure the bot wallet has approved the contract for WBNB, USDT and TRDC. */
async function ensureContractApprovals(wallet, contractAddr) {
    const erc = ['function allowance(address,address) view returns (uint256)', 'function approve(address,uint256) returns (bool)'];
    for (const [sym, token] of [['WBNB', CONTRACTS.WBNB], ['USDT', CONTRACTS.USDT], ['TRDC', CONTRACTS.TRDC]]) {
        const t = new ethers.Contract(token, erc, wallet);
        const a = await t.allowance(wallet.address, contractAddr);
        if (a < 10n ** 30n) {
            log.info(`Approving ${sym} for the arb contract...`);
            const tx = await t.approve(contractAddr, ethers.MaxUint256);
            await tx.wait();
            log.info(`${sym} approved: ${tx.hash}`);
        }
    }
}

/**
 * The WBNB pool has no liquidity at its current price: nudge that price to the fair price
 * (USDT-pool price / BNB price). In an empty pool this costs ~0 tokens plus gas.
 * Spends at most bot_align_max_usd (default $0.50) in case some liquidity sits on the way.
 */
async function alignEmptyPool(wallet, cfg, tick, balances, alignsToday, gasPriceWei) {
    const minDev = parseFloat(cfg.bot_min_arb_profit) / 100;
    const fairWbnbPerTrdc = tick.priceUsdt / tick.bnbUsd;
    const dev = tick.priceWbnb / fairWbnbPerTrdc - 1;
    const detail = {
        wbnb_pool_usd: 0, trdc_usdt: tick.priceUsdt, trdc_via_wbnb: tick.viaWbnb,
        bnb_usd: +tick.bnbUsd.toFixed(2), spread_pct: +(Math.abs(dev) * 100).toFixed(3),
    };
    if (Math.abs(dev) < minDev) {
        detail.message = `TRDC/WBNB pool is empty; its price is within ${(minDev * 100).toFixed(2)}% of fair, nothing to do.`;
        return { status: 'pool_empty', detail };
    }
    const maxAligns = parseInt(cfg.bot_align_max_per_day || 20);
    if (alignsToday >= maxAligns) {
        detail.message = `TRDC/WBNB pool is empty and its price is ${(dev * 100).toFixed(2)}% off, but the daily limit of ${maxAligns} price fixes is used up.`;
        return { status: 'pool_empty', detail };
    }

    const capUsd = parseFloat(cfg.bot_align_max_usd || 0.5);
    const buyTrdc = dev < 0; // TRDC too cheap in the WBNB pool: buy it with WBNB to lift the price
    const tokenIn = buyTrdc ? CONTRACTS.WBNB : CONTRACTS.TRDC;
    const capTokens = buyTrdc ? capUsd / tick.bnbUsd : capUsd / tick.priceUsdt;
    const have = parseFloat(buyTrdc ? balances.WBNB : balances.TRDC);
    const amount = Math.min(capTokens, have * 0.98);
    if (!(amount > 0)) {
        detail.message = `TRDC/WBNB pool is empty and ${(dev * 100).toFixed(2)}% off fair, but the bot has no ${buyTrdc ? 'WBNB' : 'TRDC'} to fix it.`;
        return { status: 'no_balance', detail };
    }
    const target = BigInt(Math.round(Math.sqrt(fairWbnbPerTrdc) * Q96));
    const r = await sendContractTx(wallet, cfg, 'align', [cfg.bot_pool_trdc_wbnb, tokenIn, ethers.parseUnits(amount.toFixed(18), 18), target], gasPriceWei);
    if (!r.ok) {
        detail.message = `Could not fix the empty pool's price: ${r.reason}.`;
        return { status: r.simFailed ? 'pool_empty' : 'align_failed', detail, gasUsed: r.gasUsed, gasPrice: r.gasPrice };
    }
    detail.tx = r.txHash;
    detail.message = `TRDC/WBNB pool was empty and ${(dev * 100).toFixed(2)}% off fair; moved it to the fair price (tx ${r.txHash.slice(0, 12)}…).`;
    return { status: 'aligned', detail, gasUsed: r.gasUsed, gasPrice: r.gasPrice, txHash: r.txHash };
}

module.exports = { fastCheck, sendContractTx, receivedInReceipt, ensureContractApprovals, alignEmptyPool, ARB };
