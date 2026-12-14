# Runbook: lançamento da PR #46 (árvore como fonte única) em prod

A #46 apaga as tabelas legadas de filtros (`filtros`, `filtro_opcoes`, `produto_filtro_opcoes`) e remove o comando `catalogo:migrar-arvore`. **A ordem abaixo é obrigatória**: o `--finalizar` só existe no código de antes da #46.

## Ordem

1. **Backup manual do banco de prod** (mysqldump completo), guardado fora do servidor. É o único rollback do DROP.
2. **`php artisan catalogo:migrar-arvore --finalizar --force`** em prod, **com o código de antes da #46** (o que está no ar). Move os produtos das 23 subcategorias para o tipo-pai (vínculo `legado`), desativa as subcategorias e grava o marcador `arvore_finalizada` em `catalogo_estado`. Conferir a saída (verificação por contagens, código de saída 0).
3. **Deploy da #46** (pipeline `prod.yml`). O `make post-deploy` roda `migrate`, que executa `2026_12_12_000001_drop_filtros_legados`:
   - **aborta** (exceção, nada é apagado) se `arvore_migrada` existe sem `arvore_finalizada` (passo 2 não rodou) ou se alguma `filtro_opcoes` não tem nó com `legado_ref`;
   - senão, copia para `categoria_produto` (`origem=manual`) todo vínculo de `produto_filtro_opcoes` que ainda falte na árvore (só acrescenta) e dropa as três tabelas.
4. Conferir: app atual (vc ≤ 15, pelos aliases), site (`/categorias/{slug}`), CMS (Categorias e "Onde aparece").
5. **Publicar o app novo** (lê `categorias/facetas` e `categorias/contagens`) no alpha e no iOS. Depois, a PR que remove os aliases (issue #54).

**Critério do `--finalizar` revisado:** ele não depende mais do app novo publicado. Com os aliases, o app vc ≤ 15 segue com catálogo e filtros: `tipo_produto` lista os tipos de 1º nível (os produtos movidos para o pai continuam achados) e marca/modelo/cilindrada/ano/cor saem dos nós. Basta o backup (passo 1) e o ok do PO.

## Se a migration abortar

O deploy para no `migrate` e **o site fica em manutenção** (o `post-deploy` não chega ao `up`). Ler a mensagem da exceção:
- `--finalizar`: voltar ao código anterior (re-deploy da versão de antes), rodar o passo 2, deployar a #46 de novo;
- opção sem nó: rodar `catalogo:migrar-arvore --force` com o código anterior para espelhar o que falta, depois o passo 2 e a #46.
Em último caso, `php artisan up` com o código anterior.

## Rollback depois do DROP

Não há rollback por código: o `down()` só recria as tabelas **vazias**. Voltar = restaurar o backup do passo 1 e re-deployar a versão anterior (perde o que foi gravado depois).

## Apps

Os aliases `GET /api/categorias`, `/api/filtros` e `/api/filtros/previews` (app vc ≤ 15) saíram na #54, com o app novo publicado no alpha (Android) e no TestFlight (iOS). No access log de prod houve uma única chamada em 14/12, de um aparelho da loja que atualizou o app em seguida (log só do dia; arquivamento ligado em 14/12). Hoje eles dão 404; o app lê `categorias/arvores`, `categorias/facetas` e `categorias/contagens`.
