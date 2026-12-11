# ADR 0020: Categorias em árvore — uma taxonomia só, editável no CMS

## Status

**Proposta** (aguardando aprovação). A fase 1 (tipo de produto deriva de categorias em 2 níveis) foi aceita à parte no [0021](0021-categorias-2-niveis-tipo-de-produto-deriva-da-arvore.md). Quando aceita, substitui o ADR 0001.

## Contexto

Hoje o catálogo é organizado de dois jeitos diferentes, que não conversam entre si:

- **Categorias** (`categorias`, `produtos.categoria_id`): lineares, editadas pelo admin no CMS. Os nomes
  misturam várias dimensões ("ADESIVO PROTETOR BIZ 125 4pç até 2017").
- **Filtros** (`filtros`, `filtro_opcoes`, `produto_filtro_opcoes`): tipo de produto, marca, modelo,
  cilindrada, ano, cor, acabamento e tema. A lista de opções e os vínculos com os produtos ficam no
  código (`FiltroSyncService`): o tipo sai do número da categoria e as outras opções saem de palavras
  do título. O script roda **a cada deploy** e só acrescenta vínculos, nunca remove.

Sintoma (relato de 29/11): a pasta "Faixa adesiva", criada no CMS, não aparece na barra do app. A barra
mostra os tipos do código, e nada no código liga essa categoria a um tipo. A busca acha os produtos, mas
não existe botão para eles. Qualquer categoria ou produto novo sofre do mesmo problema, e o admin não tem
como resolver sozinho.

## Decisão

**Toda a classificação vira uma árvore de categorias editada no CMS. Os produtos se ligam a nós dessa
árvore.** O código não deduz mais nada.

```
Tipo de produto         ← grupo; o 1º nível vira a barra do app
├── Protetores
│   └── ADESIVO PROTETOR BIZ 125 4pç até 2017   (categoria antiga, preservada)
├── Adesivos
└── Faixa adesiva
Moto                    ← grupo; os níveis têm significado fixo
├── Honda                 (nível 1 = marca)
│   └── Biz               (nível 2 = modelo)
│       └── 125           (nível 3 = cilindrada)
│           └── Até 2017  (nível 4 = ano)
└── Yamaha › Fazer › …
Cor · Acabamento · Tema ← grupos de 1 nível
```

### Banco: o mínimo

| Mudança | Detalhe |
|---|---|
| `categorias` + `parent_id` (FK nullable, `restrictOnDelete`), `ordem` (int), `metadata` (json nullable, usado para o hex da cor) | Continua sendo a mesma tabela. Site, recomendações, brindes, segmentos (`categoria_segmento`) e pedidos não mudam. |
| nova `categoria_produto` (`categoria_id`, `produto_id`, PK composta) | O vínculo produto ↔ nó. **É a fonte da verdade.** |
| `produtos.categoria_id` fica | Passa a ser **derivado**: é o primeiro nó do grupo Tipo do produto, gravado pelo service. Existe só para quem já usa o campo. |
| **Apagadas** depois da migração: as tabelas `filtros`, `filtro_opcoes` e `produto_filtro_opcoes`; os arquivos `FiltroSyncService`, `FiltroService`, `FiltroQueryBuilder` e `FiltroSeeder`; a linha do `post-deploy` no `api/Makefile` | Saldo: 3 tabelas a menos e 1 a mais (`categoria_produto`). `FiltroService` e `FiltroQueryBuilder` viram métodos do `CategoriaService`. `FiltroPreviewService` fica, chamando o `CategoriaService`. |

Não há closure table nem nested set. A árvore tem algumas centenas de nós, então é carregada inteira uma
vez por request e os descendentes são calculados em PHP.

### Regras: um service só

Tudo mora em `App\Services\CategoriaService`. Nenhum controller faz conta com a árvore.

| Método | Faz |
|---|---|
| `nos(): Collection` | Todos os nós ativos, carregados uma vez por request. |
| `descendentes(array $ids): array` | Os ids informados mais todos os de baixo. |
| `filtrar(Builder $produtos, array $selecao)` | Recebe `$selecao = [grupo => [slugs]]`. Para cada grupo aplica `whereHas(categoria_produto, categoria_id ∈ descendentes(nós escolhidos))`. |
| `vincular(Produto $p, array $ids)` | Valida e faz o sync do pivot. Grava `categoria_id` = primeiro nó de Tipo. Tudo em transação. |
| `paraApp(?Usuario $cliente): array` | Monta o payload de `GET /api/filtros` no formato de hoje (ver Compatibilidade). |

**Regras de uso (R1–R8):**

1. **R1 Grupos fixos.** As raízes são `tipo`, `moto`, `cor`, `acabamento` e `tema`. Não podem ser criadas,
   renomeadas pelo slug, movidas nem apagadas.
2. **R2 Profundidade.** Moto vai até 4 níveis (marca › modelo › cilindrada › ano). Tipo vai até 2 níveis.
   Cor, Acabamento e Tema têm 1 nível. Um nó não muda de grupo.
3. **R3 O produto se liga ao nó, e os nós de cima valem junto.** Estar em "Honda › Biz › 125" faz o produto
   aparecer em Honda e em Biz. Um produto pode estar em vários nós, inclusive dois tipos.
4. **R4 OU dentro do grupo, E entre grupos.**
5. **R5 Visibilidade.** Nó inativo, ou sem nenhum produto visível para o cliente (`Produto::visivelPara`,
   ADR 0015), não aparece no app nem no site. Ele continua no CMS.
6. **R6 Todo produto precisa de pelo menos 1 nó de Tipo.**
7. **R7 Exclusão.** Não se apaga nó que tenha filhos ou produtos. O CMS oferece inativar ou mover os produtos.
8. **R8 Nada é deduzido de texto**, nem em runtime nem no deploy.

Slugs são únicos entre irmãos. "125" pode aparecer embaixo de vários modelos.

### Compatibilidade com o app que está na loja (versionCode 5)

O app atual não muda. O servidor traduz a árvore para o formato de hoje:

| Hoje (`GET /api/filtros`) | Vem da árvore |
|---|---|
| `tipo_produto` | Nível 1 de Tipo |
| `marca_moto` / `modelo_moto` / `cilindrada` / `ano` | Moto, níveis 1, 2, 3 e 4. `depends_on` igual ao de hoje |
| `cilindrada.groups` | Calculado direto da árvore (some a query `cilindradaGroups`) |
| `cor` (`metadata.hex`), `acabamento`, `tema` | Grupos com os mesmos nomes |

- **Entrada `filtros[slug_do_filtro][]=slug`:** o slug é resolvido para **todos** os nós daquele grupo e
  nível que tenham esse slug (ex.: `cilindrada=125` vale para todo "125"). `GET /api/produtos` e
  `/api/filtros/previews` aceitam os mesmos parâmetros de hoje.
- **Ano:** deixa de cruzar intervalos (`ano_inicio`/`ano_fim`) e passa a comparar o nó exato, já que o ano
  agora pertence a um modelo.
- **`GET /api/categorias` (site):** passa a devolver o nível 1 de Tipo, com o mesmo payload de hoje.

### API do CMS (atrás de `admin`)

| Rota | Uso |
|---|---|
| `GET /api/categorias/arvores` | A árvore inteira, com `id, parent_id, grupo, nivel, title, slug, ordem, status_id, metadata, produtos_count, filhos_count`. |
| `POST /api/categorias` | Cria. Recebe `parent_id` (obrigatório e diferente de raiz de grupo; para criar no nível 1, `parent_id` = raiz), `title`, `metadata`. |
| `PUT /api/categorias/{id}` | Renomeia, move (`parent_id`, dentro do mesmo grupo), reordena (`ordem`), (in)ativa, altera `metadata`. |
| `DELETE /api/categorias/{id}` | Responde 422 se ferir a R7. |
| `POST /api/produtos` / `PUT /api/produtos/{id}` | Passam a aceitar `categoria_ids[]` (folhas ou nós intermediários). `categoria_id` fica opcional e é ignorado quando vier `categoria_ids`. |
| `GET /api/produtos/table?pendencia=tipo\|moto` | Produtos sem Tipo, ou sem Moto. É a lista de revisão pós-migração. |

### Migração (uma migration de dados, idempotente, em transação)

1. Cria as 5 raízes.
2. **Tipo:** cria os nós de nível 1 a partir das opções de `tipo_produto`, com os mesmos slugs. Cada
   categoria antiga vira filha (nível 2) do tipo indicado pelo mapa atual (`slugsPorCategoria`).
   Categoria fora do mapa (ex.: "Faixa adesiva") vira nível 1. **Nenhuma categoria antiga é apagada e os
   ids não mudam**, então recomendações, brindes, segmentos e pedidos continuam apontando para o mesmo
   lugar.
3. **Moto:** marca e modelo vêm das `filtro_opcoes` (modelo já está pendurado na marca). Cilindrada e ano
   são criados embaixo de cada modelo apenas para as combinações que algum produto já tem (os mesmos dados
   que `cilindradaGroups` usa).
4. **Cor, Acabamento e Tema:** copiados das `filtro_opcoes`, com o hex da cor em `metadata`.
5. **Vínculos:** antes de tudo, roda o `FiltroSyncService` pela última vez para pegar os produtos criados
   desde o último deploy. Depois, cada produto ganha em `categoria_produto` a sua categoria atual, os tipos
   que tinha e o nó de moto mais fundo coerente com as opções que tinha.
6. Apaga as tabelas de filtro, o script, o seeder e a linha do deploy. Re-salva `database/seed/baseline.sql`.

O resultado é conferido por testes de contrato. Nenhum produto pode perder um filtro que tinha antes:
para cada produto do baseline, as opções que `GET /api/filtros` + `GET /api/produtos` devolviam antes
continuam devolvendo depois.

## Experiência (briefing para o design)

O app **não muda** nesta entrega: a barra continua mostrando o nível 1 de Tipo. As telas novas são todas
do CMS (`api/resources/cms`, mesmo kit de componentes do CMS atual).

1. **Categorias (substitui a listagem de hoje).** Os 5 grupos como abas ou seções. Árvore com expandir e
   recolher, contagem de produtos por nó, criar filho, renomear, reordenar, ativar e inativar, escolher a
   cor (grupo Cor) e mover dentro do grupo. Apagar fica bloqueado com explicação (R7). Busca por nome. Para
   o admin, é aqui que se responde "por que tal pasta não aparece no app?" (nó inativo ou sem produto
   ativo).
2. **Produto › seção Categorias (no formulário).** Tipo com escolha múltipla, obrigatório. Moto em cascata
   (marca → modelo → cilindrada → ano), aceitando várias combinações por produto. Cor, Acabamento e Tema como
   chips. Ao trocar o modelo, não pode sobrar cilindrada órfã.
3. **Pendências.** Lista dos produtos sem Tipo ou sem Moto depois da migração, com edição rápida em linha.

Critérios: o admin cria "Faixa adesiva", põe um produto nela, e o botão aparece no app sem deploy. Tudo
funciona em 1280px e não exige tocar em código.

## Divisão do trabalho

| Papel | Entrega |
|---|---|
| Implementador (backend) | Migration de schema e de dados, `CategoriaService`, rotas do CMS, compatibilidade de `/api/filtros`, `/api/produtos` e `/api/categorias`, testes de contrato, baseline. **Primeiro entrega as rotas do CMS com o formato final**, para o design integrar. |
| Designer | Desenho das 3 telas, iterado no board pelos prints, e depois implementação em `api/resources/cms`. |
| Orquestração | Stack local de pé (API, CMS e app web) e coordenação no board. |

## Consequências

- O admin cuida da classificação sozinho. O deploy não reescreve mais nada.
- `GET /api/filtros` fica mais simples (some `cilindradaGroups`), mas a tradução árvore → payload
  antigo vira código de compatibilidade, que pode ser removido quando um app novo consumir a árvore direto.
- O ano perde a interseção de intervalos (escolher "2009 a 2010" não traz mais um produto marcado
  "2009 a 2013"). A migration lista os produtos que só eram achados pela interseção, para revisão.
- Categorias antigas compostas continuam existindo como nível 2 de Tipo. O admin pode limpá-las aos poucos.
