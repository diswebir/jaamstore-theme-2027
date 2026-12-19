<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/** The inquiry wall seam (ADR-027 split from IndexWooSource). */
final class InquiryWall
{
    /**
     * THE inquiry wall (fix8 + phase5 fix1): grouped parent price
     * aggregates children, so a bad child (inquiry / hidden /
     * search-only / non-public / missing) makes the parent
     * inquiry on EVERY surface — index, card, REST, single,
     * daily, related, structured data. No price_min/max oracle
     * and no child price may render for such a parent.
     */
    public static function isInquiryProduct(
        object $product, int $id, string $type
    ): bool {
        return self::wall($product, $id, $type, []);
    }

    /**
     * Recursive wall (fix round 2, security): a grouped child
     * that is itself grouped carries its children's prices in
     * its synced min/max, so a bad grandchild (inquiry / hidden
     * / search-only / non-public / missing) poisons every
     * ancestor. $visited breaks A<->B child cycles fail-closed:
     * revisiting a node means its price aggregate is circular
     * and unverifiable, so it walls.
     *
     * @param array<int,true> $visited
     */
    private static function wall(
        object $product, int $id, string $type, array $visited
    ): bool {
        if (self::priceModeInquiry($id)) {
            return true;
        }
        if ('grouped' !== $type || !method_exists($product, 'get_children')
            || !function_exists('wc_get_product')) {
            return 'grouped' === $type
                && method_exists($product, 'get_children')
                && [] !== (array) $product->get_children();
        }
        if (isset($visited[$id])) {
            return true; // cycle: aggregate unverifiable
        }
        $visited[$id] = true;
        foreach ((array) $product->get_children() as $childId) {
            $childId = (int) $childId;
            if (self::priceModeInquiry($childId)) {
                return true;
            }
            $child = wc_get_product($childId);
            if (!is_object($child) || !self::childListable($child)) {
                return true;
            }
            $childType = method_exists($child, 'get_type')
                ? (string) $child->get_type() : '';
            if ('grouped' === $childType
                && self::wall($child, $childId, $childType, $visited)) {
                return true;
            }
        }
        return false;
    }

    public static function priceModeInquiry(int $id): bool
    {
        return function_exists('get_post_meta')
            && 'inquiry' === (string) get_post_meta(
                $id, '_jaam_price_mode', true);
    }

    /** Catalog-visible = visible|catalog (never hidden/search). */
    public static function catalogVisible(object $product): bool
    {
        $visibility = method_exists($product, 'get_catalog_visibility')
            ? (string) $product->get_catalog_visibility() : 'visible';
        return in_array($visibility, ['visible', 'catalog'], true);
    }

    /** A grouped child may be listed/priced only when published
     * and catalog-visible; inquiry children are handled by the
     * wall (parent inquiry, child list never rendered). */
    public static function childListable(object $child): bool
    {
        return (!method_exists($child, 'get_status')
                || 'publish' === (string) $child->get_status())
            && self::catalogVisible($child);
    }

}
