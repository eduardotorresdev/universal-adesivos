# ADR 0022: Árvore única de classificação — categorias, filtros e variantes (cor) num modelo e num serviço

## Status

**Aceita** (09/12/2026), com as decisões do usuário abaixo, que **prevalecem sobre qualquer trecho desta ADR que as contradiga**. Implementação por fases: as Fases 1 (proteção), 2 (código, variantes, PDF) e **3a (árvore + migração, backend; ver §7)** estão implementadas; a 3b (CMS) e a 4 (app/site) ainda não. Histórico: v2 simplificou a árvore e pôs moto em 2 níveis; v3 tirou validações do escopo e fixou nós mínimos.

### Contração (12/12/2026, PR #46) — vale mais que o restante do texto

Decisão do usuário: **toda a categorização passa pela árvore** (`CategoriaArvoreService`/`CategoriasArvoresController`), inclusive os grupos planos (cilindrada, ano, cor, acabamento, tema). `/api/categorias` (vitrine), `/api/filtros` e `/api/filtros/previews` viraram **aliases** servidos pela árvore e foram removidos na #54, com o app novo publicado no alpha e no TestFlight, sem uso dos aliases no log de prod. Saíram: o CRUD legado `categorias/*`, `FiltrosController`, `FiltroService`, `FiltroQueryBuilder`, `FiltroPreviewService`, `FiltroSyncService`, `FiltroSeeder` (e a linha no `Makefile`), `CategoriaService`, os modelos `Filtro`/`FiltroOpcao`, o comando `catalogo:migrar-arvore` (com `--finalizar`/`--rollback`) e as tabelas `filtros`, `filtro_opcoes`, `produto_filtro_opcoes` (migration `2026_12_12_000001_drop_filtros_legados`: reconciliação final só aditiva; aborta se o `--finalizar` não rodou ou se há opção legada sem nó). O app novo lê `GET /api/categorias/facetas` e `/contagens` (mesmo formato dos antigos). A chave `filtro_opcoes` saiu do card de recomendação. Mover nó para outro pai voltou (`PUT categorias/nos/{id}` com `parent_id`). Ordem do deploy: `docs/migracao-arvore-runbook.md`. Os trechos abaixo sobre espelho, dual-write, `paraLegado`, `FiltroSyncService` e "contração em ADR futura" são **histórico**.

### Cor é variante, não categoria (13/12/2026) — vale mais que o restante do texto, inclusive a Contração

Decisão do usuário (opção A): **a cor sai da árvore e vive só em `produtos.variantes`**.
- `cor` saiu de `Categoria::GRUPOS` (6 grupos), do CRUD de nós e da validação de hex. A migration `2026_12_13_000002_cor_da_arvore_vira_variante` converteu cada produto marcado com cor numa **variante única** `{versao: null, cor: {nome, hex do nó}}`. Produto com 2+ cores (bicolor, ex. "preto/branco") ganha **uma** variante `"Branco/Preto"` (`Variacoes::SEPARADOR_DE_CORES`, hex da 1ª cor), e o filtro o mostra nas duas cores. Produto que já tinha variantes não ganhou outra. Depois os nós de cor e os vínculos foram removidos. A migration aborta se brinde, recomendação ou segmento apontam para um nó de cor. Em prod (conferido em 13/12): 11 nós, 354 produtos (352 vivos + 2 apagados), 360 vínculos, nenhum produto com variantes antes.
- **Faceta `cor`** de `/api/filtros` e `categorias/facetas`: mesmo formato (`render_type: color_swatch`, `metadata.hex`, slug = `Str::slug` do nome, os mesmos dos nós antigos), montada pelas cores distintas das variantes (`CategoriaArvoreService::cores()`). O `id` da opção é sintético e negativo (cor não é nó); o app usa o slug. **Filtro e contagens** (`/api/produtos`, vitrines, `contagens`/`previews`, `casa()`) usam o mesmo mapa cor → produtos, montado em PHP numa leitura de `produtos.variantes`. Não usa `JSON_CONTAINS` no SQL: o SQLite dos testes não tem, e a regra fica uma só para filtro, facetas e contagens. Cor inexistente = 422.
- **Variante única = sem seletor**: `Variacoes::gruposLegados` só deriva o grupo "Opção" com 2+ variantes. O app novo não monta grade, mostra a cor como informação e usa o "Adicionar" comum. O pedido sem detalhamento leva a variante sozinho (`comSnapshotDaVariante` com a quantidade). O `normalizar` ainda aceita a "Opção" de 1 valor que o app já distribuído manda. O site e o app vc ≤ 15 leem `produtos.variacoes`, que fica vazio, então também não mostram seletor.
- Variante continua **sem preço** (§93).

### Barra Marca › Modelo › Ano (15/12/2026, categorização v2, PR #175): vale mais que o restante do texto

- **Marca, modelo e ano são subníveis da barra de categorias** em toda listagem (dentro de um tipo, em "Todos tipos" e na busca por texto; não na busca por código), em abas com contagem e caminho (`CategoriaArvoreService::BARRA` / `barra()`). Saíram do drawer de filtros no site e no app; o drawer fica com cilindrada, cor, acabamento e tema e só aparece se algum deles tem produto.
- **`GET /api/categorias/barras`** (mesmos parâmetros do `/contagens`) devolve a barra que o site monta, para o app. `/api/categorias/arvores` e `/categorias/{id}/produtos` seguem no servidor para o app antigo.
- **A faceta `ano` depende de `modelo_moto`** (antes de `cilindrada`). O app antigo segue o `depends_on`, então o "Ano" passa a aparecer depois do Modelo.
- App: a listagem é sempre por `filtros` (a contagem da aba é a da lista). A volta às abas usa `router.dismissTo` (`irParaAba`), porque `router.push` para uma aba a partir de uma tela de pilha criava um segundo Tabs, com o Início zerado.

### Decisões do usuário (valem mais que o restante do texto)

1. **Navegação = Tipo › Marca › Modelo** (ex.: Protetores › Honda › Biz). Marca e modelo são cadastrados **uma vez** (grupo `moto`) e reaproveitados em qualquer tipo. **Cilindrada, ano, acabamento e tema seguem como detalhes/filtros planos** (como hoje). Isso substitui a leitura "moto como árvore paralela ao tipo" e as respostas assumidas das Dúvidas 1 e 2.
2. **De-para das subcategorias**: as de hoje que são nome de produto (ex.: "ADESIVO PROTETOR BIZ 125 4pç até 2017") são **desativadas, nunca apagadas**, e seus produtos são movidos para Tipo + Marca/Modelo (+ cilindrada/ano como detalhe). Insumo: `docs/depara-categorias-prod-selects.md`.
3. **Segmento fica como está, mas é herdado**: vincular um segmento a **qualquer nó** vale para **todos os descendentes**; produto que entra/sai do nó entra/sai do segmento. (Hoje só vale para o `tipo` e propaga só no cadastro, `ProdutosController::herdarSegmentosDaCategoria`.)
4. **Campo Código** no produto (identificador exibido no pedido/PDF).
5. **Variantes = versão + cor, até 5 cores, opcionais.**
6. **PDF do pedido** com as colunas **COD | PRODUTO | COR | VAR. | QUANT. | V.UNIT. | TOTAL** (substitui a decisão "nome + quadrado" do T10 quanto ao layout).
7. **App obrigatório e vc ≤ 14 em campo continua funcionando**: contrato antigo intacto, só mudanças **aditivas**; nada exclusivo de Android (iOS e web seguem o mesmo contrato e a mesma navegação).
8. **Produto sem nenhum vínculo na árvore volta para Universal** (13/12/2026, #94). Não se grava vínculo: é derivado. Sem marca/modelo (grupo `moto`), o produto sai em Tipo › Universal (`caminhos`; só se o nó raiz Universal existir e estiver ativo, e o form do produto mostra "Universal (automático, sem marca/modelo)" na mesma condição) e casa o filtro `marca_moto=universal` (`aplicarFiltros`). Por isso tirar todos os vínculos no painel (`PUT produtos/{id}/categorias` com `[]`) já o devolve na hora. A dedução no deploy (§7, item 5) saiu junto com o `FiltroSyncService`. O painel não bloqueia salvar sem vínculo.

**Fases (ordem final):** 1 proteção (grupo + escopo global + validadores) · 2 código, variantes e PDF · 3 árvore + migração + admin (backfill dos filtros em nós, Tipo › Marca › Modelo, de-para, segmento herdado, leitura pela árvore) · 4 app e site (iOS/Android/web). O backfill 1:1 dos filtros, que o texto abaixo põe na Fase 2, passa para a Fase 3; a Fase 2 **não cria nós** de cor nem de modelo: a cor vive na variante (nome + hex) e a versão é texto da variante.

Relação com os anteriores: **absorve e substitui o [0020](0020-categorias-em-arvore-taxonomia-unica.md)** (continua "proposto") e substitui o [0001](0001-categorizacao-facetada.md) quando aceita. Mantém o [0021](0021-categorias-2-niveis-tipo-de-produto-deriva-da-arvore.md) (em produção), o gate de exclusividade do [0015](0015-produto-exclusivo-segmento-gating-server-side.md) e o detalhamento na linha do [0019](0019-variacoes-de-produto-detalhamento-na-linha.md). O que muda em relação ao 0020 está marcado **(muda vs 0020)**.

## Contexto

Pedido do Gilvan: "uma fonte única em árvore, com hierarquia, mesclando filtros e categorias numa estrutura e serviço único (moto → Honda → Biz → modelos; cores também); refatorar o cadastro do produto nesse formato, porque até eu fiquei confuso; padronizar no app e no web".

**Os relatos T3, T7 e T10 foram interpretados a partir do resumo do PO, não do texto original; T8, T9 e T12 também vieram só do resumo.**

Estado verificado no código (branch `ajustes-relatados`, HEAD 99dc6cc):

- **Três classificações que não conversam.**
  1. `categorias` (`produtos.categoria_id`, **uma** por produto): `parent_id`/`ordem` (`2026_11_30_000001`), 2 níveis; os de 1º nível são a barra do app (`CategoriaService::tipos`, `api/app/Services/CategoriaService.php:26`). Slug **não é único no banco** (checagem só em `CategoriasController::store:54`).
  2. Filtros: `filtros` (7), `filtro_opcoes` (68), `produto_filtro_opcoes` (1168 vínculos, 391 produtos). Moto = marca › modelo (pai na opção); **cilindrada e ano não têm pai na opção**: o produto é ligado a marca, modelo, cilindrada e ano de forma independente. "Qual cilindrada é de qual modelo" só existe no `cilindradaGroups()` (`FiltroService.php:99-160`), por join. Ano é intervalo com interseção (`FiltroQueryBuilder.php:95-127`). Dados do baseline: 40 produtos têm 2+ modelos, dos quais 35 com cilindrada; 18 têm ano sem cilindrada e 3 têm cilindrada sem modelo: **o pareamento não é inferível**, então a moto não pode virar uma cadeia marca › modelo › cilindrada › ano sem perder ou inventar dado.
  3. Variações (0019): `produtos.variacoes` JSON, até 3 grupos de texto livre (`Variacoes::MAX_GRUPOS`, `Support/Variacoes.php:16`), grade = produto cartesiano. Cor é **texto**, sem ligação com o filtro `cor` (`metadata.hex`).
- **Vínculos de filtro não vêm do CMS**: `FiltroSyncService` (`slugsPorCategoria`, `:119`; `slugsPorTitulo`, `:136`) roda a cada deploy (`api/Makefile:7`) e só acrescenta. Hoje o admin não corrige a cor/modelo de um produto: é o centro da confusão do cadastro.
- **Cor vira produto**: no baseline 161 de 391 produtos têm 1 cor, 2 têm 2, 228 nenhuma; títulos "Flor Preto", "Borboleta Branco", "Ims Vermelho" (um produto por cor, mesma arte).
- **Exclusividade (0015)**: `Produto::visivelPara` (`Models/Produto.php:64`) via `produto_segmento`; `categoria_segmento` só propaga ao produto no cadastro (`ProdutosController::herdarSegmentosDaCategoria:196`). `Categoria::scopeVisivelPara` (`Categoria.php:37`) esconde a categoria cujos produtos ativos são todos exclusivos, mas **mantém listada** a categoria sem nenhum produto ativo. Baseline sem segmentos (0 linhas): T3 não foi reproduzido com dados.
- **Leitores de `categorias` que não filtram por tipo de nó** (todos passam a enxergar nós de moto/cor se eles entrarem na tabela; ver Fase 1): `View/Components/Nav.php:19`, `View/Components/Categorias.php:20`, `VitrinesController::categorias:28`, `CategoriasController::index:42` (alimenta os selects do CMS: produto, brinde, recomendação, segmento), `CategoriasController::store:54` e `destroy:69`, `CategoriaService::tipos:28` e `idsDosTipos:51`, `PreferenciasController::tiposProduto:76`, `CategoriaRequest:54,58`, `Site/ProdutosController:18`. Mais as relações Eloquent (`Produto::Categoria`, `Categoria::Filhas/Produtos/Segmentos`, `Segmento::Categorias`) e `SegmentosController` (rotas `segmentos/{id}/categorias`), não conferidos linha a linha.
- **Leitores de `produto_filtro_opcoes` além do filtro** (impedem dropar a tabela): `Produto::FiltroOpcoes`, `RecomendacaoRanker.php:41,120` (similaridade por opção compartilhada), `RecomendacaoService::serializarProduto:167` (chave `filtro_opcoes` do card), `Catalogo/LiveProdutoLookup.php:33`. O app não lê a chave `filtro_opcoes` (grep em `app/`, só `types/catalog.ts` define o filtro; não achei uso do campo no card).
- **Consumidores de `categoria_id`** que exigem um valor determinístico: `BrindeResolver.php:104-112` (condição por categoria), `RecomendacaoRanker.php:39,119` e gatilho de recomendação, `pedido_produtos.categoria_id` (snapshot de id), propagação de segmento, onboarding (`interesses` = slug de 1º nível), site (`/categorias/{slug}` = `categoria_id IN (...)`, sem descendentes).
- **Contrato do app (versionCode ≤ 14)**: `/api/filtros`, `/api/filtros/previews`, `/api/produtos?filtros[slug][]=`, `produto.variacoes`, linha do carrinho/pedido `variacoes:[{opcoes,quantidade}]`. `/api/categorias` é consumido pelo **site**; o código atual do app tem o hook (`app/modules/catalog/queries/categorias.ts`), o avaliador afirma que nenhum build vc5–vc14 o chama (não confirmei se alguma tela usa); mantém-se igual de qualquer forma. Não há header de versão do app: compatibilidade tem de ser aditiva.
- **Pedido e variações**: o **fechamento** do pedido não descarta combinação: devolve o item com `variacoes_alteradas: true` e `resolved_variacoes` (`PedidosController.php:565-588`); quem **descarta** é o `CartReconciler` na leitura do carrinho (`CartReconciler.php:102-107,220`).
- **PDF** (`pdfs/pedido.blade.php:198-250`): título, **categoria lida ao vivo** (`:222`, via `Categoria` do `PedidoProduto`), etiquetas `N× Opção / Opção` do snapshot. Não existe cor como dado. Consequência já existente e mantida: renomear categoria altera PDFs antigos.

## Decisão

**Uma tabela de nós, um serviço.** Produto liga-se a nós (N:N); cor e modelo de moto são nós; uma **variante** é uma combinação de nós. Nada é deduzido de texto depois da migração.

### 1. Modelo de dados (mínimo)

**Reaproveita `categorias`** (ids, FKs de brindes/recomendações/segmentos/pedidos/preferências e contrato do site não mudam). Colunas novas:

| Coluna | Detalhe |
|---|---|
| `grupo` | string, **NOT NULL default `'tipo'`**. Valores: **constante de 7 grupos em PHP** (`Categoria::GRUPOS`): `tipo`, `moto`, `cilindrada`, `ano`, `cor`, `acabamento`, `tema` (**muda vs 0020**: sem tabela `categoria_grupos` editável, sem 4 níveis de moto). As 37 categorias atuais ficam `tipo`, **sem mudar `parent_id`**. |
| `metadata` | json null: `hex` (cor), `ano_inicio`/`ano_fim` (ano). |
| `legado_ref` | string null, **índice UNIQUE** (`filtro_opcao:123`; o MySQL aceita vários NULL, então nós criados no CMS não colidem). Como a migração é 1:1 (1 opção = 1 nó, §5), a unicidade vale e é a chave de idempotência. |

`parent_id`, `ordem`, `status_id`, `deleted_at` já existem. **Sem `caminho`, `nivel`, `parent_key`**: a árvore tem cerca de 150 nós, é carregada inteira numa query por request (`CategoriaService::arvore()`), e descendentes se calculam em PHP para um `whereIn` (como o 0020).

**Forma da árvore por grupo (muda vs 0020):**
- `tipo`: até 2 níveis (como hoje, 0021).
- `moto`: **Marca › Modelo** (2 níveis, como o filtro de hoje). Um 3º nível opcional "versão" (ex.: Biz 125) pode ser criado depois pelo admin, **sem migração**: o produto só se liga a ele se o admin quiser; as consultas por Modelo/Marca incluem descendentes.
- `cilindrada`, `ano`, `cor`, `acabamento`, `tema`: **grupos planos de 1 nível**, exatamente como os filtros de hoje, migrados 1:1. Ano mantém `ano_inicio/ano_fim` em `metadata` e a **mesma interseção de intervalos** do `aplicarFiltroAno`.
- Faceta/ `depends_on` do payload legado vem do **grupo** (constante), nunca deduzida pelo nível.

Exemplo (moto → Honda → Biz; cores; faixa com variantes):

```
grupo moto        Honda > Biz | Titan          (marca > modelo; "Biz 125" = 3º nível opcional futuro)
grupo cilindrada  125, 150, 160 ...            (planos, como hoje)
grupo ano         Até 2017 {ano_fim:2017} ...  (planos, como hoje)
grupo cor         Vermelho {hex:#d92828}, Azul {hex:#2367d1}
grupo tipo        Protetores > ADESIVO PROTETOR BIZ 125 ...   |   Faixas adesivas

Produto "Faixa Titan":  tipo principal = Faixas adesivas (categoria_id)
  nós manuais: Titan, 150
  variante "KSS / Vermelho" -> {Titan KSS, Vermelho}   (Titan KSS = modelo)
  variante "S / Azul"       -> {Titan S, Azul}
```

**Produto ↔ nós**: `categoria_produto(categoria_id, produto_id, origem, timestamps)`, PK composta, índice reverso; `origem` = `manual` | `variante`. Ligar ao nó vale para os ancestrais.
**Tipo principal explícito (muda vs 0020):** `produtos.categoria_id` **permanece o campo de verdade do "tipo principal"**, escolhido e **obrigatório** no formulário, e **não é derivado**. Tipos adicionais (ex.: cinta em Amarração e Utilitários) entram em `categoria_produto` e valem só para filtro/navegação. **Brinde, recomendação, promoção por categoria, pedido e propagação de segmento usam apenas o tipo principal** (declarado; ver Dúvida 6).

**Variantes (T8/T9) — modelo implementado na Fase 2 (SUBSTITUI a proposta de `produto_variantes`/`produto_variante_nos`, que dependia de nós de cor e modelo):** coluna `produtos.variantes` (JSON), lista enumerada de `{versao: string|null, cor: {nome, hex}|null}`; "vermelho KSS, azul S" = 2 itens. Por que JSON e não tabela, em 5 linhas:
1. Sem nós de cor/modelo na árvore (decisão do usuário), a variante é só dado do produto: não há FK nem consulta por variante que justifique tabela.
2. O produto já guarda `variacoes` em JSON (0019) e o contrato antigo precisa de uma cópia derivada: uma coluna JSON irmã mantém tudo atômico no mesmo `UPDATE`.
3. O pedido congela o snapshot (versão, cor, hex) na própria linha, então a variante nunca precisa de id estável nem de `ativo` para proteger histórico.
4. MySQL 5.7.44 de prod: JSON simples, sem índice funcional nem coluna gerada; nada é consultado por dentro do JSON.
5. Se a Fase 3 precisar filtrar por cor, a tabela nasce por migração a partir deste JSON, sem perder dado.
- **Rótulo** = `versão / cor` (partes presentes), é o valor do grupo legado e a chave que casa o carrinho/pedido antigo com a variante. Variantes de mesmo rótulo (sem caixa) se fundem.
- **Tetos:** até **5 cores distintas** (por nome) e **30 variantes** (= `Variacoes::MAX_VALORES`, porque o app antigo as recebe como valores de um único grupo). Versão e cor são opcionais (variante precisa de pelo menos uma). Hex `#rrggbb`; cor sem hex válido fica com `hex: null`.
- **Cópia legada:** ao salvar o produto, com variantes `produtos.variacoes` passa a ser **derivado** (`[{nome:"Opção", valores:[rótulos]}]`), então `CartReconciler`, `Variacoes::normalizar` e `variacoes_alteradas` funcionam sem mudança. Sem variantes vale o que o CMS mandou (0019).
- **Snapshot no pedido:** cada linha de `pedido_produtos.variacoes` ganha a chave aditiva `variante` (`versao`, `cor.nome`, `cor.hex`) quando casa com uma variante do produto, e `pedido_produtos.codigo` guarda o código. A renomeação posterior de variante/código não altera o pedido.
- Sem preço/foto/estoque por variante (premissa do 0019).
- **Código (T5):** `produtos.codigo` string(30) null, índice **não único** (só busca); **interno**: aparece no CMS e no PDF do pedido, mas fica fora das respostas de vitrine e da Área do Cliente: no produto, `codigo` está em `Produto::$hidden` e só o admin (`ProdutosController`) o expõe com `makeVisible('codigo')`; no item do pedido (`pedido_produtos.codigo`), as rotas do cliente (`PedidosController`, `ClientePedidosController`) aplicam `makeHidden('codigo')`; o CMS só avisa "código já usado no produto X" (`GET /api/produtos/codigos/{codigo}?exceto=`); buscável só no admin (tabela com `search`, `produtos/busca`, por prefixo); as rotas públicas não o devolvem nem o buscam.

**Regras:** R1 grupos são a constante (não criáveis no CMS); `tipo` não apagável. R2 profundidade por grupo como acima. R3 nó de cima vale junto. R4 OU dentro do grupo, E entre grupos. **R5 visibilidade derivada, nunca armazenada, só no app e nos filtros** (como o 0021): nó inativo ou sem produto vivo visível ao cliente não aparece no app. **O site NÃO muda**: continua listando categoria de tipo sem produto ativo (comportamento de hoje de `Categoria::scopeVisivelPara`); aplicar R5 ao site seria mudança de comportamento (Dúvida 5). R6 produto exige tipo principal. R7 não se apaga nó com filhos, produtos ou variantes (**implementado na 3a**: 422 com N produtos, ver §7). R8 nada deduzido de título depois da migração (**implementado na 3a**: o `FiltroSyncService` para de deduzir vínculos pelo título assim que a migração é aplicada, ver §7). **SUBSTITUÍDO (Fase 1 implementada): slug único entre todos os nós `tipo` não apagados**, validado em `CategoriasController::store` (e título único por pai no `CategoriaRequest`), **não por índice único**; o site resolve `/categorias/{slug}` sem pai, então a unicidade por (grupo, pai) só vale quando a Fase 3 trouxer a navegação por pai/rotas por moto. O texto original era "por (grupo, pai)": um unique no banco bloquearia recriar um slug cujo nó foi apagado (soft delete, ex.: "Teste"), e não verifiquei a versão do MySQL/MariaDB de prod (coluna gerada fica fora).

**Validações que ignoram o escopo global (Fase 1, um teste por item).** `exists:`/`unique:` vão direto ao banco e não passam pelo global scope; passam a usar `Rule::exists('categorias','id')->where('grupo','tipo')` (com `whereNull('deleted_at')` onde o `exists:` atual já o exige): `ProdutoRequest.php:32` (`categoria_id` do produto), `RecomendacaoRequest.php:35`, `BrindeRequest.php:37`, `CategoriaRequest.php:38` (pai) e `SegmentosController.php:233`. Cada um ganha teste "rejeita id de nó `cor`/`moto`". Além disso, `unique:categorias,title` em `CategoriaRequest.php:36` vale para a tabela inteira e contradiz a regra de slug por (grupo, pai) (impediria "KSS" sob Titan e sob Fan): é **trocada por regra limitada a (grupo, pai)** no próprio request/service, junto com a de slug.

**Relações com o escopo.** Com o global scope, `Produto::Nos()`, `Categoria::Parent()`/`Filhas()` usadas pela árvore e qualquer `whereHas` sobre nós esconderiam moto/cor. Essas relações são declaradas com `withoutGlobalScope` (e `Produto::Categoria()`, que é sempre tipo, mantém o escopo). Teste obrigatório na Fase 2: filtrar produtos **por cor** e **por modelo** via `whereHas` e achar o produto.

### 2. Serviço único

`CategoriaService` é o único ponto de acesso. Absorve `FiltroService`, `FiltroQueryBuilder` e `FiltroSyncService`; `FiltroPreviewService` o chama. Métodos: `arvore(?Usuario, ?grupo)` (nós visíveis + contagens em lote); `descendentes(ids)`; `filtrar(Builder, selecao)`; `vincular(Produto, nosIds)` e `sincronizarVariantes(Produto, variantes)` (transação; valida tipo principal, ≤5 cores, ≤30 variantes); `paraLegado(...)` (traduz a árvore para o payload de `/api/filtros`). **Sem** endpoints `movimentos`/`visibilidades`: mover/reordenar é `PUT /api/categorias/{id}` com `parent_id`/`ordem`; o "por que não aparece" (T3) vai como campo `visibilidade` na árvore do admin (`{produtos, exclusivos, visivel_para_visitante}`).

### 3. O que é absorvido e o que fica

| Hoje | Destino |
|---|---|
| `categorias` | Fica como tabela de nós (+`grupo`, `metadata`, `legado_ref`). Ids preservados. |
| `produtos.categoria_id` | Fica, **tipo principal explícito e obrigatório**. |
| `filtros` (7) | Absorvida pela constante de grupos. Dropar só em ADR futura (ver fora de escopo). |
| `filtro_opcoes` (68) | Vira nós 1:1 (`legado_ref=filtro_opcao:id`): marca, modelo (pai = marca), cilindrada, ano (com `metadata`), cor (hex), acabamento, tema. |
| `produto_filtro_opcoes` (1168) | Vira `categoria_produto` (origem `manual`). **Leitores a migrar na Fase 3**: `Produto::FiltroOpcoes` → `Produto::Nos()` (nós fora do grupo `tipo`); `RecomendacaoRanker:41,120` (mesma interseção de ids, agora de nós); `LiveProdutoLookup:33`; `RecomendacaoService:167`: a chave `filtro_opcoes` do card **segue existindo derivada de `Nos()` com o mesmo formato** (o app não lê; remover é decisão de ADR futura). |
| `FiltroSyncService`, `FiltroSeeder`, `Makefile:7` | Mantidos na 3a (as tabelas legadas seguem como fonte; o sync só cria o que falta). Removidos só na contração (ADR futura). |
| `categoria_segmento` | Fica; vale para nó do grupo `tipo` (o gate continua só em `produto_segmento`; 0015 inalterado). |
| `produtos.variacoes` JSON | **Cópia derivada** mantida pelo controller para o app antigo quando há variantes (fonte = `produtos.variantes`). |
| `carrinho_itens`/`pedido_produtos.variacoes` | Ficam (snapshot, 0019); a linha do **pedido** ganha a chave opcional `variante {versao, cor{nome,hex}}`; o carrinho não muda. |
| Embalagens (`quantidade_produto`) | Ficam (preço/pacote). |

### 4. Impactos

**API, app ≤ 14 (aditivo, sem detectar versão).** `/api/filtros`, `/previews`, `/api/categorias`, `/api/produtos?filtros[…]`, `categoria_id/categoria_slug`: **mesmo JSON**, a partir da Fase 3 montado por `paraLegado`: `tipo_produto` = tipos de 1º nível; `marca_moto` = nós `moto` sem pai, `modelo_moto` = nós `moto` com pai (versão de 3º nível não sai no payload; o produto ligado a ela casa por descendência); `cilindrada`, `ano`, `cor`, `acabamento`, `tema` = grupos de mesmo nome; `depends_on` e `render_type` por constante; `cilindrada.groups` com a mesma query de hoje sobre `categoria_produto`. Como cilindrada/ano são planos e migram 1:1, `filtros[cilindrada][]=125` e a interseção de ano têm **equivalência exata** (testada, §5).
`produto.variacoes` (leitura): produto com variantes → **sempre um grupo** `{nome:"Opção", valores:[rótulos]}` (≤30). A linha legada `opcoes:["KSS / Vermelho"]` casa pelo rótulo. **O rótulo não é imutável:** o admin pode editar versão ou cor, e então os carrinhos abertos perdem aquela linha (o `CartReconciler` a descarta) e o fechamento do pedido responde `variacoes_alteradas`. O pedido grava no snapshot a chave `variante` (versão, cor, hex). **Fechamento do pedido** (`PedidosController:565-588`) segue devolvendo `variacoes_alteradas`; combinação cujo rótulo deixou de existir cai nesse fluxo, e o `CartReconciler` descarta na leitura do carrinho. Risco: variante editada ou removida com carrinho antigo cheio é descartada/avisada; nada pior que hoje. Ao salvar sem variantes, a cópia derivada anterior ("Opção") é limpa, então remover as variantes remove a grade. Produto antigo com 2 ou mais grupos de variação não é convertido em variantes (fica no editor antigo).
**Recursos novos (REST, plural, sem hífen) — estado real após a 3a:** `GET /api/categorias/arvores` (público, sem `grupo`: é a navegação Tipo › Marca › Modelo do cliente; a árvore do admin com `visibilidade` é `GET /api/categorias/nos?grupo=`); `POST/PUT/DELETE /api/categorias` seguem só para `tipo` (PUT cobre mover/reordenar/ativar; 422 se R7/slug) e `POST/PUT/DELETE /api/categorias/nos` cuidam dos nós de filtro; `PUT /api/produtos/{id}/categorias` (par do `/segmentos` do 0015); `POST/PUT /api/produtos` aceitam `variantes[]` (Fase 2; **não existe** `PUT /api/produtos/{id}/variantes`); filtro de nós na tabela do admin é `GET /api/produtos/table?categoria_nos[]=` (**não** `GET /api/produtos?categorias[]=` nem `pendencia=tipo|moto|cor`, que não foram implementados). (`quantidade-tipos` com hífen em `routes/api.php:135` já viola a regra; fora de escopo.)

**Site**: `Site/ProdutosController` passa a listar por descendentes do tipo (hoje só o produto direto); menu/home inalterados em comportamento (R5 não vale no site). Cor/atributos no card por `metadata.hex`. Rotas por moto (`/moto/...`) ficam para ADR futura. **Atualização (15/12/2026):** o site usa o mesmo drawer de filtros do app (facetas, cascata, contagem ao vivo), com a seleção na URL (`filtros[faceta][]=slug`) aplicada por `CategoriaArvoreService::aplicarFiltros` na home, na busca e na categoria. Os links antigos `?marca=`, `?modelo=` e `?cilindrada[]=` redirecionam (301) para esse formato. A listagem por categoria (`filtrarPorCategoria`: site, `/api/categorias/contagens` e `/api/produtos?categoria_id` do app) e a faceta "Tipo de produto" passam a incluir o "Também em" do CMS (vínculo `manual` em nó de tipo), além do tipo principal e do legado.

**CMS (T12)**: um menu **Catálogo** com **Árvore** (substitui Categorias: grupos em abas, criar/mover/reordenar/ativar, hex da cor, contagem e selo de visibilidade) e **Produto** (`ProdutosCadastro.tsx`, hoje 566 linhas) reorganizado em: Dados → **Onde aparece** (tipo principal obrigatório + tipos extras; moto marca › modelo; cilindrada, ano, acabamento, tema como chips) → **Cores e variantes** (até 5 cores e modelos, "gerar combinações", remover as que não existem) → Embalagem/preço → Exclusividade. O select único de categoria e as 3 linhas de texto de variação somem; um seletor de nós reaproveitado.

**App**: sem mudança nesta ADR (compat). Consumir `categorias/arvores`, grade de variantes e swatch ficam para o app novo (Fase 4, opcional); mexeu navegação? atualizar `app/docs/screen-graph.json` + `check_graph`.

**PDF (T10) — SUBSTITUÍDO pela decisão 6**: layout da planilha do Gilvan, colunas `COD | PRODUTO | COR | VAR. | QUANT. | V.UNIT. | TOTAL`, **uma linha por variante**, cor e versão lidas do snapshot da variante no item do pedido (sem quadrado de cor). Limitação mantida: a categoria no PDF é lida ao vivo (`pedido.blade.php:215`), renomear altera PDFs antigos; não corrigido aqui. Na coluna COD o PDF mostra o código do snapshot e, sem código, o `original_id` do produto.

### 5. Migração dos dados de prod

Expand → backfill → trocar leitura. Um comando `catalogo:migrar-arvore` (idempotente por `legado_ref`, `--dry-run`, imprime contagens), não uma migration de dados gigante.

1. **Pré-checagem (SELECT)**: slugs duplicados em `categorias` vivas (verificado em prod em 03/12: nenhum) e em `filtro_opcoes`. A validação de slug do service só vale para criar/editar; duplicata **já existente** precisa de decisão (mesclar ou renomear) antes da Fase 2.
2. **Backfill 1:1** (updateOrCreate por `legado_ref`, transação por grupo): cada `filtro_opcao` vira **um** nó (modelo com `parent_id` = nó da marca; cilindrada/ano/cor/acabamento/tema planos, `metadata` copiado); `produto_filtro_opcoes` → `categoria_produto` (`manual`); categorias existentes só ganham `grupo='tipo'`. **Nenhuma cilindrada/ano é pendurada num modelo e nenhum pareamento é inferido**; por isso 1 opção = 1 nó e `legado_ref` pode ser UNIQUE.
3. **Verificação por contagens** (código de saída ≠ 0 se divergir): nós por grupo = opções de origem; `categoria_produto manual` = `produto_filtro_opcoes`; nenhum produto vivo sem `categoria_id`. **Teste de contrato** com o baseline: para cada produto e cada opção (inclusive `filtros[cilindrada][]` e as combinações de ano), o conjunto de produtos de `GET /api/produtos?filtros[x][]=y` e o JSON de `GET /api/filtros` antes e depois são **idênticos**. Substitui qualquer modo "shadow".
4. **(Não se aplica à 3a: não há flag; o espelho roda no deploy e na migração.)** Antes de virar a flag (`config('catalogo.fonte')` = `filtros` | `arvore`, via env): rodar o comando de novo em modo sync, **imediatamente antes**, para pegar produtos/vínculos criados desde o último backfill (e o `FiltroSyncService` pela última vez). **A ressincronização só toca `origem='manual'`**: nunca importa como manual um vínculo vindo de variante e nunca apaga vínculos `origem='variante'`.
5. **SUBSTITUÍDO (Fase 2 não cria nós, logo não há dual-write; mantido só como contexto da Fase 3).** Dual-write a partir da Fase 2, com a flag em qualquer valor (a Fase 2 já escreve cor/modelo de variante e a leitura de filtros ainda é a antiga, então o filtro de cor precisa enxergar o vínculo): `vincular` e `sincronizarVariantes` também gravam `produto_filtro_opcoes` **somente para nós com `legado_ref`**. **Rollback = virar a flag**, e o que se **perde** nesse caso é declarado: nós criados depois do corte (sem `legado_ref`) e seus vínculos; tipos adicionais além do principal (o tipo principal sobrevive em `categoria_id`); vínculos de variante a nós sem `legado_ref`; variantes em si (o JSON `produtos.variacoes` derivado continua válido). Não há comando de exportação ao formato antigo; se o rollback ocorrer, os produtos afetados são listados por um valor próprio `pendencia=perdido_no_rollback` (calculado como: produto com `categoria_produto` sem `produto_filtro_opcoes` correspondente), além de `tipo|moto|cor`.
6. **Variantes** (Fase 2): **sem backfill**; produtos existentes seguem só com `variacoes`; variantes são cadastradas no CMS. Pedidos antigos intocados (o PDF mostra as opções antigas na coluna VAR.).
7. **Baseline**: a cada fase com migration, re-salvar `database/seed/baseline.sql` (comando do CLAUDE.md); incluir fixtures de segmento (hoje 0) para testar T3.

### 6. Fases (cada uma deployável sozinha)

| Fase | Entrega | Pronto quando | Risco |
|---|---|---|---|
| 0 | SELECTs de diagnóstico em prod, fixtures de segmento (reproduzir a visibilidade por segmento do T3) | Fixtures no seed e teste que reproduz a categoria some para quem não é do segmento | Baixo |
| 1 | **(implementada)** **Guarda de grupo, sem dado novo**: coluna `grupo default 'tipo'` + **global scope** `grupo='tipo'` em `Categoria` (nós de outros grupos só via `withoutGlobalScope('grupo')`), aplicado **explicitamente e com teste por leitor** nos 10 pontos da lista do Contexto (Nav, Categorias component, `VitrinesController::categorias`, `CategoriasController::index/store/destroy`, `CategoriaService::tipos/idsDosTipos`, `PreferenciasController::tiposProduto`, `CategoriaRequest`, `Site/ProdutosController`), **mais as validações** (abaixo) e as relações Eloquent e `SegmentosController` | Com um nó `cor` e um `moto` inseridos à mão na tabela, **nenhum** dos 10 leitores/telas muda de saída (um teste por leitor); suíte verde | Médio: esquecer um leitor vaza nó no site/CMS; por isso a fase vem **antes** do backfill |
| 2 | **Código, variantes (versão + cor) e PDF novo (T5, T8, T9, T10), sem trocar a leitura de filtros**: `produtos.codigo` (opcional, não único, buscável), `produtos.variantes` (JSON: versão + cor nome/hex), seção "Cores e variantes" no CMS, snapshot da variante (versão, cor, hex) e do código no item do pedido, PDF `COD\|PRODUTO\|COR\|VAR.\|QUANT.\|V.UNIT.\|TOTAL`, `produtos.variacoes` derivado (grupo "Opção") para o app antigo. **Sem nós de cor/modelo na árvore e sem dual-write** (nada é gravado em `categoria_produto` nem em `produto_filtro_opcoes`) | O admin monta "KSS vermelho + S azul"; o pedido sai no PDF com cor; app 14 recebe o grupo único; filtros do app antigo idênticos | Baixo: tudo aditivo |
| 3 | **Árvore + migração + admin** (sem flag: as tabelas legadas seguem como fonte, ver §7): backfill 1:1 dos filtros em nós, navegação Tipo › Marca › Modelo, de-para em dois passos: **migração (espelho), que não move `categoria_id` nem desativa nada**, e o **`--finalizar`, passo separado só com ok do PO**, que move os produtos e desativa as subcategorias-produto; segmento herdado por descendentes, cadastro "Onde aparece", tipo principal obrigatório, `paraLegado`, migrar `FiltroOpcoes` e recomendação (inventário §3), `FiltroSyncService` mantido no deploy (só cria o que falta; depois da migração só deduz vínculo de produto sem nenhum, até a tela "Onde aparece" da 3b), Árvore no CMS | Admin cria "Faixas adesivas", liga produto e vira botão no app antigo sem deploy; contrato idêntico; recomendação idêntica; rollback por comando (`--rollback`) testado | **Alto**: todo o catálogo do app antigo |
| 4 | **App e site**: site por descendentes; app **obrigatório** (`arvores`, grade de variantes, cor) em iOS, Android e web, sempre aditivo sobre o contrato de vc ≤ 14 | Mesmos filtros e navegação no app (iOS/Android/web) e no site | Médio (app é distribuído manualmente) |

**Fora de escopo, para ADR futura:** dropar `filtros`/`filtro_opcoes`/`produto_filtro_opcoes` e `/api/filtros` legado (contração), header `X-App-Build`/telemetria, rotas `/moto/...`, `slug_caminho`, `caminho`/`nivel`, grupos/níveis editáveis, `foto_id` por variante, modo shadow, endpoints `movimentos`/`visibilidades`.

### 7. Fase 3a (implementada): árvore, migração e contrato legado — decisões

**Contrato legado: as tabelas `filtros`/`filtro_opcoes`/`produto_filtro_opcoes` continuam sendo a FONTE; a árvore é espelho** (decidido no lugar de montar `/api/filtros` a partir dos nós e de uma flag `filtros|arvore`; substitui o "dual-write + flag" do §5.5 e o `paraLegado` do §2 nesta fase). Por quê, em 5 linhas:
1. O app vc <= 14 é instalado em clientes reais e o JSON legado é derivado dessas tabelas; reescrevê-lo a partir dos nós é o único passo de risco alto da fase, e não traz ganho agora.
2. Mantê-las como fonte deixa `RecomendacaoRanker`, `RecomendacaoService`, `LiveProdutoLookup`, `FiltroService` e `FiltroQueryBuilder` corretos sem tocar neles (não foram alterados).
3. O espelho (`CategoriaArvoreService::sincronizarEspelho`: 1 opção = 1 nó com `legado_ref`, vínculo = `categoria_produto` manual) roda no deploy (`FiltroSyncService`) e na migração; nós de `grupo != tipo` ficam invisíveis para todo leitor de tipo (escopo da Fase 1).
4. Escritas novas (`PUT /api/produtos/{id}/categorias`) gravam nos dois lados (dual-write), então não há divergência a reconciliar; como não há leitura nova do legado, não existe flag nem "rollback por flag": o rollback é o comando `--rollback` (abaixo).
5. Contração (dropar as tabelas, ler `/api/filtros` da árvore) fica para ADR futura, quando o app vc <= 14 sair de campo.

**Modelo.** Migration `2026_12_11_000001_create_arvore_catalogo`: `categorias.metadata` (json) e `categorias.legado_ref` (UNIQUE), tabela `categoria_produto(categoria_id, produto_id, origem, timestamps; PK composta)` e `produto_segmento.origem` (`manual` | `categoria`; os vínculos que já vieram de categoria exclusiva viram `categoria`). `origem` em `categoria_produto`: `manual` (espelho/cadastro), `variante` (reservado) e `legado` (a subcategoria de onde o produto saiu; só serve ao rollback e à busca por `categoria_id`/`categoria_slug` antigos; **não** conta como nó do produto). Tipo principal continua `produtos.categoria_id`.

**Navegação Tipo › Marca › Modelo** é derivada das marcações no serviço (`caminhos`), uma só regra para árvore e listagem: com modelo, o produto aparece em todos os modelos marcados e a marca é a **do modelo** ("Honda + Universal com modelo" fica só no modelo); sem modelo, nas marcas marcadas; sem marca, em Universal; nó inativo e produto escondido não entram. **Caso ambíguo conservado:** produto com marca Universal + modelo Cb Twister (de-para: "Utilitários › Universal › Cb Twister") sai em Honda › Cb Twister, porque o modelo pertence a uma marca no cadastro; ele segue achável pela marca Universal no contrato legado.

**Segmento herdado (decisão 3).** `categoria_segmento` vale para qualquer nó e todos os descendentes (`CategoriaArvoreService::vincularSegmento/desvincularSegmento/sincronizarSegmentos`); produto que entra num nó herda os segmentos dele e dos ancestrais, e o que sai perde **só os de `origem=categoria`** (vínculo manual nunca é removido por sair do nó; falha segura: na dúvida o produto continua exclusivo). Mover o nó (`PUT /api/categorias/{id}` com outro `parent_id`) recalcula a subárvore. `GET /api/categorias/nos` devolve por nó `visibilidade {produtos, exclusivos, visivel_para_visitante, segmentos, motivo}` (T3: "7 produtos, todos exclusivos de Faixas").

**Endpoints novos (aditivos, REST plural, sem hífen):** `GET /api/categorias/arvores` (público, auth opcional, gate 0015: Tipo › Marca › Modelo com contagem); `GET /api/categorias/{id}/produtos?tipo_id=` (mesmo payload e cortes de `/api/produtos`); `GET /api/categorias/nos?grupo=` (admin; lista plana por `parent_id` + visibilidade); `GET|PUT /api/produtos/{id}/categorias` (vínculo produto↔nós, `categoria_ids[]`, com dual-write). `/api/categorias`, `/api/filtros` e `/api/produtos?filtros[...]` não mudam de formato. Não foram criados `movimentos`/`visibilidades` (ver §2).

**Migração em dois passos (decisão do PO)** (`php artisan catalogo:migrar-arvore`, runbook em `docs/migracao-arvore-runbook.md`). Flags: `--dry-run` (executa tudo numa transação e desfaz), `--force` (obrigatório para escrever), `--finalizar`, `--rollback`, `--aceitar-ignoradas`.
1. **`--force` só espelha.** Cria/atualiza nós e `categoria_produto`, cria Honda › CBR 250 (e a liga aos produtos "TANK G 160/CBR 250") e o ano "2018 a 2024" (troca o "2018 a 2022" dos "BIZ 18/24"), e grava a marca `arvore_migrada` (tabela `catalogo_estado`). **Não muda `produtos.categoria_id` e não desativa nada**: o app antigo, o site e o PDF (que mostra o título da categoria atual, a subcategoria) ficam idênticos. A árvore Tipo › Marca › Modelo já funciona para o app novo/site/admin porque `caminhos()` sobe da subcategoria até o tipo raiz; a subcategoria antiga nunca aparece como caminho.
2. **`--finalizar` (só com ok explícito do PO; critério no runbook).** Move os produtos das 23 subcategorias para o tipo-pai (o vínculo `legado` guarda a origem) e as **desativa, nunca apaga**; as que já estavam inativas não têm produtos movidos (seguem escondidos); subcategoria ativa sob pai inativo é mantida. Exige a migração aplicada. Desfaz com `--finalizar --rollback`.
3. **Verificação embutida, estrita** (falha = transação desfeita e exit ≠ 0): produtos visíveis idênticos, produtos por tipo idênticos, `produto_segmento` intocado (hash), e as 79+ consultas do contrato legado (`tipo_produto` e cada opção) repetidas para o visitante **e um cliente de cada segmento ativo**: nenhuma pode **perder** produto e nenhuma pode **ganhar** produto, exceto na migração os filtros de ano (só produtos da BIZ 18/24) e o modelo CBR 250 (só produtos da G160/CBR 250). Subcategoria fora do de-para faz o `--force` sair ≠ 0 (a menos de `--aceitar-ignoradas`; o dry-run só avisa). O dry-run também lista `categoria_segmento`, brindes (`BrindeResolver`) e recomendações (`RecomendacaoRanker`) que apontam para as subcategorias por id exato, que passam a comparar o tipo-pai depois do `--finalizar`.
4. **Rollback.** `--rollback` (migração) desativa CBR 250 e o ano novo (nunca apaga; só as opções que o comando criou) e devolve "2018 a 2022"; se houver `--finalizar` aplicado, é preciso desfazê-lo antes. O rollback lista os produtos que ganharam segmento herdado depois da migração (não é desfeito, aceito pelo PO). Ensaio em MySQL 5.7 e 8.4 com o baseline: md5 do conteúdo de `produtos` e `produto_filtro_opcoes` volta ao original (o `--finalizar` não reescreve `updated_at`).
5. **Deploy sem reverter o CMS (B5).** `FiltroSyncService` só **cria** o que falta (`firstOrCreate`): renomear, reordenar, desativar, mudar cor ou apagar pelo CMS não volta a cada `post-deploy` (antes da correção voltava). Com `arvore_migrada`, ele **só deduz vínculos (por título, categoria e `Universal`) para produto que não tem nenhum vínculo** (R8; produto com vínculo cadastrado não é tocado), a tela "Onde aparece" (3b) já existe, mas a dedução fica para produto sem nenhum vínculo (`categoria_ids: []` o devolve ao Universal no deploy), até a contração; antes da migração o comportamento é o de sempre.
6. **Segmento e espelho (B6).** O espelho (deploy, CRUD de nós, migração) aplica/retira o segmento herdado dos produtos que ganham/perdem nó; como a migração não pode tocar em `produto_segmento`, ela falha se isso ocorrer (hoje `categoria_segmento` está vazio em prod).

**O que muda no contrato por definição:** nada com só o `--force` (além de CBR 250 e ano 2018 a 2024, aditivos). Com `--finalizar`: `produto.categoria`/`categoria_id` dos produtos movidos passa a ser o tipo-pai; `/api/categorias` deixa de listar as subcategorias desativadas (o pai entra na vitrine: `scopeVitrine` só considera filha ativa) e a subcategoria antiga continua achável por `categoria_id`/`categoria_slug`, pela página do site e por `categorias/{id}/produtos` (vínculo `legado`). Subcategoria tratada pela migração não pode ser apagada (422).

## Como cada relato é resolvido

- **T3 (categoria some por causa do segmento)**: **causa confirmada em prod (SELECTs do DevOps de 03/12): exclusividade por segmento (ADR 0015), não slug duplicado.** A categoria 27 "KIT FAIXAS ADESIVAS" tem 7 produtos (ids 805–811), todos no segmento 3 (2 clientes), por isso some para os demais clientes: comportamento correto, mas sem explicação para o admin. Não há slug duplicado em prod; a correção de slug duplicado (commits 872d3ca/1891bef, `docs/t3-diagnostico-faixa-adesiva.md`) é **preventiva**. Aqui: campo `visibilidade` na árvore do admin dizendo o motivo ("N produtos, todos exclusivos de [segmento]") e validação de slug no service.
- **T7 (Faixas Adesivas como pasta isolada)**: vira um tipo de 1º nível comum; o produto também se liga a moto/cor, então aparece na navegação por moto. **Interpretado**: pode ser que o Gilvan queira uma pasta separada (Dúvida 4).
- **T8**: de 0 a 5 cores por produto, validado no service e no CMS.
- **T9**: variante = combinação enumerada modelo + cor ("vermelho KSS, azul S").
- **T10**: PDF no layout da planilha (COD | PRODUTO | COR | VAR. | QUANT. | V.UNIT. | TOTAL), uma linha por variante, do snapshot do pedido.
- **T12**: um menu Catálogo, um seletor de nós, um serviço; app e site leem o mesmo recurso.

## Dúvidas

**Para o Gilvan (linguagem do negócio)** — **[assumi]** = padrão adotado:

**Dúvidas 1, 2, 3 e 9 foram respondidas pelas decisões do usuário no topo** (subcategorias-produto desativadas e movidas; Tipo › Marca › Modelo; até 5 cores opcionais; PDF em colunas), e a assunção da 1 foi **invertida**.

1. Hoje existem pastas como "ADESIVO PROTETOR BIZ 125 4pç até 2017". Elas **continuam** como estão (dentro de "Protetores"), ou devem **virar** "Protetores" + moto Honda/Biz + 125 + até 2017? **[assumi]** continuam; o resto vira marcação do produto e as pastas antigas são limpas aos poucos.
2. Abaixo de "Honda › Biz" você quer ainda "Biz 125", "Biz 110i" (versão)? **[assumi]** Marca › Modelo agora; versão é opcional, criada por você depois. Cilindrada e ano continuam listas separadas.
3. "Até 5 cores opcionais": o produto pode ter de 0 a 5 cores para o cliente escolher, ou tem 1 cor principal e até 5 alternativas? **[assumi]** de 0 a 5, todas iguais.
4. T7: você quer "Faixas Adesivas" como uma pasta **separada** (própria no menu), ou o problema que relatou é justamente ela estar separada dos produtos de cada moto? **[assumi]** pasta comum, que também aparece por moto.
5. Uma pasta **sem nenhum produto** deve aparecer no site? Hoje aparece; no app já não. **[assumi]** site igual a hoje, app esconde.
6. Um produto em **dois tipos** (ex.: cinta em Amarração e Utilitários): para brinde, promoção por pasta e recomendação, qual vale? **[assumi]** só o tipo principal, escolhido no cadastro.
7. Produtos hoje cadastrados um por cor ("Flor Preto", "Flor Branco"): juntar em um produto com cores? Muda o código deles no carrinho/pedido. **[assumi]** não juntar sozinho; você junta um a um depois.
8. Pode haver preço, foto ou estoque diferente por cor/modelo? **[assumi]** não.
9. **Resolvida (decisão 6)**: o PDF segue a planilha, coluna COR com o nome; sem quadrado.
10. Se uma pasta inteira for marcada como exclusiva por engano e sumir para os clientes, prefere só um aviso no cadastro? **[assumi]** esconder como hoje + aviso no painel.

**Para o Eduardo (técnicas)**

E1. **Resolvida**: não há slug duplicado em prod (SELECTs de 03/12); T3 era exclusividade por segmento.
E2. Até quando manter o contrato antigo (`/api/filtros` etc.) e como medir quem o usa (não há header de versão)? **[assumi]** nada é apagado nesta ADR.
E3. **Resolvida**: o app tem clientes reais (o Gilvan e os clientes usam o teste fechado alpha, vc14). **Requisito, não dúvida:** a compatibilidade com vc ≤ 14 é obrigatória (`paraLegado`, grupo único "Opção" e contrato aditivo ficam).

## Não verificado

- **Dados de produção além do T3/slug**: as contagens de produtos, opções e variações foram medidas no baseline (391 produtos, 37 categorias, 68 opções, 0 variações), não em prod. 
- **Texto original dos relatos** (T3/T7/T10 interpretados; T8/T9/T12 pelo resumo).
- **Conferido depois da avaliação:** `Segmento::categorias` e `SegmentosController::categorias:204` leem pela relação (protegidos pelo escopo, só tipos); o join cru em `FiltroService:109` passa por `produtos.categoria_id` (sempre tipo, seguro); nenhuma tela vc5–vc14 chama o hook de `/api/categorias`.
- **Fase 3a**: de-para validado em fixtures sintéticas (as 23 subcategorias) e em ensaio no baseline (MySQL 5.7 e 8.4: dry-run, `--force`, `--finalizar`, repetição e os dois rollbacks; md5 do conteúdo de `produtos` e `produto_filtro_opcoes` idêntico ao original; `CHECKSUM TABLE` não serve de evidência no 5.7 com colunas JSON). Não rodou em prod; o baseline chama a subcategoria "BIZ 25/26" de "BIZ 2025" (tratado por apelido no comando).
- **Versão do MySQL de prod: 5.7.44 (confirmada no dump).** Regra para todas as fases: sem CTE recursiva/`WITH`, window functions, índice funcional, `->>` em índice, CHECK nem default de expressão; migrations e queries rodam em 5.7 e sqlite.
- **dompdf**: PDF da Fase 2 renderizado e conferido visualmente contra a planilha (sem quadrado de cor).
- **App antigo com grupo único "Opção"**: deduzido do código de `Variacoes::normalizar` e `app/modules/cart`, sem rodar o app. Fase 1 e Fase 2 implementadas e testadas (Fase 2: migration `2026_12_10_000001_add_codigo_e_variantes`, `tests/Feature/Api/ProdutoCodigoVariantesTest.php`; Fase 1: migration `2026_12_09_000001_add_grupo_to_categorias`, `tests/Feature/Api/CategoriasGrupoTest.php`); fases 3 e 4 sem código.

## Consequências

- O admin cuida de tipo, moto, cor e variantes num lugar só; o deploy deixa de reescrever vínculos por título.
- Há uma camada de tradução árvore → payload legado (`paraLegado`) enquanto existir app ≤ 14.
- Cor deixa de ser texto: pedido, PDF e filtro usam o mesmo nó; o snapshot protege pedidos antigos (mas a categoria no PDF segue ao vivo).
- `categorias` passa a significar "nó" (nome histórico mantido; renome adiado).
- A Fase 3 é a de maior risco; entregar a Fase 2 antes dá valor (T8/T9/T10) sem expô-la.

## Alternativas rejeitadas

- **Tabela nova `nos`**: reescreve FKs de brindes, recomendações, segmentos, pedidos e site, sem ganho.
- **Nós-raiz por grupo (0020)**: re-parentaria as categorias 27–37; `grupo` por coluna evita isso.
- **Moto em 4 níveis (marca › modelo › cilindrada › ano) ou `caminho`/`nivel`**: os dados não pareiam cilindrada/ano ao modelo (acima) e cerca de 150 nós cabem em PHP.
- **Grupos/níveis editáveis em tabela**: sem demanda; constante basta.
- **Índice único de slug/coluna gerada**: bloqueia recriar slug de nó apagado e depende de versão de banco não verificada.
- **`categoria_id` derivado do primeiro tipo**: não determinístico para brinde/recomendação/segmento; tipo principal é explícito.
- **Variante como produto cartesiano** (versões × cores): não expressa "vermelho KSS, azul S". (A rejeição de JSON do texto original caiu: sem nós de cor, o JSON é o modelo mínimo da Fase 2.)
- **Detectar versão do app**: não há header hoje; compat aditiva é mais segura.
