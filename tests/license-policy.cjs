/**
 * Check that product policy controls expiry display and applicable fields.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
class Field {
    constructor() { this.listeners = {}; this.value = ''; this.hidden = false; }
    addEventListener(name, fn) { this.listeners[name] = fn; }
}
const fields = {};
for (const selector of ['[name="profile"]', '[name="starts"]', '[data-license-mode]', '[data-license-version-row]', '[data-license-period-row]', '[data-license-expiry-row]', '[data-license-versions]', '[data-license-period]', '[data-license-expiry]']) fields[selector] = new Field();
const profile = fields['[name="profile"]'];
const product = {dataset: {mode: 'time_locked', modeLabel: 'Time Locked', days: '365', min: '', max: ''}};
profile.selectedOptions = [product];
const form = {dataset: {today: '2027-01-01'}, querySelector: name => fields[name]};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../plugin/assets/js/license-policy.js'),'utf8'), {document: {querySelector: () => form}});
assert.equal(fields['[data-license-expiry]'].textContent, '2027-12-31 (UTC)');
assert.equal(fields['[data-license-version-row]'].hidden, true);
assert.equal(fields['[data-license-period-row]'].hidden, false);
fields['[name="starts"]'].value = '2028-02-29';
fields['[name="starts"]'].listeners.input();
assert.equal(fields['[data-license-expiry]'].textContent, '2029-02-27 (UTC)');
product.dataset.mode = 'version_locked';
product.dataset.modeLabel = 'Version Locked';
product.dataset.min = '3.0.0';
product.dataset.max = '4.0.0';
profile.listeners.change();
assert.equal(fields['[data-license-period-row]'].hidden, true);
assert.equal(fields['[data-license-expiry-row]'].hidden, true);
assert.equal(fields['[data-license-version-row]'].hidden, false);
assert.equal(fields['[data-license-versions]'].textContent, '>= 3.0.0 and < 4.0.0');
product.dataset.mode = 'version_time_locked';
profile.listeners.change();
assert.equal(fields['[data-license-period-row]'].hidden, false);
assert.equal(fields['[data-license-version-row]'].hidden, false);
console.log('PASS: Time, version-only and combined policies show correct fields and UTC expiry');
