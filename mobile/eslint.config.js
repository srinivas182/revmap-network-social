const expo = require('eslint-config-expo/flat');

// Types already prove that a name exists in a package, and they read it better than this rule.
module.exports = [...expo, { rules: { 'import/namespace': 'off' } }, { ignores: ['dist', 'android', 'ios', '.expo'] }];
