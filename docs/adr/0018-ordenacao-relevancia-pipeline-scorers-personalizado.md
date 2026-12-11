# Ordenação por relevância — pipeline de scorers plugável, personalizado quando há identidade, pesos como constantes tunáveis

**Status:** accepted

O catálogo (`VitrinesController::produtos`) ordena hoje por `title asc`; `promocoes`/
`lancamentos` são scopes rasos e o sort por preço é no-op. Não há "relevância". O dono quer
ordenar por **vários critérios** — exclusivo, promoção, lançamento/recência, favoritos, mais
vendidos, **poucos** vendidos, match com o interesse/perfil do usuário — e ressaltou que **o
valor está em escolher e pesar os sinais certos por perfil**, o que é **tuning empírico**, não
uma fórmula fixa a cravar no código. Note que "mais vendidos" e "poucos vendidos" puxam para
lados opostos (prova social vs. descoberta de cauda longa): tratá-los como sinais fixos
concorrentes seria contraditório.

## Decisão

Relevância é um **score composto por um pipeline de scorers plugáveis**, não uma cláusula
`orderBy` fixa:

1. **Cada sinal é um scorer** que devolve uma contribuição por produto, multiplicada por um
   **peso** (constante, podendo ser **positivo ou negativo** — "poucos vendidos" é um peso
   pequeno positivo para descoberta, "mais vendidos" outro; não brigam por serem termos
   separados no somatório). O score final é a soma ponderada; a ordenação é por esse score.
2. **Adicionar/remover um sinal ou re-tunar um peso não re-arquiteta** — é registrar/ajustar
   um scorer. Começa com um **conjunto base** (exclusivo, promoção, recência, favoritos,
   vendas, match de interesse) e itera.
3. **Personaliza quando há identidade.** Com Cliente/Contato no token, entram os scorers
   pessoais (match com o **interesse** declarado no onboarding, favoritos, histórico de
   compra). **Visitante** (sem identidade) recebe só os scorers globais — um default bom, não
   um vazio.
4. **Os pesos são tuning, não decisão de código/ADR.** O conjunto e os valores iniciais são um
   ponto de partida a calibrar; este ADR fixa a **forma** (pipeline plugável, personalizável),
   não os números.
5. **Degrada gracioso.** Sinais que dependem de features ainda não entregues — "mais buscados"
   (#127) e "exclusivo" (ADR 0015) — entram como scorers quando landarem; o pipeline roda com
   os sinais disponíveis sem quebrar.

## Superfícies afetadas

- **API**: um contrato de scorer + o pipeline que soma e ordena, plugado no
  `VitrinesController::produtos` como uma nova ordenação (`scope=relevancia` ou default);
  scorers globais (promoção, recência, favoritos-count, vendas via agregação de `pedido_itens`)
  e pessoais (interesse do perfil, favoritos do usuário, histórico). Precisa da identidade
  opcional no request (catálogo auth-aware, já previsto no ADR 0015).
- **App**: expõe "Relevância" como opção de ordenação (provável default do catálogo).

## Consequences

- A ordenação personalizada é **por request** e não cacheável globalmente; a global (visitante)
  é cacheável. Aceito — o custo é proporcional ao valor (usuário logado recebe ordem sob
  medida).
- Como os pesos são calibráveis fora do ADR, mudanças de ranking não exigem novo ADR; só a
  **forma** é decisão registrada.

## Alternativas rejeitadas

- **Fórmula/`orderBy` fixo com sinais e pesos hard-coded**: mais simples, mas trocar de sinal
  mexe no core toda vez e não acomoda o tuning que o próprio dono pediu.
- **Pesos editáveis no admin (sem deploy)**: bom para o dono experimentar, mas adiciona UI e
  exige expor todos os scorers antes de existirem; fica como evolução natural do pipeline, não
  o ponto de partida.
- **Relevância só global (mesma ordem para todos)**: cacheável e simples, mas joga fora o sinal
  mais valioso que o dono destacou — o **perfil/interesse** do usuário.
