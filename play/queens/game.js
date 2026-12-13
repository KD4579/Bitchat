(function () {
  "use strict";

  const DIFFS = { easy: 6, medium: 7, hard: 8 };
  const EMPTY = 0, MARK = 1, QUEEN = 2;

  const boardEl = document.getElementById("board");
  const statusEl = document.getElementById("status");
  const undoBtn = document.getElementById("undo-btn");
  const hintBtn = document.getElementById("hint-btn");

  let diff = "medium";
  let N = DIFFS[diff];

  let regions = [];      // length N*N, region id 0..N-1
  let solution = [];     // length N: col for each row (the hidden queen solution)
  let grid = [];         // length N*N, EMPTY | MARK | QUEEN
  let history = [];
  let won = false;
  let cellEls = [];

  function idx(r, c) { return r * N + c; }

  // Place non-attacking queens (one per row; no same column; no 8-adjacency with prev row).
  function placeQueens(rng) {
    const cols = new Array(N).fill(-1);
    function step(r) {
      if (r === N) return true;
      const order = Gamekit.shuffle(Array.from({ length: N }, (_, i) => i), rng);
      for (const c of order) {
        let bad = false;
        for (let pr = 0; pr < r; pr++) {
          if (cols[pr] === c) { bad = true; break; }
          if (pr === r - 1 && Math.abs(cols[pr] - c) <= 1) { bad = true; break; }
        }
        if (bad) continue;
        cols[r] = c;
        if (step(r + 1)) return true;
        cols[r] = -1;
      }
      return false;
    }
    return step(0) ? cols : null;
  }

  // Grow regions by BFS from each queen cell.
  function growRegions(queenCols, rng) {
    const reg = new Int8Array(N * N).fill(-1);
    // Queen cells seed regions 0..N-1
    for (let r = 0; r < N; r++) {
      reg[idx(r, queenCols[r])] = r;
    }
    // Repeatedly pick an unassigned cell adjacent to some region and assign it.
    // Use a frontier list per region.
    const frontiers = [];
    for (let i = 0; i < N; i++) frontiers.push([]);
    function addFrontiers(r, c, rid) {
      const n = [[r-1,c],[r+1,c],[r,c-1],[r,c+1]];
      for (const [nr, nc] of n) {
        if (nr < 0 || nr >= N || nc < 0 || nc >= N) continue;
        if (reg[idx(nr, nc)] === -1) frontiers[rid].push([nr, nc]);
      }
    }
    for (let r = 0; r < N; r++) addFrontiers(r, queenCols[r], r);

    let remaining = N * N - N;
    while (remaining > 0) {
      // Pick a region that still has frontier cells (prefer smaller regions to keep them growing)
      const sizes = new Array(N).fill(0);
      for (let i = 0; i < N * N; i++) if (reg[i] >= 0) sizes[reg[i]]++;
      const candidates = [];
      for (let rid = 0; rid < N; rid++) {
        if (frontiers[rid].length === 0) continue;
        // Weight = (1 / size), so smaller regions get more mass
        candidates.push({ rid, w: 1 / sizes[rid] });
      }
      if (candidates.length === 0) {
        // Dead-end: assign remaining cells to any neighbor's region
        for (let r = 0; r < N; r++) {
          for (let c = 0; c < N; c++) {
            if (reg[idx(r, c)] !== -1) continue;
            const n = [[r-1,c],[r+1,c],[r,c-1],[r,c+1]];
            for (const [nr, nc] of n) {
              if (nr < 0 || nr >= N || nc < 0 || nc >= N) continue;
              if (reg[idx(nr, nc)] !== -1) { reg[idx(r, c)] = reg[idx(nr, nc)]; remaining--; break; }
            }
          }
        }
        break;
      }
      const total = candidates.reduce((a, x) => a + x.w, 0);
      let pick = rng() * total;
      let chosen = candidates[0];
      for (const cand of candidates) {
        pick -= cand.w;
        if (pick <= 0) { chosen = cand; break; }
      }
      const rid = chosen.rid;
      // Filter frontier to still-unassigned cells
      frontiers[rid] = frontiers[rid].filter(([r, c]) => reg[idx(r, c)] === -1);
      if (frontiers[rid].length === 0) continue;
      const pos = Math.floor(rng() * frontiers[rid].length);
      const [fr, fc] = frontiers[rid][pos];
      reg[idx(fr, fc)] = rid;
      remaining--;
      addFrontiers(fr, fc, rid);
    }
    return Array.from(reg);
  }

  // Count solutions to the region puzzle. `regions` is array of length N*N.
  // Uses bitmasks for column/region usage, which is faster than arrays at N=7/8.
  // Solutions found (as column-per-row arrays) are pushed to `out` when given.
  function countSolutions(regions, limit, out) {
    let colMask = 0, regMask = 0;
    const chosen = new Array(N).fill(-1);
    let count = 0;
    function step(r) {
      if (count >= limit) return;
      if (r === N) { count++; if (out) out.push(chosen.slice()); return; }
      const prev = r > 0 ? chosen[r - 1] : -2;
      for (let c = 0; c < N; c++) {
        const cb = 1 << c;
        if (colMask & cb) continue;
        if (prev >= 0 && Math.abs(prev - c) <= 1) continue;
        const rg = regions[r * N + c];
        const rb = 1 << rg;
        if (regMask & rb) continue;
        colMask |= cb; regMask |= rb; chosen[r] = c;
        step(r + 1);
        colMask ^= cb; regMask ^= rb;
        if (count >= limit) return;
      }
    }
    step(0);
    return count;
  }

  function regionConnectedWithout(reg, rid, without) {
    const cells = [];
    for (let i = 0; i < N * N; i++) if (reg[i] === rid && i !== without) cells.push(i);
    if (!cells.length) return false;
    const seen = new Set([cells[0]]), stack = [cells[0]];
    while (stack.length) {
      const x = stack.pop(), r = Math.floor(x / N), c = x % N;
      for (const [nr, nc] of [[r - 1, c], [r + 1, c], [r, c - 1], [r, c + 1]]) {
        if (nr < 0 || nr >= N || nc < 0 || nc >= N) continue;
        const y = idx(nr, nc);
        if (y !== without && reg[y] === rid && !seen.has(y)) { seen.add(y); stack.push(y); }
      }
    }
    return seen.size === cells.length;
  }

  // Random regions almost always allow several answers. While a rival answer exists, hand one
  // of its queen cells (never one of ours) to a neighbouring region: that region now holds two
  // rival queens and the old one none, so that rival is gone and ours is untouched.
  function makeUnique(qCols, reg, rng) {
    for (let move = 0; move < 80; move++) {
      const sols = [];
      if (countSolutions(reg, 2, sols) === 1) return true;
      const rival = sols.find((s) => s.some((c, r) => c !== qCols[r]));
      const cands = [];
      for (let r = 0; r < N; r++) {
        if (rival[r] === qCols[r]) continue;
        const i = idx(r, rival[r]);
        for (const [nr, nc] of [[r - 1, rival[r]], [r + 1, rival[r]], [r, rival[r] - 1], [r, rival[r] + 1]]) {
          if (nr < 0 || nr >= N || nc < 0 || nc >= N) continue;
          if (reg[idx(nr, nc)] !== reg[i]) cands.push([i, reg[idx(nr, nc)]]);
        }
      }
      const pick = Gamekit.shuffle(cands, rng).find(([i]) => regionConnectedWithout(reg, reg[i], i));
      if (!pick) return false;
      reg[pick[0]] = pick[1];
    }
    return false;
  }

  // Tries fresh boards from the same seeded stream until one has exactly one answer (almost
  // always the first or second), so a board is never handed out unchecked.
  function generate(seed) {
    const rng = Gamekit.mulberry32(seed);
    for (;;) {
      const qCols = placeQueens(rng);
      if (!qCols) continue;
      const reg = growRegions(qCols, rng);
      if (!reg) continue;
      if (makeUnique(qCols, reg, rng)) {
        return { regions: reg, solution: qCols };
      }
    }
  }

  function start(p) {
    regions = p.regions;
    solution = p.solution;
    clear();
    renderShell();
    renderAll();
  }

  function clear() {
    grid = new Array(N * N).fill(EMPTY);
    history = [];
    won = false;
  }

  function renderShell() {
    boardEl.style.gridTemplateColumns = "repeat(" + N + ", 1fr)";
    boardEl.style.gridTemplateRows = "repeat(" + N + ", 1fr)";
    boardEl.innerHTML = "";
    cellEls = [];
    for (let r = 0; r < N; r++) {
      for (let c = 0; c < N; c++) {
        const i = idx(r, c);
        const el = document.createElement("button");
        el.type = "button";
        const rg = regions[i];
        el.className = "qn-cell fade-in r" + rg;
        el.style.animationDelay = (i * 6) + "ms";
        // Thick borders on region boundaries
        if (r === 0 || regions[idx(r - 1, c)] !== rg) el.classList.add("br-t");
        if (r === N - 1 || regions[idx(r + 1, c)] !== rg) el.classList.add("br-b");
        if (c === 0 || regions[idx(r, c - 1)] !== rg) el.classList.add("br-l");
        if (c === N - 1 || regions[idx(r, c + 1)] !== rg) el.classList.add("br-r");
        el.dataset.i = String(i);
        el.addEventListener("click", () => onTap(i));
        boardEl.appendChild(el);
        cellEls.push(el);
      }
    }
  }

  function renderAll() {
    for (let i = 0; i < N * N; i++) {
      const el = cellEls[i];
      el.innerHTML = "";
      el.classList.remove("err");
      if (grid[i] === MARK) {
        const m = document.createElement("span"); m.className = "mk"; m.textContent = "×"; el.appendChild(m);
      } else if (grid[i] === QUEEN) {
        const q = document.createElement("span"); q.className = "qq"; q.textContent = "♛"; el.appendChild(q);
      }
      el.setAttribute("aria-label", "Row " + (Math.floor(i / N) + 1) + " column " + (i % N + 1) + ", region " + (regions[i] + 1) + ": " + (grid[i] === QUEEN ? "queen" : grid[i] === MARK ? "marked" : "empty"));
    }
    // Conflict highlights for queens
    const conflicts = findQueenConflicts();
    conflicts.forEach(i => cellEls[i].classList.add("err"));
  }

  function findQueenConflicts() {
    const bad = new Set();
    const queens = [];
    for (let i = 0; i < N * N; i++) if (grid[i] === QUEEN) queens.push(i);
    const colCount = {}, rowCount = {}, regCount = {};
    for (const i of queens) {
      const r = Math.floor(i / N), c = i % N;
      rowCount[r] = (rowCount[r] || 0) + 1;
      colCount[c] = (colCount[c] || 0) + 1;
      regCount[regions[i]] = (regCount[regions[i]] || 0) + 1;
    }
    for (const i of queens) {
      const r = Math.floor(i / N), c = i % N;
      if (rowCount[r] > 1) bad.add(i);
      if (colCount[c] > 1) bad.add(i);
      if (regCount[regions[i]] > 1) bad.add(i);
    }
    // 8-adj
    for (let a = 0; a < queens.length; a++) {
      for (let b = a + 1; b < queens.length; b++) {
        const ra = Math.floor(queens[a] / N), ca = queens[a] % N;
        const rb = Math.floor(queens[b] / N), cb = queens[b] % N;
        if (Math.abs(ra - rb) <= 1 && Math.abs(ca - cb) <= 1) { bad.add(queens[a]); bad.add(queens[b]); }
      }
    }
    return bad;
  }

  function onTap(i) {
    if (won) return;
    history.push({ i, v: grid[i] });
    grid[i] = (grid[i] + 1) % 3;
    renderAll();
    checkWin();
  }

  function checkWin() {
    let qc = 0;
    for (let i = 0; i < N * N; i++) if (grid[i] === QUEEN) qc++;
    if (qc !== N) return;
    const bad = findQueenConflicts();
    if (bad.size > 0) {
      statusEl.innerHTML = '<span class="bad">Conflicts remain. Fix the highlighted queens.</span>';
      return;
    }
    won = true;
    page.win();
    // Golden blink on all queen cells
    for (let i = 0; i < N * N; i++) {
      if (grid[i] === QUEEN) cellEls[i].classList.add("won");
    }
  }

  undoBtn.addEventListener("click", () => {
    if (won) return;
    const h = history.pop();
    if (!h) return;
    grid[h.i] = h.v;
    renderAll();
    statusEl.textContent = "One queen per row, column, and color.";
  });
  hintBtn.addEventListener("click", () => {
    if (won || !solution.length) return;
    // Find a row that doesn't yet have the correct queen placed; place it.
    for (let r = 0; r < N; r++) {
      const target = idx(r, solution[r]);
      if (grid[target] !== QUEEN) {
        history.push({ i: target, v: grid[target] });
        grid[target] = QUEEN;
        renderAll();
        checkWin();
        return;
      }
    }
  });

  const page = Gamekit.puzzlePage({
    id: "queens",
    status: "One queen per row, column, and color.",
    generate: (level, seed) => { diff = level; N = DIFFS[diff]; return generate(seed); },
    start,
    reset: () => { clear(); renderAll(); },
  });
  window.addEventListener("load", () => Manpage.autoOpen("queens"));

  Gamekit.gridKeys(boardEl, { selector: ".qn-cell" });
})();
