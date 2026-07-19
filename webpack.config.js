const path = require( 'path' );
const { execSync } = require( 'child_process' );

let defaultConfig;
try {
	defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
} catch {
	const globalRoot = execSync( 'npm root -g' ).toString().trim();
	defaultConfig = require(
		path.join( globalRoot, '@wordpress/scripts/config/webpack.config' )
	);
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
		'gallery-block': path.resolve(
			process.cwd(),
			'assets/src/block/editor.js'
		),
		'blocks-editor': path.resolve(
			process.cwd(),
			'assets/src/block/blocks-editor.js'
		),
		'oembed-admin': path.resolve(
			process.cwd(),
			'assets/src/admin/oembed/OEmbedApp.js'
		),
		'clone-admin': path.resolve(
			process.cwd(),
			'assets/src/admin/clone/CloneApp.js'
		),
		'flexible-admin': path.resolve(
			process.cwd(),
			'assets/src/admin/flexible/FlexibleApp.js'
		),
	},
	output: {
		...defaultConfig.output,
		filename: '[name].js',
	},
};
