/**
 * Shim mapping `@wordpress/core-data` to `window.wp.coreData` (adoption plan
 * Phase 0.5). Requires the `wp-core-data` script dependency on the consuming
 * bundle.
 */
const pkg = (window as any).wp?.coreData ?? {};

export const { useEntityProp, useEntityRecord, useEntityRecords, store } = pkg;

export default pkg;
