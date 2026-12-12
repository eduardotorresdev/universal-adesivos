# Contrato da API da árvore (ADR 0022, Fase 3a)

Para quem vai consumir (CMS: lista e cadastro de produto). As respostas de exemplo foram **capturadas rodando os endpoints** sobre as fixtures do de-para (`tests/Feature/Api/ArvoreCatalogoTest.php`) depois de `catalogo:migrar-arvore`; ids mudam por banco; respostas longas aparecem cortadas com `…`. **Exceções, que não vieram da captura:** o `motivo` "7 produtos, todos exclusivos de Faixas" (e `visivel_para_visitante: false` da KIT FAIXAS) é o valor verificado pelo teste `KIT FAIXAS ADESIVAS segue visível só para o segmento 3`; o exemplo de GET de produto (`categoria_ids: [2, 85]`) é de antes da correção do vínculo legado, e hoje o `85` não vem mais.

Convenções:
- Base `/api`. Admin = usuário com `tipo_id = 1`, token Sanctum (`Authorization: Bearer ...`). **Não há permissão por cargo na API** (só o frontend esconde menus): o middleware `admin` é tudo. Sem token: 401; token de cliente em rota admin: 403 (corpo `{"message": ""}`).
- Erro de validação: HTTP 422, `{"message": "<1º erro> (and N more errors)", "errors": {"campo": ["msg", ...]}}`, mensagens em pt-BR.
- 404 devolve `{"message": ""}`.
- **Nó** = linha de `categorias`. Cada nó tem `grupo`: `tipo` (categorias de navegação, 2 níveis), `moto` (marca na raiz, modelo filho), `cilindrada`, `ano`, `cor`, `acabamento`, `tema` (planos). Hoje só os nós de `tipo` são criados/editados pelo CMS; os demais são **espelho** dos filtros legados (`filtro_opcoes`), com `legado_ref = "filtro_opcao:<id>"`.
- Leitores antigos (`/api/categorias`, `/api/categorias/cadastros`, `/api/filtros`) só enxergam `tipo` (escopo global) e **não mudaram de formato**.

**Estado da migração (decisão do PO):** o `catalogo:migrar-arvore --force` só **espelha** (não muda `categoria_id` nem desativa subcategorias); mover os produtos para o tipo-pai e desativar as 23 subcategorias é um passo posterior (`--finalizar`), só com ok do PO. Por isso, **até o `--finalizar`, um produto pode ter como tipo principal (`categoria_id`) uma subcategoria**, e o tipo "de verdade" é o ancestral raiz: `categorias/arvores` já sobe da subcategoria até o tipo e nunca lista subcategoria antiga como caminho. O `GET produtos/{id}/categorias` devolve `categoria_antiga` (informativo). Detalhes em `docs/migracao-arvore-runbook.md`.

**JSON público de categoria:** `metadata` e `legado_ref` **não** saem em `/api/categorias`, em `produto.categoria` nem em `categorias/cadastros`/`categorias/{id}` (o modelo os esconde); o admin os lê em `GET /api/categorias/nos`. Os exemplos abaixo que mostram esses campos num `categoria` embutido são anteriores a isso.

## Regras de negócio

1. **Tipo principal obrigatório**: `produtos.categoria_id` (um nó de `grupo=tipo`, escolhido em `POST/PUT /api/produtos`, validado `required|integer` + existir como `tipo`; id de nó `moto`/`cor` etc. dá 422). É o único tipo que vale para brinde, recomendação, pedido e propagação de segmento.
2. **Tipos adicionais e demais nós**: `categoria_produto`, via `PUT /api/produtos/{id}/categorias`. Tipo adicional só vale para navegação/filtro.
3. **Nó de baixo vale para os de cima**: ligar o modelo "Titan" liga também a marca "Honda" (o PUT grava os ancestrais). Segmento vinculado a um nó vale para todos os descendentes.
4. **Navegação Tipo › Marca › Modelo** é derivada: com modelo marcado, o produto aparece em todos os modelos marcados (a marca é a **do modelo**; "Honda + Universal com modelo" fica só no modelo); sem modelo, nas marcas marcadas; sem marca, em Universal. Cilindrada, ano, acabamento e tema são detalhes planos (filtros), fora do caminho.
5. **Visibilidade (T3)**: o app/site só mostram o que tem produto visível ao cliente (ativo, categoria ativa, gate de exclusividade ADR 0015). O admin vê o porquê em `visibilidade` (abaixo).

## GET /api/categorias/arvores

Árvore Tipo › Marca › Modelo do que o cliente vê. **Público**; token opcional (cliente logado vê também os exclusivos do seu segmento; visitante só os abertos). Sem query params.

Resposta 200 (`produtos` = produtos distintos naquele ponto; só aparece tipo/marca/modelo com produto visível):

```json
{"data": [
  {"id": 67, "slug": "protetores", "title": "Protetores", "produtos": 7,
   "marcas": [
     {"id": 1, "slug": "honda", "title": "Honda", "produtos": 7,
      "modelos": [
        {"id": 51, "slug": "biz", "title": "Biz", "produtos": 5},
        {"id": 61, "slug": "pop", "title": "Pop", "produtos": 2}
      ]}
   ]},
  {"id": 68, "slug": "kit-tank", "title": "Kit tank", "produtos": 9, "marcas": [ … ]}
]}
```

Marca sem modelo: `"modelos": []`. Ordenação: `ordem`, depois título. É a árvore **do cliente**, não a do admin (para o admin use `categorias/nos`).

## GET /api/categorias/{id}/produtos

Produtos de um nó (tipo, marca, modelo, cilindrada, ano...). **Público**, token opcional (mesmo gate). `{id}` numérico de nó **ativo** (inativo ou inexistente: 404).

Query: `tipo_id` (int, restringe ao caminho Tipo › ...; só faz diferença em marca/modelo), `per_page` (1 a 100, padrão 20), `page`.

- Nó `tipo`, `moto`: usa a mesma derivação da árvore (a contagem da árvore bate com `meta.total`).
- Subcategoria (tipo com pai) e demais grupos: produtos ligados ao nó ou a descendentes (por tipo principal e `categoria_produto`). Subcategoria **ativa** lista os produtos dela (antes do `--finalizar`); depois do `--finalizar` ela fica inativa e o endpoint responde 404 (use a árvore).

Resposta 200 (mesmo payload de `/api/produtos`; exemplo para `categorias/51/produtos?tipo_id=67&per_page=2`, item cortado):

```json
{"data": [
  {"id": 6, "title": "Protetor Biz 125 09/10", "status_id": 1, "categoria_id": 67, "description": null,
   "variacoes": null, "variantes": null, "exclusivo": false,
   "categoria": {"id": 67, "title": "Protetores", "slug": "protetores", "status_id": 1, "parent_id": null, "ordem": 0, "grupo": "tipo", "metadata": null, "legado_ref": null, …},
   "fotos": [], "quantidades": [], "quantidade": null}
 ],
 "meta": {"current_page": 1, "last_page": 3, "per_page": 2, "total": 5}}
```

Erros: `tipo_id=abc` → 422 `{"errors": {"tipo_id": ["O campo tipo id deve conter um número inteiro."]}}`; nó inexistente → 404.

## GET /api/categorias/nos (admin)

Todos os nós (ativos e inativos, não apagados), **lista plana** ordenada por `ordem`/título; monte o aninhamento por `parent_id`. Query: `grupo` opcional (`tipo|moto|cilindrada|ano|cor|acabamento|tema`; outro valor: 422 `"O campo grupo não contém um valor válido."`). Sem `grupo`: todos os grupos juntos. Erros de acesso: 401 / 403.

Item (subcategoria desativada pela migração; `status_id` 1 ativo, 2 inativo):

```json
{"id": 82, "parent_id": 67, "grupo": "tipo", "slug": "adesivo-prot-pop-110i", "title": "ADESIVO PROT. POP 110i",
 "status_id": 2, "ordem": 0,
 "metadata": {"migracao_arvore": {"ativa_antes": true, "pai_id": 67}},
 "legado_ref": null, "segmento_ids": [],
 "visibilidade": {"produtos": 0, "exclusivos": 0, "visivel_para_visitante": true, "segmentos": [], "motivo": null}}
```

Nó de moto espelhado dos filtros, com exclusivos parciais (grupo `moto`):

```json
{"id": 52, "parent_id": 1, "grupo": "moto", "slug": "bros", "title": "Bros", "status_id": 1, "ordem": 0,
 "metadata": {"valor": "bros"}, "legado_ref": "filtro_opcao:8", "segmento_ids": [],
 "visibilidade": {"produtos": 12, "exclusivos": 7, "visivel_para_visitante": true,
                  "segmentos": [{"id": 1, "nome": "Faixas"}], "motivo": null}}
```

Campos:
- `metadata`: JSON livre. Cor: `hex`; ano: `ano_inicio`/`ano_fim`; `valor`; `migracao_arvore` é marca interna da migração (ignore).
- `segmento_ids`: segmentos **vinculados ao nó** (herdados pelos descendentes).
- `visibilidade` (considera só produtos **ativos** do nó e dos descendentes): `produtos` (total), `exclusivos` (com ≥1 segmento), `visivel_para_visitante` (`true` se o nó não tem produto ou tem ao menos um aberto), `segmentos` (dos produtos exclusivos), `motivo` (texto só quando **todos** são exclusivos). Exemplo da KIT FAIXAS ADESIVAS (verificado em teste): `produtos: 7, exclusivos: 7, visivel_para_visitante: false, motivo: "7 produtos, todos exclusivos de Faixas"` (com 1 produto: `"1 produto, exclusivo de Faixas"`; vários segmentos: nomes separados por vírgula).

## GET /api/produtos/{id}/categorias (admin)

Estado atual do produto na árvore. Resposta 200:

```json
{"categoria_antiga": {"id": 82, "title": "ADESIVO PROT. TANK MOD. GRAVATA", "slug": "adesivo-prot-tank-mod-gravata"}, "categoria_id": 68, "categoria_ids": [2]}
```

- `categoria_antiga` (informativo, pode ser `null`): a subcategoria onde o produto está (antes do `--finalizar`) ou de onde saiu (vínculo `legado`).

- `categoria_id`: tipo principal (de `produtos`).
- `categoria_ids`: nós extras (`categoria_produto`): tipos adicionais, marcas, modelos, cilindrada, ano, acabamento, tema, cor. **Os ancestrais vêm junto** (modelo + marca). Produto inexistente: 404.
- Não devolve o vínculo `origem=legado` (a subcategoria de onde a migração tirou o produto, só serve ao rollback): o GET mostra apenas o que o PUT grava.
- **Simétrico com o PUT:** reenviar no PUT exatamente o `categoria_ids` que o GET devolveu é **no-op** (não cria nem remove vínculo, nem em `categoria_produto`, nem em `produto_filtro_opcoes`, nem em `produto_segmento`; teste `reenviar no PUT exatamente o que o GET devolveu é no-op`). Vale inclusive para produto com marca Universal + modelo Pop **sem** a marca Honda, para o que tem vínculo legado escondido e para produto exclusivo.

## PUT /api/produtos/{id}/categorias (admin)

Define **por substituição** o conjunto de nós extras do produto.

Request: `{"categoria_ids": [69, 62, 8]}` (`present|array`, cada item inteiro e id existente de nó não apagado, **de qualquer grupo**; lista vazia `[]` remove todos os extras). O tipo principal não é alterado por aqui (ele vai no `PUT /api/produtos/{id}`); se o id do principal vier na lista, é ignorado.

Resposta 200 (os ids efetivamente gravados, já com ancestrais; exemplo: enviados Titan, 160 e Capas):

```json
{"message": "Categorias do produto atualizadas", "categoria_ids": [69, 62, 1, 8]}
```

Aqui `62` Titan, `1` Honda (ancestral adicionado), `8` cilindrada 160, `69` Capas (tipo adicional).

O que grava:
1. `categoria_produto` (`origem=manual`): apaga os `manual` do produto e insere o conjunto (tipos extras + nós de filtro com ancestrais). Vínculos `origem=legado` não são tocados.
2. **Dual-write nos filtros legados** (o app vc ≤ 14 lê daqui): `produto_filtro_opcoes` do produto passa a ser as opções dos nós gravados que têm `legado_ref` (marca, modelo, cilindrada, ano, cor, acabamento, tema), mais as opções legadas sem nó correspondente (preservadas). Exemplo real: depois do PUT acima, as opções legadas do produto são `marca_moto:honda, modelo_moto:titan, cilindrada:160` e `GET /api/produtos?filtros[modelo_moto][]=titan` passa a achá-lo.
3. Segmento herdado: o produto herda os segmentos dos nós novos e perde os herdados (`origem=categoria`) de nós de que saiu; vínculo manual nunca é removido.

Consequência: **é substituição total**. Quem não enviar a marca "Universal" que o produto já tinha a perde (também nos filtros legados). Por isso a UI deve sempre partir do estado lido (GET), alterar só o que o usuário mexeu e reenviar o conjunto completo.

Regras que garantem o no-op: (a) um nó **novo** traz os seus ancestrais (marca de um modelo); um nó já vinculado preserva os ancestrais que o produto já tinha e não ganha os que faltavam, então um modelo sem a marca no legado continua sem ela; (b) só os vínculos `manual` de nós **não apagados** são substituídos; o vínculo `legado` e o de nó apagado nunca são tocados; (c) opções legadas sem nó espelhado (ou de nó apagado) são preservadas.

Erros: sem o campo → 422 `"O campo categoria ids deve estar presente."` (`errors.categoria_ids`); id inexistente → `errors."categoria_ids.0": ["O valor selecionado para o campo categoria_ids.0 é inválido."]`; valor não inteiro → `errors."categoria_ids.1": ["O campo categoria_ids.1 deve conter um número inteiro."]`; produto inexistente → 404.

## Segmentos por nó (admin)

Rotas existentes (`segmentos/{id}/categorias`) agora aceitam **qualquer nó**; o vínculo vale para todos os descendentes.

- `GET /api/segmentos/{id}/categorias` → lista (não paginada) dos nós vinculados, ordenada por título: `[{"id": 62, "title": "Titan", "grupo": "moto", "produtos_count": 8}]` (`produtos_count` = produtos da subárvore).
- `POST /api/segmentos/{id}/categorias` com `{"categoria_id": 62}` → 200:
  ```json
  {"message": "Categoria vinculada: 8 produtos agora são exclusivos deste segmento.", "vinculados": 8, "total": 8}
  ```
  Outras mensagens: nó sem produtos ("...os que forem cadastrados nela já nascem exclusivos"); todos já estavam ("...já estava(m) neste segmento"); parcial ("N produtos vinculados; M já estavam"). Idempotente. Id inexistente → 422 `errors.categoria_id: ["O valor selecionado para o campo categoria id é inválido."]`; segmento inexistente → 404.
- `DELETE /api/segmentos/{id}/categorias/{categoria_id}` → 200 `{"message": "Categoria desvinculada: os produtos dela saíram deste segmento"}`. Saem do segmento os produtos da subárvore com vínculo `origem=categoria`, exceto os cobertos por outro nó do mesmo segmento; os vinculados à mão (`POST segmentos/{id}/produtos`) ficam.
- Produto que entra num nó vinculado (por `PUT /api/produtos/{id}` com outro `categoria_id`, ou `PUT produtos/{id}/categorias`) herda; o que sai perde (só `origem=categoria`).

## CRUD de categorias (só nós `tipo`) (admin)

Todos operam apenas em nós `grupo=tipo`; id de nó de outro grupo dá **404** (verificado em `PUT` com id de modelo).

- `GET /api/categorias/cadastros` → lista plana de todos os `tipo` (inclui inativos e subcategorias desativadas), para selects. `GET /api/categorias/{id}` → o nó com `foto`. `GET /api/categorias/table` → tabela do CMS (`records`, `page_count`, `total_items`).
- `POST /api/categorias`: `{"title", "status_id": 1|2, "foto_id", "parent_id"?: id de tipo de 1º nível | null, "ordem"?}` → 200 `{"message": "Categoria cadastrado com sucesso"}`. O slug sai do título. Erros 422: slug já existente (título "diferente" com mesmo endereço): `errors.title: ["Já existe uma categoria com este nome (o endereço seria o mesmo)."]`; título repetido sob o mesmo pai; `foto_id` obrigatório e existente.
- **Mover/reordenar/ativar = `PUT /api/categorias/{id}`** com o mesmo corpo do POST (todos os campos obrigatórios de novo: `status_id`, `foto_id`, `title`; sem eles → 422 com os 3 erros: `"O campo status id é obrigatório."`, `"O campo foto id é obrigatório."`, `"O campo título é obrigatório."`). Mover = mudar `parent_id`; reordenar = `ordem`; ativar/desativar = `status_id`. O slug **não** muda no PUT. Resposta 200 `{"message": "Categoria atualizada com sucesso"}`. Mover recalcula o segmento herdado dos produtos da subárvore. Erros de `parent_id` (422): `"A categoria pai precisa ser de 1º nível (no máximo 2 níveis)."`, `"A categoria não pode ser pai de si mesma."`, `"Uma categoria que já tem filhas não pode ter pai."`.
- `DELETE /api/categorias/{id}` → 200 `{"message": "Registro removido com sucesso"}` (soft delete). **Com produtos ligados: 422** `{"message": "Esta categoria tem 2 produtos. Mova os produtos para outra categoria antes de apagá-la."}` (singular: "tem 1 produto. Mova o produto ..."). Conta produtos distintos, não apagados, por tipo principal (`categoria_id`) e por `categoria_produto` (o vínculo `legado` não conta). Subcategoria tratada pela migração (com `metadata.migracao_arvore` ou vínculo `legado`): 422 `Esta subcategoria foi tratada pela migração da árvore e guarda a origem dos produtos (rollback): não pode ser apagada.` Com filhas (de qualquer grupo): 422 `{"message": "Esta categoria tem categorias filhas. Mova ou remova as filhas antes de apagá-la."}`.

## CRUD de nós: tipo, marca, modelo, cilindrada, ano, acabamento, tema, cor (admin)

**Tipo (desde o módulo Categorias do CMS):** `POST /api/categorias/nos` com `grupo=tipo` cria o tipo (`title`, `status_id`, `parent_id` opcional = tipo de 1º nível, no máximo 2 níveis; `foto_id` opcional; slug do título, único entre os tipos). `PUT` muda `title`, `status_id`, `ordem`, `foto_id` (slug e pai fixos). `DELETE` tem as mesmas travas (filhos, produtos, subcategoria da migração). `GET categorias/nos` devolve `foto: {id, url}|null`. O CMS não usa mais o CRUD legado `categorias` abaixo.


**Decisão:** recurso novo `categorias/nos` (plural, sem hífen), em vez de estender `categorias` com `grupo`: aquele só trata `tipo`, exige foto e tem regras de 2 níveis. Cada escrita grava o **nó** e a **opção em `filtro_opcoes`** (a fonte do contrato do app vc ≤ 14), na mesma transação; o item novo aparece em `/api/filtros` (quando tiver produto) e em `filtros[...]` como qualquer opção de hoje. Valores abaixo vieram dos testes `CRUD de nós: ...` (não de captura).

- `POST /api/categorias/nos`. Corpo: `grupo` (`moto|cilindrada|ano|cor|acabamento|tema`; `tipo` dá 422, use `categorias`), `papel` (`marca|modelo`, **obrigatório só em `moto`**), `title` (≤ 120), `status_id` (1|2), `ordem` (opcional; padrão = último), `slug` (opcional, `a-z0-9-`; padrão = slug do título; no grupo `ano`, o padrão dos existentes: `2008`, `2009-2010`, `ate-2017`, `2018-acima`), `parent_id` (**obrigatório e só aqui**: o id de uma marca existente, quando `papel=modelo`), `hex` (cor, `#rrggbb`), `ano_inicio`/`ano_fim` (grupo `ano`: inteiros 1900–2100, ao menos um, fim ≥ início). Resposta 200:
  ```json
  {"message": "Item cadastrado com sucesso",
   "data": {"id": 108, "parent_id": null, "grupo": "moto", "slug": "suzuki", "title": "Suzuki", "status_id": 1, "ordem": 12, "metadata": {"valor": "suzuki"}, "legado_ref": "filtro_opcao:75"}}
  ```
  Efeito legado: marca → opção em `marca_moto`; modelo → `modelo_moto` com `parent_id` = opção da marca; demais grupos → filtro de mesmo nome; `slug`/`valor` = slug, `label` = título, `is_active` = `status_id == 1`, `metadata.hex` na cor, `ano_inicio/ano_fim` no ano (o rótulo "2018 a 2024" do `/api/filtros` continua sendo calculado deles).
- Erros 422 (mensagens exatas): `Todo modelo precisa de uma marca (parent_id de uma marca existente).` (`errors.parent_id`); `Só o modelo de moto tem pai (a marca).`; `Já existe um item com este nome/endereço neste grupo.` (`errors.title`; slug único **por grupo**, entre os nós não apagados); `Este endereço já foi usado por um item apagado ou desativado; escolha outro nome.` (o slug de item apagado fica reservado, porque o app antigo pode referenciá-lo); `O título não gera um endereço válido.`; `O filtro deste grupo ainda não foi cadastrado no banco.`; validações padrão de `grupo`, `papel`, `title`, `hex`, `ano_inicio`, `ano_fim`.
- `PUT /api/categorias/nos/{id}`: corpo `title`, `status_id` (obrigatórios), `ordem`, `hex`, `ano_inicio`/`ano_fim` (no grupo `ano` os dois extremos são **reescritos**: omitir um limpa-o; ao menos um é obrigatório). **Slug, grupo e pai são imutáveis** (ignorados). `status_id: 2` desativa a opção legada (some de `/api/filtros`, mas produtos já ligados não mudam). Resposta 200 `{"message": "Item atualizado com sucesso", "data": {...}}`. Id de `tipo` ou inexistente: 404 (tipos continuam em `PUT /api/categorias/{id}`).
- `DELETE /api/categorias/nos/{id}`: 200 `{"message": "Registro removido com sucesso"}`. 422 com filhos: `Este item tem 1 item filho. Apague os filhos antes.` (marca com modelos); 422 com produtos ligados (por `categoria_produto` **ou** pela opção legada `produto_filtro_opcoes`): `Este item tem 1 produto. Mova o produto para outro item antes de apagá-lo.` (para `tipo` a mensagem diz "categoria"). Ao apagar: nó em soft delete e opção legada **desativada, não apagada**.
- Para mover/reordenar estes nós use `PUT` (só `ordem`); mover de marca não é suportado.

## Filtro de nós na tabela do admin: GET /api/produtos/table

Aditivo (o resto da tabela não mudou: `offset`, `limit`, `search`, `orderColumn`, `orderDir`, `filterBy`/`filterValue`). Parâmetro novo `categoria_nos[]=<id>` (repetível, nó de **qualquer grupo**). Regra: produto no nó ou em qualquer descendente, pelo tipo principal ou por `categoria_produto` (sem o vínculo `legado`); **OU entre nós do mesmo grupo, E entre grupos** (ex.: `categoria_nos[]=biz&categoria_nos[]=titan&categoria_nos[]=cilindrada125` = (Biz ou Titan) e 125). Valor não numérico ou id inexistente/apagado: **422** `errors."categoria_nos.0"` (não vira "sem filtro" nem total 0). `total_items`/`page_count` respeitam o filtro e a busca (mesma consulta). Inclui produtos inativos e escondidos (visão do admin). Compatível com MySQL 5.7 (`IN` com subselect). Resposta igual à da tabela: `{"records": [...], "page_count": 2, "total_items": 3}`.

Exemplo: `GET /api/produtos/table?offset=0&limit=2&orderColumn=title&orderDir=asc&categoria_nos[0]=51&categoria_nos[1]=62&search=Capa`.

**Filtros nomeados e `exclusivo` (Fase 3b).** Aditivos e combináveis entre si, com `categoria_nos[]`, `search` e o `filterBy[coluna]=valor` legado (todos valem juntos, E entre eles): `categoria_no=<id>` (um nó, mesma regra de `categoria_nos[]`), `segmento=<id>` (produtos daquele segmento), `exclusivo=true|false` (tem ou não algum segmento), `ativo=true|false` (`status_id` 1 ou 2); valor inválido ou id inexistente: 422. Cada registro da tabela ganha `exclusivo` (boolean).

## O que a seção "Onde aparece" do cadastro de produto deve fazer

**Carregar (edição)**
1. `GET /api/produtos/cadastros/{id}` (dados do produto; traz `categoria_id`, o tipo principal) e `GET /api/produtos/{id}/categorias` (nós extras). Uma vez por sessão do formulário: `GET /api/categorias/nos` (todos os grupos) para montar as listas e traduzir ids em rótulos. Ignore nós inativos na escolha (mostre só `status_id = 1`).
2. Estado: `tipoPrincipal = categoria_id`; `extras = categoria_ids`. Separe `extras` por `grupo` (via `categorias/nos`): `tipo` (tipos adicionais), `moto`, `cilindrada`, `ano`, `acabamento`, `tema` (`cor` hoje não é editada aqui: a cor do produto vive em **variantes**; preserve os ids de `cor` que vierem).

**Fluxo na tela**
1. **Tipo principal (obrigatório)**: select dos nós `tipo` ativos de 1º nível e, se houver, filhas ativas. Sem ele, não salvar (o backend também recusa).
2. **Tipos adicionais (opcional)**: multi-select de outros `tipo`; valem só para navegação/filtro.
3. **Marca › modelo**: lista das marcas (`grupo=moto`, `parent_id=null`) e, por marca, seus modelos (`parent_id` = marca). Marcar um modelo implica a marca (o backend grava os dois). Marcar só a marca = produto da marca sem modelo (ex.: Honda, Universal). Pode marcar vários modelos (o produto aparece em todos). Mostrar a regra: "com modelo marcado, o produto aparece só nos modelos".
4. **Cilindrada, ano, acabamento, tema**: chips/multi-select planos (grupos `cilindrada`, `ano`, `acabamento`, `tema`), independentes de modelo.
5. Mostre abaixo o aviso de visibilidade quando o tipo principal tiver `visibilidade.motivo` (de `categorias/nos`): "Este tipo é exclusivo de [segmento]; o produto herdará a exclusividade".

**Salvar** (nesta ordem)
1. `PUT /api/produtos/{id}` (ou `POST`) com `categoria_id` = tipo principal e o restante do produto. Isso também recalcula o segmento herdado (entra/sai do tipo).
2. `PUT /api/produtos/{id}/categorias` com **o conjunto completo**: tipos adicionais + marcas + modelos + cilindradas + anos + acabamentos + temas + os ids de `cor` preservados. É substituição: o que não for enviado é removido (inclusive dos filtros legados). Não é necessário enviar ancestrais (o backend adiciona), mas enviar não faz mal.
3. Tratar 422 mostrando `errors` (campo `categoria_ids.N` = N-ésimo item). Se o passo 1 passar e o 2 falhar, avisar "produto salvo, mas a classificação não" (mesmo padrão do vínculo de segmentos hoje em `ProdutosCadastro.tsx`).
4. Criação: `POST /api/produtos` agora devolve `{"message": "Produto cadastrado com sucesso", "id": 123}` (aditivo); use o `id` para o passo 2.

**Lista de produtos (admin)**: filtre a tabela com `GET /api/produtos/table?categoria_nos[]=<id>` (acima; inclui inativos). `GET /api/categorias/{id}/produtos?tipo_id=` é a visão do **cliente** (só vivos e visíveis).

**Cadastrar moto nova sem ajuda**: `POST /api/categorias/nos` (marca, depois modelo com `parent_id`), depois marque o modelo no produto.

## Pendências conhecidas

1. ~~GET devolvia o vínculo `legado`~~ **corrigido** (e coberto por teste).
2. ~~Não existia CRUD de nós de outros grupos~~ **feito** (`categorias/nos`, acima). Fica de fora: mover modelo para outra marca; criar nó por `categorias` (só `tipo`).
3. ~~`POST /api/produtos` não devolvia o id~~ **feito**.
4. ~~O deploy re-adicionava vínculos e desfazia edições do CMS~~ **corrigido**: o `FiltroSyncService` só cria o que falta (renomear, reordenar, desativar, cor e apagar pelo CMS não voltam) e, depois da migração (`--force`), não deduz mais vínculos pelo título. **Atenção:** antes desta correção cada `make post-deploy` regravava rótulo, ordem, ativo e cor dos slugs padrão, então edições feitas no CMS desses cadastros podem ter sido revertidas.
5. ~~Sem filtro de nós na tabela~~ **feito** (`categoria_nos[]`). Ainda não existe `pendencia=tipo|moto|cor` (produtos sem classificação) nem `visibilidade` por produto.
6. `GET /api/categorias/{id}/produtos` e `arvores` são visões do **cliente** (não listam inativos nem escondidos); para o admin use a tabela com `categoria_nos[]`.
7. ~~DELETE sem trava~~ **feito** (422 com N produtos, ver acima).
8. Sem permissão por cargo na API; qualquer admin faz tudo.
9. Reordenar nós de filtro só por `PUT categorias/nos/{id}` (`ordem`); não há endpoint de reordenação em lote.
10. Filtro salvo no app com opção **desativada** pelo admin (`filtros[modelo_moto][]=bros`) deixa de dar 422: devolve lista vazia (200). Slug que não existe continua 422 `Opção de filtro inválida.`
11. Brindes por categoria, recomendações por categoria e `categoria_segmento` que apontam para as 23 subcategorias comparam o `categoria_id` exato: o dry-run lista; tratar antes do `--finalizar`.
