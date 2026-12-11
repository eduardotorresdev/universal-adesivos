# Categorias em 2 níveis — o "tipo de produto" da barra do app deriva da árvore

**Status:** accepted (fase 1 do [0020](0020-categorias-em-arvore-taxonomia-unica.md); o 0020 inteiro segue proposto)

Sintoma (relato de 29/11): a categoria "Faixa adesiva", criada no CMS, não virou botão da barra do app.
A barra mostra as opções do filtro `tipo_produto`, que eram fixas no código (`FiltroSyncService`) e
recriadas a cada deploy. O Gilvan não tinha como criar um botão sozinho.

## Decisão

1. **Os botões da barra são as categorias de 1º nível.** `categorias` ganha `parent_id` (FK nullable,
   `restrictOnDelete`) e `ordem`. Só 2 níveis; o produto continua com uma categoria (`produtos.categoria_id`).
2. **`tipo_produto` deixa de existir nas tabelas de filtro.** `GET /api/filtros`, o filtro
   `filtros[tipo_produto][]=slug` de `GET /api/produtos` e `GET /api/filtros/previews` leem a árvore via
   `CategoriaService`:
   - opção = categoria ativa de 1º nível com ≥1 produto ativo e visível (`Produto::visivelPara`, ADR 0015)
     nela ou nas filhas ativas; ordem por `ordem`, depois `title`;
   - filtrar por um tipo = `produtos.categoria_id ∈ {a categoria + filhas ativas}` (OU entre tipos, E com os demais filtros);
   - **o JSON não muda de formato**: o app da loja (versionCode 5) segue funcionando. O filtro continua
     o 1º da lista, com as mesmas chaves (`id` do filtro agora é `0`, pois não há linha em `filtros`).
3. **Migration de dados** (`2026_11_30_000002`, idempotente): cada opção de `tipo_produto` vira categoria
   de 1º nível **com o mesmo slug** (`preferencias.interesses` continua válido); cada categoria existente vira
   filha do tipo que o mapa antigo (`slugsPorCategoria`, congelado na migration) dava, e a que está fora do
   mapa (Faixa adesiva, 24, 25, 26) fica de 1º nível. Depois apaga as opções/vínculos/filtro `tipo_produto`
   e imprime os produtos cujo tipo mudou. O `FiltroSyncService` perde toda a parte de tipo.
   - Slug já ocupado por uma categoria (MANETES, PEDALEIRAS): **ela vira o tipo** (reaproveitada, sem duplicar slug).
   - Tipo sem nenhuma categoria mapeada nasce **inativo**, para não virar cartão vazio no site; o CMS ativa
     quando houver produto.
   - Perda assumida: o produto passa a ter **um** tipo (o da sua categoria). Quem tinha dois (categoria de
     roda = adesivos + rodas) ou um tipo vindo do título (cinta em "Produtos variados" = amarração) fica só no da categoria.
4. **Site e `GET /api/categorias`** mostram o mesmo de antes: o scope `Categoria::vitrine()` apenas esconde a
   categoria de 1º nível que **tem filhas** (ela agrupa, não é destino de navegação). Carrossel, menu e
   `/api/categorias` usam o scope. Categoria de 1º nível sem filhas (Faixa adesiva, 24–26) continua aparecendo
   como hoje. Produto posto direto num tipo com filhas não aparece no carrossel do site, só no filtro.
5. **Segmentos (#181):** o tipo é listado só se algum produto visível ao Cliente está nele ou nas filhas;
   tipo só com exclusivos some para quem não tem acesso.
6. **Preferências do onboarding:** `interesses` aceita o slug de qualquer categoria de 1º nível (inclusive
   inativa, para o onboarding não quebrar por um tipo ainda vazio); filha não vale.
7. **CMS:** Categorias ganha "Categoria pai" (só 1º nível, ou nenhuma) e "Ordem"; a listagem mostra o pai.
   Validação no servidor (`CategoriaRequest`): máximo 2 níveis, sem ser pai de si mesma, e quem já tem filhas não ganha pai.

## Fora do escopo (fases seguintes do 0020)

Filtros de moto, cor, acabamento e tema continuam em `filtros`/`filtro_opcoes`/`FiltroSyncService`, como estão.
Brindes, recomendações, pedidos e o formulário de produto não mudam. Um produto em vários tipos (`categoria_produto`)
é do 0020 completo.
