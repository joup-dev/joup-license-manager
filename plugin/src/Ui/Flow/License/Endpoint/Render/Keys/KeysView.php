<?php

/**
 * Render the KeysView administration view without WordPress dependencies.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Keys;

use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use function JOUP\LicenseIssuer\Shared\Html\esc_html;
use function JOUP\LicenseIssuer\Shared\Html\esc_attr;

/** Render one focused administration view with adapter-provided URLs and nonce fields. */
final class KeysView {
    /** Receive trusted destinations and nonce callbacks from the main renderer. */
    public function __construct(private readonly string $settingsAction, private readonly \Closure $settingsFields, private readonly array $keys, private readonly array $folder) {}
    /** Output escaped view content; private keys are never redisplayed. */
    public function handleRenderOutput(array $products): void {
        ?>
        <h2>Private Folder</h2>
        <?php $path = $this->folder['path'] ?? ''; $home = $this->folder['home'] ?? ''; ?>
            <p>
                <span data-folder-path data-home="<?php echo esc_attr($home); ?>" id="joup-private-folder" class="code" style="display: inline-block; background: #fff; border: 1px solid #8c8f94; border-radius: 4px; padding: 6px 8px; overflow-wrap: anywhere;"><?php echo esc_html($path); ?></span>
                <button type="button" class="button" data-folder-open>Browse…</button>
                <span data-folder-access <?php echo ($this->folder['writable'] ?? null) === null ? 'hidden' : ''; ?> style="color:<?php echo ($this->folder['writable'] ?? false) ? '#008a20' : '#d63638'; ?>" role="img" aria-label="<?php echo ($this->folder['writable'] ?? false) ? 'Folder is accessible and writable' : 'Folder is not accessible or writable'; ?>"><?php echo ($this->folder['writable'] ?? false) ? '✓' : '✕'; ?></span>
                <span data-folder-access-error><?php echo esc_html($this->folder['error'] ?? ''); ?></span>
            </p>
            <p class="description">Private Folder stores key files and defaults to wp-content/uploads/joup-licenses/. Choose Browse to select or create a folder. Select Folder saves your choice immediately.</p>
            <p data-folder-saved role="status"></p>
        <dialog class="joup-folder-picker" data-folder-picker data-ajax="<?php echo esc_attr($this->folder['ajax'] ?? ''); ?>" data-nonce="<?php echo esc_attr($this->folder['nonce'] ?? ''); ?>" data-action="<?php echo esc_attr(Request::FOLDER_ACTION); ?>" aria-labelledby="joup-folder-picker-title" style="width: min(640px, 90vw); max-height: 80vh;">
            <h2 id="joup-folder-picker-title">Choose Server Folder</h2>
            <p><button type="button" class="button" data-folder-home>Home</button> <button type="button" class="button" data-folder-create disabled>Create Folder</button></p>
            <p>Current Folder: <code data-folder-current style="overflow-wrap: anywhere;"></code></p>
            <p role="status" data-folder-message></p>
            <p id="joup-folder-contents-label">Subfolders</p>
            <ul id="joup-folder-contents" data-folder-list class="joup-folder-contents" aria-labelledby="joup-folder-contents-label"></ul>
            <form data-folder-create-form hidden>
                <p><label for="joup-folder-name">Folder Name</label> <input id="joup-folder-name" data-folder-name maxlength="255" required>
                <button class="button" type="submit" data-folder-create-confirm>Create</button> <button class="button" type="button" data-folder-create-cancel>Cancel</button></p>
            </form>
            <p><button type="button" class="button button-primary" data-folder-select>Select Folder</button> <button type="button" class="button" data-folder-close>Cancel</button></p>
            <p class="description">Select Folder saves the Current Folder. Cancel closes without saving.</p>
        </dialog>
        <h2>Product Key Assignments</h2>
        <table class="widefat striped"><thead><tr><th>Product</th><th>Signing Key</th></tr></thead><tbody>
            <?php foreach ($products as $product): ?>
                <tr><td><?php echo esc_html($product['name'] . ' — ' . $product['edition']); ?></td><td>
                    <form method="post" action="<?php echo esc_attr($this->settingsAction); ?>">
                        <?php ($this->settingsFields)(); ?>
                        <input type="hidden" name="<?php echo esc_attr(Request::PROFILE); ?>" value="<?php echo esc_attr($product['id'] . '|' . $product['edition']); ?>">
                        <select name="<?php echo esc_attr(Request::KEY_ID); ?>" aria-label="<?php echo esc_attr($product['name'] . ' Signing Key'); ?>" required>
                            <?php foreach ($this->keys as $key): ?><option value="<?php echo esc_attr($key['id']); ?>" <?php echo $key['id'] === $product['signing_key_id'] ? 'selected' : ''; ?>><?php echo esc_html($key['name']); ?></option><?php endforeach; ?>
                        </select>
                        <button class="button" name="<?php echo esc_attr(Request::ASSIGN_KEY); ?>" value="1">Assign</button>
                    </form>
                </td></tr>
            <?php endforeach; ?>
        </tbody></table>
        <h2>Keys</h2>
        <p><a class="button button-primary" href="<?php echo esc_attr(Request::url($this->settingsAction, 'keys', 'create')); ?>">Create Key Pair</a></p>
        <p>Products select a named signing key. Multiple products can share the same pair. Existing keys are kept unchanged so previously issued licenses still verify.</p>
        <table class="widefat striped"><thead><tr><th>Name</th><th>Private Key File</th><th>Details</th><th>Actions</th></tr></thead><tbody>
            <?php foreach ($this->keys as $key): ?>
                <?php $used = array_filter($products, static fn(array $product): bool => $product['signing_key_id'] === $key['id']); ?>
                <tr><td><a href="<?php echo esc_attr(Request::url($this->settingsAction, 'keys', 'detail', 1, '', $key['id'])); ?>"><?php echo esc_html($key['name']); ?></a></td><td><?php echo esc_html($key['private_key_path']); ?></td>
                    <td><a href="<?php echo esc_attr(Request::url($this->settingsAction, 'keys', 'detail', 1, '', $key['id'])); ?>">View Details</a></td>
                    <td><form method="post" action="<?php echo esc_attr($this->settingsAction); ?>" onsubmit="return confirm('Delete this key pair and its private key file?');">
                        <?php ($this->settingsFields)(); ?>
                        <input type="hidden" name="<?php echo esc_attr(Request::KEY_ID); ?>" value="<?php echo esc_attr($key['id']); ?>">
                        <button class="button" name="<?php echo esc_attr(Request::DELETE_KEY); ?>" value="1" <?php echo $used ? 'disabled title="Assign a different key to its products first."' : ''; ?>>Delete</button>
                    </form></td></tr>
            <?php endforeach; ?>
        </tbody></table>

        <?php
    }

}
