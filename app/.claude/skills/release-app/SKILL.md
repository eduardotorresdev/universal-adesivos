---
name: release-app
description: >
  Runbook para lançar uma versão nova do app Android (Expo/EAS) na Play Store: build,
  envio para o teste fechado (alpha, nunca o teste interno) e promoção entre faixas, sem abrir o Play Console.
  Use ao "subir o app", "lançar versão", "mandar pro teste fechado", "promover
  pra produção", "bumpar versionCode" ou ao conferir qual versão o cliente tem.
---

# Lançar versão do app Android

## Onde o cliente está

- **O app não tem nenhuma versão em produção na Play Store.** O Gilvan e os clientes usam o
  **teste fechado `alpha`**. "Subir pra loja" quer dizer publicar no alpha.
- **Regra: versão nova sobe sempre para o teste fechado (`alpha`). O teste interno (`internal`) não se usa.**
  Uma versão que só foi para o internal não chega ao cliente.
- Para conferir o que está em cada faixa: `python3 app/.claude/skills/release-app/play-tracks.py list`

## Credenciais (runner, fora do repo)

Ficam em `~/credentials/universal-adesivos/`: a pasta tem permissão 700 e os arquivos 600.
Nunca copie o conteúdo para commits, logs ou mensagens.

| Arquivo | Uso |
|---|---|
| `expo.env` | `EXPO_TOKEN`, usado pelo `eas` |
| `play-service-account.json` | `eas submit` e `play-tracks.py`. O `eas.json` procura `app/credentials/play-service-account.json` |

Em cada worktree, uma vez só:
```bash
ln -sf ~/credentials/universal-adesivos/play-service-account.json app/credentials/
```
A pasta `app/credentials/` é ignorada pelo git.

## Passo a passo

1. **Código certo.** Faça o build a partir da `main` atualizada, ou da branch combinada. O EAS empacota o
   que está nos arquivos versionados.
2. **versionCode.** O `appVersionSource` é `local` e o `autoIncrement` soma 1 ao `app/app.json`.
   Antes de rodar, confira com `play-tracks.py list` que o `versionCode` do `app.json` é **pelo menos**
   o maior número que já existe em qualquer faixa. Já houve build feito fora do EAS (o 11, no alpha).
   A Play recusa um número repetido, e um número menor não chega a quem tem o maior instalado.
3. **Build e envio para o alpha.** O perfil `test` envia para o teste fechado:
   ```bash
   cd app
   set -a; . ~/credentials/universal-adesivos/expo.env; set +a
   npx -y eas-cli@latest build -p android --profile test --auto-submit --non-interactive
   ```
   Leva cerca de 15 a 20 minutos. Rode em background e espere aparecer
   `Submitted your app to Google Play Store`.
4. **Commit do versionCode.** O EAS alterou o `app/app.json`. Faça o commit, senão o próximo build
   repete o número: `chore(app): versionCode N`.
5. **Conferir.** Rode `play-tracks.py list`. O alpha deve mostrar `['N']` com status `completed`.

## Mover versão entre faixas (sem build novo)

A Play não aceita reenviar um `.aab` com o mesmo versionCode. Para mudar de faixa, use a API:
```bash
python3 app/.claude/skills/release-app/play-tracks.py promote alpha 12       # teste fechado
python3 app/.claude/skills/release-app/play-tracks.py promote production 12  # loja pública
```
- O comando substitui o que estava na faixa. Para voltar atrás, rode `promote <faixa> <versionCode anterior>`.
- **Produção é pública e muda o app de todo mundo.** Só promova com o OK explícito do usuário.

## Antes de dizer "chegou no cliente"

- O Google pode revisar a versão antes de liberar, e o Play Store do aparelho demora para atualizar.
  "Publicado no alpha" não quer dizer que o aparelho do Gilvan já tem a versão.
- Uma mudança só de API/site não precisa de build. O deploy é pelo workflow `Deploy site` (`prod.yml`), ou
  pelo `Release` (`release.yml`, site + app numa aprovação só, com o app desmarcável); os dois fazem backup do
  banco antes do migrate.
