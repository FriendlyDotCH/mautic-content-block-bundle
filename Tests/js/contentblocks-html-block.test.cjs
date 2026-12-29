// Run: node plugins/MauticContentBlockBundle/Tests/js/contentblocks-html-block.test.cjs
const assert = require('assert');
const path   = require('path');

// The builder plugin runs for real against fake editors, with responses answered by hand.
const pending = [];
global.mauticBasePath = '';
global.window         = global;
global.fetch          = url => new Promise(resolve => pending.push({ url, resolve }));
global.document       = {
  readyState: 'complete', addEventListener() {}, getElementById: () => null, createElement: () => element(), head: { appendChild() {} },
};
let search; // redraws the library, like typing in its search box
let library; // the list part of the Content Blocks tab
function element() {
  const parts = {};
  const el = {
    style: {},
    shown: [],
    addEventListener(type, handler) { if (type === 'input') search = handler; },
    appendChild(child) { el.shown.push(child); },
    querySelector(q) {
      parts[q] ??= element();
      if (q === '.cb-lib__body') library = parts[q];
      return parts[q];
    },
    set innerHTML(value) { el.shown = []; },
  };
  return el;
}
const messages = () => library.shown.map(child => child.textContent).filter(Boolean);
const settle = () => new Promise(resolve => setImmediate(resolve));
const answer = (request, blocks) => { request.resolve({ ok: true, json: async () => ({ blocks }) }); return settle(); };

require(path.join(__dirname, '../../Assets/js/dist/contentblocks.grapesjs.js'));

const { hasSections, isHtmlSaveable, htmlBlockContent } = window.CbHtmlBlock;

const component = (props = {}, attributes = {}, html = '<div></div>') => {
  const state = { toolbar: [{ command: 'tlb-move' }, { command: 'tlb-delete' }], ...props };
  return { get: key => state[key], set: (key, value) => { state[key] = value; }, getAttributes: () => attributes, toHTML: () => html };
};
const section = () => component({}, { 'data-section-wrapper': '1' });

function openBuilder({ mjml = false, mode = mjml ? 'email-mjml' : 'page-html', sections = [] } = {}) {
  const commands = {};
  const handlers = {};
  const panel    = { set: () => panel, trigger() {} };
  const editor   = {
    sections,
    listed: [],
    modals: 0,
    DomComponents: { getType: type => (mjml && type === 'mj-section' ? {} : undefined) },
    Components:    { getType: () => undefined, addType() {} },
    Commands:      { add: (name, command) => { commands[name] = command; } },
    Panels:        { addButton() {}, getPanel: () => panel },
    BlockManager:  { render: blocks => { editor.listed = blocks.map(b => b.label); return element(); } },
    Modal:         { open: () => { editor.modals += 1; } },
    getWrapper:    () => ({ get: () => undefined, find: () => editor.sections, findType: () => [] }),
    getConfig:     () => ({ pluginsOpts: { grapesjsmautic: { mode } } }),
    getContainer:  () => undefined,
    getSelected:   () => editor.selected,
    on:            (event, handler) => { (handlers[event] ??= []).push(handler); },
    emit:          (event, arg) => (handlers[event] ?? []).forEach(handler => handler(arg)),
    run:           name => commands[name].run(editor),
    canSave(target) {
      editor.selected = target;
      editor.emit('component:selected', target);
      return target.get('toolbar').some(item => item.command === 'contentblock:save');
    },
  };
  window.MauticGrapesJsPlugins[0].plugin(editor);
  editor.emit('load');
  return editor;
}

(async () => {
  // --- which elements are blocks ------------------------------------------------
  const tile = component({}, { class: 'content-tile' });
  const body = component({ type: 'wrapper' });
  assert.strictEqual(isHtmlSaveable(section(), true), true);
  assert.strictEqual(isHtmlSaveable(tile, true), false, 'part of a section');
  assert.strictEqual(isHtmlSaveable(body, true), false, 'page body');
  assert.strictEqual(isHtmlSaveable(tile, false), true, 'theme without markers');
  assert.strictEqual(isHtmlSaveable(body, false), false, 'page body');
  assert.strictEqual(isHtmlSaveable(component({ copyable: false }), false), false, 'locked by the theme');
  assert.strictEqual(hasSections({ getWrapper: () => ({ find: () => [] }) }), false);

  // --- saved content --------------------------------------------------------------
  // With styles: see contentblocks-html-roundtrip.test.cjs.
  const unstyled = { Css: { getAll: () => [] }, getCss: opts => (opts.json ? [] : '') };
  assert.strictEqual(htmlBlockContent(unstyled, component({}, {}, '<div id="a"></div>')), '<div id="a"></div>', 'no empty style tag');

  // --- the rule stays the same while the page is edited -----------------------------
  const unmarked = openBuilder();
  unmarked.sections = [section()];
  assert.strictEqual(unmarked.canSave(component()), true, 'a dropped section does not restrict the theme');

  const marked = openBuilder({ sections: [section()] });
  marked.sections = [];
  assert.strictEqual(marked.canSave(component()), false, 'deleting the last section does not lift the rule');
  marked.run('contentblock:save');
  assert.strictEqual(marked.modals, 0, 'the command follows the same rule as the button');
  assert.strictEqual(marked.canSave(section()), true);
  unmarked.sections = [];
  unmarked.emit('load');
  assert.strictEqual(marked.canSave(component()), false, 'a late load event of a closed builder is ignored');

  // --- each builder asks only for its own blocks --------------------------------------
  pending.length = 0;
  const mail = openBuilder({ mjml: true });
  const page = openBuilder();
  assert.deepStrictEqual(pending.map(request => request.url), [
    '/s/content-blocks/editor?type=mjml', '/s/content-blocks/editor/linked', '/s/content-blocks/editor?type=html',
  ]);

  // --- an email with an HTML theme gets nothing ----------------------------------------
  const requests = pending.length;
  assert.throws(() => openBuilder({ mode: 'email-html' }).run('contentblock:save'), 'no command');
  assert.strictEqual(pending.length, requests, 'no requests');

  // --- a late answer for a closed builder is ignored -----------------------------------
  page.run('contentblock:open-library');
  const block = (id, name) => ({ id, name, icon: null, category: null, htmlContent: '', linked: false });
  await answer(pending[2], [block(1, 'Page footer')]);
  assert.deepStrictEqual(page.listed, ['Page footer']);
  await answer(pending[0], [block(2, 'Mail footer')]);
  await answer(pending[1], { 3: block(3, 'Linked footer') });
  assert.deepStrictEqual(mail.listed, [], 'the closed builder draws nothing');
  search();
  assert.deepStrictEqual(page.listed, ['Page footer'], 'the open builder keeps its own blocks');

  // --- the tab tells loading, failed and empty apart -------------------------------------
  const FAILED = 'Could not load all content blocks. Close and reopen the builder to try again.';
  const fail   = request => { request.resolve({ ok: false, status: 502, json: async () => { throw new Error('not JSON'); } }); return settle(); };
  const openTab = options => {
    pending.length = 0;
    const editor = openBuilder(options);
    editor.run('contentblock:open-library');
    return editor;
  };

  openTab();
  assert.deepStrictEqual(messages(), ['Loading…']);
  await answer(pending[0], []);
  assert.strictEqual(messages().length, 1);
  assert.match(messages()[0], /^No content blocks yet/);

  openTab();
  await fail(pending[0]);
  assert.deepStrictEqual(messages(), [FAILED], 'a failed request is not an empty list');

  openTab();
  await answer(pending[0], []);
  assert.match(messages()[0], /^No content blocks yet/, 'a new builder forgets the failure');

  const partial = openTab({ mjml: true });
  await answer(pending[0], [block(4, 'Mail header')]);
  assert.deepStrictEqual(messages(), ['Loading…'], 'waits for both lists');
  await fail(pending[1]);
  assert.deepStrictEqual(messages(), [FAILED]);
  assert.deepStrictEqual(partial.listed, ['Mail header'], 'the loaded blocks are still offered');

  console.log('OK - HTML blocks are saved per section with their own styles');
})().catch(error => { console.error(error); process.exit(1); });
