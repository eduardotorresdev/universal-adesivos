# E2E do app (Maestro)

Flows de ponta a ponta do app Expo (`app/`), começando pela autenticação real
(login e-mail/senha, logout, guest, persistência de sessão).

## Pré-requisitos

1. **Maestro CLI** (não é pacote npm):
   ```bash
   curl -Ls https://get.maestro.mobile.dev | bash
   ```
2. **Backend api/** desta worktree com seed populado (via `setup.sh`). O `scripts/e2e.sh`
   sobe os containers automaticamente.
3. **Simulador iOS** booted (ou emulador Android). O `scripts/e2e.sh` builda e instala o
   app sozinho — não precisa buildar à mão.

## Rodar

```bash
./scripts/e2e.sh ios        # ou: android — sobe api/, builda o Release e roda todos os flows
# credenciais default = usuário do seed; sobrescreva:
EMAIL=user13@example.com SENHA=password ./scripts/e2e.sh ios
# já buildou com o host atual? pule o build:
SKIP_BUILD=1 ./scripts/e2e.sh ios
```

O script **builda o Release** (JS embutido, sem Metro) e embute o `EXPO_PUBLIC_API_URL` no
bundle. Ele aponta para um host estável e alcançável pelo device — `localhost` no simulador
iOS, `10.0.2.2` no emulador Android — em vez do IP da LAN (que muda de rede pra rede e
deixaria o app apontando pra um host inalcançável → login travado). Por isso o build
acontece **dentro** do script, depois de alinhar o `.env`.

Use **Release**: um dev build (Metro) abre o launcher + dev-menu do expo-dev-client por cima
da tela. Os flows têm uma guarda que fecha esses overlays se aparecerem
(`subflows/dismiss-dev-overlays.yaml`), mas o caminho suportado é o Release.
(`appId` = `com.universaladesivos.app`.)

Ou rode os flows direto (com api/ no ar e app Release já instalado/atual):

```bash
maestro test .maestro/flows
```

## Flows

| Flow | Cobre |
|------|-------|
| `auth-login-logout` | login real → tabs → Conta com identidade real → logout → despedida |
| `auth-guest` | "Ir para o catálogo" entra sem sessão; Conta guest = estado vazio |
| `auth-session-persist` | login → fechar/reabrir → entra direto nas tabs (cold start) |
| `auth-login-invalido` | credencial errada → erro inline, permanece no login |
| `carrinho-recomendacao` | produto-gatilho no carrinho → seção Recomendação real do servidor → adicionar recomendado |

Os flows casam por `testID` (estáveis a mudanças de cópia): `login-email`,
`login-senha`, `login-submit`, `login-guest`, `login-error`, `account-cta`,
`header-back`, `conta-logout`, `conta-identidade-nome`, `conta-identidade-email`,
`conta-guest`, `cross-sell-section`, `cross-sell-item-<id>`.
