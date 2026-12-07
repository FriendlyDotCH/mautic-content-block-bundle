// Run: node plugins/MauticContentBlockBundle/Tests/js/contentblocks-preview.test.cjs
const assert = require('assert');
const path   = require('path');

function element() {
  const attrs = {};
  const listeners = {};
  const el = {
    attrs,
    style: {},
    _srcdoc: '',
    children: [],
    contentDocument: null,
    order: [],
    setAttribute(name, value) {
      this.order.push(name);
      attrs[name] = String(value);
    },
    getAttribute(name) { return Object.prototype.hasOwnProperty.call(attrs, name) ? attrs[name] : null; },
    addEventListener(type, fn) { (listeners[type] ??= []).push(fn); },
    dispatch(type) { (listeners[type] ?? []).forEach(fn => fn()); },
    appendChild(child) { this.children.push(child); },
    set innerHTML(value) { throw new Error(`innerHTML was used: ${value}`); },
  };
  Object.defineProperty(el, 'srcdoc', {
    set(value) {
      el.order.push('srcdoc');
      el._srcdoc = value;
    },
    get() { return el._srcdoc; },
  });
  return el;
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
assert.ok(frame.order.indexOf('sandbox') < frame.order.indexOf('srcdoc'), 'sandbox is set before the HTML is parsed');
assert.strictEqual(frame.srcdoc, payload, 'compiled HTML stays in the frame, not the editor document');
assert.strictEqual(frame.children.length, 0);

frame.contentDocument = null;
frame.dispatch('load');
assert.strictEqual(frame.style.height, undefined);

frame.contentDocument = { documentElement: { scrollHeight: 0 }, body: { scrollHeight: 0 } };
frame.dispatch('load');
assert.strictEqual(frame.style.height, undefined);

frame.contentDocument = { documentElement: { scrollHeight: 40 }, body: { scrollHeight: 120 } };
frame.dispatch('load');
assert.strictEqual(frame.style.height, '120px');

console.log('OK - linked block preview is sandboxed');
