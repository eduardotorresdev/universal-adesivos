# Runbook: lançamento da PR #46 (árvore como fonte única) em prod

A #46 apaga as tabelas legadas de filtros (`filtros`, `filtro_opcoes`, `produto_filtro_opcoes`) e remove o comando `catalogo:migrar-arvore`. **A ordem abaixo é obrigatória**: o `--finalizar` só existe no código de antes da #46.

## Ordem

1. **Backup manual do banco de prod** (mysqldump completo), guardado fora do servidor. É o único rollback do DROP.
2. **`php artisan catalogo:migrar-arvore --finalizar --force`** em prod, **com o código de antes da #46** (o que está no ar). Move os produtos das 23 subcategorias para o tipo-pai (vínculo `legado`), desativa as subcategorias e grava o marcador `arvore_finalizada` em `catalogo_estado`. Conferir a saída (verificação por contagens, código de saída 0).
3. **Deploy da #46** (pipeline `prod.yml`). O `make post-deploy` roda `migrate`, que executa `2026_12_12_000001_drop_filtros_legados`:
   - **aborta** (exceção, nada é apagado) se `arvore_migrada` existe sem `arvore_finalizada` (passo 2 não rodou) ou se alguma `filtro_opcoes` não tem nó com `legado_ref`;
   - senão, copia para `categoria_produto` (`origem=manual`) todo vínculo de `produto_filtro_opcoes` que ainda falte na árvore (só acrescenta) e dropa as três tabelas.
4. Conferir: app (filtros e contagens), site (`/categorias/{slug}`), CMS (Categorias e "Onde aparece").

## Se a migration abortar

O deploy para no `migrate` e **o site fica em manutenção** (o `post-deploy` não chega ao `up`). Ler a mensagem da exceção:
- `--finalizar`: voltar ao código anterior (re-deploy da versão de antes), rodar o passo 2, deployar a #46 de novo;
- opção sem nó: rodar `catalogo:migrar-arvore --force` com o código anterior para espelhar o que falta, depois o passo 2 e a #46.
Em último caso, `php artisan up` com o código anterior.

## Rollback depois do DROP

Não há rollback por código: o `down()` só recria as tabelas **vazias**. Voltar = restaurar o backup do passo 1 e re-deployar a versão anterior (perde o que foi gravado depois).

## Apps

O app com versionCode ≤ 15 lê `/api/filtros` e fica sem filtros depois da #46 (o catálogo e a navegação pela árvore seguem). Publicar o app novo (lê `categorias/facetas`) antes, ou aceitar a janela.
