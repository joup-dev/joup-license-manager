/**
 * Verify private-key reveal is on demand and hiding clears the loaded value.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
class Element {
    constructor() { this.listeners = {}; this.value = ''; this.hidden = false; this.dataset = {}; }
    addEventListener(name, fn) { this.listeners[name] = fn; }
    click() { return this.listeners.click?.(); }
}
const view = new Element();
view.dataset = {ajax: '/ajax', action: 'joup_license_reveal_private_key', nonce: 'trusted', keyId: 'example'};
const output = new Element();
const reveal = new Element();
const hide = new Element();
const message = new Element();
hide.hidden = true;
view.querySelector = selector => selector === '[data-private-key-output]' ? output : reveal;
const requests = [];
const windowEvents = {};
let fail = false;
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../plugin/assets/js/key-detail.js'),'utf8'), {
    URLSearchParams, AbortController,
    document: {querySelector: selector => ({'[data-private-key-view]': view, '[data-private-key-hide]': hide, '[data-private-key-message]': message})[selector]},
    window: {addEventListener: (name, fn) => { windowEvents[name] = fn; }},
    fetch: async (url, options) => {
        requests.push(options);
        return {ok: !fail, json: async () => fail ? {success: false, data: {message: 'Permission denied'}} : {success: true, data: {private_key: 'FIXTURE PRIVATE PEM'}}};
    }
});
(async () => {
    assert.equal(requests.length, 0);
    assert.equal(output.value, '');
    await reveal.click();
    assert.equal(requests[0].method, 'POST');
    assert.equal(requests[0].cache, 'no-store');
    assert.equal(requests[0].body.get('nonce'), 'trusted');
    assert.equal(output.value, 'FIXTURE PRIVATE PEM');
    assert.equal(reveal.hidden, true);
    hide.click();
    assert.equal(output.value, '');
    assert.equal(reveal.hidden, false);
    await reveal.click();
    windowEvents.pagehide();
    assert.equal(output.value, '');
    fail = true;
    await reveal.click();
    assert.equal(output.value, '');
    assert.equal(reveal.hidden, false);
    assert.equal(message.textContent, 'Permission denied');
    console.log('PASS: No initial private fetch; explicit reveal, cache protection, concealment and error handling');
})().catch(error => { console.error(error); process.exitCode = 1; });
