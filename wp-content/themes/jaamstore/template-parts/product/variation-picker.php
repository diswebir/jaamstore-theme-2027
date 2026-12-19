<?php
declare(strict_types=1);

/**
 * Variation option groups (JS-P5-T21, plan 05/04 §2.2).
 * Options are real links (?attribute_*=value) so selection works
 * without JS and the state is server-rendered; variation-picker.js
 * intercepts and mirrors the same state machine. Incompatible
 * options render as non-clickable spans, unavailable options stay
 * clickable with an explicit label. Colour capsules are just the
 * colour attribute group rendered as capsules (text label always
 * present, never colour-only).
 *
 * @param array{groups:list<array{key:string,label:string,
 *   options:list<array{value:string,label:string}>}>,
 *   selection:array<string,string>,
 *   option_states:array<string,array<string,string>>,
 *   permalink:string} $args
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}
$jaam_groups = (array) ($args['groups'] ?? []);
$jaam_selection = (array) ($args['selection'] ?? []);
$jaam_states = (array) ($args['option_states'] ?? []);
$jaam_permalink = (string) ($args['permalink'] ?? '');
foreach ($jaam_groups as $jaam_group) :
    $jaam_key = (string) $jaam_group['key'];
    ?>
    <fieldset class="single-product__group" data-jaam-group="<?php echo esc_attr($jaam_key); ?>">
        <legend><?php echo esc_html((string) $jaam_group['label']); ?></legend>
        <div class="single-product__options">
            <?php foreach ((array) $jaam_group['options'] as $jaam_option) :
                $jaam_value = (string) $jaam_option['value'];
                $jaam_state = (string) ($jaam_states[$jaam_key][$jaam_value] ?? 'available');
                $jaam_query = $jaam_selection;
                if (($jaam_selection[$jaam_key] ?? null) === $jaam_value) {
                    unset($jaam_query[$jaam_key]);
                } else {
                    $jaam_query[$jaam_key] = $jaam_value;
                }
                $jaam_params = [];
                foreach ($jaam_query as $jaam_qk => $jaam_qv) {
                    $jaam_params['attribute_' . $jaam_qk] = $jaam_qv;
                }
                $jaam_href = '' !== $jaam_permalink
                    ? add_query_arg($jaam_params, $jaam_permalink) : '#';
                $jaam_class = 'single-product__option is-' . $jaam_state
                    . ('selected' === $jaam_state ? ' is-selected' : '');
                if ('incompatible' === $jaam_state) : ?>
                    <span class="<?php echo esc_attr($jaam_class); ?>" data-jaam-option
                          data-group="<?php echo esc_attr($jaam_key); ?>"
                          data-value="<?php echo esc_attr($jaam_value); ?>"
                          data-state="incompatible" aria-disabled="true">
                        <?php echo esc_html((string) $jaam_option['label']); ?>
                        <small><?php echo esc_html__('ناسازگار', 'jaamstore'); ?></small>
                    </span>
                <?php else : ?>
                    <a class="<?php echo esc_attr($jaam_class); ?>" data-jaam-option
                       data-group="<?php echo esc_attr($jaam_key); ?>"
                       data-value="<?php echo esc_attr($jaam_value); ?>"
                       data-state="<?php echo esc_attr($jaam_state); ?>"
                       href="<?php echo esc_url($jaam_href); ?>"
                       <?php echo 'selected' === $jaam_state ? 'aria-current="true"' : ''; ?>>
                        <?php echo esc_html((string) $jaam_option['label']); ?>
                        <?php if ('unavailable' === $jaam_state) : ?>
                            <small><?php echo esc_html__('ناموجود', 'jaamstore'); ?></small>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </fieldset>
<?php endforeach; ?>
<p class="single-product__message" data-jaam-variation-message role="status" aria-live="polite"></p>
