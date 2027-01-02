module.exports = {
  extends: ['@commitlint/config-conventional'],
  rules: {
    'header-max-length': [2, 'always', 74],
    'body-max-line-length': [2, 'always', 100],
  },
};
