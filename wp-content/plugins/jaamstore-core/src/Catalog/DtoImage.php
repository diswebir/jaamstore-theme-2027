<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/** ImageDTO — governing shape 00/04 §4. */
final class DtoImage
{
    public function __construct(
        public readonly string $src,
        public readonly string $srcset = '',
        public readonly string $alt = '',
        public readonly bool $isFallback = false,
    ) {
    }

    /** @param array<string,mixed>|null $row */
    public static function fromRow(?array $row, string $fallbackAlt = ''): self
    {
        $src = is_array($row) ? trim((string) ($row['src'] ?? '')) : '';
        if ('' === $src) {
            return new self('', '', $fallbackAlt, true);
        }
        return new self(
            $src,
            (string) ($row['srcset'] ?? ''),
            (string) ($row['alt'] ?? $fallbackAlt),
            (bool) ($row['is_fallback'] ?? false)
        );
    }

    /** @return array{src:string,srcset:string,alt:string,is_fallback:bool} */
    public function toArray(): array
    {
        return ['src' => $this->src, 'srcset' => $this->srcset,
            'alt' => $this->alt, 'is_fallback' => $this->isFallback];
    }
}
