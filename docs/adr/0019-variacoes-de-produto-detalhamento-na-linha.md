# Variações de produto — grupos de opção no Produto, quantidade detalhada na linha

**Status:** accepted

O dono quer vender "tipo Shopee": um produto (ex.: adesivo Titan 125) com opções de
**modelo** (KS, ES, KSR) e **cor**, e o cliente informa a quantidade de cada combinação
("2 KS azul, 1 ES preto"). Até aqui a única escolha era a **Embalagem**, e o carrinho
tinha uma linha por produto (`unique(carrinho_id, produto_id)`, ADR 0007).

## Decisão

1. **Grupos de opção moram no Produto** (`produtos.variacoes`, JSON):
   `[{nome: "Modelo", valores: ["KS","ES"]}, {nome: "Cor", valores: ["Azul","Preto"]}]`.
   Até 3 grupos. Sem tabela de variante: nenhuma combinação tem preço, foto ou estoque
   próprios (ver "Premissas").
2. **A linha continua única por produto.** A linha de carrinho/pedido ganha um
   **detalhamento** (`carrinho_itens.variacoes`, `pedido_produtos.variacoes`):
   `[{opcoes: ["KS","Azul"], quantidade: 2}, …]`, uma opção por grupo, na ordem dos
   grupos. **`quantidade` da linha é a soma do detalhamento** — o servidor recalcula e
   ignora o total enviado. A chave única do carrinho **não muda**; preço, cupom, brinde e
   recomendação seguem lendo `quantidade` como antes (ADR 0010/0011/0012 intactos).
3. **Servidor tolerante** (`App\Support\Variacoes::normalizar`, mesma postura do ADR 0009):
   combinação inexistente/incompleta é descartada, repetida é somada; produto sem grupos
   ignora o detalhamento. Na leitura do carrinho, combinação que saiu do produto some do
   detalhamento e a quantidade acompanha.
4. **Compat com cliente antigo:** linha de produto com variações **sem** detalhamento é
   aceita (app instalado antes desta versão) — o pedido sai "sem variação informada".
   `PATCH` só de `quantidade` que diverge da soma zera o detalhamento.
5. **Pedido congela o detalhamento** (snapshot, como título/preço). `variacoes_resumo`
   ("2× KS / Azul, 1× ES / Preto") aparece no CMS, PDF e Área do Cliente.
6. **Clientes:** no app, produto com variações só entra no carrinho pela **grade da tela
   do produto** (qualquer "Adicionar" leva até lá; a grade grava o valor final da linha).
   No site, a grade fica no modal de "Adicionar" e o carrinho edita por combinação.

## Premissas (perguntas da #180 ainda sem resposta do cliente)

- Preço **não** muda por modelo/cor; a Embalagem continua valendo.
- **Sem estoque** por combinação — é folha de pedido.
- A lista de modelos/cores é **por produto** (texto livre no cadastro).
- Produtos hoje cadastrados um-por-cor **não** são fundidos automaticamente.

Se preço ou estoque por combinação virarem requisito, o caminho é promover o JSON a uma
tabela de variantes e trocar `opcoes` por `variante_id` na linha — a chave do carrinho
continua por produto.

## Consequências

- Renomear/remover um valor no cadastro descarta do carrinho as combinações que o usavam
  (pedidos já fechados não mudam).
- "Adicionar produto" ao pedido pelo CMS ainda não informa variações; editar a quantidade
  de uma linha detalhada no CMS marca o resumo com "(total ajustado para N)".
