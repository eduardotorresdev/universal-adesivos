# Carrinho server-side: auto-cura e sinalização ao reconciliar com o catálogo vivo na leitura

**Status:** accepted

O **Carrinho** server-side do app (ver `docs/adr/0007-carrinho-entidade-server-side-app.md`)
guarda, por **Item de carrinho**, a **Embalagem** escolhida como FK `quantidade_produto_id`.
O problema: `ProdutosController::update` **soft-deleta e recria TODAS as embalagens** do produto
a cada edição — mesmo editar só o título gera **novos ids**. Logo a FK guardada no carrinho vira
órfã em **qualquer** edição do produto, não só quando a embalagem muda de fato.

Decidimos que o carrinho **reconcilia com o catálogo vivo na leitura** (`GET /api/carrinhos`),
com **auto-cura** que distingue rotação-de-id de mudança-real, para não soterrar o usuário com
falsos avisos. Para isso a linha carrega um **snapshot leve** da embalagem escolhida
(`quantidade_embalagem` + `quantidade_tipo_id`), que sobrevive à rotação de id. Política de
resolução por linha: **(1)** match exato da FK → usa; **(2)** FK órfã mas existe embalagem viva
com o **mesmo valor** (snapshot) → **remapeia em silêncio**; **(3)** pacote sumiu de fato →
remapeia pro fallback (`Quantidades->first()`) e **sinaliza** `alteracao.tipo='embalagem_alterada'`
(+ `tem_alteracoes` no topo) pro usuário revisar; **produto morto/soft-deleted** → **some** da
visão (silencioso); **preço** é sempre o **vivo**, sem flag (o servidor é a verdade de preço, e o
carrinho não é histórico — isso é o Pedido).

O `GET` é **read-only**: calcula a visão curada e os flags, **nunca grava**. A persistência da cura
(gravar a FK/snapshot resolvidos, podar linhas de produto morto) acontece só em **escritas**
(`store`/`update`/`clear`/`sync`) e no checkout — e **não** confirma sozinha os casos sinalizados,
que ficam grudados até o usuário agir (PATCH). A mesma resolução embalagem-viva/snapshot/fallback
é compartilhada (`App\Services\CartReconciler`) com o `POST /api/carrinhos/validacoes` stateless
(carrinho client-side do site + gate de checkout), para todos concordarem.

## Considered Options

- **Primeiro disponível (`->first()`) sempre**, como o `validateCart` fazia: simples, mas qualquer
  edição joga o usuário pro primeiro pacote e sinaliza "mudou" mesmo sem mudança → ruído. Rejeitado.
- **Cura-e-grava no `GET`**: visão sai limpa, mas o `GET` deixa de ser idempotente e o sinal vira
  one-shot (some no próximo GET, usuário pode perder). Rejeitado em favor do read-only + sinal grudado.
- **Snapshotar preço na linha** para sinalizar mudança de preço: rejeitado — carrinho é preço-vivo,
  não histórico; mudança de preço aparece, sem flag.
