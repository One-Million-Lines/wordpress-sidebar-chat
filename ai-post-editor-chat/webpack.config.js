const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	entry: {
		editor: './src/editor/index.js',
		settings: './src/settings/index.js',
	},
	output: {
		...defaultConfig.output,
		filename: '[name]/index.js',
	},
};
