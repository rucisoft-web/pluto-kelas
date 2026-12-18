/** Evaluator rumus aman untuk simulasi (tanpa eval): angka, variabel, + - * / ^ dan kurung. */
type Tok = { t: 'n'; v: number } | { t: 'v'; v: string } | { t: 'o'; v: string };

function tokenize(s: string): Tok[] {
  const out: Tok[] = [];
  let i = 0;
  while (i < s.length) {
    const c = s[i];
    if (/\s/.test(c)) { i++; continue; }
    if (/[0-9.]/.test(c)) {
      let j = i; while (j < s.length && /[0-9.]/.test(s[j])) j++;
      out.push({ t: 'n', v: parseFloat(s.slice(i, j)) }); i = j; continue;
    }
    if (/[A-Za-z_]/.test(c)) {
      let j = i; while (j < s.length && /[A-Za-z0-9_]/.test(s[j])) j++;
      out.push({ t: 'v', v: s.slice(i, j) }); i = j; continue;
    }
    if ('+-*/^()'.includes(c)) { out.push({ t: 'o', v: c }); i++; continue; }
    throw new Error('Karakter tidak diizinkan: ' + c);
  }
  return out;
}

export function evaluate(expr: string, vars: Record<string, number>): number {
  const toks = tokenize(expr);
  let p = 0;
  const peek = () => toks[p];
  const expect = (v: string) => { const t = toks[p++]; if (!t || t.t !== 'o' || t.v !== v) throw new Error('Rumus tidak lengkap'); };
  function primary(): number {
    const t = toks[p++];
    if (!t) throw new Error('Rumus tidak lengkap');
    if (t.t === 'n') return t.v;
    if (t.t === 'v') { if (!(t.v in vars)) throw new Error('Variabel tidak dikenal: ' + t.v); return vars[t.v]; }
    if (t.v === '(') { const v = add(); expect(')'); return v; }
    if (t.v === '-') return -unary();
    throw new Error('Rumus tidak valid');
  }
  function unary(): number { return primary(); }
  function pow(): number { let b = unary(); const t = peek(); if (t && t.t === 'o' && t.v === '^') { p++; b = Math.pow(b, pow()); } return b; }
  function mul(): number { let v = pow(); for (;;) { const t = peek(); if (t && t.t === 'o' && (t.v === '*' || t.v === '/')) { p++; const r = pow(); v = t.v === '*' ? v * r : v / r; } else return v; } }
  function add(): number { let v = mul(); for (;;) { const t = peek(); if (t && t.t === 'o' && (t.v === '+' || t.v === '-')) { p++; const r = mul(); v = t.v === '+' ? v + r : v - r; } else return v; } }
  const v = add();
  if (p < toks.length) throw new Error('Rumus tidak valid');
  return v;
}
