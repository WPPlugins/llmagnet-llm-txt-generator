/**
 * Shape of the `llmagnetEditorData` payload localized by
 * includes/class-editor-assets.php onto the editor bundle.
 */
export interface LlmagnetEditorData {
  postId: number;
  postType: string;
  /** Drawer deep-link (Admin_WP_Helper::drawer_url) — '' when not manage_options. */
  drawerUrl: string;
  /** manage_options — gates the detailed diagnostics endpoints + Fix button. */
  canManage: boolean;
}
