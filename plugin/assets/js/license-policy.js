/**
 * Display the selected product's policy and calculated expiry without editable overrides.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
(() => {
    'use strict';
    const form = document.querySelector('[data-license-policy-form]');
    if (!form) return;
    const profile = form.querySelector('[name="profile"]');
    const starts = form.querySelector('[name="starts"]');
    function update() {
        const product = profile.selectedOptions[0];
        if (!product) return;
        const timed = product.dataset.mode !== 'version_locked';
        const versioned = product.dataset.mode !== 'time_locked';
        form.querySelector('[data-license-mode]').textContent = product.dataset.modeLabel;
        form.querySelector('[data-license-version-row]').hidden = !versioned;
        form.querySelector('[data-license-period-row]').hidden = !timed;
        form.querySelector('[data-license-expiry-row]').hidden = !timed;
        form.querySelector('[data-license-versions]').textContent = (product.dataset.min ? '>= ' + product.dataset.min : 'No minimum') + ' and ' + (product.dataset.max ? '< ' + product.dataset.max : 'no maximum');
        form.querySelector('[data-license-period]').textContent = product.dataset.days + ' days';
        const date = new Date((starts.value || form.dataset.today) + 'T00:00:00Z');
        const valid = !Number.isNaN(date.getTime());
        if (valid) date.setUTCDate(date.getUTCDate() + Number(product.dataset.days) - 1);
        form.querySelector('[data-license-expiry]').textContent = valid ? date.toISOString().slice(0, 10) + ' (UTC)' : 'Enter a valid Start Date.';
    }
    profile.addEventListener('change', update);
    starts.addEventListener('input', update);
    update();
})();
