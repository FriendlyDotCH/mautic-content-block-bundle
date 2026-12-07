// Run: node plugins/MauticContentBlockBundle/Tests/js/contentblocks-preview.test.cjs
const assert = require('assert');
const path   = require('path');

function element() {
  const attrs = {};
  return {
    attrs,
    style: {},
    srcdoc: '',
    children: [],
    setAttribute(name, value) { attrs[name] = String(value); },
    getAttribute(name) { return Object.prototype.hasOwnProperty.call(attrs, name) ? attrs[name] : null; },
    addEventListener() {},
    appendChild(child) { this.children.push(child); },
    set innerHTML(value) { throw new Error(`innerHTML was used: ${value}`); },
  };
}

global.mauticBasePath = '';
global.window = global;
global.document = {
  readyState: 'complete',
  addEventListener() {},
  createElement() { return element(); },
};

require(path.join(__dirname, '../../Assets/js/dist/contentblocks.grapesjs.js'));

const payload = '<p>Footer</p><img src="x" onerror="alert(1)"><script>alert(1)</script>';
const frame = window.CbLinkedPreview.frame(document, payload);

assert.strictEqual(frame.getAttribute('sandbox'), 'allow-same-origin');
assert.ok(
  !frame.getAttribute('sandbox').split(/\s+/).includes('allow-scripts'),
  'preview frame must not be allowed to run scripts',
);
assert.strictEqual(frame.getAttribute('referrerpolicy'), 'no-referrer');
assert.strictEqual(frame.srcdoc, payload, 'compiled HTML stays in the frame, not the editor document');
assert.strictEqual(frame.children.length, 0);

console.log('OK - linked block preview is sandboxed');
