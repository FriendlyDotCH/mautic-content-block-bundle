// Run: node plugins/MauticContentBlockBundle/Tests/js/contentblocks-form-type.test.cjs
const assert = require('assert');
const fs     = require('fs');
const path   = require('path');

const script = fs.readFileSync(path.join(__dirname, '../../Assets/js/dist/contentblocks.editor.js'), 'utf8');

// The form script runs for real against a fake form.
const element = (props = {}) => {
  const handlers = {};
  return {
    style: {}, dataset: {}, value: '', disabled: false, handlers,
    addEventListener(type, handler) { handlers[type] = handler; },
    ...props,
  };
};
const settle = () => new Promise(resolve => setImmediate(resolve));

let submit;
let library; // the <script> that loads the compiler
let documents = []; // MJML documents given to the compiler
global.window = global;
global.mjml   = source => { documents.push(source); return { html: '<html><body><p>compiled</p></body></html>', errors: [] }; };

function openForm({ choice = null, savedType = 'mjml', linked = '0', code = '' }) {
  const theme    = element();
  const compiled = element();
  const link     = element({ value: linked });
  const field    = element({ value: code });
  const preview  = element();
  const status   = element();
  const types    = choice ? ['mjml', 'html'].map(value => element({ value })) : [];
  const parts    = [[theme], [link], [compiled]].map(fields => element({ querySelectorAll: () => fields }));
  const form     = { choice };
  field.form     = form;

  const root = element({
    dataset: { mjmlLib: 'mjml.js', blockType: savedType },
    querySelector: q => (q.includes('[blockType]') ? types.find(t => t.value === form.choice) ?? null : link),
    querySelectorAll: q => (q === '.cb-mjml-only' ? parts : q.includes('[blockType]') ? types : [link]),
  });
  const ids = {
    'cb-mjml-editor': root, content_block_htmlContent: field, content_block_theme: theme,
    content_block_compiledHtml: compiled, 'cb-editor-preview': preview, 'cb-editor-status': status,
  };

  documents = [];
  global.document = {
    readyState: 'complete', getElementById: id => ids[id] ?? null, querySelector: () => link,
    addEventListener: (type, handler) => { if (type === 'submit') submit = handler; },
    createElement: () => (library = element()), head: { appendChild() {} },
  };
  new Function(script)(); // a fresh copy per form

  return {
    theme, compiled, link, field, preview, status, parts,
    choose(value) { form.choice = value; types.find(t => t.value === value).handlers.change(); return settle(); },
    submit() { submit({ target: form }); },
  };
}

(async () => {
  // --- new block: starts as MJML ----------------------------------------------
  let page = openForm({ choice: 'mjml', linked: '1' });
  await settle();
  const starter = page.field.value;
  assert.ok(starter.includes('<mj-section'), 'MJML starter code inserted');
  assert.strictEqual(page.compiled.value, '<p>compiled</p>', 'linked block compiled');

  // --- switch to HTML -----------------------------------------------------------
  documents = [];
  await page.choose('html');
  assert.strictEqual(page.field.value, '', 'untouched MJML starter code removed');
  assert.ok(page.field.placeholder.includes('<section>'), 'HTML placeholder shown');
  assert.ok(page.parts.every(part => part.style.display === 'none'), 'MJML-only parts hidden');
  assert.ok([page.theme, page.link, page.compiled].every(f => f.disabled), 'MJML-only fields are not submitted');
  page.submit();
  assert.deepStrictEqual(documents, [], 'HTML is never compiled, also not on submit');

  // --- and back -------------------------------------------------------------------
  await page.choose('mjml');
  assert.strictEqual(page.field.value, starter, 'MJML starter code back');
  assert.ok(page.parts.every(part => part.style.display === ''), 'MJML-only parts visible');
  assert.ok([page.theme, page.link, page.compiled].every(f => !f.disabled), 'MJML-only fields enabled');

  // --- own code survives switching --------------------------------------------------
  page.field.value = '<mj-section>Mine</mj-section>';
  await page.choose('html');
  assert.strictEqual(page.field.value, '<mj-section>Mine</mj-section>', 'own code kept');

  // --- a compile that finishes after switching must not replace the HTML preview -------
  page = openForm({ choice: 'mjml', code: '<mj-section></mj-section>' });
  page.field.value = '<p>Mine</p>';
  await page.choose('html');
  assert.strictEqual(page.preview.srcdoc, '<p>Mine</p>', 'late MJML result ignored');

  // --- saved HTML block ----------------------------------------------------------------
  page = openForm({ savedType: 'html', code: '<section>Saved</section>' });
  await settle();
  assert.strictEqual(page.preview.srcdoc, '<section>Saved</section>', 'previewed as it is');
  assert.ok(page.status.innerHTML.includes('without theme styles'), 'theme note shown');
  assert.deepStrictEqual(documents, [], 'saved HTML block not compiled');

  page = openForm({ savedType: 'html', code: '<section></section><SCRIPT>a()</SCRIPT>' });
  await settle();
  assert.ok(page.status.innerHTML.includes('&lt;script&gt; tags are removed'), 'script warning shown');

  // --- a compiler that fails to load after switching must not replace the HTML message ---
  delete global.mjml;
  page = openForm({ choice: 'mjml', code: '<script>a()</script>' });
  await page.choose('html');
  library.onerror();
  await settle();
  assert.ok(page.status.innerHTML.includes('&lt;script&gt; tags are removed'), 'late load error ignored');

  console.log('OK - contentblocks form type tests passed');
})().catch(error => { console.error(error); process.exit(1); });
