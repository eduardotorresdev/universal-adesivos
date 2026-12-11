#!/usr/bin/env node
/**
 * Captura as telas do grafo (docs/screen-graph.json → shots) rodando o app no web.
 * Gera docs/screens/<id>[--<name>].png (390x844 @2x) + .txt (texto visível) + index.json.
 *
 * Pré-requisito: stack no ar (scripts/dev-web.sh) — Expo web + API.
 *
 *   node scripts/screen-shots.mjs                 # todas
 *   node scripts/screen-shots.mjs produto login   # só essas telas
 *
 * Env: WEB_URL (default http://localhost:8099), API_URL (default EXPO_PUBLIC_API_URL ou http://localhost:8186),
 *      PLAYWRIGHT (caminho do pacote; default ../api/node_modules/playwright), CHROME (executável opcional).
 */
import { readFileSync, writeFileSync, mkdirSync, readdirSync, existsSync } from 'node:fs';
import { homedir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const appDir = join(dirname(fileURLToPath(import.meta.url)), '..');
const graph = JSON.parse(readFileSync(join(appDir, 'docs/screen-graph.json'), 'utf8'));
const outDir = join(appDir, 'docs/screens');
const WEB = process.env.WEB_URL ?? 'http://localhost:8099';
const API = process.env.API_URL ?? 'http://localhost:8186';
const only = process.argv.slice(2);

const pwPath = process.env.PLAYWRIGHT ?? join(appDir, '../api/node_modules/playwright/index.mjs');
const { chromium } = await import(pathToFileURL(pwPath).href);

// Usa o browser da versão instalada do Playwright; se faltar, cai num Chromium já baixado no cache.
function chromeFallback() {
  const cache = join(homedir(), 'Library/Caches/ms-playwright');
  if (!existsSync(cache)) return undefined;
  const dir = readdirSync(cache).filter((d) => /^chromium-\d+$/.test(d)).sort().pop();
  if (!dir) return undefined;
  const app = join(cache, dir, 'chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing');
  return existsSync(app) ? app : undefined;
}
let browser;
try {
  browser = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
} catch {
  browser = await chromium.launch({ executablePath: chromeFallback() });
}

// Sessão do cliente de teste (seed baseline) — injetada no localStorage como o app faz no web.
async function clienteStorage() {
  const res = await fetch(`${API}/api/clientes/sessoes`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ email: 'user3@example.com', senha: 'password', lembrar_senha: true }),
  });
  if (!res.ok) throw new Error(`login falhou (${res.status}) em ${API}`);
  const s = await res.json();
  return {
    ua_cliente_access_token: s.token,
    ua_cliente_refresh_token: s.refresh_token,
    'ua:cliente:profile': JSON.stringify(s.user),
    'ua:onboarding': JSON.stringify({ concluidos: ['device', `cliente:${s.user.id}`], preferencias: null }),
  };
}
const storages = {
  fresh: {},
  guest: { 'ua:onboarding': JSON.stringify({ concluidos: ['device'], preferencias: null }) },
};

mkdirSync(outDir, { recursive: true });
const index = existsSync(join(outDir, 'index.json')) ? JSON.parse(readFileSync(join(outDir, 'index.json'), 'utf8')) : {};
let failures = 0;

for (const [id, shots] of Object.entries(graph.shots)) {
  if (only.length && !only.includes(id)) continue;
  for (const shot of shots) {
    const file = shot.name ? `${id}--${shot.name}` : id;
    if (shot.session === 'cliente' && !storages.cliente) storages.cliente = await clienteStorage();
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
    await ctx.addInitScript((kv) => {
      if (sessionStorage.getItem('__seeded')) return;
      localStorage.clear();
      for (const [k, v] of Object.entries(kv)) localStorage.setItem(k, v);
      sessionStorage.setItem('__seeded', '1');
    }, storages[shot.session] ?? {});
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    try {
      await page.goto(WEB + shot.url, { waitUntil: 'load' });
      await page.waitForTimeout(shot.waitMs ?? 2500);
      for (const step of shot.steps ?? []) {
        const [op, ...rest] = step.split(' ');
        const arg = rest.join(' ');
        if (op === 'click') await page.locator(arg).first().click({ timeout: 8000 });
        else if (op === 'fill') { const [sel, ...txt] = rest; await page.locator(sel).first().fill(txt.join(' ')); }
        else if (op === 'goto') await page.goto(WEB + arg, { waitUntil: 'load' });
        else if (op === 'wait') await page.waitForTimeout(Number(arg));
        await page.waitForTimeout(900);
      }
      await page.screenshot({ path: join(outDir, `${file}.png`) });
      const text = await page.innerText('body');
      writeFileSync(join(outDir, `${file}.txt`), `# ${id}${shot.name ? ` (${shot.name})` : ''}\n# url final: ${page.url().replace(WEB, '')}\n\n${text}\n`);
      index[file] = { node: id, name: shot.name ?? null, session: shot.session, requested: shot.url, landed: page.url().replace(WEB, ''), errors };
      console.log(`ok   ${file}  → ${page.url().replace(WEB, '')}${errors.length ? `  (${errors.length} erro(s) JS)` : ''}`);
    } catch (e) {
      failures++;
      await page.screenshot({ path: join(outDir, `${file}.png`) }).catch(() => {});
      index[file] = { node: id, name: shot.name ?? null, session: shot.session, requested: shot.url, failed: e.message.split('\n')[0] };
      console.log(`FAIL ${file}  ${e.message.split('\n')[0]}`);
    }
    await ctx.close();
  }
}
writeFileSync(join(outDir, 'index.json'), JSON.stringify(index, null, 2) + '\n');
await browser.close();
process.exit(failures ? 1 : 0);
