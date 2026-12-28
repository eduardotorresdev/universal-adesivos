// Servidor local dos prints da loja. Repassa só GET do catálogo público; login, conta, carrinho,
// pedidos e favoritos são inventados e respondidos aqui. Nenhuma escrita e nenhum token saem daqui.
// Uso: node servidor-prints.js   (http://localhost:18787; PORT muda a porta)
const http = require('http');
const PROD = 'https://universaladesivos.com.br';
const PORT = Number(process.env.PORT || 18787);
const LIBERADO = /^\/api\/(produtos(\/\d+)?|categorias\/(arvores|facetas|contagens|barras|\d+\/produtos)|estados(\/\d+\/cidades)?|atendimentos?(\/[a-z]+)?|recomendacoes)$/;

// Conta inventada: não existe em produção. Qualquer e-mail e senha entram nela.
const CLIENTE = {
  id: 1, nome: 'Loja Exemplo Motos', nome_curto: 'Loja Exemplo', email: 'contato@example.com', tem_senha: true, aprovacao: 'aprovado',
  dados: { tipo_pessoa: 2, cpf_cnpj: '11222333000181', rg_ie: null, contato: 'Maria Exemplo', telefone: '1130000000', whatsapp: '11900000000' },
  endereco: { cep: '01000-000', logradouro: 'Rua Exemplo', bairro: 'Centro', numero: '100', complemento: null, cidade_id: 1, cidade: { id: 1, nome: 'São Paulo', estado: { id: 1, nome: 'São Paulo', uf: 'SP' } } },
};
const CARRINHO = { id: 1, status: 'aberto', updated_at: null, itens: [], totais: { itens_count: 0, quantidade_total: 0, subtotal: 0, economia: 0, desconto: 0, total: 0 }, cupom: null, tem_alteracoes: false };

// Guarda cada resposta boa: a produção limita consultas por minuto (429).
const cache = new Map();

http.createServer(async (req, res) => {
  const { pathname } = new URL(req.url, PROD);
  const logado = Boolean(req.headers.authorization);
  const responde = (status, corpo) => {
    console.log(req.method, status, req.url.slice(0, 160));
    res.writeHead(status, { 'Content-Type': 'application/json', 'X-Preco-Visivel': '1' });
    res.end(JSON.stringify(corpo));
  };
  req.resume();
  if (req.method === 'POST' && pathname === '/api/clientes/sessoes') return responde(200, { user: CLIENTE, token: 'local', refresh_token: 'local' });
  if (req.method === 'GET' && pathname === '/api/perfis' && logado) return responde(200, { data: CLIENTE });
  if (logado && pathname.startsWith('/api/carrinhos')) return responde(200, CARRINHO);
  if (req.method === 'GET' && logado && /^\/api\/(pedidos|favoritos)$/.test(pathname)) return responde(200, { data: [] });
  if (req.method !== 'GET') return responde(200, { message: 'ok (local)' });
  if (!LIBERADO.test(pathname)) return responde(401, { message: 'Unauthenticated. (local)' });
  if (cache.has(req.url)) return responde(200, cache.get(req.url));
  try {
    const r = await fetch(PROD + req.url, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(9000) });
    const corpo = await r.json();
    if (r.ok) cache.set(req.url, corpo);
    responde(r.status, corpo);
  } catch (e) {
    responde(502, { message: String(e) });
  }
}).listen(PORT, '127.0.0.1', () => console.log(`servidor dos prints em http://localhost:${PORT}`));
