#!/usr/bin/env node
/**
 * MCP (stdio, sem dependências) do grafo de telas do app — para agentes navegarem nas
 * telas (docs/screen-graph.json) e verem as capturas (docs/screens/*.png|txt).
 * Lógica de grafo vem da CLI (scripts/screen-graph.mjs); aqui só expomos como tools.
 * Configurado no Claude em /.mcp.json (servidor "app-screens").
 */
import { execFile } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { createInterface } from 'node:readline';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';

const run = promisify(execFile);
const appDir = join(dirname(fileURLToPath(import.meta.url)), '..');
const cli = join(appDir, 'scripts/screen-graph.mjs');
const graph = () => JSON.parse(readFileSync(join(appDir, 'docs/screen-graph.json'), 'utf8'));

async function node(script, args, timeout = 60_000) {
  try {
    const { stdout, stderr } = await run(process.execPath, [script, ...args], { cwd: appDir, timeout, maxBuffer: 10 << 20 });
    return (stdout + stderr).trim();
  } catch (e) {
    return `${(e.stdout ?? '') + (e.stderr ?? '')}`.trim() || e.message;
  }
}
const text = (t) => ({ content: [{ type: 'text', text: t || '(vazio)' }] });
const id = { type: 'string', description: 'id da tela (ex.: produto, tabs.carrinho). Use list_screens.' };

// Capturas de uma tela: [{file, name}] — com png/txt se já capturadas.
function shotsOf(screen, only) {
  return (graph().shots?.[screen] ?? [])
    .map((s) => ({ name: s.name ?? 'padrão', file: s.name ? `${screen}--${s.name}` : screen, session: s.session }))
    .filter((s) => !only || s.name === only || s.file === only);
}

const tools = {
  list_screens: {
    description: 'Lista todas as telas do app (id, rota, arquivo). Ponto de partida para navegar no grafo.',
    inputSchema: { type: 'object', properties: {} },
    call: async () => text(await node(cli, ['list'])),
  },
  get_screen: {
    description:
      'Detalhe de uma tela: rota, arquivo, params, overlays, saídas (próximas telas) e entradas (de onde se chega), com gatilho/condição/file:line. Com include_images=true devolve também as capturas (png) e o texto visível de cada estado.',
    inputSchema: {
      type: 'object',
      properties: { id, include_images: { type: 'boolean', description: 'Anexar as capturas (default true).' } },
      required: ['id'],
    },
    call: async ({ id: screen, include_images = true }) => {
      const out = text(await node(cli, ['show', screen]));
      if (include_images) out.content.push(...(await view(screen)).content);
      return out;
    },
  },
  view_screen: {
    description:
      'Mostra como a tela é: imagem (390x844) + texto visível de cada estado capturado (ex.: visitante/cliente, overlays). Use state para um estado só.',
    inputSchema: { type: 'object', properties: { id, state: { type: 'string', description: 'nome do estado (ex.: busca, visitante). Omitir = todos.' } }, required: ['id'] },
    call: ({ id: screen, state }) => view(screen, state),
  },
  outgoing: {
    description: 'Próximas telas a partir de uma tela (arestas de saída).',
    inputSchema: { type: 'object', properties: { id }, required: ['id'] },
    call: async ({ id: screen }) => text(await node(cli, ['out', screen])),
  },
  incoming: {
    description: 'Telas que levam até esta (arestas de entrada).',
    inputSchema: { type: 'object', properties: { id }, required: ['id'] },
    call: async ({ id: screen }) => text(await node(cli, ['in', screen])),
  },
  tree: {
    description: 'Árvore geral de navegação (BFS, caminho mais curto até cada tela) a partir de uma tela (default: splash). ↺ = aresta para tela já vista.',
    inputSchema: { type: 'object', properties: { id: { ...id, description: 'raiz (default: splash)' }, depth: { type: 'number' } } },
    call: async ({ id: screen, depth }) => text(await node(cli, ['tree', ...(screen ? [screen] : depth ? ['splash'] : []), ...(depth ? [String(depth)] : [])])),
  },
  find_path: {
    description: 'Caminho mais curto entre duas telas, passo a passo (o que tocar em cada tela).',
    inputSchema: { type: 'object', properties: { from: id, to: id }, required: ['from', 'to'] },
    call: async ({ from, to }) => text(await node(cli, ['path', from, to])),
  },
  search: {
    description: 'Busca texto em telas e transições (id, rota, arquivo, gatilho, condição). Ex.: "logout", "carrinho.tsx".',
    inputSchema: { type: 'object', properties: { query: { type: 'string' } }, required: ['query'] },
    call: async ({ query }) => text(await node(cli, ['find', query])),
  },
  check_graph: {
    description: 'Valida o grafo contra o código: telas sem nó, arquivos/linhas citados inexistentes. Rode após mudar navegação.',
    inputSchema: { type: 'object', properties: {} },
    call: async () => text(await node(cli, ['check'])),
  },
  capture_screens: {
    description:
      'Recaptura as telas (Playwright no app web). Requer o stack no ar: `app/scripts/dev-web.sh` (Expo web :8099 + API :8186, sem Docker). Passe ids para capturar só algumas.',
    inputSchema: { type: 'object', properties: { ids: { type: 'array', items: { type: 'string' } } } },
    call: async ({ ids = [] }) => text(await node(join(appDir, 'scripts/screen-shots.mjs'), ids, 600_000)),
  },
};

async function view(screen, state) {
  if (!graph().nodes[screen]) return text(`tela desconhecida: ${screen}`);
  const shots = shotsOf(screen, state);
  if (!shots.length) return text(state ? `estado '${state}' não existe para ${screen}` : `${screen} não tem capturas definidas (shots).`);
  const content = [];
  for (const s of shots) {
    const png = join(appDir, 'docs/screens', `${s.file}.png`);
    const txt = join(appDir, 'docs/screens', `${s.file}.txt`);
    if (!existsSync(png)) {
      content.push({ type: 'text', text: `[${s.name}] ainda não capturado — rode capture_screens (stack: app/scripts/dev-web.sh).` });
      continue;
    }
    content.push({ type: 'text', text: `[${s.name}] sessão ${s.session} — app/docs/screens/${s.file}.png` });
    content.push({ type: 'image', data: readFileSync(png).toString('base64'), mimeType: 'image/png' });
    if (existsSync(txt)) content.push({ type: 'text', text: readFileSync(txt, 'utf8') });
  }
  return { content };
}

// --- JSON-RPC 2.0 sobre stdio (uma mensagem por linha) ---
const send = (msg) => process.stdout.write(JSON.stringify({ jsonrpc: '2.0', ...msg }) + '\n');

createInterface({ input: process.stdin }).on('line', async (line) => {
  if (!line.trim()) return;
  let req;
  try {
    req = JSON.parse(line);
  } catch {
    return send({ id: null, error: { code: -32700, message: 'parse error' } });
  }
  const { id: rid, method, params } = req;
  if (rid === undefined) return; // notificação (ex.: notifications/initialized)
  try {
    if (method === 'initialize') {
      return send({
        id: rid,
        result: {
          protocolVersion: params?.protocolVersion ?? '2025-06-18',
          capabilities: { tools: {} },
          serverInfo: { name: 'app-screens', version: '1.0.0' },
          instructions:
            'Grafo de navegação do app mobile (Expo) + capturas das telas. Comece por list_screens ou tree; use get_screen/view_screen para ver uma tela, outgoing/incoming/find_path para navegar. Capturas podem estar defasadas: capture_screens regenera (stack via app/scripts/dev-web.sh).',
        },
      });
    }
    if (method === 'ping') return send({ id: rid, result: {} });
    if (method === 'tools/list') {
      return send({ id: rid, result: { tools: Object.entries(tools).map(([name, t]) => ({ name, description: t.description, inputSchema: t.inputSchema })) } });
    }
    if (method === 'tools/call') {
      const tool = tools[params?.name];
      if (!tool) return send({ id: rid, error: { code: -32602, message: `tool desconhecida: ${params?.name}` } });
      return send({ id: rid, result: await tool.call(params.arguments ?? {}) });
    }
    send({ id: rid, error: { code: -32601, message: `método não suportado: ${method}` } });
  } catch (e) {
    send({ id: rid, result: { isError: true, content: [{ type: 'text', text: String(e?.stack ?? e) }] } });
  }
});
