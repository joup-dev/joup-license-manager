/**
 * Verify folder links, path breadcrumbs, immediate saving and failure recovery.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
class Element {
    constructor(tag = '') { this.tagName = tag; this.dataset = {}; this.listeners = {}; this.children = []; this.value = ''; this.hidden = false; this.style = {}; this._text = ''; }
    get textContent() { return this._text + this.children.map(child => child.textContent).join(''); }
    set textContent(text) { this._text = text; this.children = []; }
    addEventListener(name, fn) { this.listeners[name] = fn; }
    click() { this.listeners.click?.(new Event('click', {cancelable: true})); }
    append(child) { this.children.push(child); }
    replaceChildren() { this.children = []; this._text = ''; }
    showModal() { this.open = true; }
    close() { this.open = false; this.listeners.close?.(); }
    focus() { this.focused = true; }
    setAttribute(name, value) { this[name] = value; }
    dispatchEvent(event) { this.listeners[event.type]?.(event); }
    set innerHTML(value) { throw new Error('Untrusted HTML insertion'); }
}
const elements = {};
for (const name of ['picker', 'path', 'list', 'current', 'message', 'select', 'open', 'close', 'home', 'create', 'create-form', 'name', 'create-confirm', 'create-cancel']) {
    elements[`[data-folder-${name}]`] = new Element();
}
const picker = elements['[data-folder-picker]'];
picker.querySelector = selector => elements[selector];
picker.dataset = {ajax: '/wp-admin/admin-ajax.php', nonce: 'trusted', action: 'joup_license_browse_folders'};
const display = elements['[data-folder-path]'];
display.dataset.home = '/var/www/';
display.textContent = '/var/www/html/uploads';
const requests = [];
let fail = false;
const context = {
    AbortController, URLSearchParams, Event,
    document: {querySelector: selector => elements[selector], createElement: tag => new Element(tag), createTextNode: text => ({textContent: text})},
    fetch: async (url, options) => {
        const path = options.body.get('path').replace(/\/$/, '') || '/';
        const operation = options.body.get('operation');
        const name = options.body.get('name');
        requests.push({url, path, operation, name, nonce: options.body.get('nonce'), credentials: options.credentials});
        if (fail) return {ok: false, json: async () => ({success: false, data: {message: 'Folder unavailable'}})};
        const parent = path === '/' ? null : path.slice(0, path.lastIndexOf('/')) || '/';
        const folders = [{name: '<unsafe folder name>', path: (path === '/' ? '' : path) + '/keys'}];
        const created = operation === 'create' ? (path === '/' ? '' : path) + '/' + name : null;
        if (created) folders.push({name, path: created});
        return {ok: true, json: async () => ({success: true, data: {path, parent, folders, ...(created ? {created_path: created} : {})}})};
    }
};
const tick = () => new Promise(resolve => setImmediate(resolve));
const links = () => elements['[data-folder-list]'].children.map(row => row.children[0]);
const crumbs = () => elements['[data-folder-current]'].children.filter(node => node.tagName === 'a');
(async () => {
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../plugin/assets/js/folder-picker.js'), 'utf8'), context);
    elements['[data-folder-open]'].click();
    await tick();
    assert.equal(requests[0].path, '/var/www/html/uploads');
    assert.equal(requests[0].nonce, 'trusted');
    assert.equal(requests[0].credentials, 'same-origin');
    assert.deepEqual(crumbs().map(link => link.textContent), ['/var/www', 'html', 'uploads'], 'The home folder is one breadcrumb');
    assert.equal(elements['[data-folder-current]'].textContent, '/var/www/html/uploads');
    assert.equal(links()[0].textContent, '..');
    assert.equal(links()[1].textContent, '<unsafe folder name>');
    links()[1].click();
    await tick();
    assert.equal(requests.at(-1).path, '/var/www/html/uploads/keys');
    crumbs()[0].click();
    await tick();
    assert.equal(requests.at(-1).path, '/var/www');
    assert.deepEqual(crumbs().map(link => link.textContent), ['/var/www']);
    elements['[data-folder-select]'].click();
    await tick();
    assert.equal(display.textContent, '/var/www');
    assert.equal(requests.at(-1).operation, 'select');
    assert.equal(picker.open, false);
    elements['[data-folder-open]'].click();
    await tick();
    links()[0].click();
    await tick();
    assert.equal(requests.at(-1).path, '/var');
    elements['[data-folder-create]'].click();
    elements['[data-folder-name]'].value = 'New Keys';
    elements['[data-folder-create-form]'].dispatchEvent(new Event('submit', {cancelable: true}));
    await tick();
    assert.equal(requests.at(-1).operation, 'create');
    assert.equal(requests.at(-1).path, '/var');
    assert.equal(links().at(-1).textContent, 'New Keys');
    assert.equal(links().at(-1).focused, true);
    const previousEntries = [...elements['[data-folder-list]'].children];
    fail = true;
    elements['[data-folder-create]'].click();
    elements['[data-folder-name]'].value = 'Already Exists';
    elements['[data-folder-create-form]'].dispatchEvent(new Event('submit', {cancelable: true}));
    await tick();
    assert.deepEqual(elements['[data-folder-list]'].children, previousEntries);
    assert.equal(elements['[data-folder-select]'].disabled, false);
    elements['[data-folder-create-cancel]'].click();
    fail = false;
    links()[1].click();
    await tick();
    assert.equal(requests.at(-1).path, '/var/keys', 'Links still navigate after creation fails');
    display.textContent = '/other/folder';
    elements['[data-folder-open]'].click();
    await tick();
    assert.deepEqual(crumbs().map(link => link.textContent), ['/', 'other', 'folder']);
    crumbs()[1].click();
    await tick();
    assert.equal(requests.at(-1).path, '/other');
    fail = true;
    elements['[data-folder-select]'].click();
    await tick();
    assert.equal(display.textContent, '/other/folder');
    assert.equal(picker.open, true);
    assert.equal(elements['[data-folder-message]'].textContent, 'Folder unavailable');
    elements['[data-folder-close]'].click();
    elements['[data-folder-open]'].click();
    await tick();
    assert.equal(elements['[data-folder-select]'].disabled, true);
    console.log('PASS: Folder links, grouped-home breadcrumbs, parent navigation, safe text, immediate saving and failure recovery');
})().catch(error => { console.error(error); process.exitCode = 1; });
