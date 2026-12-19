<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Every change path reaches the index queue (JS-P3-T10..T13,
 * §3.8 + the closed hook list of 00/04 §2). Hooks only enqueue
 * ids into the coalescing queue; heavy work runs at shutdown.
 * An index error never fails the merchant's save (IndexWriter
 * logs + retries). Variation paths always re-index the PARENT.
 */
final class IndexHooks
{
    private const META_KEYS = ['_price', '_regular_price', '_sale_price',
        '_stock', '_stock_status', 'total_sales', '_wc_average_rating',
        '_sku', '_product_attributes', '_thumbnail_id',
        '_jaam_price_mode', '_jaam_brand_term_id', '_jaam_brand_key',
        '_jaam_colors', '_jaam_custom_specs', '_jaam_short_name'];

    /** Tab-5 mapping keys whose change requires a full backfill. */
    private const MAPPING_KEYS = ['attr_brand', 'attr_storage', 'attr_ram',
        'attr_color', 'filter_attributes', 'spec_groups'];

    /** Term rename inline-enqueue cap; above it, full backfill. */
    private const TERM_INLINE_LIMIT = 500;

    public function __construct(
        private IndexQueue $queue,
        private IndexSource $source,
    ) {
    }

    /** Wire all hooks (WP glue; integrator calls once post-guard). */
    public function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        $product = fn ($id) => $this->onProduct(is_object($id) ? $this->objectId($id) : (int) $id);
        foreach (['woocommerce_new_product', 'woocommerce_update_product',
            'save_post_product', 'woocommerce_product_bulk_edit_save'] as $hook) {
            add_action($hook, $product, 20, 1);
        }
        foreach (['woocommerce_product_import_inserted_product_object',
            'woocommerce_product_import_updated_product_object',
            'woocommerce_rest_insert_product_object'] as $hook) {
            add_action($hook, fn ($obj) => $this->onProduct($this->objectId($obj)), 20, 1);
        }
        add_action('rest_after_insert_product',
            fn ($post) => $this->onProduct($this->objectId($post)), 20, 1);
        $variation = fn ($id) => $this->onVariation(is_object($id) ? $this->objectId($id) : (int) $id);
        foreach (['woocommerce_new_product_variation', 'woocommerce_update_product_variation',
            'woocommerce_delete_product_variation', 'woocommerce_trash_product_variation',
            'woocommerce_save_product_variation', 'woocommerce_variation_set_stock',
            'woocommerce_variation_set_stock_status'] as $hook) {
            add_action($hook, $variation, 20, 1);
        }
        add_action('woocommerce_rest_insert_product_variation_object',
            fn ($obj) => $this->onVariation($this->objectId($obj)), 20, 1);
        add_action('rest_after_insert_product_variation',
            fn ($post) => $this->onVariation($this->objectId($post)), 20, 1);
        foreach (['woocommerce_product_set_stock', 'woocommerce_product_set_stock_status'] as $hook) {
            add_action($hook, $product, 20, 1);
        }
        add_action('transition_post_status',
            fn ($new, $old, $post) => $this->onStatusChange((string) $new, $post), 20, 3);
        foreach (['trashed_post', 'wp_trash_post'] as $hook) {
            add_action($hook, fn ($id) => $this->onTrash((int) $id), 20, 1);
        }
        foreach (['untrashed_post', 'untrash_post'] as $hook) {
            add_action($hook, fn ($id) => $this->onProduct((int) $id), 20, 1);
        }
        add_action('before_delete_post', fn ($id) => $this->onDelete((int) $id), 20, 1);
        foreach (['updated_post_meta', 'added_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, fn ($metaId, $objectId, $key) =>
                $this->onMeta((int) $objectId, (string) $key), 20, 3);
        }
        add_action('set_object_terms', fn ($objectId, $terms, $ttIds, $taxonomy) =>
            $this->onObjectTerms((int) $objectId, (string) $taxonomy), 20, 4);
        add_action('added_term_relationship', fn ($objectId, $ttId, $taxonomy) =>
            $this->onObjectTerms((int) $objectId, (string) $taxonomy), 20, 3);
        add_action('deleted_term_relationships', fn ($objectId, $ttIds, $taxonomy) =>
            $this->onObjectTerms((int) $objectId, (string) $taxonomy), 20, 3);
        // Created term has no products yet (no backfill storm);
        // rename/delete affect the term's products (§3.8).
        add_action('created_term', fn ($termId, $ttId, $taxonomy) =>
            $this->onTermChanged((string) $taxonomy, (int) $termId, 'created'), 20, 3);
        add_action('edited_term', fn ($termId, $ttId, $taxonomy) =>
            $this->onTermChanged((string) $taxonomy, (int) $termId, 'edited'), 20, 3);
        add_action('delete_term', fn ($termId, $ttId, $taxonomy) =>
            $this->onTermChanged((string) $taxonomy, (int) $termId, 'deleted'), 20, 3);
        foreach (['woocommerce_attribute_added', 'woocommerce_attribute_updated',
            'woocommerce_attribute_deleted'] as $hook) {
            add_action($hook, fn () => $this->queue->enqueueBackfill(), 20, 0);
        }
        add_action('update_option',
            fn ($option, $old = null, $new = null) =>
                $this->onOption((string) $option, $old, $new), 20, 3);
        add_action('add_option',
            fn ($option, $value = null) =>
                $this->onOption((string) $option, null, $value), 20, 2);
        foreach (['transition_comment_status', 'wp_set_comment_status', 'delete_comment'] as $hook) {
            add_action($hook, fn (...$args) => $this->onComment($args), 20, 3);
        }
        $this->queue->registerShutdown();
    }

    public function onProduct(int $productId): void
    {
        $this->queue->enqueue($this->source->parentId($productId));
        $this->enqueueGroupedParents($productId);
    }

    /** Fix8 + fix3: a grouped child's change re-indexes
     * EVERY ancestor, not only the direct parent (outer
     * inquiry/price_min aggregates the whole subtree, so a
     * grandchild flip must not leave the outer row stale).
     * BFS over groupedParentIds, visited breaks cycles. */
    private function enqueueGroupedParents(int $productId): void
    {
        if (!method_exists($this->source, 'groupedParentIds')) {
            return;
        }
        $seen = [$productId => true];
        $queue = [$productId];
        for ($i = 0; $i < count($queue) && $i < 512; $i++) {
            foreach ($this->source->groupedParentIds($queue[$i])
                as $parentId) {
                $parentId = (int) $parentId;
                if ($parentId > 0 && !isset($seen[$parentId])) {
                    $seen[$parentId] = true;
                    $queue[] = $parentId;
                    $this->queue->enqueue($parentId);
                }
            }
        }
    }

    public function onVariation(int $variationId): void
    {
        $this->queue->enqueue($this->source->parentId($variationId));
    }

    public function onTrash(int $postId): void
    {
        if (!$this->isProductPost($postId)) {
            return;
        }
        $parent = $this->source->parentId($postId);
        if ($parent !== $postId) {
            $this->queue->enqueue($parent); // trashed variation -> parent
        } else {
            $this->queue->enqueueRemoval($postId);
            $this->enqueueGroupedParents($postId);
        }
    }

    public function onDelete(int $postId): void
    {
        $this->onTrash($postId);
    }

    public function onStatusChange(string $newStatus, mixed $post): void
    {
        $id = $this->objectId($post);
        if ($id <= 0 || !$this->isProductPost($id)) {
            return;
        }
        $parent = $this->source->parentId($id);
        if ($parent !== $id) {
            // Variation status change (audit wp-woo 4): re-index
            // the parent; never remove its published row. If the
            // parent itself is unpublished the writer deletes.
            $this->queue->enqueue($parent);
            return;
        }
        if ('publish' === $newStatus) {
            $this->queue->enqueue($id);
        } else {
            $this->queue->enqueueRemoval($id);
        }
        $this->enqueueGroupedParents($id);
    }

    public function onMeta(int $objectId, string $key): void
    {
        if (in_array($key, self::META_KEYS, true) || str_starts_with($key, '_jaam_')) {
            $this->queue->enqueue($this->source->parentId($objectId));
            $this->enqueueGroupedParents($objectId);
        }
    }

    public function onObjectTerms(int $objectId, string $taxonomy): void
    {
        if ($this->isCatalogTaxonomy($taxonomy)) {
            $this->queue->enqueue($this->source->parentId($objectId));
            $this->enqueueGroupedParents($objectId);
        }
    }

    /**
     * Term rename/delete (audit wp-woo 5): probe one past the
     * inline cap; a term with more products goes to a full
     * backfill instead of silently truncating at 500. Created
     * terms have no products and change nothing yet.
     */
    public function onTermChanged(
        string $taxonomy,
        int $termId,
        string $action = 'edited',
    ): void {
        if (!$this->isCatalogTaxonomy($taxonomy)) {
            return;
        }
        $ids = $this->source->productIdsForTerm(
            $taxonomy, $termId, self::TERM_INLINE_LIMIT + 1);
        if ('created' === $action && [] === $ids) {
            // A fresh term normally has no products: nothing
            // changed, and no backfill storm per term creation.
            return;
        }
        if ([] === $ids || count($ids) > self::TERM_INLINE_LIMIT) {
            // Unknown or oversized affected set -> full backfill
            // with cursor reset (00/04 §2, §3.8).
            $this->queue->enqueueBackfill();
            return;
        }
        foreach ($ids as $id) {
            $this->queue->enqueue((int) $id);
        }
    }

    /**
     * Tab-5 mapping change -> full backfill with cursor reset
     * (§3.8, audit wp-woo 2). Only mapping keys trigger it, so
     * unrelated panel saves do not rebuild the index; without
     * old/new values (legacy call) it stays conservative.
     */
    public function onOption(
        string $option,
        mixed $oldValue = null,
        mixed $newValue = null,
    ): void {
        if ('jaamstore_options' !== $option) {
            return;
        }
        if (is_array($oldValue) && is_array($newValue)) {
            foreach (self::MAPPING_KEYS as $key) {
                if (($oldValue[$key] ?? null) !== ($newValue[$key] ?? null)) {
                    $this->queue->enqueueBackfill();
                    return;
                }
            }
            return;
        }
        $this->queue->enqueueBackfill();
    }

    /** @param list<mixed> $args hook args, comment id/object somewhere inside */
    public function onComment(array $args): void
    {
        foreach ($args as $arg) {
            $comment = is_object($arg) ? $arg
                : (is_numeric($arg) && function_exists('get_comment') ? get_comment((int) $arg) : null);
            if (is_object($comment) && isset($comment->comment_post_ID)) {
                $this->queue->enqueue($this->source->parentId((int) $comment->comment_post_ID));
                return;
            }
        }
    }

    private function isCatalogTaxonomy(string $taxonomy): bool
    {
        return 'product_cat' === $taxonomy || 'product_brand' === $taxonomy
            || str_starts_with($taxonomy, 'pa_');
    }

    private function isProductPost(int $postId): bool
    {
        if (!function_exists('get_post_type')) {
            return true; // unit context: caller already scoped it
        }
        $type = get_post_type($postId);
        // false = post already gone; removing its row is harmless.
        return false === $type
            || in_array($type, ['product', 'product_variation'], true);
    }

    private function objectId(mixed $object): int
    {
        if (is_object($object)) {
            if (method_exists($object, 'get_id')) {
                return (int) $object->get_id();
            }
            return (int) ($object->ID ?? $object->id ?? 0);
        }
        return is_numeric($object) ? (int) $object : 0;
    }
}
