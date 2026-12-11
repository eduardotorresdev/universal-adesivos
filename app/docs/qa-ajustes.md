# Caderno de QA do app — ajustes feitos navegando

Exploração guiada pelo grafo de telas (`app-screens`), com o stack local de
`app/scripts/dev-web.sh` (MySQL no Apple `container` + `artisan serve` + Expo web) e
Playwright em viewport 390x844. Cada entrada: o que se viu → causa → correção.

## Convenções (decididas aqui; seguir nos próximos ajustes)

- **Moeda**: sempre `brl()` de `@/lib/brl` ("2.400,00", com milhar). Nada de `toFixed(2)` solto.
- **Rótulo de embalagem**: sempre `pkgLabel()` de `@/lib/pkgLabel` ao exibir `pk.label`
  (a API manda o template minúsculo, ex. "cartela com 40 unidades"; a UI mostra
  "Cartela com 40 unidades"). `pkgShort` dos mocks é só um alias dele.
- Formatadores de produção ficam em `lib/`, não em `mocks/` (`mocks/` só re-exporta por compat).
- **Contagem de itens**: `contarItens(n)` de `@/lib/plural` ("1 item"/"3 itens"). Conta
  **linhas distintas** em todo lugar (carrinho, revisão, lista e detalhe de pedido) — nunca soma de quantidades.
- **Telefone em input**: `maskTelefone()` de `@/lib/telefone` no `onChangeText` (o backend normaliza).
- **CPF/CNPJ na exibição**: `formatCpfCnpj()` de `@/lib/documento` (só exibição; o cadastro é string livre).
- **Efeito colateral pós-commit no backend** (e-mail, notificação): `try { … } catch (\Throwable $e) { report($e); }` —
  nunca deixar derrubar a resposta de algo que já foi gravado.
- **Voltar**: `goBack(fallback)` de `@/lib/navigation` em todo header com seta — `router.back()` puro
  não faz nada quando a tela abriu por deep link. Fallback = tela-mãe (tabs, carrinho, pedidos).
- **Header com conta**: telas fora das abas que mostram avatar usam `AppHeader` (que liga sessão/menu),
  nunca o `Header` cru com `showAccount` padrão. Com título centralizado, o visitante vê o botão redondo
  compacto (a pílula "Entrar" só onde há logo).
- **Estado vazio / erro / visitante**: ícone 48 `borderStrong` + título `lg bold` + texto `fgMuted` + CTA.
  Visitante sem sessão nunca vê "erro de conexão" — a logic não dispara a query e expõe `isGuest`.
- **Botão só-ícone** sempre com `accessibilityRole="button"` + `accessibilityLabel`.
- **Retry de query**: `shouldRetryQuery` (`@/lib/queryRetry`) — não repete 4xx.
- **Nome curto (backend)**: `App\Support\Nome::curto()` — pula "Dr./Sra./Prof.".
- Mudou navegação → atualizar `docs/screen-graph.json` **e conferir o conteúdo** das linhas citadas
  (o `check` só valida que a linha existe; edições acima dela deslocam as referências).
- Typecheck: `rtk proxy npx tsc --noEmit` (o filtro do rtk para `tsc` reporta ~1500 erros falsos).
- Toda correção de lógica ganha teste em `__tests__` ao lado.

## Ajustes

### 1. Onboarding — passos futuros invisíveis nos dots
- **Visto**: no passo 1 só aparecia 1 indicador; o "3 passos" não era perceptível.
- **Causa**: dot inativo usava `colors.surfaceMuted` (neutral[100]) sobre `colors.bg` (neutral[50]).
- **Correção**: inativo usa `colors.border`. `app/onboarding.tsx`.

### 2. Imagens de produto 404 no stack sem Docker
- **Visto**: todas as fotos com `ERR_BLOCKED_BY_ORB` (404) em `/storage/produtos/*.jpg`.
- **Causa**: `api/public/storage` é symlink absoluto para `/var/www/html/storage/app/public`
  (criado dentro do container Docker); no `php artisan serve` local o alvo não existe.
- **Correção**: link relativo `../storage/app/public` — `scripts/setup.sh` cria assim
  (`ln -sfn`, porque `storage:link --relative` exige `symfony/filesystem`), e
  `app/scripts/dev-web.sh` recria se estiver quebrado.

### 3. Preço sem separador de milhar ("R$ 2400,00")
- **Causa**: `brl = v.toFixed(2).replace('.', ',')` (em `mocks/products.ts`).
- **Correção**: `lib/brl.ts` com milhar e sinal; `mocks` re-exporta. Teste `lib/__tests__/brl-test.ts`.

### 4. Rótulo de embalagem inconsistente entre telas
- **Visto**: card "embalagem com 10 Unidades", detalhe "unidade", revisão "embalagem com 10 unidades".
- **Causa**: só o card passava por `pkgShort`, cujas regex miravam o formato dos mocks
  ("Embalagem c/ 10") e cujo `replace(/Unidade/i, 'Unidade')` capitalizava o meio de "unidades".
- **Correção**: `lib/pkgLabel.ts` (só capitaliza a 1ª letra) usado em `PackageSelector`
  (via alias `pkgShort`), `PkgRadioList`, `ReviewRow`, `SearchPanel`. Teste `lib/__tests__/pkgLabel-test.ts`.

### 5. Metro sem watch no `dev-web.sh`
- **Visto**: edições no código não apareciam no web.
- **Causa**: Expo subia com `CI=1` → "Metro is running in CI mode, reloads are disabled".
- **Correção**: removido `CI=1` (stdin `/dev/null` já impede modo interativo).

### 6. "Subtotal · 1 itens" / "N itens" sem singular
- **Correção**: `lib/plural.ts` (`plural`, `contarItens`) em carrinho, revisão, lista e detalhe de pedido. Teste `lib/__tests__/plural-test.ts`.

### 7. Campo de cupom achatado (carrinho e revisão)
- **Visto**: input com ~20px de altura e desalinhado do botão "Aplicar".
- **Causa**: `Input` aplicava `containerStyle` (`flex: 1`) na View interna; o wrapper externo não crescia
  na linha e o `flex: 1` sob pai em coluna sem altura sobrescrevia o `height: 48`.
- **Correção**: `containerStyle` vai no wrapper externo (`components/ui/Input.tsx`).

### 8. Checkbox de opt-in WhatsApp invisível na revisão
- **Causa**: borda `colors.separator` (neutral[100]) sobre fundo claro.
- **Correção**: borda `colors.borderStrong` e fundo `colors.surface`. `app/revisao.tsx`.

### 9. Checkout dava 500 mas gravava o pedido (risco de pedido duplicado) — **backend**
- **Visto**: `POST /api/pedidos` → 500, tela "Verifique sua conexão e tente novamente"; pedido 450 existia no banco.
- **Causa**: `Mail::bcc(admins)->send(new PedidoCriado)` depois do commit, sem proteção. Fora do Docker o
  SMTP (`host.docker.internal:1025`) não existe — mas em produção qualquer instabilidade de SMTP faz o mesmo,
  e o cliente reenvia → pedido duplicado.
- **Correção**: envio em `try/catch` + `report()` em `PedidosController::store`. Teste
  `tests/Feature/Api/PedidoEmailFalhaTest.php`. E `dev-web.sh` exporta `MAIL_MAILER=log`.

### 10. Telefone sem máscara
- **Visto**: placeholder "(99) 99999-9999", mas o texto ficava "11987654321".
- **Correção**: `lib/telefone.ts` (`maskTelefone`) na revisão e em Telefone/WhatsApp de editar conta. Teste.

### 11. Pedido #57: "126 itens" na lista × "15 itens" no detalhe
- **Causa**: card usava `volumes` (soma das quantidades); detalhe conta linhas.
- **Correção**: card conta `produtos.length` (`modules/orders/logic/mapPedido.ts`); teste atualizado.

### 12. CNPJ cru em Minha conta ("45152267000132")
- **Correção**: `lib/documento.ts` (`formatCpfCnpj`) em `buildContaProfile`. Teste.

### 13. Busca sem histórico abria tela em branco
- **Correção**: estado vazio com orientação ("Busque pelo nome ou pelo código do produto.") no `SearchPanel`.

### 14. Anel de foco do browser dentro dos campos (web)
- **Visto**: retângulo laranja no `TextInput` interno, duplicando o contorno do campo de busca.
- **Correção**: `outlineWidth: 0` no `TextInput` de `SearchField` e `Input` (o destaque de foco é do componente).

### 15. Botões só-ícone sem rótulo de acessibilidade
- **Correção**: `accessibilityLabel` em avatar ("Menu da conta"/"Entrar"), atendimento, voltar e fechar do lightbox.

### 16. Saudação "Até logo, Dr.!" — **backend**
- **Causa**: `nome_curto` = `explode(' ', nome)[0]` em `Usuario` e `Pedido`.
- **Correção**: `App\Support\Nome::curto()` pula pronomes de tratamento; usado nos dois models. Teste `tests/Unit/NomeTest.php`.

### 17. "Voltar" morto em telas abertas por deep link
- **Causa**: `router.back()` sem histórico não faz nada (produto, pedido, revisão, atendimento).
- **Correção**: `lib/navigation.ts#goBack(fallback)` (promovido de `minha-conta`); arestas `!canGoBack` no grafo.

### 18. "Produto não encontrado." como texto solto
- **Correção**: estado vazio padrão (ícone + título + texto + "Ver catálogo"). Teste da tela atualizado.

### 19. 404 de produto buscado duas vezes
- **Causa**: `retry: 1` global também para 4xx.
- **Correção**: `lib/queryRetry.ts#shouldRetryQuery` no `QueryProvider`. Teste.

### 20. Pedidos como visitante: "Não foi possível carregar / Verifique sua conexão"
- **Causa**: a query rodava sem sessão (401) e caía no estado de erro.
- **Correção**: `useOrdersList` só busca autenticado e expõe `isGuest`; a tela mostra "Entre para ver seus
  pedidos" + "Entrar". Teste em `useOrders-test.tsx`. Aresta `tabs.pedidos → login` no grafo.

### 21. Header: título coberto pela pílula "Entrar" e avatar falso no produto
- **Visto**: "Meus pedid…" sob o "Entrar"; no produto, visitante via avatar de logado que não fazia nada.
- **Causa**: produto usava `Header` cru (`account='in'` padrão, sem `onAvatar`); pílula larga + título central.
- **Correção**: `AppHeader` ganhou `onBack` e o produto usa ele; `AccountCTA compact` (botão redondo) quando
  há título. Arestas de conta do produto no grafo.

### 22. `dev-web.sh | …` nunca terminava
- **Causa**: `( cd api && nohup … > log & )` — o `&` vale para `cd && nohup`, e esse bash intermediário fica
  vivo com o stdout ainda no pipe de quem chamou.
- **Correção**: redireciona o grupo e usa `exec`: `(cd api && exec nohup …) > log 2>&1 < /dev/null &` (API e Expo).

## Rodada Android (emulador Pixel 8, API 36, dev build)

Como rodar: `cd app/android && ./gradlew app:assembleDebug -PreactNativeArchitectures=arm64-v8a`,
`adb install -r app/build/outputs/apk/debug/app-debug.apk`, `adb reverse tcp:8099 tcp:8099` e
`adb reverse tcp:8186 tcp:8186` (Metro e API do `dev-web.sh` viram `localhost` no device) e abrir
`universaladesivos://expo-development-client/?url=http%3A%2F%2Flocalhost%3A8099`. O `expo run:android
--device` se perde quando o adb lista um emulador fantasma; o Gradle direto não. Emulador pesa: não rodar
Gradle/Jest junto, `./gradlew --stop` depois da build e `adb emu kill` ao terminar.

### 23. Onboarding e barra de chips com categorias granulares ("ADESIVO PROT. TANK BROS 150"…)
- **Visto**: dezenas de categorias em caixa alta no passo "O que te interessa?" e na barra "Todos tipos".
- **Regra**: para o usuário, a abstração é a do filtro do catálogo, **"Tipo de produto"** (Adesivos, Capas,
  Kit tank…), nunca a taxonomia granular de categorias.
- **Correção**: logic `modules/catalog/logic/useTiposProduto.ts` (opções do filtro `tipo_produto`).
  Onboarding envia `interesses` (slugs) em vez de `categoria_ids`; backend valida contra o filtro e grava em
  `preferencias.interesses` (migration `2026_10_16_000001`, baseline atualizado; `categoria_ids` segue aceito
  para versões antigas). A barra da home virou atalho do filtro: chip = `filtros.tipo_produto` com um tipo,
  sincronizado com o drawer (`useCatalogCategorias(filtros, applyFiltros)`). Testes nos dois lados.

### 24. Voltar do Android com a busca aberta saía do app
- **Causa**: o `SearchPanel` não é Modal e o catálogo é a raiz da pilha.
- **Correção**: `BackHandler` em `app/(tabs)/index.tsx` fecha a busca enquanto ela está aberta.

### 25. Rodapés fixos sob a barra de gestos (edge-to-edge)
- **Visto**: "Adicionar" (produto), "Confirmar compra", "Editar dados", "Cancelar/Salvar" encostados no
  indicador de gestos; fim das listas de pedido/atendimento idem. No web o inset é 0, por isso não aparecia.
- **Correção**: `paddingBottom: 16 + inset` nesses rodapés/scrolls; rodapés com campo usam
  `lib/keyboard.ts#useFooterInset` (zera o inset com o teclado aberto).

### 26. Teclado cobria cupom, formulário da revisão, edição de conta e sheets
- **Causa**: com edge-to-edge (Android 15+) o `adjustResize` não redimensiona mais a janela; o
  `KeyboardAvoidingView` do RN ficava preso com padding depois de fechar o teclado (no Modal do sheet e
  até na tela por trás).
- **Correção**: `react-native-keyboard-controller` (versão do SDK 54): `KeyboardProvider` no `_layout` e o
  `KeyboardAvoidingView` da lib no carrinho, revisão, minha conta (inclusive o modo edição) e `BottomSheet`.
  **Dependência nativa: exige build nova** (o app não usa OTA). Mock no `jest-setup.ts`.

### 27. Voltar do Android na edição de conta descartava tudo e saía da tela
- **Correção**: `BackHandler` em `minha-conta` cancela a edição (igual à seta do header).

### 28. Login aberto de Pedidos/avatar levava ao catálogo
- **Correção**: `useLoginForm`/`useGoogleLogin` usam `goBack('/(tabs)')`: voltam para quem abriu o login;
  sem histórico (cold start, logout, conta excluída) seguem para as abas. Teste; arestas `@back` no grafo.

## Rodada de pendências

### 29. Permissão de notificação pedida sem contexto na abertura
- **Correção**: `registerForPushNotifications({ prompt })`. Launch/login só re-sincronizam o token de quem já
  concedeu (`prompt: false`); o diálogo do SO sai de `ativarNotificacoes()` no fim do onboarding (quem viu até
  o último passo) e na tela de sucesso do pedido. Teste.

### 30. Login: senha sem ícone/mostrar e "Bem-vindo de volta" para quem nunca entrou
- **Correção**: `PasswordInput` (cadeado + olho mostrar/ocultar; `Input` ganhou slot `right`) no login e no sheet
  de alterar senha. Sem nome conhecido, saudação neutra "Entre na sua conta" + subtítulo.

### 31. Revisão repetia o campo de cupom
- **Correção**: cupom só no carrinho; na revisão aparece no resumo. Erro de cupom no checkout manda voltar ao
  carrinho.

### 32. Lightbox não borrava o catálogo no web
- **Causa**: o fade (opacity) ficava no PAI do `BlurView`; pai com opacity < 1 vira *backdrop root* e o Chrome
  não recompõe o `backdrop-filter` quando o fade termina (só borrava após outro repaint).
- **Correção**: `AnimatedBlurView` com o fade no próprio blur; gradiente num irmão animado. Intensidade mantida.

### 33. Pedido com cupom mostrava o total sem desconto
- **Visto**: pedido #452 (cupom QA10, −R$ 14) com "Total R$ 140,00" no detalhe e na lista.
- **Correção**: `mapPedido` usa `total` da API (valor − desconto); detalhe mostra Subtotal + "Cupom X" + Total. Teste.

### 34. CPF/CNPJ sem máscara na edição de conta
- **Correção**: `maskCpfCnpj(v, pj)` progressiva em `lib/documento.ts` (teclado numérico); o form abre já formatado.
  Teste. Obs.: salvar agora grava o documento pontuado (o cadastro já é string livre e misturado).

### 35. CMS: criar cliente/usuário com SMTP fora deixava cadastro órfão
- **Causa**: registros gravados e e-mail de ativação enviado fora de transação; sem reenvio, o cadastro ficava
  sem senha e o e-mail duplicado impedia recriar. Mensagem dizia "1 hora" com token de 3h.
- **Correção**: `ClientesController@store` e `UsuariosController@store` gravam + enviam dentro de `DB::transaction`;
  `TransportExceptionInterface` → rollback + 503 com mensagem. Validade vem de `TOKEN_TTL`. Testes de rollback.

### Outros
- Carrinho vazio → "Ver catálogo" usa `router.navigate` (aresta `tab` no grafo).
- Cor do header: intencional — família catálogo (home, produto) laranja; compra/conta (carrinho, revisão, pedidos,
  conta) escura. Documentado no `AppHeader`.
- Fluxos testados no web: cupom válido (carrinho → revisão → pedido gravado com `cupom_id`), repetir pedido,
  editar conta, alterar senha (e voltar), excluir conta (usuário temporário), opt-in de WhatsApp logado
  (`interesses` + consentimento gravados).
- Dado do seed: o cliente 3 tem 7 linhas em `usuario_dados` (hasOne pega a primeira). Herdado de produção.

## Pendências / observações

- Tag do produto ("PRODUTOS VARIADOS") ainda é a categoria granular, em caixa alta (mantida por decisão).
- Android: as correções 29–34 foram verificadas no web; não reinstalei o APK no emulador nesta rodada.
