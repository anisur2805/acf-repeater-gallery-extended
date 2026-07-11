const path = require('path');
const { execSync } = require('child_process');

let defaultConfig;
try {
	defaultConfig = require('@wordpress/scripts/config/webpack.config');
} catch {
	const globalRoot = execSync('npm root -g').toString().trim();
	defaultConfig = require(path.join(globalRoot, '@wordpress/scripts/config/webpack.config'));
}

module.exports = {
	...defaultConfig,
	entry: {
		'repeater-admin': path.resolve(
			process.cwd(),
			'assets/src/admin/repeater/RepeaterApp.js'
		),
		'gallery-admin': path.resolve(
			process.cwd(),
			'assets/src/admin/gallery/GalleryApp.js'
		),
	},
	output: {
		...defaultConfig.output,
		filename: '[name].js',
	},
};
