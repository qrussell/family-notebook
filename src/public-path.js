/**
 * Load the app's on-demand chunks from the plugin's build folder, whatever page, cache or
 * optimisation plugin served index.js. Imported first by src/index.js.
 */
if ( window.famnbAppConfig && window.famnbAppConfig.buildUrl ) {
    // eslint-disable-next-line no-undef, camelcase
    __webpack_public_path__ = window.famnbAppConfig.buildUrl;
}
