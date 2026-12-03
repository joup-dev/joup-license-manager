<?php

/**
 * Render the KeyFormView administration view without WordPress dependencies.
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
final class KeyFormView {
    /** Receive trusted destinations and nonce callbacks from the main renderer. */
    public function __construct(private readonly string $settingsAction, private readonly \Closure $settingsFields) {}
    /** Output escaped view content; private keys are never redisplayed. */
    public function handleRenderOutput(): void {
        ?>
        <h2>Create Key Pair</h2>
        <form method="post" action="<?php echo esc_attr($this->settingsAction); ?>">
            <?php ($this->settingsFields)(); ?>
            <table class="form-table" role="presentation"><tbody>
                <tr><th><label for="joup-key-name">Name</label></th><td><input id="joup-key-name" class="regular-text" name="signing_key[name]" maxlength="255" required></td></tr>
                <tr><th><label for="joup-key-private">Private Key</label></th><td><textarea id="joup-key-private" class="large-text code" rows="15" name="signing_key[private_key]" autocomplete="off" spellcheck="false"></textarea>
                    <p class="description">Private Key accepts an existing RSA PEM. Save Key Pair derives its public key and saves the pair. Generate Key Pair creates and saves a new random pair instead.</p></td></tr>
            </tbody></table>
            <p class="description">Private keys are saved only in randomly named PHP-protected files in Private Folder. The database stores the public key and absolute file path. Changing Private Folder affects new files only.</p>
            <p><button class="button button-primary" name="<?php echo esc_attr(Request::SAVE_KEY); ?>" value="1">Save Key Pair</button>
                <button class="button" name="<?php echo esc_attr(Request::GENERATE_KEY); ?>" value="1">Generate Key Pair</button></p>
            <p><a class="button" href="<?php echo esc_attr(Request::url($this->settingsAction, 'keys')); ?>">Cancel</a></p>
        </form>

        <?php
    }

}
