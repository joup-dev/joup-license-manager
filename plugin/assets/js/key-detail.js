/**
 * Retrieve private PEM only after an explicit reveal; hiding clears it from the page.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
(() => {
    'use strict';
    const view = document.querySelector('[data-private-key-view]');
    if (!view) return;
    const output = view.querySelector('[data-private-key-output]');
    const reveal = view.querySelector('[data-private-key-reveal]');
    const hide = document.querySelector('[data-private-key-hide]');
    const message = document.querySelector('[data-private-key-message]');
    let request = null;
    reveal.addEventListener('click', async () => {
        const controller = new AbortController();
        request = controller;
        reveal.disabled = true;
        message.textContent = 'Loading private key…';
        try {
            const response = await fetch(view.dataset.ajax, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                body: new URLSearchParams({action: view.dataset.action, nonce: view.dataset.nonce, signing_key_id: view.dataset.keyId})
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.data?.message || 'Could not load the private key.');
            if (controller.signal.aborted) return;
            output.value = result.data.private_key;
            reveal.hidden = true;
            hide.hidden = false;
            message.textContent = '';
        } catch (error) { if (error.name !== 'AbortError') message.textContent = error.message || 'Could not load the private key.'; }
        finally { reveal.disabled = false; }
    });
    function conceal() { if (request) request.abort(); output.value = ''; reveal.hidden = false; hide.hidden = true; }
    hide.addEventListener('click', conceal);
    window.addEventListener('pagehide', conceal);
})();
