<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * Grouped-child parent resync seam (GW21 split of
 * RestDispatchGuard): variation-under-grouped save/
 * delete and grouped-child trash/restore/delete/
 * status events queue the shutdown-11 unified sync
 * (TypeClearSync) after Woo's deferred raw sync.
 * Hook registration wires this class's callbacks at
 * the same tags, priorities and argument counts as
 * before the split. Bodies are verbatim pre-split
 * code. ADR-027 growth-capped
 * (scripts/growth-cap-baseline.json).
 */
final class GroupedChildSync
{
    /**
     * Grouped parents with a shutdown resync already
     * registered this request, id => true (r18): one
     * registration per parent however many variation
     * saves/deletes queue it; the closure clears its own
     * entry when it fires.
     *
     * @var array<int,bool>
     */
    private static array $pendingParentSyncShutdown = [];

    /**
     * Variation save under a grouped parent (r18 wp-woo
     * §2.2): Woo sets a variation's parent_id with no
     * parent-type check, and EVERY variation save/delete
     * defers a parent sync (maybe_defer_product_sync ->
     * shutdown priority 10 do_deferred_product_sync);
     * for a grouped parent that is the raw
     * update_prices_from_children over _children incl.
     * any draft/private child still listed, re-poisoning
     * exact rows + lookup at shutdown with zero audit.
     * Hooked on woocommerce_after_product_object_save —
     * the same save every surface (REST single/batch/
     * analytics, form, bulk, nested) funnels through,
     * fired after Woo registers its deferred sync — and
     * on woocommerce_pre_delete_product for deletes
     * (below). A grouped parent queues the unified sync
     * applied at shutdown priority 11, strictly after
     * Woo's deferred raw sync (10) and before the
     * exact-restore flush (999): validated rows/lookup
     * exact, zero audit, seller+admin (truth, not a
     * price decision; a refused variation save never
     * reaches the after-save hook, so nothing queues).
     * A variable parent queues nothing: Woo's deferred
     * variable sync is DISTINCT visible-child rows,
     * validated parity, so no double scan is paid on
     * the normal variation path — one cached term read
     * to prove the parent type is the whole cost.
     * Parentless products (the whole normal catalogue,
     * grouped children included) fast-reject on the
     * parent_id prop before any read. The child's own
     * type is not checked: Woo defers the parent sync
     * for ANY saved/deleted object with a parent_id, so
     * a simple product reparented under a grouped
     * parent re-poisons it exactly as a variation does.
     */

    /**
     * Wire the parent resync hooks: variation-under-
     * grouped save/delete (r18) plus grouped-child
     * trash/restore/delete post events (r19, below).
     */
    public static function registerVariationParentSync(): void
    {
        add_action('woocommerce_after_product_object_save',
            [self::class, 'queueGroupedParentSync']);
        add_filter('woocommerce_pre_delete_product',
            [self::class, 'queueGroupedParentSyncOnDelete'],
            10, 2);
        add_action('wp_trash_post',
            [self::class, 'queueParentSyncOnChildEvent'],
            10, 2);
        add_action('before_delete_post',
            [self::class, 'queueParentSyncOnChildEvent'],
            10, 2);
        add_action('untrashed_post',
            [self::class, 'queueParentSyncOnUntrash'],
            10, 2);
        add_action('transition_post_status',
            [self::class,
                'queueParentSyncOnStatusTransition'],
            10, 3);
    }

    public static function queueGroupedParentSync(
        mixed $object
    ): void {
        if (!is_object($object)
            || !method_exists($object, 'get_parent_id')) {
            return;
        }
        $parentId = (int) $object->get_parent_id();
        if ($parentId <= 0
            || 'grouped' !== ProductTypeSlug::persisted($parentId)) {
            return;
        }
        self::queueShutdownSync($parentId);
    }

    /**
     * Queue the unified sync at shutdown priority 11 —
     * strictly after Woo's deferred raw parent sync
     * (shutdown 10, registered at Woo init) and before
     * the exact-restore flush (999). One registration
     * per parent per request however many saves/events
     * queue it. The closure RE-BINDS before applying
     * (r19 architect §2 / QA §4 queue-consume leak):
     * a later same-request parent save can consume the
     * pending entry in its record hook (routine/priced
     * form or REST save, generic/products batch item,
     * type-clear conversion) or stale-clear it (refused
     * priced save bind-false), and Woo's deferred raw
     * sync at shutdown 10 would then re-poison exact
     * rows with the priority-11 closure a no-op. The
     * registration itself is the obligation, not the
     * consumable entry; applySyncHeal still re-proves
     * the final persisted type, so a parent converted
     * to simple or deleted in the same request drops
     * with rows untouched and nothing resurrects.
     * Quick/bulk bindSyncQueue registers through here
     * too (r19): its closure sat at the default
     * priority 10, after Woo's only by registration
     * order, with the same consume leak.
     */
    public static function queueShutdownSync(int $id): void
    {
        if ($id <= 0) {
            return;
        }
        TypeClearSync::bindSyncHeal($id, true);
        if (isset(self::$pendingParentSyncShutdown[$id])
            || !function_exists('add_action')) {
            return;
        }
        self::$pendingParentSyncShutdown[$id] = true;
        add_action('shutdown',
            static function () use ($id): void {
                unset(self::$pendingParentSyncShutdown[$id]);
                self::applyShutdownSync($id);
            }, 11);
    }

    /**
     * Conversion save to grouped/variable (r19 architect
     * §2 variant): a variation save earlier in the same
     * request under the then-variable parent queued no
     * shutdown resync (Woo's deferred variable sync is
     * validated parity), but if the parent then converts
     * to grouped in the same request (generic batch),
     * Woo's deferred sync at shutdown 10 runs the raw
     * grouped sync over _children and re-poisons the
     * rows the conversion record just proved exact.
     * Register the shutdown-11 resync on conversion
     * saves only — same-type saves pay no extra scan,
     * and the final-type re-proof drops a conversion
     * Woo fell back from. Persisted type is read only
     * when a grouped/variable type was posted.
     */
    public static function queueShutdownSyncOnConversion(
        int $id, mixed $postedType
    ): void {
        $posted = ProductTypeSlug::normalize($postedType);
        if ($id > 0 && in_array($posted,
                ['variable', 'grouped'], true)
            && ProductTypeSlug::persisted($id) !== $posted) {
            self::queueShutdownSync($id);
        }
    }

    /**
     * Shutdown-11 apply: a queued type-clear purge
     * resyncs the exact rows itself (and consumes the
     * sync entry by design, one child scan), so only
     * re-bind when no purge was pending — the re-bind
     * is what survives an in-request record apply or
     * stale-clear consuming the entry (see above).
     */
    private static function applyShutdownSync(int $id): void
    {
        $hadClear = in_array($id,
            TypeClearSync::pendingTypeClearIds(), true);
        TypeClearSync::applyTypeClear($id);
        if (!$hadClear) {
            TypeClearSync::bindSyncHeal($id, true);
        }
        TypeClearSync::applySyncHeal($id);
    }

    /**
     * Grouped child trash/delete (r19 wp-woo §2.1): a
     * grouped child is a simple product with parent_id
     * 0, so neither Woo's deferred parent sync nor the
     * variation queue above ever fires for it, and REST
     * product delete bypasses the WC object entirely
     * (wp_trash_post / wp_delete_post in the pinned
     * posts controller) — trashing the published 900k
     * child left the parent rows/lookup/REST price at
     * 900000 while only the 950k child showed, seller+
     * admin, zero audit, indefinitely. Hook the post
     * events every surface funnels through
     * (wp_trash_post, before_delete_post; untrashed_post
     * below), reverse-lookup the grouped parents whose
     * persisted _children lists the child, and queue
     * the same shutdown-11 sync. Seller+admin and
     * system actors (cron empty-trash) alike: filter/
     * REST truth, zero audit. Non-product posts
     * fast-reject on the post type before any query.
     * A trashed parent is not queued (its rows stand
     * unpublished; restore re-queues, below), and the
     * parent itself trashing queues only a grandparent
     * listing it — never its own sync.
     *
     * @param mixed $postId @param mixed $post post object
     *        (before_delete_post) or previous status
     *        (wp_trash_post)
     */
    public static function queueParentSyncOnChildEvent(
        mixed $postId, mixed $post = null
    ): void {
        $childId = (int) $postId;
        if ($childId <= 0
            || !self::isProductPost($childId, $post)) {
            return;
        }
        foreach (self::parentsListingChild($childId)
                 as $parentId) {
            self::queueShutdownSync($parentId);
        }
    }

    /**
     * Restore (untrashed_post): the child-event reverse
     * lookup, plus the restored product's OWN sync when
     * it is a grouped/variable parent — children may
     * have been trashed/deleted while the parent sat
     * in trash (child events skip trashed parents), so
     * the restored parent re-proves its rows exact at
     * shutdown 11 instead of standing stale. A restored
     * simple child queues only its grouped parents.
     *
     * @param mixed $postId @param mixed $post previous
     *        status (untrashed_post)
     */
    public static function queueParentSyncOnUntrash(
        mixed $postId, mixed $post = null
    ): void {
        self::queueParentSyncOnChildEvent($postId, $post);
        $id = (int) $postId;
        if ($id > 0 && self::isProductPost($id, $post)
            && in_array(ProductTypeSlug::persisted($id),
                ['variable', 'grouped'], true)) {
            self::queueShutdownSync($id);
        }
    }

    /**
     * Publish-ness transition without a trash/untrash
     * event (r19 E live): REST restore is a status PUT
     * trash -> publish, and publish -> draft/private
     * unpublishes a grouped child the same way — no
     * wp_trash_post/untrashed_post fires, so the parent
     * stood stale. Queue the same reverse-lookup sync
     * (plus own sync for a restored grouped/variable
     * parent). Trash entry is excluded (wp_trash_post
     * already queues it); creation transitions
     * (new/auto-draft/inherit) never queue.
     *
     * @param mixed $newStatus @param mixed $oldStatus
     * @param mixed $post post object
     */
    public static function queueParentSyncOnStatusTransition(
        mixed $newStatus, mixed $oldStatus, mixed $post = null
    ): void {
        $new = (string) $newStatus;
        $old = (string) $oldStatus;
        if (('publish' === $new) === ('publish' === $old)
            || 'trash' === $new
            || in_array($old,
                ['new', 'auto-draft', 'inherit'], true)
            || !is_object($post) || !isset($post->ID)) {
            return;
        }
        self::queueParentSyncOnUntrash(
            (int) $post->ID, $post);
    }

    /** Product/variation post check for child events. */

    private static function isProductPost(
        int $id, mixed $post
    ): bool {
        if (!is_object($post)
            || !isset($post->post_type)) {
            $post = function_exists('get_post')
                ? get_post($id) : null;
        }
        return is_object($post) && in_array(
            (string) ($post->post_type ?? ''),
            ['product', 'product_variation'], true);
    }

    /**
     * Grouped/variable parents whose persisted
     * _children lists $childId, bounded: one query
     * over the meta_key-indexed _children rows joined
     * to non-trashed product posts, LIMIT 250
     * candidate rows; every candidate is then
     * verified in PHP (canonicalChildren really
     * contains the child — index-position, nested-
     * array and longer-id LIKE false positives drop
     * — final type grouped/variable, not the child
     * itself, not trashed), so a crafted _children
     * on a simple product queues nothing. Variable
     * parents persist no _children (children derive
     * from post_parent; variation object delete
     * defers Woo's validated sync), so in practice
     * this finds grouped parents; a stale _children
     * left by a grouped→variable conversion still
     * resyncs exact.
     *
     * Patterns cover every spelling Woo absints to
     * the child at read (r20 wp-woo §2), not only
     * the canonical int/string pair: negative int,
     * float integral/fractional (d:{id}; / d:{id}.…),
     * numeric strings ending or starting with the
     * id (leading-zero, padded, signed, "4301.0"),
     * and a scalar meta_value starting or ending
     * with the id (scalar 4301 / "04301" / " 4301"
     * persisted verbatim via meta_data). This is
     * defence for rows planted before normalization
     * or through a raw surface with no unified sync;
     * the sync itself rewrites the row canonical
     * (normalizePersistedChildren), so later events
     * match the first pattern. Verification is the
     * truth, patterns only nominate candidates.
     *
     * @return int[]
     */
    private static function parentsListingChild(
        int $childId
    ): array {
        global $wpdb;
        if (!is_object($wpdb)
            || !method_exists($wpdb, 'get_col')
            || !method_exists($wpdb, 'prepare')
            || empty($wpdb->postmeta)
            || empty($wpdb->posts)) {
            return [];
        }
        $esc = static fn (string $inner): string =>
            method_exists($wpdb, 'esc_like')
                ? $wpdb->esc_like($inner) : $inner;
        $id = (string) $childId;
        // Only the % wildcards below are LIKE syntax;
        // every literal run is esc_like-escaped.
        $patterns = [
            '%' . $esc('i:' . $id . ';') . '%',
            '%' . $esc('i:-' . $id . ';') . '%',
            '%' . $esc(':"') . '%' . $id
                . $esc('";') . '%',
            '%' . $esc(':"' . $id) . '%'
                . $esc('";') . '%',
            '%' . $esc('d:' . $id . ';') . '%',
            '%' . $esc('d:' . $id . '.') . '%',
            '%' . $esc('d:-' . $id . ';') . '%',
            '%' . $esc('d:-' . $id . '.') . '%',
            $id . '%',
            '%' . $id,
        ];
        $likes = implode(' OR ', array_fill(
            0, count($patterns),
            'pm.meta_value LIKE %s'));
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT pm.post_id FROM {$wpdb->postmeta} pm"
            . " INNER JOIN {$wpdb->posts} p"
            . " ON p.ID = pm.post_id"
            . " WHERE pm.meta_key = '_children'"
            . " AND p.post_type = 'product'"
            . " AND p.post_status <> 'trash'"
            . " AND ({$likes}) LIMIT 250",
            ...$patterns));
        $parents = [];
        foreach ((array) $ids as $parentId) {
            $parentId = (int) $parentId;
            if ($parentId <= 0 || $parentId === $childId
                || isset($parents[$parentId])) {
                continue;
            }
            $children = ParentPriceSync::groupedChildIds($parentId);
            $listed = null !== $children && in_array(
                $childId, $children, true);
            if (!$listed
                || !in_array(ProductTypeSlug::persisted($parentId),
                    ['variable', 'grouped'], true)) {
                continue;
            }
            $parent = function_exists('get_post')
                ? get_post($parentId) : null;
            if (is_object($parent)
                && 'trash' === (string) (
                    $parent->post_status ?? '')) {
                continue;
            }
            $parents[$parentId] = $parentId;
        }
        return array_values($parents);
    }

    /**
     * Variation delete/trash under a grouped parent:
     * woocommerce_pre_delete_product fires before Woo's
     * object delete defers the same raw parent sync at
     * shutdown; queue the identical priority-11 resync
     * and return the check value untouched (null =
     * deletion proceeds; a non-null check from an
     * earlier filter means no delete and no deferred
     * sync, so nothing queues). Covers REST single/
     * batch/analytics variation delete and the form
     * remove-variations ajax, which all delete through
     * the Woo object.
     */
    public static function queueGroupedParentSyncOnDelete(
        mixed $check, mixed $object = null
    ): mixed {
        if (null === $check) {
            self::queueGroupedParentSync($object);
        }
        return $check;
    }
}
