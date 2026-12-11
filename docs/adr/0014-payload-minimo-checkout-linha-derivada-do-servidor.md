# Payload mínimo no checkout — linha do pedido derivada do servidor

**Status:** accepted

O app mobile precisava criar pedidos via `POST /api/pedidos`. O payload original exigia
que o cliente enviasse `title`, `categoria_id` e `foto.id` por linha de produto — dados
que o servidor já possui e pode derivar de `produto.id`.

## Problema

Enviar `title`/`categoria_id`/`foto.id` do cliente para o servidor era redundante e
criava um vetor de spoof: um cliente malicioso poderia forjar o título ou a categoria
do item registrado no pedido. O servidor já ignorava esses campos (reescrevia a partir
do DB via `validateCartProdutos`/`$resolved`), mas o `PedidoRequest` ainda os exigia,
forçando o app a incluí-los sem utilidade real.

## Decisão

O corpo do checkout carrega só **referências**:

```json
{
  "nome": "...",
  "telefone": "...",
  "produtos": [
    { "id": 42, "quantidade": 2, "quantidade_produto": { "id": 10 } }
  ]
}
```

- `title`, `categoria_id`, `foto` e `foto.id` são **removidos** do contrato de
  validação. O servidor deriva todos esses valores do produto resolvido
  (`$resolved['produto']->title`, `->categoria_id`, `->Fotos->first()`).
  Campos extras enviados por clientes antigos são ignorados silenciosamente pelo
  Laravel (não passam por `validated()`).
- `usuario_id` no corpo já era ignorado (ADR 0008); sem alteração.

## Trade-offs

| | |
|---|---|
| **A favor** | Corpo menor; impossível spoof de título/categoria/foto; app não precisa conhecer o `id` da foto. |
| **Contra** | A foto snapshot do pedido reflete a foto primária do produto no momento da criação, não a foto que o usuário viu no carrinho. Se o produto trocar de foto primária, pedidos futuros registrarão a nova foto — pedidos passados são imutáveis. |

## Referências

- ADR 0008 — dono do token / campos de autoria derivados do servidor
- ADR 0009 — auto-cura na leitura (reconciliação de embalagens)
