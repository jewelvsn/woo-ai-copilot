/**
 * Portal container helper.
 *
 * Every portal rendered by the admin UI must stay inside #wac-admin-root so
 * WordPress admin, themes, and other plugins cannot be affected by the
 * plugin's overlays or styles.
 */
export function getPortalContainer(): HTMLElement {
  return document.getElementById('wac-admin-root') || document.body;
}