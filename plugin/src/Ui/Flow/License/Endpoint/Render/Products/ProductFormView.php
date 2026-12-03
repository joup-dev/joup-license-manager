<?php

/**
 * Render the ProductFormView administration view without WordPress dependencies.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Products;

use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use function JOUP\LicenseIssuer\Shared\Html\esc_html;
use function JOUP\LicenseIssuer\Shared\Html\esc_attr;

/** Render one focused administration view with adapter-provided URLs and nonce fields. */
final class ProductFormView {
    /** Receive trusted destinations and nonce callbacks from the main renderer. */
    public function __construct(private readonly string $settingsAction, private readonly \Closure $settingsFields) {}
    /** Output escaped view content; private keys are never redisplayed. */
    public function handleRenderOutput(array $product, string $original): void {
        ?>
        <h2><?php echo $original === '' ? 'Create Product' : 'Edit Product'; ?></h2>
        <form method="post" action="<?php echo esc_attr(Request::url($this->settingsAction, 'products', 'create')); ?>">
            <?php ($this->settingsFields)(); ?>
            <input type="hidden" name="<?php echo esc_attr(Request::PRODUCT_ORIGINAL); ?>" value="<?php echo esc_attr($original); ?>">
            <?php $this->productFields($product, '0'); ?>
            <p><button class="button button-primary" name="<?php echo esc_attr(Request::SAVE_PRODUCTS); ?>" value="1">Save Product</button>
            <a class="button" href="<?php echo esc_attr(Request::url($this->settingsAction, 'products')); ?>">Cancel</a></p>
        </form>
        <?php
    }
    /**
     * @param array<string,mixed> $product One saved or template profile.
     * @param string $index Row identifier, or template placeholder replaced by the client script.
     * @return void Product controls; private key contents are never rendered.
     */
    private function productFields(array $product, string $index): void {
        $prefix = LicenseIssuerSettings::OPTION . '[products][' . $index . ']';
        ?>
        <fieldset data-product><legend><strong>Product Edition</strong></legend>
            <table class="form-table" role="presentation"><tbody>
                <?php foreach (['id' => 'Product ID', 'name' => 'Product Name', 'description' => 'Description', 'mode' => 'License Mode', 'edition' => 'Edition', 'version_min' => 'Minimum Version (>=)', 'version_max' => 'Maximum Version (<)', 'period_days' => 'License Period (days)'] as $key => $label): ?>
                    <?php $id = 'joup-product-' . $index . '-' . $key; ?>
                    <tr><th scope="row"><label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label></th><td>
                        <?php if ($key === 'mode'): ?>
                            <?php $choices = ['version_locked' => 'Version Locked', 'time_locked' => 'Time Locked', 'version_time_locked' => 'Version and Time Locked']; ?>
                            <select id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($prefix . '[' . $key . ']'); ?>">
                                <?php foreach ($choices as $value => $text): ?>
                                    <option value="<?php echo esc_attr((string) $value); ?>" <?php echo ($product[$key] ?? 'time_locked') === (string) $value ? 'selected' : ''; ?>><?php echo esc_html($text); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php elseif ($key === 'description'): ?>
                            <textarea id="<?php echo esc_attr($id); ?>" class="large-text" rows="3" maxlength="10000" name="<?php echo esc_attr($prefix . '[' . $key . ']'); ?>"><?php echo esc_html($this->value($product, $key)); ?></textarea>
                        <?php else: ?>
                            <input id="<?php echo esc_attr($id); ?>" class="regular-text" type="<?php echo $key === 'period_days' ? 'number' : 'text'; ?>" name="<?php echo esc_attr($prefix . '[' . $key . ']'); ?>" value="<?php echo esc_attr($this->value($product, $key)); ?>" <?php echo in_array($key, ['id', 'name', 'edition', 'period_days'], true) ? 'required' : ''; ?> <?php echo $key === 'period_days' ? 'min="1" max="3650" step="1"' : ''; ?>>
                        <?php endif; ?>
                        <?php if ($key === 'mode'): ?><p class="description">Version Locked licenses never expire. Time Locked licenses allow any version until expiry; leave version limits blank. Version and Time Locked licenses require both the version and date limits to pass.</p><?php endif; ?>
                        <?php if ($key === 'id'): ?><p class="description">Product ID is the stable identifier used by the customer plugin. Product ID and Edition together must be unique.</p><?php endif; ?>
                        <?php if ($key === 'version_max'): ?><p class="description">The license range includes Minimum Version but excludes Maximum Version. Leave either blank for no limit. For example, to license all 3.x.x versions, enter 3.0.0 as the minimum and 4.0.0 as the maximum.</p><?php endif; ?>
                        <?php if ($key === 'period_days'): ?><p class="description">License Period (days) sets the duration for time-limited licenses. Version Locked licenses do not expire and ignore this value.</p><?php endif; ?>
                    </td></tr>
                <?php endforeach; ?>
            </tbody></table>
        </fieldset>
        <?php
    }

    /**
     * @param array<string,mixed> $input Form or product values.
     * @param string $key Control name.
     * @return string Text or integer suitable for escaping in a control.
     */
    private function value(array $input, string $key): string {
        $value = $input[$key] ?? '';
        return is_string($value) || is_int($value) ? (string) $value : '';
    }
}
