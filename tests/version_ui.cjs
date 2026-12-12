const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
const source = fs.readFileSync(require('path').resolve(__dirname, '../public/assets/updates.js'), 'utf8');

async function exercise(checkState, failInstall = false) {
  const elements = new Map();
  const element = selector => {
    if (!elements.has(selector)) {
      const classes = new Set();
      elements.set(selector, {
        hidden: false, textContent: '', attributes: {}, listeners: {},
        classList: { add: x => classes.add(x), remove: (...xs) => xs.forEach(x => classes.delete(x)), contains: x => classes.has(x) },
        setAttribute(k, v) { this.attributes[k] = v; },
        addEventListener(k, callback) { this.listeners[k] = callback; }
      });
    }
    return elements.get(selector);
  };
  const panel = element('panel');
  panel.dataset = { csrf: 'csrf', checking: 'Checking', current: 'Current', available: 'Available', error: 'Failed', working: 'Installing', failed: 'Install failed' };
  panel.querySelector = element;
  const events = [
    { type: 'progress', percent: 35, stage: 'Verifying files' },
    failInstall ? { type: 'error', message: 'Install failed' } : { type: 'progress', percent: 100, stage: 'Update complete' }
  ];
  if (!failInstall) events.push({ type: 'done', version: '1.2.0', message: 'Done' });
  const text = events.map(x => JSON.stringify(x)).join(String.fromCharCode(10)) + String.fromCharCode(10);
  const context = {
    document: { querySelector: () => panel }, URLSearchParams, TextDecoder, Uint8Array,
    location: { reload() {} },
    fetch: async (url, options) => {
      assert.strictEqual(url, 'index.php?page=update_api');
      if (options.body.get('action') === 'check') return {
        ok: true, json: async () => ({ state: checkState, version: '1.1.0', latest: '1.2.0', canUpdate: true, message: 'Failed' })
      };
      return { ok: true, body: new ReadableStream({
        start(controller) {
          const data = new TextEncoder().encode(text);
          controller.enqueue(data.slice(0, 11));
          controller.enqueue(data.slice(11));
          controller.close();
        }
      }) };
    }
  };
  vm.runInNewContext(source, context);
  await new Promise(resolve => setImmediate(resolve));
  assert(panel.classList.contains('version-' + checkState));
  assert.strictEqual(element('[data-release-link]').hidden, checkState !== 'error');
  if (checkState === 'available') {
    assert.strictEqual(element('[data-install-update]').hidden, false);
    await element('[data-install-update]').listeners.click();
    assert(panel.classList.contains(failInstall ? 'version-error' : 'version-current'));
    assert(!element('[data-update-progress]').classList.contains('is-running'));
    if (!failInstall) {
      assert.strictEqual(element('[data-update-percent]').textContent, '100%');
      assert.strictEqual(element('[data-update-reload]').hidden, false);
    }
  }
}
(async () => {
  await exercise('current');
  await exercise('error');
  await exercise('available');
  await exercise('available', true);
  console.log('Version badge and streamed progress behavior passed');
})().catch(error => { console.error(error); process.exitCode = 1; });
