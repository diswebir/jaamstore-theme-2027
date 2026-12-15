<?php
namespace JaamStore\UI;

use JaamStore\Catalog\Normalizer;

final class Money
{
    /** Pass 'toman' only for amounts already converted by the catalog index. */
    public static function html(int|float|string $amount, string $unit = 'store'): string
    {
        if (!is_numeric($amount)) return '';
        $value = $unit === 'toman' ? (float) $amount : Normalizer::toman($amount);
        return '<bdi class="jaam-amount">' . Normalizer::fa(number_format($value, 0, '', '٬')) .
            '</bdi> <small>تومان</small>';
    }
}
