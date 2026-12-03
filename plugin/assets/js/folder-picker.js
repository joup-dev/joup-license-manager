/**
 * Browse and create server folders; save the setting when Select Folder is chosen.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
(() => {
    'use strict';
    const dialog = document.querySelector('[data-folder-picker]');
    const folderPath = document.querySelector('[data-folder-path]');
    if (!dialog || !folderPath) return;
    const home = folderPath.dataset.home || '';
    const list = dialog.querySelector('[data-folder-list]');
    const current = dialog.querySelector('[data-folder-current]');
    const message = dialog.querySelector('[data-folder-message]');
    const create = dialog.querySelector('[data-folder-create]');
    const createForm = dialog.querySelector('[data-folder-create-form]');
    const name = dialog.querySelector('[data-folder-name]');
    const confirm = dialog.querySelector('[data-folder-create-confirm]');
    const select = dialog.querySelector('[data-folder-select]');
    let location = '';
    let request = null;
    let saving = false;
    let loading = false;

    async function browse(path, folderName = null) {
        if (request) request.abort();
        const controller = new AbortController();
        request = controller;
        loading = true;
        list.setAttribute('aria-busy', 'true');
        select.disabled = true;
        create.disabled = true;
        confirm.disabled = true;
        message.textContent = folderName === null ? 'Loading folders…' : 'Creating folder…';
        if (folderName === null) list.replaceChildren();
        try {
            const response = await fetch(dialog.dataset.ajax, {
                method: 'POST', credentials: 'same-origin', signal: controller.signal,
                body: new URLSearchParams({action: dialog.dataset.action, nonce: dialog.dataset.nonce, path, operation: folderName === null ? 'list' : 'create', ...(folderName === null ? {} : {name: folderName})})
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.data?.message || 'Could not load folders.');
            if (controller.signal.aborted) return;
            location = result.data.path;
            renderCurrentFolder(location);
            create.disabled = false;
            confirm.disabled = false;
            select.disabled = false;
            message.textContent = result.data.folders.length ? '' : 'No readable subfolders.';
            if (folderName !== null) list.replaceChildren();
            const folders = result.data.parent ? [{name: '..', path: result.data.parent}, ...result.data.folders] : result.data.folders;
            let createdLink = null;
            for (const folder of folders) {
                const item = document.createElement('li');
                const link = folderLink(folder.name, folder.path);
                item.append(link);
                list.append(item);
                if (folder.path === result.data.created_path) createdLink = link;
            }
            if (result.data.created_path) {
                createForm.hidden = true;
                name.value = '';
                if (createdLink) createdLink.focus();
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                message.textContent = error.message || 'Could not load folders.';
                create.disabled = !location;
                confirm.disabled = false;
                if (folderName !== null && location) {
                    select.disabled = false;
                }
            }
        } finally {
            if (request === controller) { loading = false; list.setAttribute('aria-busy', 'false'); }
        }
    }

    // Use real links for keyboard access; folder names are always inserted as text.
    function folderLink(label, path) {
        const link = document.createElement('a');
        link.href = '#';
        link.className = 'joup-folder-link';
        link.textContent = label;
        link.addEventListener('click', event => {
            event.preventDefault();
            if (!saving && !loading) browse(path);
        });
        return link;
    }

    // Treat the home prefix as one destination, then link each remaining path segment.
    function renderCurrentFolder(path) {
        const normalized = path.replace(/\\/g, '/');
        const homeBase = home.replace(/\\/g, '/').replace(/\/$/, '');
        const windows = /^[A-Za-z]:\//.test(normalized);
        const comparable = windows ? normalized.toLowerCase() : normalized;
        const comparableHome = windows ? homeBase.toLowerCase() : homeBase;
        let base;
        if (homeBase && (comparable === comparableHome || comparable.startsWith(comparableHome + '/'))) {
            base = normalized.slice(0, homeBase.length);
        } else if (normalized.startsWith('//')) {
            base = '//' + normalized.slice(2).split('/').slice(0, 2).join('/');
        } else {
            base = windows ? normalized.slice(0, 3) : '/';
        }
        current.replaceChildren();
        current.append(folderLink(base, base));
        let accumulated = base;
        for (const part of normalized.slice(base.length).split('/').filter(Boolean)) {
            if (!accumulated.endsWith('/')) { current.append(document.createTextNode('/')); }
            accumulated = accumulated.replace(/\/$/, '') + '/' + part;
            current.append(folderLink(part, accumulated));
        }
    }

    document.querySelector('[data-folder-open]').addEventListener('click', () => {
        createForm.hidden = true;
        dialog.showModal();
        const path = folderPath.textContent.trim();
        browse(path && !/^(?:\/|[A-Za-z]:[\\/]|\\\\)/.test(path) ? home + path : path);
    });
    dialog.querySelector('[data-folder-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => { if (request) request.abort(); });
    dialog.querySelector('[data-folder-home]').addEventListener('click', () => browse(home));
    create.addEventListener('click', () => { createForm.hidden = false; name.focus(); });
    dialog.querySelector('[data-folder-create-cancel]').addEventListener('click', () => { createForm.hidden = true; });
    createForm.addEventListener('submit', event => {
        event.preventDefault();
        const folderName = name.value.trim();
        if (folderName && location) browse(location, folderName);
    });
    dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    select.addEventListener('click', async () => {
        if (saving || !location) return;
        saving = true;
        const target = location;
        const homeButton = dialog.querySelector('[data-folder-home]');
        const closeButton = dialog.querySelector('[data-folder-close]');
        for (const control of [select, create, homeButton, closeButton]) control.disabled = true;
        createForm.hidden = true;
        message.textContent = 'Saving Private Folder…';
        try {
            const response = await fetch(dialog.dataset.ajax, {
                method: 'POST', credentials: 'same-origin',
                body: new URLSearchParams({action: dialog.dataset.action, nonce: dialog.dataset.nonce, path: target, operation: 'select'})
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.data?.message || 'Could not save Private Folder.');
            const path = result.data.path;
            folderPath.textContent = path;
            const access = document.querySelector('[data-folder-access]');
            if (access) {
                access.hidden = false;
                access.textContent = '✓';
                access.style.color = '#008a20';
                access.setAttribute('aria-label', 'Folder is accessible and writable');
            }
            const accessError = document.querySelector('[data-folder-access-error]');
            if (accessError) accessError.textContent = '';
            const saved = document.querySelector('[data-folder-saved]');
            if (saved) saved.textContent = 'Private Folder saved.';
            dialog.close();
        } catch (error) {
            message.textContent = error.message || 'Could not save Private Folder.';
        } finally {
            saving = false;
            for (const control of [select, create, homeButton, closeButton]) control.disabled = false;
        }
    });
})();
