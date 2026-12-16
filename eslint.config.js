'use strict';

const { defineConfig, globalIgnores } = require( 'eslint/config' );
const wikimedia = require( 'eslint-config-wikimedia/flat' );

// Directories with their own config, which other configs don't apply to.
// These were directories with `"root": true` in .eslintrc.json.
const rootDirs = {
	resources: [ 'resources/**' ],
	tests: [ 'tests/jest/**' ]
};

// Shared by resources and tests (was resources/.eslintrc.json)
const resourcesConfig = {
	languageOptions: {
		globals: {
			util: 'readonly',
			wikibase: 'readonly',
			dataValues: 'readonly',
			globeCoordinate: 'readonly'
		}
	},
	rules: {
		'max-len': 'off',
		'mediawiki/msg-doc': 'warn',
		'mediawiki/class-doc': 'warn',
		'no-jquery/no-class-state': 'off',
		'no-jquery/no-sizzle': 'off',
		'no-jquery/variable-pattern': 'off',
		'no-jquery/no-event-shorthand': 'off',
		'compat/compat': 'warn',
		'implicit-arrow-linebreak': 'warn',
		'no-mixed-spaces-and-tabs': 'warn',
		'unicorn/prefer-includes': 'warn',
		'no-jquery/no-done-fail': 'warn'
	}
};

module.exports = defineConfig( [
	globalIgnores( [
		// Build
		'vendor/',
		'coverage/',

		// Test fixtures
		'tests/jest/fixtures/',

		// Language files written automatically by TranslateWiki
		'**/i18n/**/*.json',
		'!**/i18n/**/en.json',
		'!**/i18n/**/qqq.json'
	] ),

	// Gruntfile.js, etc.
	{
		ignores: Object.values( rootDirs ).flat(),
		extends: [ wikimedia( 'server' ) ]
	},

	// Code which runs in MediaWiki
	{
		files: rootDirs.resources,
		extends: [ wikimedia( 'client', 'jquery', 'mediawiki' ), resourcesConfig ]
	},
	{
		files: [ 'resources/**/*.vue' ],
		rules: {
			'vue/html-self-closing': [
				'error',
				{
					html: {
						void: 'never',
						normal: 'never',
						component: 'never'
					}
				}
			],
			'vue/v-bind-style': [ 'warn', 'shorthand' ],
			'vue/v-on-style': [ 'warn', 'shorthand' ],
			'vue/v-slot-style': [ 'warn', 'shorthand' ],
			'vue/multi-word-component-names': 'warn',
			'vue/no-undef-properties': 'warn',
			'vue/no-unused-refs': 'warn',
			'vue/camelcase': 'warn'
		}
	},

	// Jest tests
	{
		files: rootDirs.tests,
		extends: [ wikimedia( 'client', 'jquery', 'mediawiki' ), resourcesConfig, wikimedia( 'jest' ) ],
		languageOptions: {
			// wikimedia/jest resets this to 'script'
			sourceType: 'commonjs'
		},
		rules: {
			'no-implicit-globals': 'off'
		}
	}
] );
