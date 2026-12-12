# Liberando versões de teste (Android + iOS)

> **Pelo CI (padrão):** GitHub → Actions → **Mobile** → *Run workflow*
> (plataforma `android`/`ios`/`all`, perfil `test`/`production`). Roda jest + tsc,
> builda com `eas build --local` no runner e envia (Play alpha / TestFlight).
> Secrets: `EXPO_TOKEN`, `PLAY_SERVICE_ACCOUNT_JSON`, `ASC_API_KEY_P8`, e para assinar o iOS
> `IOS_DIST_P12_BASE64` + `IOS_PROVISIONING_PROFILE_BASE64` (`credentialsSource: local`;
> `IOS_DIST_P12_PASSWORD` só se o .p12 tiver senha). O job iOS exige a variável `IOS_ENABLED=true`.
> O número de build fica no EAS (`appVersionSource: remote`): não precisa mais
> commitar o `versionCode`/`buildNumber`. O fluxo local abaixo continua valendo.

Builds **locais** (na sua máquina) + envio pras lojas de teste. Sem CI/CD e
sem EAS Build na nuvem, então **não há custo de build** — só as contas de
loja que já existem (Apple Developer, Google Play).

- **Android** → AAB assinado → Google Play, track **Internal testing**
- **iOS** → IPA assinado → **TestFlight**

A ferramenta é o `eas-cli`: `eas build --local` compila aqui e `eas submit`
faz o upload (ambos grátis). Você roda via `npm run`.

---

## Setup (uma vez só)

1. **Login na conta Expo** (gratuita):
   ```bash
   cd app
   npx eas login
   ```

2. **Linkar o projeto ao EAS** (cria o `projectId` no `app.json`):
   ```bash
   npx eas init
   ```

3. **Credenciais de envio** — coloque em `app/credentials/` (ver
   `credentials/README.md`):
   - `play-service-account.json` (Google Play)
   - `asc-api-key.p8` (App Store Connect) + preencha `ascApiKeyId` e
     `ascApiKeyIssuerId` em `eas.json`

4. **Primeiro envio de cada loja é manual** (limitação das lojas, só na 1ª vez):
   - **Google Play**: crie o app no Play Console com o package
     `com.universaladesivos.app` e suba **um** AAB pela UI antes de usar
     `eas submit` (a API só libera upload depois do primeiro release manual).
     Para gerar esse primeiro AAB sem enviar:
     ```bash
     BUILD_ONLY=1 npm run release:test:android   # gera build/android-test.aab
     ```
   - **iOS**: crie o app no App Store Connect com o bundle
     `com.universaladesivos.app`. Depois disso o `eas submit` cuida do resto.

5. **Toolchain local** (já validado nesta máquina): Xcode + CocoaPods (iOS),
   JDK 17+ e Android SDK com `ANDROID_HOME` (Android).

---

## Liberando um build de teste

```bash
cd app

npm run release:test            # Android + iOS
npm run release:test:android    # só Android  -> Play internal
npm run release:test:ios        # só iOS       -> TestFlight
```

Cada execução faz **build local → submit**. O `versionCode` (Android) e o
`buildNumber` (iOS) sobem sozinhos (`autoIncrement` no `eas.json`, fonte
`remote` → guardados no EAS, nada a commitar).

Só gerar o artefato, sem enviar:
```bash
BUILD_ONLY=1 npm run release:test:android   # fica em app/build/
```

### Subir a versão "de marketing" (1.0.0 → 1.1.0)
Edite `expo.version` no `app.json` quando quiser um número novo visível pros
testadores. O `autoIncrement` mexe só no build interno, não nesse.

---

## Onde os testadores instalam

- **iOS**: convidados no TestFlight (App Store Connect → TestFlight → grupo de
  teste). Recebem por e-mail / app TestFlight.
- **Android**: link da track Internal testing (Play Console → Testing →
  Internal testing → testadores). Instalam pela Play Store.

---

## Notas

- `production` no `eas.json` existe para o release de loja real (track
  `production` / submissão pra revisão). Mesma mecânica, outro profile.
- Build iOS local exige macOS + Xcode; Android builda em qualquer SO.
- Se um dia o volume justificar, dá pra portar esses mesmos profiles pra EAS
  Build na nuvem ou GitHub Actions sem reescrever nada — só muda quem aperta o
  botão.
