# credentials/

Chaves de assinatura e de envio para as lojas. **Nada aqui é versionado**
(só este README). Coloque os arquivos abaixo nesta pasta:

| Arquivo | Para quê | Onde obter |
|---|---|---|
| `play-service-account.json` | Enviar AAB pro Google Play (`eas submit` Android) | Play Console → Setup → API access → Service account → criar chave JSON, dar papel "Release manager" |
| `asc-api-key.p8` | Enviar IPA pro TestFlight (`eas submit` iOS) | App Store Connect → Users and Access → Integrations → App Store Connect API → gerar chave (papel "App Manager"). Baixe o `.p8` (só dá pra baixar uma vez) |

Depois de baixar a chave `.p8`, anote o **Key ID** e o **Issuer ID** e
preencha em `../eas.json` (campos `ascApiKeyId` e `ascApiKeyIssuerId`).

> A chave de assinatura do app (keystore Android / certificado iOS) é
> gerenciada pelo EAS automaticamente na primeira build. Rode
> `npx eas credentials` se quiser inspecionar ou exportar.
