# Verificação de ID token no servidor + sessão de Cliente polimórfica

**Status:** accepted

O **login social** no app usa sign-in **nativo** (`@react-native-google-signin` no
Google, `expo-apple-authentication` no Apple). O app obtém o **ID token** (um JWT
assinado pelo **provedor de identidade**) e o envia para a API, que **verifica o token no
servidor** — assinatura contra as chaves públicas (JWKS) do provedor, `aud` = nosso
client id, `iss` e `exp` — extrai `sub`+e-mail, resolve o **Cliente** (ver
`docs/adr/0004-login-social-so-casa-cliente.md`) e emite os mesmos tokens **Sanctum**
(access + refresh) do login e-mail/senha.

Esse fluxo **reaproveita** a emissão de Sanctum que já existe, sem sessão de servidor
nem redirect de browser — a UX nativa que o app nativo pede.

## Endpoint polimórfico

Login social **cria uma sessão de Cliente**, igual ao login e-mail/senha; a única
diferença é a credencial. Por isso usamos o **mesmo recurso** `POST /api/clientes/sessoes`
com corpo polimórfico:

- e-mail/senha: `{ email, senha }`
- social: `{ provedor, id_token }` → `200` com a sessão se a identidade já tem Conta
  social; `202` (`confirmacao_pendente`) no primeiro uso (ADR 0004).

"Uma sessão é uma sessão"; a credencial é a representação. Isso segue as regras REST do
projeto (recurso no plural, sem hífen, ação modelada como recurso) e evita proliferar
recursos paralelos por provedor.

## Consequences

- A API verifica o JWT com `firebase/php-jwt` num verificador **genérico por provedor**
  (`App\Services\LoginSocial\VerificadorIdToken`): URL do JWKS, `iss` e lista de `aud`
  em `config/services.php` (`login_social.<provedor>`). O JWKS fica em cache pelo
  `max-age` do provedor e é buscado de novo quando chega um `kid` desconhecido (rotação).
  Exige assinatura, `iss`, `aud`, `exp` e `email_verified=true`.
- No Google o app passa o client **Web** como `webClientId` em Android e iOS, então o
  `aud` é sempre o client Web (`GOOGLE_CLIENT_IDS`); os clients Android/iOS só existem
  para o Google autorizar o app (pacote + SHA-1 / bundle id).
- **Sem `nonce`** no ID token: risco aceito (token vale 1h, só trafega em HTTPS).
- **Apple adiado** (revisão 2026-10-01, #152): só o Android vai para a loja agora. O
  Apple entra com a ida à App Store (guideline 4.8), plugando JWKS/`iss`/`aud` no mesmo
  verificador.
- O `ClienteSessionRequest` passa a validar **uma de duas formas** de credencial; o
  caminho e-mail/senha existente **não pode regredir** (travado por feature test).
- O ID token do provedor é efêmero e usado só na troca; o app **não** o persiste. O que
  persiste são os tokens Sanctum, agora guardados em `expo-secure-store` (cifrado).
- Verificação é **stateless**: nada de sessão de servidor nem cookies para o app.

## Alternativas rejeitadas

- **`Socialite::userFromToken`**: não confere o `aud`, então um token emitido para
  **outro** app com login Google seria aceito.
- **Fluxo web de redirect (Socialite clássico)**: abre browser e faz callback
  server-side — UX pior em app nativo e introduz estado de sessão desnecessário.
- **Confiar em `{email, sub}` enviados pelo app sem verificar a assinatura**: inseguro,
  qualquer cliente forjaria identidade.
- **Endpoint por provedor** (`/clientes/sessoes/google`, `/apple`) ou recurso social
  separado: multiplica recursos para o que é, conceitualmente, criar uma sessão.
