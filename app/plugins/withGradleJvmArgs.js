/**
 * Aumenta a memória do daemon do Gradle no `android/gradle.properties` gerado
 * pelo prebuild. O default do Expo (`MaxMetaspaceSize=512m`) estoura com
 * `OutOfMemoryError: Metaspace` no `lintVitalAnalyzeRelease` do build de loja.
 */
const { withGradleProperties } = require('expo/config-plugins');

const JVM_ARGS = '-Xmx4096m -XX:MaxMetaspaceSize=1024m';

module.exports = function withGradleJvmArgs(config) {
  return withGradleProperties(config, (cfg) => {
    const props = cfg.modResults.filter(
      (item) => !(item.type === 'property' && item.key === 'org.gradle.jvmargs'),
    );
    props.push({ type: 'property', key: 'org.gradle.jvmargs', value: JVM_ARGS });
    cfg.modResults = props;
    return cfg;
  });
};
