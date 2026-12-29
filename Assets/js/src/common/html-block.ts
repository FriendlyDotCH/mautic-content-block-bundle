import type { GrapesJSComponent, GrapesJSEditor } from '../types/grapesjs.d';

/** Mautic themes mark their full-width page sections with this attribute. */
const SECTION_ATTRIBUTE = 'data-section-wrapper';

/** The HTML parser drops these tags outside a table, so they cannot be a block of their own. */
const TABLE_PARTS = ['caption', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td'];

/** Whether the page the builder opened with has marked sections. */
export function hasSections(editor: GrapesJSEditor): boolean {
  return !!editor.getWrapper()?.find(`[${SECTION_ATTRIBUTE}]`).length;
}

/**
 * HTML has no counterpart to mj-section, so a block is a section the theme marked. Smaller
 * parts depend on the layout around them. Themes without markers offer every element that
 * works without its parent.
 */
export function isHtmlSaveable(component: GrapesJSComponent, sectionsOnly: boolean): boolean {
  if (component.get('type') === 'wrapper') return false;
  if (TABLE_PARTS.includes(String(component.get('tagName')).toLowerCase())) return false;
  if (sectionsOnly) return SECTION_ATTRIBUTE in component.getAttributes();

  return component.get('copyable') !== false;
}

/**
 * The element with the builder styles that apply to it. Without onlyMatched, GrapesJS also
 * exports unrelated rules such as `body {}`, which would restyle the page the block is dropped on.
 * It also returns the rules in element order, so they are put back in stylesheet order here:
 * between equal selectors, the later rule wins.
 */
export function htmlBlockContent(editor: GrapesJSEditor, component: GrapesJSComponent): string {
  const matched = editor.getCss({ component, avoidProtected: true, onlyMatched: true, json: true });
  const rules   = editor.Css.getAll().filter(rule => matched.includes(rule));
  const css     = editor.getCss({ component, avoidProtected: true, rules });
  const html    = component.toHTML();

  return css ? `<style>${css}</style>${html}` : html;
}
