// SPDX-License-Identifier: MIT
pragma solidity 0.8.24;

/**
 * TrdcArb — one-transaction TRDC arbitrage between Bitchat's own PancakeSwap V3 pools.
 *
 *  arb():   buy TRDC with tokenIn on one pool, sell that TRDC for tokenOut on the other pool,
 *           all in one transaction. Reverts (nothing traded, only gas spent) unless the owner
 *           receives at least `minOut`, so a trade can never be half-done or unprofitable.
 *  align(): swap on one pool up to a target price. Used to keep an EMPTY pool's price at the
 *           fair price, so liquidity added later doesn't hand a price gap to outside bots.
 *
 * The contract holds no funds. It pulls the input token from the owner (bot wallet, which
 * approves this contract) inside the pool's swap callback and sends output straight back.
 * Only the owner can call it, and only the pools fixed at deploy time can call back into it.
 */

interface IERC20 {
    function balanceOf(address) external view returns (uint256);
}

interface IPancakeV3Pool {
    function token0() external view returns (address);
    function token1() external view returns (address);
    function swap(
        address recipient,
        bool zeroForOne,
        int256 amountSpecified,
        uint160 sqrtPriceLimitX96,
        bytes calldata data
    ) external returns (int256 amount0, int256 amount1);
}

contract TrdcArb {
    uint160 internal constant MIN_SQRT_RATIO = 4295128739;
    uint160 internal constant MAX_SQRT_RATIO = 1461446703485210103287273052203988822378723970342;

    address public immutable owner;
    address public immutable trdc;
    mapping(address => bool) public allowedPool;

    // The pool currently being swapped on; the only address allowed to call the callback.
    address private activePool;

    event Arb(address indexed poolIn, address indexed poolOut, uint256 amountIn, uint256 trdcAmount, uint256 amountOut);
    event Align(address indexed pool, uint256 paid, uint256 received);

    constructor(address _trdc, address[] memory pools) {
        owner = msg.sender;
        trdc = _trdc;
        for (uint256 i = 0; i < pools.length; i++) {
            IPancakeV3Pool p = IPancakeV3Pool(pools[i]);
            require(p.token0() == _trdc || p.token1() == _trdc, "pool without TRDC");
            allowedPool[pools[i]] = true;
        }
    }

    modifier onlyOwner() {
        require(msg.sender == owner, "not owner");
        _;
    }

    /// Buy TRDC with `tokenIn` on `poolIn`, sell it for the other token on `poolOut`.
    /// Reverts unless the owner receives at least `minOut` of the output token.
    function arb(address poolIn, address poolOut, address tokenIn, uint256 amountIn, uint256 minOut)
        external
        onlyOwner
        returns (uint256 trdcAmount, uint256 amountOut)
    {
        require(allowedPool[poolIn] && allowedPool[poolOut] && poolIn != poolOut, "pool");
        require(tokenIn != trdc, "tokenIn");
        (trdcAmount, ) = _swap(poolIn, tokenIn, amountIn, 0, address(this), owner);
        (amountOut, ) = _swap(poolOut, trdc, trdcAmount, 0, owner, address(this));
        require(amountOut >= minOut, "unprofitable");
        emit Arb(poolIn, poolOut, amountIn, trdcAmount, amountOut);
    }

    /// Swap at most `maxAmountIn` of `tokenIn` on `pool`, stopping at `sqrtPriceLimitX96`.
    /// The owner pays and receives. In an empty pool this moves the price for ~nothing.
    function align(address pool, address tokenIn, uint256 maxAmountIn, uint160 sqrtPriceLimitX96)
        external
        onlyOwner
        returns (uint256 paid, uint256 received)
    {
        require(allowedPool[pool], "pool");
        require(sqrtPriceLimitX96 != 0, "limit");
        (received, paid) = _swap(pool, tokenIn, maxAmountIn, sqrtPriceLimitX96, owner, owner);
        emit Align(pool, paid, received);
    }

    /// Recover any token that ends up here (should never happen in normal use).
    function rescue(address token) external onlyOwner {
        uint256 bal = IERC20(token).balanceOf(address(this));
        if (bal > 0) _transfer(token, owner, bal);
    }

    function _swap(address pool, address tokenIn, uint256 amountIn, uint160 limit, address recipient, address payer)
        internal
        returns (uint256 amountOut, uint256 amountPaid)
    {
        require(amountIn > 0 && amountIn < 2 ** 255, "amount");
        bool zeroForOne = tokenIn == IPancakeV3Pool(pool).token0();
        require(zeroForOne || tokenIn == IPancakeV3Pool(pool).token1(), "token not in pool");
        if (limit == 0) limit = zeroForOne ? MIN_SQRT_RATIO + 1 : MAX_SQRT_RATIO - 1;

        activePool = pool;
        (int256 a0, int256 a1) =
            IPancakeV3Pool(pool).swap(recipient, zeroForOne, int256(amountIn), limit, abi.encode(tokenIn, payer));
        activePool = address(0);

        int256 paidD = zeroForOne ? a0 : a1;
        int256 outD = zeroForOne ? a1 : a0;
        amountPaid = paidD > 0 ? uint256(paidD) : 0;
        amountOut = outD < 0 ? uint256(-outD) : 0;
    }

    function pancakeV3SwapCallback(int256 amount0Delta, int256 amount1Delta, bytes calldata data) external {
        require(msg.sender == activePool && activePool != address(0), "callback");
        (address tokenIn, address payer) = abi.decode(data, (address, address));
        uint256 owed = amount0Delta > 0 ? uint256(amount0Delta) : (amount1Delta > 0 ? uint256(amount1Delta) : 0);
        if (owed == 0) return;
        if (payer == address(this)) _transfer(tokenIn, msg.sender, owed);
        else _transferFrom(tokenIn, payer, msg.sender, owed);
    }

    // Low-level calls so tokens that don't return a bool still work.
    function _transfer(address token, address to, uint256 amount) private {
        (bool ok, bytes memory ret) = token.call(abi.encodeWithSelector(0xa9059cbb, to, amount));
        require(ok && (ret.length == 0 || abi.decode(ret, (bool))), "transfer failed");
    }

    function _transferFrom(address token, address from, address to, uint256 amount) private {
        (bool ok, bytes memory ret) = token.call(abi.encodeWithSelector(0x23b872dd, from, to, amount));
        require(ok && (ret.length == 0 || abi.decode(ret, (bool))), "transferFrom failed");
    }
}
