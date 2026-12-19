/**
 * Tailwind emits a global `*, ::before, ::after, ::backdrop` block of CSS
 * variable defaults even with preflight disabled. Rewrite that selector so the
 * defaults only apply inside #wac-admin-root and nothing leaks into WP admin.
 */
const scopeTailwindDefaults = {
  postcssPlugin: 'wac-scope-tailwind-defaults',
  Rule(rule) {
    const selector = rule.selector.trim();
    if (/^\*,\s*::?before,\s*::?after(,\s*::backdrop)?$/.test(selector)) {
      rule.selector =
        '#wac-admin-root, #wac-admin-root *, #wac-admin-root ::before, #wac-admin-root ::after, #wac-admin-root ::backdrop';
    } else if (/^::backdrop$/.test(selector)) {
      // Tailwind emits the defaults for ::backdrop as a separate rule.
      rule.selector = '#wac-admin-root ::backdrop';
    }
  },
};

module.exports = {
  plugins: [require('tailwindcss'), require('autoprefixer'), scopeTailwindDefaults],
};
