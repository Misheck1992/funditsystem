/**
 * app.json plus one switch: FUNDIT_DEV_HTTP=1 allows plain HTTP, for a
 * development build talking to WAMP on a LAN address. Release builds leave it
 * unset and refuse plain HTTP (spec section 8.4).
 */
module.exports = ({ config }) => {
  if (process.env.FUNDIT_DEV_HTTP !== "1") return config;
  return {
    ...config,
    plugins: config.plugins.map((p) =>
      Array.isArray(p) && p[0] === "expo-build-properties"
        ? [p[0], { ...p[1], android: { ...(p[1].android || {}), usesCleartextTraffic: true } }]
        : p
    ),
  };
};
