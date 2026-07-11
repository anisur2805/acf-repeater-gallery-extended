module.exports = {
    root: true,
    extends: ['plugin:@wordpress/eslint-plugin/recommended'],
    env: {
        browser: true,
        es2022: true,
    },
    parserOptions: {
        requireConfigFile: false,
        babelOptions: {
            presets: ['@wordpress/babel-preset-default'],
        },
    },
    ignorePatterns: ['build/', 'node_modules/', 'vendor/', 'coverage/'],
};
