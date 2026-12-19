/** @type {import('tailwindcss').Config} */
module.exports = {
  content: ['./assets/admin/src/**/*.{ts,tsx}'],
  // Disable Tailwind's preflight (CSS reset) to avoid conflicting with
  // WordPress admin styles. We apply a scoped base layer instead.
  corePlugins: {
    preflight: false,
    // Tailwind's container plugin ignores `important: '#wac-admin-root'`.
    // We ship a scoped .wac-container rule in base.css instead.
    container: false,
  },
  // Prefix all Tailwind utilities and CSS variables with `wac-` to avoid
  // collisions with WP core, themes, and other plugins.
  prefix: 'wac-',
  // Scope all utilities under #wac-admin-root so they beat WP admin CSS
  // specificity without using !important globally.
  important: '#wac-admin-root',
  theme: {
    extend: {
      colors: {
        // Design tokens — values are CSS variables defined in tokens.css.
        // This allows future dark mode by swapping variable values.
        background: 'var(--wac-background)',
        foreground: 'var(--wac-foreground)',
        card: {
          DEFAULT: 'var(--wac-card)',
          foreground: 'var(--wac-card-foreground)',
        },
        primary: {
          DEFAULT: 'var(--wac-primary)',
          foreground: 'var(--wac-primary-foreground)',
          hover: 'var(--wac-primary-hover)',
          soft: 'var(--wac-primary-soft)',
          'soft-foreground': 'var(--wac-primary-soft-foreground)',
        },
        secondary: {
          DEFAULT: 'var(--wac-secondary)',
          foreground: 'var(--wac-secondary-foreground)',
        },
        muted: {
          DEFAULT: 'var(--wac-muted)',
          foreground: 'var(--wac-muted-foreground)',
        },
        accent: {
          DEFAULT: 'var(--wac-accent)',
          foreground: 'var(--wac-accent-foreground)',
        },
        destructive: {
          DEFAULT: 'var(--wac-destructive)',
          foreground: 'var(--wac-destructive-foreground)',
          hover: 'var(--wac-destructive-hover)',
          soft: 'var(--wac-destructive-soft)',
          'soft-foreground': 'var(--wac-destructive-soft-foreground)',
          border: 'var(--wac-destructive-border)',
        },
        success: {
          DEFAULT: 'var(--wac-success)',
          foreground: 'var(--wac-success-foreground)',
          soft: 'var(--wac-success-soft)',
          'soft-foreground': 'var(--wac-success-soft-foreground)',
          border: 'var(--wac-success-border)',
        },
        warning: {
          DEFAULT: 'var(--wac-warning)',
          foreground: 'var(--wac-warning-foreground)',
          soft: 'var(--wac-warning-soft)',
          'soft-foreground': 'var(--wac-warning-soft-foreground)',
          border: 'var(--wac-warning-border)',
        },
        border: 'var(--wac-border)',
        input: 'var(--wac-input)',
        ring: 'var(--wac-ring)',
      },
      borderRadius: {
        lg: 'var(--wac-radius)',
        md: 'calc(var(--wac-radius) - 2px)',
        sm: 'calc(var(--wac-radius) - 4px)',
      },
      fontFamily: {
        sans: ['var(--wac-font-sans)'],
        mono: ['var(--wac-font-mono)'],
      },
      fontSize: {
        base: 'var(--wac-font-size-base)',
        sm: 'var(--wac-font-size-sm)',
        lg: 'var(--wac-font-size-lg)',
        xl: 'var(--wac-font-size-xl)',
        '2xl': 'var(--wac-font-size-2xl)',
        '3xl': 'var(--wac-font-size-3xl)',
      },
      spacing: {
        page: 'var(--wac-spacing-page)',
        card: 'var(--wac-spacing-card)',
      },
      boxShadow: {
        sm: 'var(--wac-shadow-sm)',
        DEFAULT: 'var(--wac-shadow)',
        md: 'var(--wac-shadow-md)',
      },
    },
  },
  plugins: [],
};
