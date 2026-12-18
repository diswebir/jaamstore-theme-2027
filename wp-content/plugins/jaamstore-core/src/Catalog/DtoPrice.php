<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * PriceDTO — governing shape 00/04 §4. Money is integer Toman.
 * Invariants enforced here, not by callers: is_inquiry=true
 * exactly when price_toman is null; on_sale only when both
 * prices are non-null and regular > price. An inquiry product
 * therefore can never leak a stored Woo price through this DTO.
 */
final class DtoPrice
{
    public readonly ?int $priceToman;
    public readonly ?int $regularPriceToman;
    public readonly bool $onSale;
    public readonly bool $isInquiry;

    public function __construct(?int $priceToman, ?int $regularPriceToman, bool $isInquiry = false)
    {
        // Inquiry (or a missing/non-positive price) nulls both
        // numbers; 0 is never a stand-in for unknown.
        if ($isInquiry || null === $priceToman || $priceToman <= 0) {
            $this->priceToman = null;
            $this->regularPriceToman = null;
            $this->isInquiry = true;
            $this->onSale = false;
            return;
        }
        $this->priceToman = $priceToman;
        $this->isInquiry = false;
        if (null === $regularPriceToman || $regularPriceToman <= $priceToman) {
            $this->regularPriceToman = $priceToman;
            $this->onSale = false;
        } else {
            $this->regularPriceToman = $regularPriceToman;
            $this->onSale = true;
        }
    }

    public static function inquiry(): self
    {
        return new self(null, null, true);
    }

    /** @return array{price_toman:?int,regular_price_toman:?int,on_sale:bool,is_inquiry:bool} */
    public function toArray(): array
    {
        return ['price_toman' => $this->priceToman,
            'regular_price_toman' => $this->regularPriceToman,
            'on_sale' => $this->onSale, 'is_inquiry' => $this->isInquiry];
    }
}
