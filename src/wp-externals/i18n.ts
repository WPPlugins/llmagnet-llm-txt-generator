/**
 * Shim mapping `@wordpress/i18n` to `window.wp.i18n` (adoption plan Phase
 * 0.5). Requires the `wp-i18n` script dependency on the consuming bundle.
 * Text domain for all plugin strings: `llmagnet-llm-txt-generator`.
 */
const pkg = (window as any).wp?.i18n ?? {};

export const { __, _x, _n, _nx, sprintf, isRTL, setLocaleData } = pkg;

export default pkg;
