<?php
declare(strict_types=1);

/**
 * Technical specs accordion (JS-P5-T23, plan 05/04 §2.4).
 * Groups come from the phase-3 attribute mapping; empty rows and
 * empty groups are dropped here too, values are plain text (HTML
 * in a spec value never executes). Caller omits the tab entirely
 * when no group survives.
 *
 * @param array{spec_groups:list<array{title:string,
 *   rows:list<array{label:string,value:string}>}>} $args
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}
$jaam_groups = [];
foreach ((array) ($args['spec_groups'] ?? []) as $jaam_group) {
    $jaam_rows = [];
    foreach ((array) ($jaam_group['rows'] ?? []) as $jaam_row) {
        $jaam_label = trim((string) ($jaam_row['label'] ?? ''));
        $jaam_value = trim((string) ($jaam_row['value'] ?? ''));
        if ('' !== $jaam_label && '' !== $jaam_value) {
            $jaam_rows[] = ['label' => $jaam_label, 'value' => $jaam_value];
        }
    }
    if ([] !== $jaam_rows) {
        $jaam_groups[] = ['title' => trim((string) ($jaam_group['title'] ?? '')),
            'rows' => $jaam_rows];
    }
}
if ([] === $jaam_groups) {
    return;
}
?>
<div class="single-product__specs">
    <?php foreach ($jaam_groups as $jaam_i => $jaam_group) : ?>
        <details <?php echo 0 === $jaam_i ? 'open' : ''; ?>>
            <summary><?php echo esc_html('' !== $jaam_group['title']
                ? $jaam_group['title'] : __('مشخصات فنی', 'jaamstore')); ?></summary>
            <table>
                <tbody>
                <?php foreach ($jaam_group['rows'] as $jaam_row) : ?>
                    <tr>
                        <th scope="row"><?php echo esc_html($jaam_row['label']); ?></th>
                        <td><?php echo esc_html($jaam_row['value']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </details>
    <?php endforeach; ?>
</div>
