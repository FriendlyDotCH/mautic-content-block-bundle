/**
 * Compiled block HTML is attacker-controlled (anyone who can save a block).
 * It is drawn inside a sandboxed iframe, never assigned with innerHTML, so a
 * script or an onerror handler cannot run in the email editor's session.
 *
 * allow-same-origin is only there so the editor can read the frame's height.
 * allow-scripts is intentionally absent: event handlers and script tags stay disabled.
 */
export const PREVIEW_SANDBOX = 'allow-same-origin';

export function linkedPreviewFrame(doc: Document, html: string): HTMLIFrameElement {
  const iframe = doc.createElement('iframe');
  iframe.setAttribute('sandbox', PREVIEW_SANDBOX);
  iframe.setAttribute('referrerpolicy', 'no-referrer');
  iframe.title = 'Linked block preview';
  iframe.style.cssText =
    'width:100%;border:0;display:block;pointer-events:none;background:#fff;height:22px;';

  const fit = (): void => {
    const framed = iframe.contentDocument;
    if (!framed) return;
    const height = Math.max(framed.documentElement?.scrollHeight ?? 0, framed.body?.scrollHeight ?? 0);
    if (height > 0) iframe.style.height = `${height}px`;
  };

  iframe.addEventListener('load', fit);
  // sandbox is already set; srcdoc is parsed in that frame, not in the editor document
  iframe.srcdoc = html;

  return iframe;
}
