# ADR 0001: Categorização facetada aditiva

## Status

Aceita.

## Contexto

As categorias atuais do catálogo são lineares e carregam mais de uma dimensão no mesmo texto: tipo de produto, aplicação em moto, modelo, ano, cor, acabamento e tema visual. Isso atende o contrato legado do site, mas limita a navegação do app porque impede filtros compositivos.

O site e integrações existentes consomem `categorias`, `categoria_id`, `categoria_slug`, `/api/categorias` e `/api/produtos`. Esse contrato não deve ser alterado.

## Decisão

Adicionar uma taxonomia facetada paralela, persistida nas tabelas `filtros`, `filtro_opcoes` e `produto_filtro_opcoes`.

O contrato legado permanece intacto. O app passa a poder consumir `GET /api/filtros` e enviar query params em `GET /api/produtos` no formato `filtros[slug_do_filtro][]=slug_da_opcao`.

`GET /api/filtros` também entrega metadados de agrupamento quando o filtro precisar de composição visual. Para `cilindrada`, o backend informa grupos no formato `150 -> modelos`, com `marca_slug` e total de produtos por modelo, permitindo que o app agregue motos que compartilham a mesma cilindrada sem codificar a taxonomia localmente.

`GET /api/filtros/previews` entrega a expectativa dos filtros selecionados: total atual, uma prévia dos produtos que aparecerão e totais por opção considerando a troca de cada opção dentro do filtro avaliado. Esse endpoint preserva os mesmos parâmetros de contexto de `GET /api/produtos`, como categoria, busca e escopo.

Filtros diferentes são combinados com `AND`. Múltiplas opções dentro do mesmo filtro são combinadas com `OR`. Ranges de ano são armazenados com `ano_inicio` e `ano_fim` inclusivos, permitindo interseção entre ranges sem expor essa regra ao app.

Marcas de moto, como Honda e Yamaha, pertencem somente ao filtro `marca_moto`. Elas não devem ser tratadas como tema ou estilo visual.

## Consequências

- O site continua usando categorias lineares sem alteração de payload.
- O app recebe filtros com labels humanas e metadados de renderização.
- O app consegue mostrar uma prévia de produtos e contagens antes ou durante a navegação facetada.
- A busca filtrada usa vínculos indexados em `produto_filtro_opcoes`.
- A qualidade dos filtros depende de curadoria dos vínculos produto-filtro.
- A população inicial pode ser feita por seed ou importação, mas a inferência por texto não deve acontecer em runtime de consulta.

## Alternativas rejeitadas

- Mutar `categorias` para virar hierarquia: quebraria o contrato atual do site.
- Inferir filtros por string a cada consulta: seria frágil e menos performático.
- Criar novas categorias hierárquicas substitutas: duplicaria o conceito principal sem permitir filtros compostos com a mesma flexibilidade.
