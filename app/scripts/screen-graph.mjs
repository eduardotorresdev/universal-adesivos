#!/usr/bin/env node
/**
 * Consulta o grafo de navegação (docs/screen-graph.json). Sem dependências.
 *
 *   node scripts/screen-graph.mjs list              # todas as telas
 *   node scripts/screen-graph.mjs show <id>         # tela + saídas + entradas
 *   node scripts/screen-graph.mjs out <id>          # próximas saídas
 *   node scripts/screen-graph.mjs in <id>           # de onde se chega
 *   node scripts/screen-graph.mjs tree [id] [depth] # árvore BFS a partir de id (default: root)
 *   node scripts/screen-graph.mjs path <a> <b>      # caminho mais curto a → b
 *   node scripts/screen-graph.mjs find <texto>      # busca por id/rota/arquivo/gatilho
 *   node scripts/screen-graph.mjs check             # valida arquivos, src file:line e ids
 *   node scripts/screen-graph.mjs json              # dump cru
 *
 * Visual: scripts/dev-web.sh (sobe app web + API sem Docker) → scripts/screen-shots.mjs
 * gera docs/screens/<id>[--estado].png|.txt; no navegador, /dev/grafo navega o grafo.
 *
 * "tabs.*" nas arestas = vale para todas as abas. "@back" = router.back() (volta à anterior).
 */
import { readFileSync, existsSync, readdirSync, statSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const appDir = join(dirname(fileURLToPath(import.meta.url)), '..');
const graph = JSON.parse(readFileSync(join(appDir, 'docs/screen-graph.json'), 'utf8'));
const { nodes } = graph;
const tabIds = Object.keys(nodes).filter((id) => id.startsWith('tabs.'));

// Expande "tabs.*" em uma aresta por aba.
const edges = graph.edges.flatMap((e) =>
  e.from === 'tabs.*' ? tabIds.filter((t) => t !== e.to).map((t) => ({ ...e, from: t, viaAllTabs: true })) : [e],
);

const fmtEdge = (e, dir) => {
  const other = dir === 'out' ? e.to : e.from;
  const bits = [`${dir === 'out' ? '→' : '←'} ${other}`, `[${e.kind}]`, e.trigger];
  if (e.when) bits.push(`if ${e.when}`);
  if (e.params) bits.push(`params ${JSON.stringify(e.params)}`);
  bits.push(`@ ${e.src}`);
  return '  ' + bits.join('  ');
};

const need = (id) => {
  if (!nodes[id]) {
    console.error(`tela desconhecida: ${id}\nids: ${Object.keys(nodes).join(', ')}`);
    process.exit(1);
  }
  return id;
};
const outOf = (id) => edges.filter((e) => e.from === id);
const inTo = (id) => edges.filter((e) => e.to === id);
const dedupeAllTabs = (list) => {
  const seen = new Set();
  return list.filter((e) => {
    const k = e.viaAllTabs ? `*|${e.to}|${e.trigger}` : Math.random();
    if (seen.has(k)) return false;
    seen.add(k);
    return true;
  });
};

const [cmd = 'help', a, b] = process.argv.slice(2);

switch (cmd) {
  case 'list':
    for (const [id, n] of Object.entries(nodes)) console.log(`${id.padEnd(20)} ${String(n.route).padEnd(20)} ${n.file ?? ''}`);
    break;
  case 'show': {
    const n = nodes[need(a)];
    console.log(`${a}  ${n.route}  (${n.file})\n  ${n.summary}`);
    if (n.params) console.log(`  params: ${JSON.stringify(n.params)}`);
    if (n.overlays) console.log(`  overlays: ${n.overlays.join('; ')}`);
    const caps = (graph.shots[a] ?? []).map((s) => `docs/screens/${s.name ? `${a}--${s.name}` : a}.png`);
    if (caps.length) console.log(`  telas (png + .txt ao lado): ${caps.join('  ')}${existsSync(join(appDir, caps[0])) ? '' : '  (ainda não capturadas: node scripts/screen-shots.mjs)'}`);
    console.log('saídas:');
    outOf(a).forEach((e) => console.log(fmtEdge(e, 'out')));
    console.log('entradas:');
    dedupeAllTabs(inTo(a)).forEach((e) => console.log(fmtEdge(e.viaAllTabs ? { ...e, from: 'tabs.*' } : e, 'in')));
    break;
  }
  case 'out':
    outOf(need(a)).forEach((e) => console.log(fmtEdge(e, 'out')));
    break;
  case 'in':
    dedupeAllTabs(inTo(need(a))).forEach((e) => console.log(fmtEdge(e.viaAllTabs ? { ...e, from: 'tabs.*' } : e, 'in')));
    break;
  case 'tree': {
    const start = need(a ?? graph.root);
    const maxDepth = Number(b ?? 99);
    // Árvore BFS: cada tela pendura no pai do caminho mais curto; demais arestas viram "↺".
    const parent = new Map([[start, null]]);
    const queue = [start];
    while (queue.length) {
      const cur = queue.shift();
      for (const e of outOf(cur)) if (nodes[e.to] && !parent.has(e.to)) { parent.set(e.to, e); queue.push(e.to); }
    }
    const walk = (id, depth, prefix) => {
      if (depth >= maxDepth) return;
      const targets = outOf(id).filter((e, i, all) => all.findIndex((x) => x.to === e.to) === i);
      targets.forEach((e, i) => {
        const last = i === targets.length - 1;
        const isTree = parent.get(e.to) === e;
        const mark = isTree || e.to === '@back' || e.to === 'external' ? '' : ' ↺';
        console.log(`${prefix}${last ? '└─' : '├─'} ${e.to}${mark} [${e.kind}] ${e.trigger}`);
        if (isTree) walk(e.to, depth + 1, prefix + (last ? '   ' : '│  '));
      });
    };
    console.log(start);
    walk(start, 0, '');
    break;
  }
  case 'path': {
    need(a); need(b);
    const prev = new Map([[a, null]]);
    const queue = [a];
    while (queue.length) {
      const cur = queue.shift();
      if (cur === b) break;
      for (const e of outOf(cur)) if (!prev.has(e.to) && nodes[e.to]) { prev.set(e.to, e); queue.push(e.to); }
    }
    if (!prev.has(b)) { console.log(`sem caminho ${a} → ${b}`); break; }
    const steps = [];
    for (let n = b; prev.get(n); n = prev.get(n).from) steps.unshift(prev.get(n));
    console.log(a);
    steps.forEach((e) => console.log(fmtEdge(e, 'out')));
    break;
  }
  case 'find': {
    const q = (a ?? '').toLowerCase();
    for (const [id, n] of Object.entries(nodes))
      if (JSON.stringify({ id, ...n }).toLowerCase().includes(q)) console.log(`node  ${id}  ${n.file}`);
    for (const e of graph.edges) if (JSON.stringify(e).toLowerCase().includes(q)) console.log(`edge ${fmtEdge(e, 'out').trim()}  (from ${e.from})`);
    break;
  }
  case 'check': {
    const problems = [];
    const lines = (f) => readFileSync(join(appDir, f), 'utf8').split('\n').length;
    for (const [id, n] of Object.entries(nodes)) if (n.file && !existsSync(join(appDir, n.file))) problems.push(`node ${id}: arquivo ausente ${n.file}`);
    for (const e of graph.edges) {
      if (e.from !== 'tabs.*' && !nodes[e.from]) problems.push(`edge from desconhecido: ${e.from}`);
      if (e.to !== '@back' && !nodes[e.to]) problems.push(`edge to desconhecido: ${e.to}`);
      const [f, l] = e.src.split(/:(?=\d+$)/);
      if (!existsSync(join(appDir, f))) problems.push(`src ausente: ${e.src}`);
      else if (Number(l) > lines(f)) problems.push(`linha além do fim: ${e.src}`);
    }
    // Toda tela do app/ (fora de layouts/testes) precisa estar no grafo.
    const known = new Set(Object.values(nodes).map((n) => n.file));
    const rec = (d) => readdirSync(join(appDir, d)).flatMap((f) => {
      const p = `${d}/${f}`;
      return statSync(join(appDir, p)).isDirectory() ? (f === '__tests__' ? [] : rec(p)) : [p];
    });
    for (const f of rec('app')) if (/\.tsx$/.test(f) && !/_layout|\+html|^app\/dev\//.test(f) && !known.has(f)) problems.push(`tela fora do grafo: ${f}`);
    console.log(problems.length ? problems.join('\n') : 'ok');
    process.exit(problems.length ? 1 : 0);
  }
  case 'json':
    console.log(JSON.stringify(graph, null, 2));
    break;
  default:
    console.log(readFileSync(fileURLToPath(import.meta.url), 'utf8').split('\n').slice(2, 18).map((l) => l.replace(/^ \* ?/, '')).join('\n'));
}
