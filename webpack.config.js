/**
 * @wordpress/scripts' webpack setup, plus named chunks for the parts of the app that load on
 * demand (note editor, big blocks, QR code). The address the chunks load from is set at run
 * time in src/public-path.js. From Professional Notebook (1.3.2).
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	output: {
		...defaultConfig.output,
		chunkFilename: '[name].[contenthash:8].js',
	},
};
