<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/** BadgeDTO — governing shape 00/04 §4. */
final class DtoBadge
{
    /** @var array<string,array{0:string,1:string}> key => [label, tone] */
    private const MAP = [
        'sale' => ['فروش ویژه', 'sale'],
        'new' => ['جدید', 'info'],
        'bestseller' => ['پرفروش', 'info'],
        'inquiry' => ['استعلام قیمت', 'warning'],
        'out_of_stock' => ['ناموجود', 'muted'],
    ];

    public readonly string $label;
    public readonly string $tone;

    /** @param 'sale'|'new'|'bestseller'|'inquiry'|'out_of_stock' $key */
    public function __construct(public readonly string $key, ?string $label = null)
    {
        [$defaultLabel, $tone] = self::MAP[$key] ?? [$key, 'muted'];
        $this->label = null !== $label && '' !== $label ? $label : $defaultLabel;
        $this->tone = $tone;
    }

    /** @return array{key:string,label:string,tone:string} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'tone' => $this->tone];
    }
}
