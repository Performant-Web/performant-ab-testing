const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

// Module ids default to a hash of the build path, so the same source built in
// two folders gives two different files. 'natural' numbers them by order, so
// assets/inline.min.js is the same wherever it is built (bin/check compares it).
module.exports = {
	...defaultConfig,
	optimization: {
		...defaultConfig.optimization,
		moduleIds: 'natural',
	},
};
