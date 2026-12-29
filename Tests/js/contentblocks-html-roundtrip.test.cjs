// Run: node plugins/MauticContentBlockBundle/Tests/js/contentblocks-html-roundtrip.test.cjs
// Saves a block and drops it on an empty page with the real GrapesJS, then checks the exported page.
const assert    = require('assert');
const path      = require('path');
const { JSDOM } = require('jsdom');

const dom = new JSDOM('<!DOCTYPE html><body></body>', { pretendToBeVisual: true });
global.window = dom.window;
for (const key of Object.getOwnPropertyNames(dom.window)) {
  if (!(key in global)) Object.defineProperty(global, key, { configurable: true, get: () => dom.window[key] });
}
// GrapesJS fills the canvas frame when it loads, and jsdom then reports another load, forever.
const loaded = new Set();
document.addEventListener('load', event => {
  if (loaded.has(event.target)) event.stopImmediatePropagation();
  loaded.add(event.target);
}, true);

global.mauticBasePath = '';
global.fetch          = async () => ({ ok: true, json: async () => ({ blocks: [] }) });

const grapesjs = require('grapesjs').default ?? require('grapesjs');
require(path.join(__dirname, '../../Assets/js/dist/contentblocks.grapesjs.js'));
const { isHtmlSaveable, htmlBlockContent } = window.CbHtmlBlock;

function open(mode, components = '') {
  const container = document.body.appendChild(document.createElement('div'));
  const editor    = grapesjs.init({
    container, components, storageManager: false, telemetry: false,
    plugins: window.MauticGrapesJsPlugins.map(item => item.plugin), pluginsOpts: { grapesjsmautic: { mode } },
  });
  return new Promise(resolve => editor.on('load', () => resolve(editor)));
}

/** The page a visitor gets, without the builder. */
const publish = editor => new JSDOM(`<!DOCTYPE html><style>${editor.getCss()}</style>${editor.getHtml()}`).window;

(async () => {
  await new Promise(resolve => window.addEventListener('load', resolve)); // the plugin registers itself

  // .red comes first in the stylesheet, but .blue belongs to the outer element.
  const source = await open('page-html', `
    <style>
      .red { color: red; } .blue { color: blue; } .unused { color: green; }
      @media (max-width: 500px) { .red { margin-top: 1px; } .blue { margin-top: 2px; } }
    </style>
    <section data-section-wrapper="1" class="blue"><p class="red blue">Hello</p><table><tbody><tr><td>Cell</td></tr></tbody></table></section>
    <footer class="unused">Other</footer>`);
  const content = htmlBlockContent(source, source.getWrapper().find('section')[0]);

  assert.ok(!content.includes('.unused'), 'styles of other sections stay out');

  const target = await open('page-html');
  target.addComponents(content);
  const before = publish(source);
  const after  = publish(target);
  const p      = win => win.document.querySelector('section p');
  assert.strictEqual(before.getComputedStyle(p(before)).color, 'rgb(0, 0, 255)');
  assert.strictEqual(after.getComputedStyle(p(after)).color, 'rgb(0, 0, 255)', 'the dropped block keeps its colour');
  const media = content.slice(content.indexOf('@media'));
  assert.ok(media.indexOf('.red') > 0 && media.indexOf('.red') < media.indexOf('.blue'), 'order inside a media query');
  assert.strictEqual(after.document.querySelector('section').outerHTML, before.document.querySelector('section').outerHTML);

  // --- without section markers, only elements that survive a drop can be saved ----------
  const saveable = tag => isHtmlSaveable(source.getWrapper().find(tag)[0], false);
  assert.deepStrictEqual(['section', 'p', 'table', 'tbody', 'tr', 'td'].filter(saveable), ['section', 'p', 'table']);
  const row = source.getWrapper().find('tr')[0];
  row.addAttributes({ 'data-section-wrapper': '1' });
  assert.strictEqual(isHtmlSaveable(row, true), false, 'a marked table row');

  // --- the builder type comes from Mautic's own option ------------------------------------
  assert.ok(source.Commands.has('contentblock:save'));
  assert.ok(!(await open('email-html')).Commands.has('contentblock:save'), 'no content blocks in HTML emails');

  console.log('OK - a saved section keeps its structure and styles on another page');
  process.exit(0);
})().catch(error => { console.error(error); process.exit(1); });
