// google-services.json não é versionado: o CI aponta GOOGLE_SERVICES_JSON para o
// arquivo gerado do secret; local, o arquivo fica em app/ (gitignored).
module.exports = ({ config }) => ({
  ...config,
  android: {
    ...config.android,
    googleServicesFile: process.env.GOOGLE_SERVICES_JSON || config.android.googleServicesFile,
  },
});
