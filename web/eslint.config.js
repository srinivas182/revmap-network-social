import js from '@eslint/js';
import a11y from 'eslint-plugin-jsx-a11y';
import hooks from 'eslint-plugin-react-hooks';
import ts from 'typescript-eslint';

export default ts.config(
    { ignores: ['public', 'vendor', 'bootstrap', 'storage'] },
    js.configs.recommended,
    ...ts.configs.strict,
    a11y.flatConfigs.strict,
    hooks.configs.flat['recommended-latest'],
);
