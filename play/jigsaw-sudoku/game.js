(function () {
  "use strict";

  const DIFFS = {
    easy:   { n: 6, grade: "basic" },
    medium: { n: 8, grade: "deduce" },
    hard:   { n: 9, grade: "deep" },
  };

  // ---------- generator + solver (no DOM) ----------
  // n×n grid cut into n irregular regions of n cells. Every row, column, and region holds
  // 1..n once. Solver state: dom[i] = bitmask of values still possible (bit d = value d).

  const bits = Gamekit.bitCount;

  // Neighbour lists per board size, built once (callers only read them): orth(n, i) as arrays,
  // and flat (nb[at[i]..at[i + 1]]) with reusable search buffers for the region shuffle.
  const ORTH = [], GEO = [];
  function orth(n, i) {
    if (!ORTH[n]) {
      ORTH[n] = Array.from({ length: n * n }, (_, j) => {
        const r = Math.floor(j / n), c = j % n, out = [];
        if (r > 0) out.push(j - n);
        if (r < n - 1) out.push(j + n);
        if (c > 0) out.push(j - 1);
        if (c < n - 1) out.push(j + 1);
        return out;
      });
    }
    return ORTH[n][i];
  }
  function geo(n) {
    if (GEO[n]) return GEO[n];
    const N = n * n, at = new Int16Array(N + 1);
    for (let i = 0; i < N; i++) at[i + 1] = at[i] + orth(n, i).length;
    return (GEO[n] = { at, nb: Int16Array.from(ORTH[n].flat()), seen: new Uint8Array(N), stack: new Int16Array(N) });
  }

  // Whether region k (n cells, one of them `start`) is in one piece.
  function connected(G, n, reg, k, start) {
    const { at, nb, seen, stack } = G;
    seen.fill(0);
    seen[start] = 1;
    stack[0] = start;
    let top = 1, found = 1;
    while (top) {
      const x = stack[--top];
      for (let t = at[x]; t < at[x + 1]; t++) {
        const j = nb[t];
        if (reg[j] === k && !seen[j]) { seen[j] = 1; found++; stack[top++] = j; }
      }
    }
    return found === n;
  }

  // Start with the rows as regions, then keep trading cells across region borders (one each
  // way, so sizes stay n) whenever both regions stay in one piece.
  function regions(n, rng) {
    const N = n * n, G = geo(n), { at, nb } = G, reg = new Int8Array(N), near = new Int16Array(4), cand = new Int16Array(N);
    for (let i = 0; i < N; i++) reg[i] = Math.floor(i / n);
    for (let it = 0; it < N * 40; it++) {
      const a = Math.floor(rng() * N), A = reg[a];
      let nbs = 0;
      for (let t = at[a]; t < at[a + 1]; t++) if (reg[nb[t]] !== A) near[nbs++] = nb[t];
      if (!nbs) continue;
      const B = reg[near[Math.floor(rng() * nbs)]];
      let cands = 0;
      for (let c = 0; c < N; c++) {
        if (reg[c] !== B) continue;
        for (let t = at[c]; t < at[c + 1]; t++) { const j = nb[t]; if (reg[j] === A && j !== a) { cand[cands++] = c; break; } }
      }
      if (!cands) continue;
      const c = cand[Math.floor(rng() * cands)];
      reg[a] = B;
      reg[c] = A;
      if (!connected(G, n, reg, A, c) || !connected(G, n, reg, B, a)) { reg[a] = A; reg[c] = B; }
    }
    return reg;
  }

  function puzzle(n, reg, given) {
    const units = [];
    for (let r = 0; r < n; r++) units.push(Array.from({ length: n }, (_, c) => r * n + c));
    for (let c = 0; c < n; c++) units.push(Array.from({ length: n }, (_, r) => r * n + c));
    for (let k = 0; k < n; k++) units.push([]);
    for (let i = 0; i < n * n; i++) units[2 * n + reg[i]].push(i);
    const peers = Array.from({ length: n * n }, () => new Set());
    for (const u of units) for (const i of u) for (const j of u) if (i !== j) peers[i].add(j);
    return { n, reg: Int8Array.from(reg), given: Int8Array.from(given), units, peers: peers.map((s) => [...s]), full: (1 << (n + 1)) - 2 };
  }

  // Flat unit and peer lists plus reusable work lists for propagate, built once per layout.
  // Keyed by P.units, which every copy of a puzzle shares, so P itself stays plain data.
  const FAST = new WeakMap();
  function fastOf(P) {
    let F = FAST.get(P.units);
    if (F) return F;
    const n = P.n, N = n * n, U = P.units.length;
    const unit = new Int16Array(U * n), cellUnits = new Int16Array(N * 3), k3 = new Uint8Array(N);
    P.units.forEach((u, k) => u.forEach((i, t) => { unit[k * n + t] = i; cellUnits[i * 3 + k3[i]++] = k; }));
    const peerAt = new Int32Array(N + 1);
    for (let i = 0; i < N; i++) peerAt[i + 1] = peerAt[i] + P.peers[i].length;
    const peer = new Int16Array(peerAt[N]);
    for (let i = 0; i < N; i++) peer.set(P.peers[i], peerAt[i]);
    F = { unit, cellUnits, peerAt, peer, single: new Int16Array(N), todo: new Int16Array(U), queued: new Uint8Array(U) };
    FAST.set(P.units, F);
    return F;
  }

  // Naked singles and hidden singles over rows, columns, and regions, to a fixpoint. Both
  // rules only ever narrow domains, so the fixpoint (or contradiction) doesn't depend on the
  // order they run in. Work lists hold just the singles still to clear from their peers and
  // the units with a changed cell, so nothing is rechecked unless a change can affect it.
  // With `cell` (see Gamekit.domainSolver), only that cell has changed since the last fixpoint.
  function propagate(P, dom, cell) {
    const { unit, cellUnits, peerAt, peer, single, todo, queued } = fastOf(P);
    const n = P.n, N = dom.length, U = todo.length, full = P.full;
    let ns = 0, nu = 0;
    if (cell === undefined) {
      for (let i = 0; i < N; i++) {
        const m = dom[i];
        if (!m) return false;
        if (!(m & (m - 1))) single[ns++] = i;
      }
      for (let k = 0; k < U; k++) { todo[nu++] = k; queued[k] = 1; }
    } else {
      const m = dom[cell];
      if (!m) return false;
      if (!(m & (m - 1))) single[ns++] = cell;
      queued.fill(0);
      for (let t = cell * 3; t < cell * 3 + 3; t++) { const k = cellUnits[t]; queued[k] = 1; todo[nu++] = k; }
    }
    while (ns || nu) {
      if (ns) {
        const i = single[--ns], m = dom[i];
        for (let p = peerAt[i], end = peerAt[i + 1]; p < end; p++) {
          const j = peer[p];
          if (!(dom[j] & m)) continue;
          const r = dom[j] & ~m;
          if (!r) return false;
          dom[j] = r;
          if (!(r & (r - 1))) single[ns++] = j;
          for (let t = j * 3; t < j * 3 + 3; t++) { const k = cellUnits[t]; if (!queued[k]) { queued[k] = 1; todo[nu++] = k; } }
        }
        continue;
      }
      const k = todo[--nu], base = k * n;
      queued[k] = 0;
      let any = 0, multi = 0, placed = 0;
      for (let t = base; t < base + n; t++) {
        const m = dom[unit[t]];
        multi |= any & m;
        any |= m;
        if (!(m & (m - 1))) placed |= m;
      }
      if (any !== full) return false;
      // Values held by just one cell, skipping those already settled there.
      for (let once = any & ~multi & ~placed; once; once &= once - 1) {
        const b = once & -once;
        let i = -1;
        for (let t = base; t < base + n; t++) if (dom[unit[t]] & b) { i = unit[t]; break; }
        if (i < 0) return false;
        dom[i] = b;
        single[ns++] = i;
        for (let t = i * 3; t < i * 3 + 3; t++) { const u = cellUnits[t]; if (!queued[u]) { queued[u] = 1; todo[nu++] = u; } }
      }
    }
    return true;
  }

  function fresh(P) {
    const dom = new Uint16Array(P.n * P.n).fill(P.full);
    P.given.forEach((v, i) => { if (v) dom[i] = 1 << v; });
    return dom;
  }
  const { basicSolve, logicSolve, findSolutions } = Gamekit.domainSolver({ propagate, fresh });

  // A random full grid for these regions: propagation plus search with shuffled values.
  function fill(P, rng, budget) {
    let out = null;
    (function search(dom, cell) {
      if (out || --budget < 0 || !propagate(P, dom, cell)) return;
      let best = -1, bestK = 99;
      for (let i = 0; i < dom.length; i++) {
        const m = dom[i];
        if (!(m & (m - 1))) continue;
        const k = bits(m);
        if (k < bestK) { bestK = k; best = i; if (k === 2) break; }
      }
      if (best < 0) { out = Int8Array.from(dom, (m) => 31 - Math.clz32(m)); return; }
      const vals = [];
      for (let m = dom[best]; m; m &= m - 1) vals.push(m & -m);
      for (const v of Gamekit.shuffle(vals, rng)) {
        const t = dom.slice();
        t[best] = v;
        search(t, best);
        if (out) return;
      }
    })(fresh(P));
    return out;
  }

  // `known` (the full grid) is only tried first; see Gamekit.domainSolver.
  function unique(P, known) {
    const r = findSolutions(P, 2, 3000, known);
    return r.complete && r.sols.length === 1;
  }

  // While the givens still meet the level: easy stays solvable by singles alone,
  // medium by look-ahead, hard just unique.
  function keeps(P, grade, known) {
    if (grade === "basic") return basicSolve(P);
    if (grade === "deduce") return logicSolve(P);
    return unique(P, known);
  }

  function fits(P, grade) {
    if (grade === "basic") return basicSolve(P);
    if (grade === "deduce") return !basicSolve(P) && logicSolve(P);
    return !basicSolve(P);
  }

  // Fresh boards from the same seeded stream are tried until one is unique and meets the grade.
  function generate(diffName, seed) {
    const { n, grade } = DIFFS[diffName];
    const rng = Gamekit.mulberry32(seed);
    for (;;) {
      const reg = regions(n, rng);
      const sol = fill(puzzle(n, reg, new Int8Array(n * n)), rng, 5000);
      if (!sol) continue;
      const given = Int8Array.from(sol);
      const base = puzzle(n, reg, given);
      let P = base;
      for (const i of Gamekit.shuffle(Array.from({ length: n * n }, (_, k) => k), rng)) {
        given[i] = 0;
        const P2 = Object.assign({}, base, { given: Int8Array.from(given) });
        if (keeps(P2, grade, sol)) P = P2; else given[i] = sol[i];
      }
      P.solution = sol;
      if (fits(P, grade)) return P;
    }
  }

  // Four tints so no two touching regions share one (greedy, most-connected first).
  function tints(P) {
    const n = P.n, adj = Array.from({ length: n }, () => new Set());
    for (let i = 0; i < n * n; i++) for (const j of orth(n, i)) if (P.reg[i] !== P.reg[j]) adj[P.reg[i]].add(P.reg[j]);
    const col = new Int8Array(n).fill(-1);
    for (const k of Array.from({ length: n }, (_, k) => k).sort((a, b) => adj[b].size - adj[a].size)) {
      const used = new Set([...adj[k]].map((j) => col[j]));
      let c = 0;
      while (used.has(c)) c++;
      col[k] = c;
    }
    return col;
  }

  // ---------- game ----------

  const boardEl  = document.getElementById("board");
  const padEl    = document.getElementById("pad");
  const undoBtn  = document.getElementById("undo-btn");
  const notesBtn = document.getElementById("notes-btn");

  let P = null, val = null, notes = null, history = [], won = false, sel = -1, noteMode = false;
  let cellEls = [];

  function start(P0) {
    P = P0;
    sel = -1;
    clear();
    build();
    Gamekit.numberPad(padEl, P.n, enter);
  }

  function clear() {
    val = Uint8Array.from(P.given);
    notes = new Uint16Array(P.n * P.n);
    history = [];
    won = false;
  }

  function build() {
    const n = P.n, tint = tints(P);
    boardEl.innerHTML = "";
    boardEl.style.gridTemplateColumns = "repeat(" + n + ", 1fr)";
    boardEl.style.gridTemplateRows = "repeat(" + n + ", 1fr)";
    cellEls = [];
    for (let i = 0; i < n * n; i++) {
      const r = Math.floor(i / n), c = i % n, k = P.reg[i];
      const el = document.createElement("button");
      el.type = "button";
      el.dataset.i = i;
      el.dataset.t = tint[k];
      let edge = "";
      if (r === 0 || P.reg[i - n] !== k) edge += " et";
      if (r === n - 1 || P.reg[i + n] !== k) edge += " eb";
      if (c === 0 || P.reg[i - 1] !== k) edge += " el";
      if (c === n - 1 || P.reg[i + 1] !== k) edge += " er";
      el.dataset.edge = edge;
      cellEls.push(el);
      boardEl.appendChild(el);
    }
    render();
  }

  function repeats() {
    const bad = new Set();
    for (const u of P.units) {
      const seen = new Map();
      for (const i of u) {
        if (!val[i]) continue;
        if (seen.has(val[i])) { bad.add(i); bad.add(seen.get(val[i])); } else seen.set(val[i], i);
      }
    }
    return bad;
  }

  function render() {
    const n = P.n, bad = repeats();
    for (let i = 0; i < n * n; i++) {
      const el = cellEls[i], v = val[i], given = !!P.given[i];
      el.className = "jg-cell" + el.dataset.edge + (given ? " given" : "") + (i === sel ? " sel" : "") + (bad.has(i) ? " err" : "");
      el.innerHTML = "";
      if (v) {
        const s = document.createElement("span");
        s.className = "jg-v";
        s.dataset.d = v;
        el.appendChild(s);
      } else if (notes[i]) {
        const box = document.createElement("span");
        box.className = "jg-notes";
        for (let d = 1; d <= n; d++) {
          const s = document.createElement("span");
          if (notes[i] & (1 << d)) s.dataset.d = d;
          box.appendChild(s);
        }
        el.appendChild(box);
      }
      const marks = [];
      for (let d = 1; d <= n; d++) if (notes[i] & (1 << d)) marks.push(d);
      el.setAttribute("aria-label", "Row " + (Math.floor(i / n) + 1) + " column " + (i % n + 1) + ", region " + (P.reg[i] + 1) +
        (given ? ", given " + v : v ? ", " + v : marks.length ? ", notes " + marks.join(" ") : ", empty") + (bad.has(i) ? ", repeated" : ""));
    }
    boardEl.classList.toggle("solved", won);
    undoBtn.disabled = won || !history.length;
    notesBtn.setAttribute("aria-pressed", noteMode ? "true" : "false");
  }

  function enter(d) {
    if (won || sel < 0 || d > P.n || P.given[sel]) return;
    const before = { i: sel, v: val[sel], notes: notes[sel] };
    if (!d) { val[sel] = 0; notes[sel] = 0; }
    else if (noteMode && !val[sel]) notes[sel] ^= 1 << d;
    else val[sel] = val[sel] === d ? 0 : d;
    if (val[before.i] === before.v && notes[before.i] === before.notes) return;
    history.push(before);
    render();
    checkWin();
  }

  function checkWin() {
    if (val.some((v) => !v) || repeats().size) return;
    won = true;
    page.win();
    render();
  }

  function select(i) {
    if (sel === i) return;
    sel = i;
    render();
  }

  boardEl.addEventListener("click", (e) => {
    const el = e.target.closest(".jg-cell");
    if (el) select(+el.dataset.i);
  });
  boardEl.addEventListener("focusin", (e) => {
    const el = e.target.closest(".jg-cell");
    if (el) select(+el.dataset.i);
  });

  notesBtn.addEventListener("click", () => { if (!P) return; noteMode = !noteMode; render(); });

  document.addEventListener("keydown", (e) => {
    if (e.ctrlKey || e.metaKey || e.altKey || document.querySelector(".man-backdrop")) return;
    if (e.target.closest && e.target.closest("input, select, textarea")) return;
    const k = e.key;
    if (k >= "1" && k <= "9") { enter(+k); e.preventDefault(); }
    else if (k === "Backspace" || k === "Delete" || k === "0") { enter(0); e.preventDefault(); }
    else if ((k === "n" || k === "N") && P) { noteMode = !noteMode; render(); e.preventDefault(); }
  });

  undoBtn.addEventListener("click", () => {
    if (won || !history.length) return;
    const h = history.pop();
    val[h.i] = h.v;
    notes[h.i] = h.notes;
    render();
  });

  const page = Gamekit.puzzlePage({
    id: "jigsaw-sudoku",
    status: "Each row, column, and region holds 1 to n once.",
    generate,
    start,
    cache: true,
    reset: () => { clear(); render(); },
  });
  window.addEventListener("load", () => Manpage.autoOpen("jigsaw-sudoku"));

  Gamekit.gridKeys(boardEl, { selector: ".jg-cell" });
})();
