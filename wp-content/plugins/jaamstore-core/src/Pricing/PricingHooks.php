<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\CapabilityMatrix;
use JaamStoreCore\Roles\OrderIdentityGuard;
use JaamStoreCore\Roles\WooRequestParse;

/**
 * Tab-5 handlers + JS-P2-T56 guards on every named Woo hook:
 * coupon cap before+after Woo saves (REST/save_post reconciled,
 * seller stamp + individual_use forced, aggregate prospective);
 * single-price guard on product meta/variation/quick/bulk/REST
 * with 30-day history from every path (10-20% = second confirm
 * + reason); held/queue/draft/SKU handlers; no DDL per request.
 */
final class PricingHooks
{
    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        foreach (['preview', 'apply', 'csv_export', 'csv_import', 'rollback',
                  'draft', 'draft_recover', 'held_child', 'held_reject', 'rollback_abandon',
                  'held_approve', 'sku_report'] as $action) {
            add_action('admin_post_jaam_price_' . $action, [self::class, 'handle_' . $action]);
        }
        // Coupon guards (named hooks, proven order vs Woo 11.3.2:
        // Woo saves coupon meta at priority 10).
        add_action('woocommerce_process_shop_coupon_meta', [self::class, 'guardCouponSavePre'], 5);
        add_action('woocommerce_process_shop_coupon_meta', [self::class, 'guardCouponSave'], 20);
        add_filter('woocommerce_rest_pre_insert_shop_coupon_object',
            [self::class, 'guardCouponRest'], 10, 3);
        // Post-save final-meta review (fix round 2, security T2):
        // Woo applies meta_data after props, so the final stored
        // meta is re-judged after every REST coupon save too.
        add_action('woocommerce_rest_insert_shop_coupon_object',
            [self::class, 'reviewCouponRestFinal'], 99, 3);
        add_action('save_post_shop_coupon', [self::class, 'reconcileCouponSave'], 99, 2);
        add_filter('woocommerce_coupon_is_valid', [self::class, 'guardAggregate'], 10, 2);
        add_filter('woocommerce_coupon_error', [self::class, 'couponErrorMessage'], 10, 3);
        add_action('woocommerce_after_checkout_validation', [self::class, 'guardAggregateCheckout'], 10, 2);
        add_action('woocommerce_store_api_checkout_update_order_from_request',
            [self::class, 'guardAggregateStoreApi'], 10, 2);
        // Single-price guard (named hooks) + history recording.
        // Pre-save hooks only (r4): Woo's post-save variation/
        // quick/bulk hooks fire after $product->save(); rejection
        // here restores the persisted price, queues a form error,
        // and every other field still saves.
        add_action('woocommerce_process_product_meta', [self::class, 'guardSinglePrice'], 5);
        add_action('woocommerce_process_product_meta', [self::class, 'recordSinglePrice'], 99);
        add_action('woocommerce_admin_process_variation_object',
            [self::class, 'guardVariationPriceObject'], 5, 2);
        add_action('woocommerce_save_product_variation', [self::class, 'recordVariationPrice'], 99, 2);
        add_action('woocommerce_product_bulk_and_quick_edit',
            [self::class, 'guardBulkQuickEditPrice'], 5, 2);
        add_filter('woocommerce_rest_pre_insert_product_object',
            [self::class, 'guardProductRest'], 10, 3);
        // Dispatch: wc/v1 refusal + crafted batch types +
        // create-id refusal before Woo prepares (r9/r10).
        add_filter('rest_pre_dispatch',
            [RestDispatchGuard::class, 'guard'], 10, 3);
        add_action('woocommerce_rest_insert_product_object',
            [self::class, 'recordProductRest'], 99, 3);
        add_filter('woocommerce_rest_pre_insert_product_variation_object',
            [self::class, 'guardVariationRest'], 10, 3);
        add_action('woocommerce_rest_insert_product_variation_object',
            [self::class, 'recordProductRest'], 99, 3);
        GroupedChildSync::registerVariationParentSync(); // r18
        // Duplicate inherits the source baseline (canon T56).
        add_action('woocommerce_product_duplicate',
            [self::class, 'recordDuplicateBaseline'], 10, 2);
        add_action('post_updated', [self::class, 'recordNameHistory'], 10, 3);
        add_action('admin_notices', [self::class, 'adminNotices']);
        // Maintenance on the escalation cron: stuck-claim
        // recovery + retention prunes (architect B2, seo #6).
        add_action(HeldPriceEscalation::HOOK, [self::class, 'maintenance']);
        // Recovery latency (fix round 4, architect D2): a
        // 15-minute claim lease sat up to ~12h because
        // recoverStuck rode only the twicedaily escalation
        // cron. Recovery now also runs hourly and on relevant
        // admin loads (panel / price-editor surfaces, throttled
        // by a transient so it is not per-request work); the
        // twicedaily maintenance keeps the prunes.
        add_action(self::RECOVERY_HOOK, [self::class, 'recoverStuckBatches']);
        add_action('admin_init', [self::class, 'ensureRecoveryScheduled']);
        add_action('admin_init', [self::class, 'maybeRecoverOnAdminLoad'], 20);
    }

    /** Hourly stuck-claim recovery cron hook. */
    public const RECOVERY_HOOK = 'jaam_price_batch_recovery_check';

    public static function batchService(): BulkPriceBatch
    {
        $store = isset($GLOBALS['wpdb']) && is_object($GLOBALS['wpdb'])
            ? new WpdbPriceBatchStore($GLOBALS['wpdb'])
            : new InMemoryPriceBatchStore(); // unit seam only; WP always has $wpdb
        return new BulkPriceBatch($store, null,
            static fn (string $e, int $a, array $d, string $t = '', int $id = 0): bool =>
                AuditLog::recordChecked($e, $a, $d, $t, $id));
    }

    private static function batch(): BulkPriceBatch
    {
        return self::batchService();
    }

    /**
     * Cron maintenance: recover stuck batch claims, prune
     * expired previews and past-retention batches/history/audit.
     * History keeps its baseline anchor; audit retention is the
     * AuditLog mechanism default; held rows are never pruned.
     */
    /** Stuck-claim recovery only (hourly cron + admin load). */
    public static function recoverStuckBatches(): void
    {
        $outcomes = self::batch()->recoverStuck(
            static fn (int $id): ?array => WooPriceRepository::currentRow($id),
            self::writer('batch_recovery'),
            static fn (array $ids): array => WooPriceRepository::rowsByIds($ids)
        );
        // Bounded slices: incomplete OR exact-budget-exhaust
        // with stuck batches remaining re-arms cron (r7).
        foreach ($outcomes as $outcome) {
            if ((empty($outcome['complete'])
                    || !empty($outcome['recovery_remaining']))
                && function_exists('wp_schedule_single_event')
                && (!function_exists('wp_next_scheduled')
                    || false === wp_next_scheduled(self::RECOVERY_HOOK))) {
                wp_schedule_single_event(time() + 60, self::RECOVERY_HOOK);
                break;
            }
        }
    }

    /** Schedule the hourly recovery check if missing. */
    public static function ensureRecoveryScheduled(): void
    {
        if (!function_exists('wp_next_scheduled')
            || !function_exists('wp_schedule_event')) {
            return;
        }
        if (false === wp_next_scheduled(self::RECOVERY_HOOK)) {
            wp_schedule_event(time() + 3600, 'hourly', self::RECOVERY_HOOK);
        }
    }

    /**
     * Recovery check on relevant admin load: the panel and
     * price surfaces are where a stuck batch blocks the
     * merchant, so opening them retries recovery instead of
     * waiting for cron. Throttled to once per 5 minutes by
     * transient; capability-gated to price editors/admins so
     * a random admin page view by another role does no work.
     */
    public static function maybeRecoverOnAdminLoad(): void
    {
        $page = (string) ($_GET['page'] ?? '');
        $isPanel = str_contains($page, 'jaamstore-panel');
        if (!$isPanel && !isset($_GET['jaam_price'])) {
            return;
        }
        if (!CapabilityMatrix::currentUserAllows('bulk_prices')
            && !self::isAdmin()) {
            return;
        }
        if (function_exists('get_transient')
            && get_transient('jaam_batch_recovery_throttle')) {
            return;
        }
        if (function_exists('set_transient')) {
            set_transient('jaam_batch_recovery_throttle', 1, 300);
        }
        self::recoverStuckBatches();
    }

    public static function maintenance(): void
    {
        $batch = self::batch();
        self::recoverStuckBatches();
        $batch->pruneRetention();
        self::history()?->store()->pruneOlderThan(
            time() - 400 * 86400,
            time() - SubstituteProductGuard::WINDOW_DAYS * 86400
        );
        AuditLog::pruneOlderThan(time() - AuditLog::RETENTION_SECONDS);
    }

    private static function history(): ?PriceHistory
    {
        return PriceHistory::make();
    }

    private static function actorId(): int
    {
        return function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
    }

    private static function isAdmin(): bool
    {
        return function_exists('current_user_can') && current_user_can('manage_options');
    }

    /** Writer that also records 30-day history (batch/CSV/rollback). */
    private static function writer(string $source): callable
    {
        return static function (array $item) use ($source): bool {
            $ok = WooPriceRepository::write($item);
            if ($ok) {
                self::history()?->record((int) $item['id'],
                    $item['new_regular'] ?? null, $item['new_sale'] ?? null,
                    $source, self::actorId());
            }
            return $ok;
        };
    }

    private static function gate(string $nonceAction): int
    {
        // Capability truth is the matrix (architect B1).
        $ok = CapabilityMatrix::currentUserAllows('bulk_prices');
        $nonce = isset($_POST['_wpnonce']) ? (string) self::unslash($_POST['_wpnonce']) : '';
        if (!$ok || !function_exists('wp_verify_nonce')
            || !wp_verify_nonce($nonce, $nonceAction)) {
            if (function_exists('wp_die')) {
                wp_die('شما اجازه انجام این کار را ندارید؛ اگر فکر می‌کنید اشتباه شده با مدیر فروشگاه هماهنگ کنید.', '', ['response' => 403]);
            }
            return 0;
        }
        return self::actorId();
    }

    private static function unslash(mixed $value): mixed
    {
        return function_exists('wp_unslash') ? wp_unslash($value) : $value;
    }

    /** @param array<string,mixed> $result */
    private static function back(int $userId, array $result): void
    {
        if (function_exists('set_transient')) {
            set_transient('jaam_price_result_' . $userId, $result, 600);
        }
        $url = function_exists('wp_get_referer') ? wp_get_referer() : false;
        if (!$url && function_exists('admin_url')) {
            // No referer: return to the panel where the result
            // transient renders, not the bare dashboard (E).
            $url = admin_url('admin.php?page=jaamstore-panel');
        }
        if ($url && function_exists('wp_safe_redirect')) {
            wp_safe_redirect($url);
            exit;
        }
    }

    /** Last grid input error code (percent_invalid), if any. */
    private static ?string $gridError = null;

    /**
     * Parse one percent input (fix round 4, security §3.8):
     * "1e999" cast to float is INF and used to land in the
     * draft user meta, corrupting the seller's own draft and
     * every later preview from it. Non-numeric, non-finite
     * or absurd (>1000% / <-100%) percents are invalid input,
     * never a stored value.
     *
     * @return array{value:?float,valid:bool} value null = not posted
     */
    public static function parsePercentInput(mixed $raw): array
    {
        if (null === $raw || (is_string($raw) && '' === trim($raw))) {
            return ['value' => null, 'valid' => true];
        }
        if (!is_scalar($raw) || !is_numeric(trim((string) $raw))) {
            return ['value' => null, 'valid' => false];
        }
        $value = (float) trim((string) $raw);
        if (!is_finite($value) || $value > 1000.0 || $value < -100.0) {
            return ['value' => null, 'valid' => false];
        }
        return ['value' => $value, 'valid' => true];
    }

    /** @return array<int,array<string,mixed>> bounded grid changes */
    private static function gridChanges(): array
    {
        self::$gridError = null;
        $changes = [];
        $selected = isset($_POST['jaam_selected']) && is_array($_POST['jaam_selected'])
            ? array_map('intval', (array) self::unslash($_POST['jaam_selected'])) : [];
        $selected = array_slice(array_unique($selected), 0, BulkPriceEditor::MAX_APPLY_ROWS);
        $percentR = self::parsePercentInput($_POST['jaam_percent_regular'] ?? null);
        $percentS = self::parsePercentInput($_POST['jaam_percent_sale'] ?? null);
        if (!$percentR['valid'] || !$percentS['valid']) {
            // Invalid percent: no changes at all, and the
            // handler answers percent_invalid — the previous
            // draft/preview is never overwritten with INF.
            self::$gridError = 'percent_invalid';
            return [];
        }
        $percentR = $percentR['value'];
        $percentS = $percentS['value'];
        // Crafted scalar grid fields must not offset-warn
        // (wp-woo draft edge): only arrays are read per row.
        $regulars = is_array($_POST['jaam_regular'] ?? null) ? $_POST['jaam_regular'] : [];
        $sales = is_array($_POST['jaam_sale'] ?? null) ? $_POST['jaam_sale'] : [];
        $stocks = is_array($_POST['jaam_stock'] ?? null) ? $_POST['jaam_stock'] : [];
        foreach ($selected as $id) {
            if (null !== $percentR || null !== $percentS) {
                $change = [];
                if (null !== $percentR) {
                    $change['percent_regular'] = $percentR;
                }
                if (null !== $percentS) {
                    $change['percent_sale'] = $percentS;
                }
                $changes[$id] = $change;
                continue;
            }
            $regular = is_scalar($regulars[$id] ?? null) ? $regulars[$id] : '';
            $sale = is_scalar($sales[$id] ?? null) ? $sales[$id] : '';
            $changes[$id] = [
                'regular_price' => '' === (string) $regular ? null : (int) $regular,
                'sale_price' => '' === (string) $sale ? null : (int) $sale,
                'stock_status' => is_scalar($stocks[$id] ?? null)
                    ? (string) $stocks[$id] : '',
            ];
        }
        return $changes;
    }

    public static function handle_preview(): void
    {
        $userId = self::gate('jaam_price_preview');
        $changes = self::gridChanges();
        if (null !== self::$gridError) {
            self::back($userId, ['kind' => 'preview', 'ok' => false,
                'error' => self::$gridError]);
            return;
        }
        $preview = BulkPriceEditor::preview(
            WooPriceRepository::rowsByIds(array_keys($changes)), $changes
        );
        $issued = self::batch()->createPreview($preview, $userId, 'grid');
        self::back($userId, ['kind' => 'preview', 'preview' => $preview] + $issued);
    }

    /**
     * Chunked apply (fix round 5): every apply request — JS
     * continuation loop or plain no-JS post — executes at most
     * BulkPriceEditor::APPLY_CHUNK_ROWS writable rows. The JS
     * loop posts jaam_apply_chunk=1 and gets JSON progress
     * until complete; the final slice also stores the result
     * transient so the reloaded panel shows the usual result /
     * held / rollback surface. A plain post executes one slice
     * and redirects with the progress + token, so the panel
     * renders a continue form instead of running a ~400s sync
     * apply. Lease/idempotency live in BulkPriceBatch::apply().
     */
    public static function handle_apply(): void
    {
        $userId = self::gate('jaam_price_apply');
        $applyHeld = !empty($_POST['jaam_apply_held'])
            && CapabilityMatrix::currentUserAllows('apply_held_prices');
        $batchId = (string) ($_POST['batch_id'] ?? '');
        $token = (string) ($_POST['apply_token'] ?? '');
        $result = self::batch()->apply(
            $batchId,
            $token,
            $userId,
            static fn (int $id): ?array => WooPriceRepository::currentRow($id),
            self::writer('bulk'),
            $applyHeld,
            BulkPriceEditor::APPLY_CHUNK_ROWS,
            static fn (array $ids): array => WooPriceRepository::rowsByIds($ids)
        );
        if (!empty($_POST['jaam_apply_chunk'])) {
            if (!empty($result['complete']) && function_exists('set_transient')) {
                set_transient('jaam_price_result_' . $userId,
                    ['kind' => 'apply', 'result' => $result], 600);
            }
            $body = self::applyChunkResponse($result);
            if (function_exists('wp_send_json_success')
                && function_exists('wp_send_json_error')) {
                if ($body['ok']) {
                    wp_send_json_success($body['body'], $body['status']);
                }
                wp_send_json_error($body['body'], $body['status']);
            }
            if (function_exists('status_header')) {
                status_header($body['status']);
            }
            header('Content-Type: application/json; charset=utf-8');
            echo (string) json_encode($body['body']);
            exit;
        }
        self::back($userId, ['kind' => 'apply', 'result' => $result,
            'batch_id' => $batchId, 'token' => $token,
            'apply_held' => $applyHeld]);
    }

    /**
     * Pure chunk response shape (unit-tested): counts and
     * progress only — never the token or row payloads.
     *
     * @param array<string,mixed> $result BulkPriceBatch::apply() output
     * @return array{ok:bool,status:int,body:array<string,mixed>}
     */
    public static function applyChunkResponse(array $result): array
    {
        $ok = !empty($result['ok']);
        return ['ok' => $ok, 'status' => $ok ? 200 : 409, 'body' => [
            'ok' => $ok,
            'error' => $result['error'] ?? null,
            'complete' => !empty($result['complete']),
            'progress' => (array) ($result['progress'] ?? []),
            'applied' => count((array) ($result['applied'] ?? [])),
            'held' => count((array) ($result['held'] ?? [])),
            'conflicts' => count((array) ($result['conflicts'] ?? [])),
            'invalid' => count((array) ($result['invalid'] ?? [])),
        ]];
    }

    /** Admin creates the child batch for held rows (parent link). */
    public static function handle_held_child(): void
    {
        $userId = self::gate('jaam_price_held_child');
        if (!CapabilityMatrix::currentUserAllows('apply_held_prices')) {
            self::back($userId, ['kind' => 'held_child',
                'result' => ['ok' => false, 'error' => 'forbidden']]);
            return;
        }
        $issued = self::batch()->createHeldChild(
            (string) ($_POST['batch_id'] ?? ''), $userId
        );
        self::back($userId, ['kind' => 'held_child'] + $issued);
    }

    /** Admin rejects ONE held row; the rest stay queued. */
    public static function handle_held_reject(): void
    {
        $userId = self::gate('jaam_price_held_reject');
        if (!CapabilityMatrix::currentUserAllows('apply_held_prices')) {
            self::back($userId, ['kind' => 'held_reject', 'ok' => false,
                'result' => ['ok' => false, 'error' => 'forbidden']]);
            return;
        }
        $result = self::batch()->rejectHeldRow(
            (string) ($_POST['batch_id'] ?? ''),
            (int) ($_POST['product_id'] ?? 0),
            $userId
        );
        self::back($userId, ['kind' => 'held_reject',
            'ok' => !empty($result['ok']), 'result' => $result]);
    }

    /**
     * Admin approves ONE held row (fix round 4): same gate
     * shape as reject — bulk_prices nonce gate plus the
     * apply_held_prices matrix row — then the core single-row
     * child apply. The parent's other held rows stay queued.
     */
    public static function handle_held_approve(): void
    {
        $userId = self::gate('jaam_price_held_approve');
        if (!CapabilityMatrix::currentUserAllows('apply_held_prices')) {
            self::back($userId, ['kind' => 'held_approve', 'ok' => false,
                'result' => ['ok' => false, 'error' => 'forbidden']]);
            return;
        }
        $result = self::batch()->approveHeldRow(
            (string) ($_POST['batch_id'] ?? ''),
            (int) ($_POST['product_id'] ?? 0),
            $userId,
            static fn (int $id): ?array => WooPriceRepository::currentRow($id),
            self::writer('held_approve')
        );
        self::back($userId, ['kind' => 'held_approve',
            'ok' => !empty($result['ok']), 'result' => $result]);
    }

    public static function handle_csv_export(): void
    {
        self::gate('jaam_price_csv_export');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="jaam-prices.csv"');
        header('Cache-Control: private, no-store');
        // Streamed page-sized chunks (fix round 4): peak memory
        // is one chunk, not the whole catalog + whole CSV string.
        $first = true;
        foreach (WooPriceRepository::rowsChunked() as $chunk) {
            echo PriceCsv::exportChunk($chunk, $first);
            $first = false;
        }
        if ($first) {
            echo PriceCsv::exportChunk([], true);
        }
        exit;
    }

    public static function handle_csv_import(): void
    {
        $userId = self::gate('jaam_price_csv_import');
        $file = $_FILES['jaam_csv'] ?? null;
        // Size/error checked BEFORE reading the file into memory.
        if (!is_array($file) || UPLOAD_ERR_OK !== (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE)
            || (int) ($file['size'] ?? 0) > PriceCsv::MAX_BYTES
            || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            self::back($userId, ['kind' => 'csv_preview', 'preview' => null,
                'errors' => [['line' => 0, 'sku' => '', 'error' => 'file_too_large_or_missing']]]);
            return;
        }
        $content = (string) file_get_contents((string) $file['tmp_name']);
        $sku = WooPriceRepository::skuMap();
        $parsed = PriceCsv::parseImport($content, $sku['map'], $sku['duplicates']);
        $preview = BulkPriceEditor::preview(
            WooPriceRepository::rowsByIds(array_keys($parsed['changes'])),
            $parsed['changes']
        );
        $issued = self::batch()->createPreview($preview, $userId, 'csv');
        self::back($userId, [
            'kind' => 'csv_preview', 'preview' => $preview,
            'errors' => $parsed['errors'], 'file_hash' => $parsed['file_hash'],
        ] + $issued);
    }

    public static function handle_rollback(): void
    {
        $userId = self::gate('jaam_price_rollback');
        $result = self::batch()->rollback(
            (string) ($_POST['batch_id'] ?? ''),
            static fn (int $id): ?array => WooPriceRepository::currentRow($id),
            self::writer('batch_rollback'),
            $userId,
            self::isAdmin(),
            BulkPriceEditor::APPLY_CHUNK_ROWS,
            static fn (array $ids): array => WooPriceRepository::rowsByIds($ids)
        );
        self::back($userId, ['kind' => 'rollback', 'result' => $result,
            'batch_id' => (string) ($_POST['batch_id'] ?? '')]);
    }

    /** Audited abandon/accept of a rollback_blocked batch (r9). */
    public static function handle_rollback_abandon(): void
    {
        $userId = self::gate('jaam_price_rollback_abandon');
        $result = self::batch()->abandonBlocked((string) ($_POST['batch_id'] ?? ''), $userId, self::isAdmin(), WooRequestParse::reasonText($_POST['jaam_abandon_reason'] ?? ''));
        self::back($userId, ['kind' => 'rollback_abandon', 'ok' => !empty($result['ok']),
            'result' => $result, 'batch_id' => (string) ($_POST['batch_id'] ?? '')]);
    }

    private static function draftStore(): PriceDraft
    {
        return new PriceDraft(
            static fn (int $uid): ?array => function_exists('get_user_meta')
                ? (get_user_meta($uid, '_jaam_price_draft', true) ?: null) : null,
            static function (int $uid, ?array $value): bool {
                // Real persistence (fix round 4): update_user_
                // meta returns false both on failure AND on an
                // unchanged value, so the stored value read
                // back is the honest proof either way.
                if (null !== $value) {
                    if (!function_exists('update_user_meta')) {
                        return false;
                    }
                    update_user_meta($uid, '_jaam_price_draft', $value);
                    return function_exists('get_user_meta')
                        && get_user_meta($uid, '_jaam_price_draft', true) === $value;
                }
                if (!function_exists('delete_user_meta')) {
                    return false;
                }
                delete_user_meta($uid, '_jaam_price_draft');
                return !function_exists('get_user_meta')
                    || empty(get_user_meta($uid, '_jaam_price_draft', true));
            }
        );
    }

    /**
     * Draft autosave (fix round 3): the JS autosave path gets a
     * direct JSON answer with a truthful HTTP status and NO
     * result transient — the old redirect+transient made the
     * next panel load eager and stole tab/focus for a result
     * the seller had already seen inline, and the JS claimed
     * success on any HTTP response. A plain (non-autosave)
     * post keeps the redirect+transient behaviour.
     */
    public static function handle_draft(): void
    {
        $userId = self::gate('jaam_price_draft');
        $changes = self::gridChanges();
        $saved = [] !== $changes
            && self::draftStore()->autosave($userId, $changes);
        if (!empty($_POST['jaam_draft_autosave'])) {
            $response = self::draftAutosaveResponse(
                $saved, count($changes), self::$gridError);
            if (function_exists('wp_send_json_success')
                && function_exists('wp_send_json_error')) {
                if ($response['ok']) {
                    wp_send_json_success($response['body'], $response['status']);
                }
                wp_send_json_error($response['body'], $response['status']);
            }
            if (function_exists('status_header')) {
                status_header($response['status']);
            }
            header('Content-Type: application/json; charset=utf-8');
            echo (string) json_encode($response['body']);
            exit;
        }
        self::back($userId, ['kind' => 'draft_saved', 'ok' => $saved]);
    }

    /**
     * Pure autosave response shape (unit-tested): empty changes
     * never overwrite a stored draft and never claim success.
     *
     * @return array{ok:bool,status:int,body:array<string,mixed>}
     */
    public static function draftAutosaveResponse(
        bool $saved, int $rows, ?string $error = null
    ): array {
        if ($saved) {
            return ['ok' => true, 'status' => 200, 'body' => [
                'saved' => true, 'rows' => $rows,
                'message' => 'پیش‌نویس ذخیره شد.',
            ]];
        }
        if ('percent_invalid' === $error) {
            return ['ok' => false, 'status' => 422, 'body' => [
                'saved' => false, 'rows' => $rows,
                'code' => 'draft_percent_invalid',
                'message' => 'درصد واردشده معتبر نیست؛ پیش‌نویس قبلی دست نخورد.',
            ]];
        }
        return ['ok' => false, 'status' => 422, 'body' => [
            'saved' => false, 'rows' => $rows,
            'code' => 0 === $rows ? 'draft_empty' : 'draft_save_failed',
            'message' => 0 === $rows
                ? 'ردیف انتخاب‌شده‌ای برای پیش‌نویس نیست.'
                : 'ذخیره پیش‌نویس انجام نشد.',
        ]];
    }

    public static function handle_draft_recover(): void
    {
        $userId = self::gate('jaam_price_draft_recover');
        self::back($userId, ['kind' => 'draft_recover',
            'draft' => self::draftStore()->recover($userId)]);
    }

    /** SKU health report over the real catalog (JS-P2-T59 wiring). */
    public static function handle_sku_report(): void
    {
        $userId = self::gate('jaam_price_sku_report');
        $exempt = function_exists('get_option')
            ? array_map('intval', (array) get_option('jaam_sku_exempt_ids', [])) : [];
        $report = SkuGovernance::report(WooPriceRepository::rows(), $exempt);
        if (function_exists('set_transient')) {
            set_transient('jaam_sku_health_cache', [
                'total' => (int) $report['total'],
                'launch_ready' => !empty($report['launch_ready']),
            ], 3600);
        }
        // Onboarding stamp (fix-round-2 integration): the panel
        // reads jaam_sku_health_ok; the SKU report run is its only
        // writer, stamped from the real report just produced.
        if (function_exists('update_option')) {
            update_option('jaam_sku_health_ok',
                (int) $report['total'] > 0 && !empty($report['launch_ready']) ? 1 : 0, false);
            update_option('jaam_sku_health_at', time(), false);
        }
        self::back($userId, ['kind' => 'sku_report', 'report' => $report]);
    }

    // ---------- sensitive meta_data (security T2) ----------

    /** Coupon meta keys a seller may never write via meta_data. */
    public const COUPON_SENSITIVE_META = [
        'coupon_amount', 'discount_type', 'free_shipping',
        'usage_limit', 'usage_limit_per_user', 'usage_count',
        'date_expires', 'minimum_amount', 'maximum_amount',
        'individual_use', 'exclude_sale_items',
        '_jaam_seller_coupon', '_jaam_seller_coupon_at',
    ];

    /** Product meta keys a seller may never write via meta_data. */
    public const PRODUCT_SENSITIVE_META = [
        '_regular_price', '_sale_price', '_price',
        '_sale_price_dates_from', '_sale_price_dates_to',
    ];

    /**
     * Recursively collect sensitive meta_data keys in a REST
     * payload (top level and nested, e.g. variations[]). Woo
     * applies meta_data after props, so a seller writing price /
     * coupon-cap meta directly bypassed every prop guard
     * (live-proven round 2). Ruling: sensitive meta_data from a
     * non-admin is rejected outright; the legitimate path is
     * the guarded props. _jaam_brand_key is exempt (it feeds
     * the substitute guard, it does not set money).
     *
     * @param string[] $sensitive
     * @return string[] offending keys
     */
    public static function sensitiveMetaKeys(array $params, array $sensitive, ?array $metaByMid = null): array
    {
        $found = [];
        $bad = static fn (string $k): bool => '' !== $k
            && '_jaam_brand_key' !== $k
            && (in_array($k, $sensitive, true) || str_starts_with($k, '_jaam_'));
        $walk = static function (mixed $node, bool $top) use (&$walk, &$found, $bad, $metaByMid): void {
            if (!is_array($node)) {
                return;
            }
            foreach ($node as $key => $value) {
                if ('meta_data' === $key && is_array($value)) {
                    foreach ($value as $entry) {
                        if (!is_array($entry)) {
                            continue;
                        }
                        $metaKey = (string) ($entry['key'] ?? '');
                        if ($bad($metaKey)) {
                            $found[] = $metaKey;
                        }
                        // Id-form (r7): resolve persisted key
                        // (top level; unknown map fails closed).
                        $mid = $entry['id'] ?? null;
                        if ($top && null !== $mid && '' !== $mid && 0 !== (int) $mid) {
                            $old = null === $metaByMid ? null
                                : ($metaByMid[(int) $mid] ?? '');
                            if (null === $old || $bad((string) $old)) {
                                $found[] = null === $old ? '(id-form)' : (string) $old;
                            }
                        }
                    }
                }
                $walk($value, false);
            }
        };
        $walk($params, true);
        return array_values(array_unique($found));
    }

    /** Persisted meta map, fresh-loaded (pre-insert object is mutated). */
    private static function persistedMetaByMid(mixed $obj, int $id): array
    {
        if (!is_object($obj) || $id <= 0) {
            return [];
        }
        try {
            if (class_exists('WC_Data') && $obj instanceof \WC_Data) {
                $class = get_class($obj);
                $fresh = new $class($id);
                return OrderIdentityGuard::metaByMid($fresh);
            }
        } catch (\Throwable) {
            return [];
        }
        return OrderIdentityGuard::metaByMid($obj);
    }

    /** REST effective-id refusal (r8 3.2): create-with-id
     * and body-vs-route mismatch refused; null = clean.
     * @param array<string,mixed> $params */
    private static function restIdRefusal(
        mixed $request, array $params, mixed $creating,
        string $event, string $objectType, string $code
    ): mixed {
        $route = is_object($request) && method_exists($request, 'get_route')
            ? (string) $request->get_route() : '';
        $violation = WooRequestParse::restIdViolation(
            $params, !empty($creating), $route);
        if (null === $violation) {
            return null;
        }
        AuditLog::recordRejectionRateLimited($event,
            self::actorId(), [
                'surface' => 'rest_id_mismatch',
                'reason' => !empty($creating)
                    ? 'rest_create_with_id' : 'rest_id_mismatch',
                'object_id' => $violation,
            ], $objectType, 0);
        return class_exists('WP_Error')
            ? new \WP_Error($code,
                'شناسه در بدنه درخواست با مسیر یکی نیست یا ساخت با شناسه موجود ممکن نیست؛ چیزی ذخیره نشد.',
                ['status' => 403,
                 'details' => ['reason' => 'rest_id_mismatch']])
            : $violation;
    }

    // ---------- coupon guard ----------

    /** Seller = not manage_options (admin coupons are uncapped). */
    private static function couponActorIsSeller(): bool
    {
        return !self::isAdmin()
            && CapabilityMatrix::currentUserAllows('edit_coupons');
    }

    /** Expiry anchor: creation, or first stamp for legacy coupons. */
    private static function expiryDays(int $couponId, ?int $expiryTs): ?int
    {
        if (null === $expiryTs || $expiryTs <= 0) {
            return null;
        }
        $created = function_exists('get_post_time')
            ? (int) get_post_time('U', true, $couponId) : time();
        $stampedAt = function_exists('get_post_meta')
            ? (int) get_post_meta($couponId, '_jaam_seller_coupon_at', true) : 0;
        $anchor = $stampedAt > 0 ? min($created > 0 ? $created : $stampedAt, $stampedAt) : $created;
        if ($anchor <= 0) {
            $anchor = time();
        }
        return (int) floor(($expiryTs - $anchor) / 86400);
    }

    /**
     * Seller coupon rejection names the CURRENT cap in
     * Persian digits (fix round 6, merchant T56) so the
     * seller can fix the coupon without asking the admin.
     * Derived from the guard constants: when the owner picks
     * the T56 mechanism, the message follows it.
     */
    private static function couponCapMessage(bool $long = false): string
    {
        $fa = static fn (string $n): string => strtr($n, ['0' => '۰', '1' => '۱',
            '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶',
            '7' => '۷', '8' => '۸', '9' => '۹', '.' => '٫']);
        $days = $fa((string) CouponCapGuard::MAX_EXPIRY_DAYS);
        $capPercent = CouponCapGuard::adminCouponCapPercent();
        if (null === $capPercent) {
            // Honest fail-closed (T56): no admin percent coupon
            // exists yet, so no seller cap can be derived.
            return 'این کوپن با حساب شما ذخیره نمی‌شود، چون مدیر فروشگاه هنوز '
                . 'هیچ کوپن درصدی نساخته است و سقف تخفیف حساب شما مشخص نیست؛ '
                . 'از مدیر فروشگاه بخواهید یک کوپن درصدی بسازد تا سقف شما از '
                . 'همان خوانده شود.';
        }
        $cap = $fa(rtrim(rtrim(number_format($capPercent, 1, '.', ''), '0'), '.'));
        $base = 'این کوپن با حساب شما ذخیره نمی‌شود، چون از سقف مجاز گذشته یا '
            . 'شرطش کامل نیست؛ سقف تخفیف حساب شما ' . $cap . '٪ است (بر اساس '
            . 'کوپن درصدی مدیر فروشگاه؛ مبلغ ثابت هم حداکثر ' . $cap . '٪ حداقل '
            . 'خرید) و تاریخ انقضا حداکثر ' . $days . ' روز و سقف مصرف لازم است.';
        return $long ? $base . ' همین‌ها را اصلاح کنید یا با مدیر فروشگاه هماهنگ کنید.' : $base;
    }

    /** @param array<string,mixed> $coupon */
    private static function rejectCouponSave(int $couponId, array $coupon): void
    {
        AuditLog::recordRejection('coupon_cap_rejected', self::actorId(), [
            'coupon_id' => $couponId,
            'discount_type' => (string) ($coupon['discount_type'] ?? ''),
            'error' => 'coupon_cap_exceeded', 'reason' => 'seller_cap',
        ], 'shop_coupon', $couponId);
        if (function_exists('wp_die')) {
            wp_die(self::couponCapMessage(true), '', ['response' => 403]);
        }
        exit;
    }

    /**
     * Pre-save guard (priority 5, before Woo at 10): validates the
     * POSTed final values; rejection aborts before anything over
     * cap is written.
     */
    public static function guardCouponSavePre(int $couponId): void
    {
        if (!self::couponActorIsSeller() || !isset($_POST['discount_type'])) {
            return;
        }
        $expiryRaw = (string) self::unslash($_POST['expiry_date'] ?? '');
        $expiryTs = '' === $expiryRaw ? null : strtotime($expiryRaw . ' UTC');
        $coupon = [
            'discount_type' => (string) self::unslash($_POST['discount_type']),
            'amount' => WooRequestParse::decimal(self::unslash($_POST['coupon_amount'] ?? 0)) ?? 0.0,
            'minimum_amount' => WooRequestParse::decimal(self::unslash($_POST['minimum_amount'] ?? 0)) ?? 0.0,
            'free_shipping' => !empty($_POST['free_shipping']),
            'expiry_days_from_creation' => self::expiryDays($couponId, false === $expiryTs ? null : $expiryTs),
            'usage_limit' => '' === (string) ($_POST['usage_limit'] ?? '')
                ? null : (int) $_POST['usage_limit'],
            'usage_limit_per_user' => '' === (string) ($_POST['usage_limit_per_user'] ?? '')
                ? null : (int) $_POST['usage_limit_per_user'],
        ];
        if (!CouponCapGuard::validateSellerCoupon($coupon, CouponCapGuard::adminCouponCapPercent())['ok']) {
            self::rejectCouponSave($couponId, $coupon);
        }
    }

    /**
     * Post-save guard (priority 20, after Woo at 10): final meta
     * incl. the free_shipping flag; stamp + individual_use forced;
     * over-cap values neutralized and the coupon drafted.
     */
    /** @var array<string,bool> per-request final-review dedupe */
    private static array $couponReviewed = [];

    public static function guardCouponSave(int $couponId): void
    {
        if (!self::couponActorIsSeller() || !function_exists('get_post_meta')) {
            return;
        }
        $coupon = self::couponFromMeta($couponId);
        // Dedupe identical final meta within one request (the
        // classic priority-20 guard, save_post reconciliation
        // and REST final review all judge the same save).
        $fingerprint = $couponId . ':' . hash('sha256', (string) json_encode($coupon));
        if (isset(self::$couponReviewed[$fingerprint])) {
            return;
        }
        self::$couponReviewed[$fingerprint] = true;
        $decision = CouponCapGuard::validateSellerCoupon($coupon, CouponCapGuard::adminCouponCapPercent());
        self::stampSellerCoupon($couponId);
        if (!$decision['ok']) {
            if (function_exists('update_post_meta')) {
                update_post_meta($couponId, 'coupon_amount', '0');
                update_post_meta($couponId, 'free_shipping', 'no');
            }
            if (function_exists('wp_update_post')) {
                wp_update_post(['ID' => $couponId, 'post_status' => 'draft']);
            }
            AuditLog::recordRejection('coupon_cap_rejected', self::actorId(), [
                'coupon_id' => $couponId,
                'discount_type' => $coupon['discount_type'],
                'error' => 'coupon_cap_exceeded', 'reason' => 'seller_cap',
                'surface' => 'post_save',
            ], 'shop_coupon', $couponId);
            if (function_exists('set_transient')) {
                set_transient('jaam_coupon_notice_' . self::actorId(),
                    'کوپن از سقف مجاز گذشته بود و به‌صورت پیش‌نویس بدون تخفیف '
                    . 'ذخیره شد. ' . self::couponCapMessage(), 600);
            }
            return;
        }
        // Completion audit fail-closed (architect B4): a seller
        // coupon that cannot be audited is neutralized+drafted,
        // never left live unaudited.
        if (!AuditLog::record('coupon_saved', self::actorId(), [
            'coupon_id' => $couponId, 'discount_type' => $coupon['discount_type'],
        ], 'shop_coupon', $couponId)) {
            if (function_exists('update_post_meta')) {
                update_post_meta($couponId, 'coupon_amount', '0');
                update_post_meta($couponId, 'free_shipping', 'no');
            }
            if (function_exists('wp_update_post')) {
                wp_update_post(['ID' => $couponId, 'post_status' => 'draft']);
            }
            if (function_exists('set_transient')) {
                set_transient('jaam_coupon_notice_' . self::actorId(),
                    'ثبت گزارش حسابرسی کوپن انجام نشد و کوپن به‌صورت پیش‌نویس بدون تخفیف ماند.', 600);
            }
        }
    }

    /** @return array<string,mixed> */
    private static function couponFromMeta(int $couponId): array
    {
        $expiry = (string) get_post_meta($couponId, 'date_expires', true);
        $limit = (string) get_post_meta($couponId, 'usage_limit', true);
        $perUser = (string) get_post_meta($couponId, 'usage_limit_per_user', true);
        return [
            'discount_type' => (string) get_post_meta($couponId, 'discount_type', true),
            'amount' => WooRequestParse::decimal(get_post_meta($couponId, 'coupon_amount', true)) ?? 0.0,
            'minimum_amount' => WooRequestParse::decimal(get_post_meta($couponId, 'minimum_amount', true)) ?? 0.0,
            'free_shipping' => 'yes' === (string) get_post_meta($couponId, 'free_shipping', true),
            'expiry_days_from_creation' => self::expiryDays($couponId, '' === $expiry ? null : (int) $expiry),
            'usage_limit' => '' === $limit ? null : (int) $limit,
            'usage_limit_per_user' => '' === $perUser ? null : (int) $perUser,
        ];
    }

    private static function stampSellerCoupon(int $couponId): void
    {
        if (!function_exists('update_post_meta')) {
            return;
        }
        update_post_meta($couponId, '_jaam_seller_coupon', 'yes');
        update_post_meta($couponId, 'individual_use', 'yes');
        $stampedAt = function_exists('get_post_meta')
            ? (int) get_post_meta($couponId, '_jaam_seller_coupon_at', true) : 0;
        if ($stampedAt <= 0) {
            update_post_meta($couponId, '_jaam_seller_coupon_at', time());
        }
    }

    /**
     * REST coupon guard (named pre-insert hook): rejection is
     * coupon_cap_exceeded + details.reason=seller_cap.
     *
     * @param mixed $coupon WC_Coupon @param mixed $request @param mixed $creating
     * @return mixed
     */
    public static function guardCouponRest($coupon, $request = null, $creating = false)
    {
        if (!self::couponActorIsSeller() || !is_object($request)
            || !method_exists($request, 'get_params')) {
            return $coupon;
        }
        $params = (array) $request->get_params();
        $couponId = is_object($coupon) && method_exists($coupon, 'get_id')
            ? (int) $coupon->get_id() : 0;
        $idRefusal = self::restIdRefusal($request, $params, $creating,
            'coupon_cap_rejected', 'shop_coupon', 'coupon_cap_exceeded');
        if (null !== $idRefusal) {
            return $idRefusal;
        }
        // Sensitive meta_data is rejected outright (T2): Woo
        // applies it after props, which is how a seller coupon
        // gained free_shipping + no usage limit + no expiry
        // while its props looked capped.
        $sensitive = self::sensitiveMetaKeys($params, self::COUPON_SENSITIVE_META, self::persistedMetaByMid($coupon, $couponId));
        if ([] !== $sensitive) {
            AuditLog::recordRejection('coupon_cap_rejected', self::actorId(), [
                'coupon_id' => $couponId, 'surface' => 'rest_meta_data',
                'error' => 'coupon_cap_exceeded', 'reason' => 'seller_cap',
                'meta_keys' => $sensitive,
            ], 'shop_coupon', $couponId);
            if (class_exists('WP_Error')) {
                return new \WP_Error('coupon_cap_exceeded',
                    self::couponCapMessage(),
                    ['status' => 403, 'details' => ['reason' => 'seller_cap']]);
            }
            return $coupon;
        }
        $existing = static fn (string $method, mixed $fallback): mixed =>
            is_object($coupon) && method_exists($coupon, $method)
                ? $coupon->$method() : $fallback;
        $expiryTs = !empty($params['date_expires'])
            ? strtotime((string) $params['date_expires'])
            : (is_object($existing('get_date_expires', null))
                ? $existing('get_date_expires', null)->getTimestamp() : null);
        // Partial updates judge the merged final values, not
        // empty defaults (which only failed closed by accident).
        $data = [
            'discount_type' => (string) ($params['discount_type']
                ?? $existing('get_discount_type', '')),
            'amount' => array_key_exists('amount', $params)
                ? (WooRequestParse::decimal($params['amount']) ?? 0.0) : (float) $existing('get_amount', 0),
            'minimum_amount' => array_key_exists('minimum_amount', $params)
                ? (WooRequestParse::decimal($params['minimum_amount']) ?? 0.0) : (float) $existing('get_minimum_amount', 0),
            'free_shipping' => array_key_exists('free_shipping', $params)
                ? !empty($params['free_shipping'])
                : (bool) $existing('get_free_shipping', false),
            'expiry_days_from_creation' => self::expiryDays($couponId, false === $expiryTs ? null : $expiryTs),
            'usage_limit' => isset($params['usage_limit'])
                ? (int) $params['usage_limit']
                : ((int) $existing('get_usage_limit', 0) > 0
                    ? (int) $existing('get_usage_limit', 0) : null),
            'usage_limit_per_user' => isset($params['usage_limit_per_user'])
                ? (int) $params['usage_limit_per_user']
                : ((int) $existing('get_usage_limit_per_user', 0) > 0
                    ? (int) $existing('get_usage_limit_per_user', 0) : null),
        ];
        if (!CouponCapGuard::validateSellerCoupon($data, CouponCapGuard::adminCouponCapPercent())['ok']) {
            AuditLog::recordRejection('coupon_cap_rejected', self::actorId(), [
                'coupon_id' => $couponId, 'surface' => 'rest',
                'error' => 'coupon_cap_exceeded', 'reason' => 'seller_cap',
            ], 'shop_coupon', $couponId);
            if (class_exists('WP_Error')) {
                return new \WP_Error('coupon_cap_exceeded',
                    self::couponCapMessage(),
                    ['status' => 403, 'details' => ['reason' => 'seller_cap']]);
            }
            return $coupon;
        }
        if (is_object($coupon) && method_exists($coupon, 'set_individual_use')) {
            $coupon->set_individual_use(true);
            if (method_exists($coupon, 'update_meta_data')) {
                $coupon->update_meta_data('_jaam_seller_coupon', 'yes');
                $coupon->update_meta_data('_jaam_seller_coupon_at', time());
            }
        }
        return $coupon;
    }

    /**
     * save_post reconciliation: any seller path gets its FINAL
     * meta re-judged. Fix round 2 (T2): the old early return
     * (stamp + individual_use present) skipped exactly the
     * final-meta review that catches meta_data writes.
     */
    public static function reconcileCouponSave(int $couponId, mixed $post = null): void
    {
        if (!self::couponActorIsSeller() || !function_exists('get_post_meta')) {
            return;
        }
        self::guardCouponSave($couponId);
    }

    /** REST post-save final-meta review for coupons. */
    public static function reviewCouponRestFinal($coupon = null, $request = null, $creating = false): void
    {
        if (is_object($coupon) && method_exists($coupon, 'get_id')) {
            self::guardCouponSave((int) $coupon->get_id());
        }
    }

    // ---------- aggregate cap ----------

    /** @param object $coupon WC_Coupon */
    private static function couponIsSellerStamped(object $coupon): bool
    {
        return method_exists($coupon, 'get_meta')
            && 'yes' === (string) $coupon->get_meta('_jaam_seller_coupon');
    }

    public static function guardAggregate(bool $valid, object $coupon): bool
    {
        if (!$valid || !function_exists('WC') || null === WC() || !isset(WC()->cart)) {
            return $valid;
        }
        $cart = WC()->cart;
        $hasSeller = self::couponIsSellerStamped($coupon);
        $appliedCodes = method_exists($cart, 'get_applied_coupons')
            ? (array) $cart->get_applied_coupons() : [];
        if (!$hasSeller) {
            foreach ($appliedCodes as $code) {
                $applied = class_exists('WC_Coupon') ? new \WC_Coupon((string) $code) : null;
                if (is_object($applied) && self::couponIsSellerStamped($applied)) {
                    $hasSeller = true;
                    break;
                }
            }
        }
        if (!$hasSeller) {
            return $valid;
        }
        $subtotal = (float) $cart->get_subtotal();
        $existing = (float) $cart->get_discount_total();
        $code = method_exists($coupon, 'get_code') ? (string) $coupon->get_code() : '';
        $alreadyApplied = '' !== $code && in_array(strtolower($code),
            array_map(static fn ($c): string => strtolower((string) $c), $appliedCodes), true);
        $thisDiscount = $alreadyApplied ? 0.0 : CouponCapGuard::estimateDiscount(
            method_exists($coupon, 'get_discount_type') ? (string) $coupon->get_discount_type() : '',
            method_exists($coupon, 'get_amount') ? (float) $coupon->get_amount() : 0.0,
            $subtotal
        );
        $decision = CouponCapGuard::validateAggregateProspective(
            $subtotal, $existing, $thisDiscount, true, CouponCapGuard::adminCouponCapPercent());
        if (!$decision['ok']) {
            AuditLog::recordRejection('coupon_aggregate_rejected', self::actorId(), [
                'code' => $code, 'error' => 'coupon_invalid', 'reason' => 'aggregate_cap',
            ], 'shop_coupon');
            $GLOBALS['jaam_aggregate_cap_rejected'] = true;
            return false;
        }
        return $valid;
    }

    /** Catalog message for aggregate rejection (08/02 §1.7 verbatim). */
    public static function couponErrorMessage(string $message, int $code = 0, mixed $coupon = null): string
    {
        if (!empty($GLOBALS['jaam_aggregate_cap_rejected'])) {
            $GLOBALS['jaam_aggregate_cap_rejected'] = false;
            return 'مجموع تخفیف کدهای واردشده از سقف مجاز گذشته است؛ یکی از کدها را حذف کنید یا بدون کد ادامه دهید.';
        }
        return $message;
    }

    /** Classic checkout re-check (named hook). */
    public static function guardAggregateCheckout(array $data = [], mixed $errors = null): void
    {
        if (!function_exists('WC') || null === WC() || !isset(WC()->cart)) {
            return;
        }
        $cart = WC()->cart;
        $hasSeller = false;
        foreach ((array) $cart->get_applied_coupons() as $code) {
            $applied = class_exists('WC_Coupon') ? new \WC_Coupon((string) $code) : null;
            if (is_object($applied) && self::couponIsSellerStamped($applied)) {
                $hasSeller = true;
                break;
            }
        }
        if (!$hasSeller) {
            return;
        }
        $decision = CouponCapGuard::validateAggregate(
            (float) $cart->get_subtotal(), (float) $cart->get_discount_total(), true,
            CouponCapGuard::adminCouponCapPercent());
        if (!$decision['ok'] && is_object($errors) && method_exists($errors, 'add')) {
            AuditLog::recordRejection('coupon_aggregate_rejected', self::actorId(),
                ['surface' => 'checkout', 'reason' => 'aggregate_cap'], 'shop_coupon');
            $errors->add('coupon_invalid',
                'مجموع تخفیف کدهای واردشده از سقف مجاز گذشته است؛ یکی از کدها را حذف کنید یا بدون کد ادامه دهید.');
        }
    }

    /** Store API re-check before the order finalizes (named hook). */
    public static function guardAggregateStoreApi(mixed $order = null, mixed $request = null): void
    {
        if (!function_exists('WC') || null === WC() || !isset(WC()->cart)) {
            return;
        }
        $cart = WC()->cart;
        $hasSeller = false;
        foreach ((array) $cart->get_applied_coupons() as $code) {
            $applied = class_exists('WC_Coupon') ? new \WC_Coupon((string) $code) : null;
            if (is_object($applied) && self::couponIsSellerStamped($applied)) {
                $hasSeller = true;
                break;
            }
        }
        if (!$hasSeller) {
            return;
        }
        $decision = CouponCapGuard::validateAggregate(
            (float) $cart->get_subtotal(), (float) $cart->get_discount_total(), true,
            CouponCapGuard::adminCouponCapPercent());
        if (!$decision['ok']) {
            AuditLog::recordRejection('coupon_aggregate_rejected', self::actorId(),
                ['surface' => 'store_api', 'reason' => 'aggregate_cap'], 'shop_coupon');
            throw new \Exception(
                'مجموع تخفیف کدهای واردشده از سقف مجاز گذشته است؛ یکی از کدها را حذف کنید یا بدون کد ادامه دهید.'
            );
        }
    }

    // ---------- substitute / cheap creation guard (T6) ----------

    /**
     * Candidates for the substitute guard: every catalog row
     * (publish/draft/private, incl. out-of-stock/inquiry) with
     * its 30-day baseline, plus historical names abandoned
     * within 180 days (renamed-away and trashed products).
     *
     * @return array<int,array<string,mixed>>
     */
    private static function substituteCandidates(int $excludeId): array
    {
        $candidates = [];
        foreach (WooPriceRepository::rows() as $row) {
            $id = (int) $row['id'];
            if ($id === $excludeId || (int) ($row['parent_id'] ?? 0) > 0) {
                continue;
            }
            $candidates[$id] = [
                'id' => $id,
                'title' => (string) ($row['title'] ?? ''),
                'sku' => (string) ($row['sku'] ?? ''),
                'brand_key' => function_exists('get_post_meta')
                    ? (string) get_post_meta($id, '_jaam_brand_key', true) : '',
                'baseline_regular' => $row['baseline_regular'] ?? $row['regular_price'] ?? null,
                'baseline_sale' => $row['baseline_sale'] ?? $row['sale_price'] ?? null,
                'abandoned_at' => null,
                'names' => [],
            ];
        }
        $history = self::history();
        if (null !== $history) {
            $since = time() - SubstituteProductGuard::WINDOW_DAYS * 86400;
            foreach ($history->store()->recentNames($since) as $name) {
                $id = (int) $name['product_id'];
                if ($id === $excludeId) {
                    continue;
                }
                if (isset($candidates[$id])) {
                    $candidates[$id]['names'][] = (string) $name['title'];
                    continue;
                }
                // Trashed/unpublished/renamed-away product: its
                // baseline comes from price history.
                $baseline = $history->baseline($id);
                $candidates[$id] = [
                    'id' => $id,
                    'title' => (string) $name['title'],
                    'sku' => '',
                    'brand_key' => function_exists('get_post_meta')
                        ? (string) get_post_meta($id, '_jaam_brand_key', true) : '',
                    'baseline_regular' => $baseline['regular'],
                    'baseline_sale' => $baseline['sale'],
                    'abandoned_at' => $name['abandoned_at'],
                    'names' => [(string) $name['title']],
                ];
            }
        }
        return array_values($candidates);
    }

    /** Substitute/creation decision + audit; true = may proceed.
     * Fix round 10 (wp-woo §3): first-pricing an EXISTING id
     * with price history is judged against its OWN baseline
     * (clear-then-reprice cannot reset the cap); only a
     * genuine no-history product takes the substitute path. */
    private static function substituteDecision(
        int $productId,
        string $title,
        string $sku,
        string $brandKey,
        ?int $newRegular,
        ?int $newSale,
        array $confirmSource,
        string $surface
    ): bool {
        $own = $productId > 0 ? self::history()?->baseline($productId) : null;
        if (null !== ($own['regular'] ?? null) || null !== ($own['sale'] ?? null)) {
            return self::priceDecision($productId, null, $newRegular,
                null, $newSale, $confirmSource, $surface);
        }
        $invalidAmount = WooRequestParse::AMOUNT_INVALID === abs($newRegular ?? 0) || WooRequestParse::AMOUNT_INVALID === abs($newSale ?? 0);
        $decision = SubstituteProductGuard::creationDecision(
            ['title' => $title, 'sku' => $sku, 'brand_key' => $brandKey,
             'regular_price' => $newRegular, 'sale_price' => $newSale],
            self::substituteCandidates($productId),
            self::isAdmin(),
            self::confirmedWithReason($confirmSource)
        );
        $details = [
            'product_id' => $productId, 'surface' => $surface,
            'similar_id' => $decision['similar_id'],
            'route' => $decision['route'],
            'baseline_regular' => $decision['baseline_regular'],
            'baseline_sale' => $decision['baseline_sale'],
            'new_regular' => WooRequestParse::AMOUNT_INVALID === abs($newRegular ?? 0) ? 'overflow' : $newRegular,
            'new_sale' => WooRequestParse::AMOUNT_INVALID === abs($newSale ?? 0) ? 'overflow' : $newSale,
            'reasons' => $invalidAmount && !self::isAdmin()
                ? ['amount_invalid'] : $decision['reasons'],
            'reason_text' => WooRequestParse::reasonText($confirmSource['jaam_price_change_reason'] ?? ''),
        ];
        if ('allow' === $decision['decision']
            && !($invalidAmount && !self::isAdmin())) {
            if (null !== $decision['similar_id']) {
                return AuditLog::record('price_single_confirmed',
                    self::actorId(), $details, 'product', $productId);
            }
            return true; // genuinely new product, initial price exempt
        }
        AuditLog::recordRejection('substitute_product_rejected',
            self::actorId(), $details, 'product', $productId);
        return false;
    }

    // ---------- single-price guard ----------

    /**
     * Per-variation second-confirm source (fix round 3): the
     * variation form names its fields
     * jaam_price_second_confirm_variation[<id>] /
     * jaam_price_change_reason_variation[<id>] (new variations:
     * [new_<loop>]), so each variation's confirm + reason is
     * its own instead of last-pair-wins top-level names. The
     * top-level pair stays as fallback for other surfaces.
     *
     * @return array{jaam_price_second_confirm:mixed,jaam_price_change_reason:string}
     */
    public static function variationConfirmSource(array $post, int $variationId, int $index): array
    {
        $confirms = is_array($post['jaam_price_second_confirm_variation'] ?? null)
            ? $post['jaam_price_second_confirm_variation'] : [];
        $reasons = is_array($post['jaam_price_change_reason_variation'] ?? null)
            ? $post['jaam_price_change_reason_variation'] : [];
        foreach ([$variationId, (string) $variationId, 'new_' . $index, $index] as $key) {
            if (array_key_exists($key, $confirms) || array_key_exists($key, $reasons)) {
                return [
                    'jaam_price_second_confirm' => $confirms[$key] ?? '',
                    'jaam_price_change_reason' => WooRequestParse::reasonText($reasons[$key] ?? ''),
                ];
            }
        }
        return [
            'jaam_price_second_confirm' => $post['jaam_price_second_confirm'] ?? '',
            'jaam_price_change_reason' => WooRequestParse::reasonText($post['jaam_price_change_reason'] ?? ''),
        ];
    }

    public static function confirmedWithReason(array $source): bool
    {
        return is_scalar($source['jaam_price_second_confirm'] ?? null) && !empty($source['jaam_price_second_confirm'])
            && '' !== WooRequestParse::reasonText($source['jaam_price_change_reason'] ?? '');
    }

    /**
     * Shared decision + audit. Returns true when the save may
     * proceed; false after auditing a rejection (caller aborts).
     */
    private static function priceDecision(
        int $productId,
        ?int $oldRegular,
        ?int $newRegular,
        ?int $oldSale,
        ?int $newSale,
        array $confirmSource,
        string $surface
    ): bool {
        if ($oldRegular === $newRegular && $oldSale === $newSale) {
            return true;
        }
        $history = self::history();
        $baseline = $history?->baseline($productId, $oldRegular, $oldSale, self::actorId())
            ?? ['regular' => $oldRegular, 'sale' => $oldSale];
        $isAdmin = self::isAdmin();
        $invalidAmount = WooRequestParse::AMOUNT_INVALID === abs($newRegular ?? 0) || WooRequestParse::AMOUNT_INVALID === abs($newSale ?? 0);
        // Cleared state (r10): step is judged vs own baseline.
        $decision = CouponCapGuard::singlePriceDecision(
            $oldRegular ?? (null === $oldSale ? $baseline['regular'] : null), $newRegular,
            $oldSale ?? (null === $oldRegular ? $baseline['sale'] : null), $newSale,
            $baseline['regular'], $baseline['sale'],
            $isAdmin, self::confirmedWithReason($confirmSource)
        );
        $details = [
            'product_id' => $productId, 'surface' => $surface,
            'old_regular' => $oldRegular,
            'new_regular' => WooRequestParse::AMOUNT_INVALID === abs($newRegular ?? 0) ? 'overflow' : $newRegular,
            'old_sale' => $oldSale,
            'new_sale' => WooRequestParse::AMOUNT_INVALID === abs($newSale ?? 0) ? 'overflow' : $newSale,
            'baseline_regular' => $baseline['regular'],
            'baseline_sale' => $baseline['sale'],
            'reasons' => $invalidAmount && !$isAdmin
                ? ['amount_invalid'] : $decision['reasons'],
            'reason_text' => WooRequestParse::reasonText($confirmSource['jaam_price_change_reason'] ?? ''),
        ];
        if ('allow' === $decision['decision']
            && !($invalidAmount && !$isAdmin)) {
            $event = self::confirmedWithReason($confirmSource) && !$isAdmin
                ? 'price_single_confirmed' : 'price_single_changed';
            return AuditLog::record($event, self::actorId(), $details, 'product', $productId);
        }
        AuditLog::recordRejection('price_single_rejected', self::actorId(), $details, 'product', $productId);
        return false;
    }

    /**
     * Graceful price rejection (fix round 4): queue an admin
     * error + per-user notice instead of wp_die. The caller
     * restores the persisted price into the posted/object
     * values, so Woo saves every other field and the price
     * simply stays — fail-closed on money, not on the form.
     */
    private static function priceRejectedNotice(): void
    {
        $message = 'تغییر قیمت از سقف مجاز گذشته است یا تأیید دوم با دلیل ندارد؛ قیمت قبلی ماند و بقیه تغییرات ذخیره شد. برای تغییر بیش از ۲۰٪ با مدیر فروشگاه هماهنگ کنید.';
        if (class_exists('WC_Admin_Meta_Boxes')
            && method_exists('WC_Admin_Meta_Boxes', 'add_error')) {
            \WC_Admin_Meta_Boxes::add_error($message);
        }
        if (function_exists('set_transient')) {
            set_transient('jaam_price_notice_' . self::actorId(), $message, 300);
        }
    }

    private static function postedPrice(string $key): ?int
    {
        if (!isset($_POST[$key]) || !is_scalar($_POST[$key])
            || '' === (string) $_POST[$key]) {
            return null;
        }
        // Decimal mirror (r8): "95e4" stores 954, not 950000.
        return WooRequestParse::priceInt(self::unslash($_POST[$key]));
    }

    /**
     * Sale-date effective-price decision (fix round 5,
     * wp-woo 5): moving _sale_price_dates_from earlier or
     * clearing _sale_price_dates_to activates/extends a
     * pre-set sale price without touching regular/sale, so
     * priceDecision() early-returned and the effective
     * price dropped past the seller cap unjudged. An
     * EXPANSION of the sale window is judged by the
     * sale-vs-regular gap with the same bands as a price
     * cut (>20% reject, 10-20% second confirm); shrinking
     * or delaying the window (effective price rises) and
     * unchanged dates pass. Admins pass.
     *
     * @return array{decision:string,reasons:string[],gap_percent:?float}
     */
    public static function saleDateDecision(
        ?int $regular, ?int $sale,
        ?int $oldFrom, ?int $oldTo, ?int $newFrom, ?int $newTo,
        bool $isAdmin = false, bool $confirmedWithReason = false
    ): array {
        $pass = ['decision' => 'allow', 'reasons' => [],
            'gap_percent' => null];
        if ($isAdmin || ($oldFrom === $newFrom && $oldTo === $newTo)) {
            return $pass;
        }
        $expands = (null !== $oldFrom
                && (null === $newFrom || $newFrom < $oldFrom))
            || (null !== $oldTo
                && (null === $newTo || $newTo > $oldTo));
        if (!$expands || null === $regular || null === $sale
            || $regular <= 0 || $sale >= $regular) {
            return $pass;
        }
        $gap = ($regular - $sale) / $regular * 100.0;
        if ($gap > 20.0) {
            return ['decision' => 'reject',
                'reasons' => ['sale_date_effective_price_cut'],
                'gap_percent' => $gap];
        }
        if ($gap >= 10.0 && !$confirmedWithReason) {
            return ['decision' => 'confirm',
                'reasons' => ['second_confirm_required',
                    'sale_date_effective_price_cut'],
                'gap_percent' => $gap];
        }
        return ['decision' => 'allow', 'reasons' => [],
            'gap_percent' => $gap];
    }

    /** Parse a posted sale date in the SITE timezone (r6 §9). */
    public static function parseSaleDate(mixed $value, bool $endOfDay = false): ?int
    {
        return SaleDateClock::parse($value, $endOfDay);
    }

    /** Form bound as Woo stores it: day-truncated (r7). */
    public static function parseFormSaleDate(mixed $value, bool $endOfDay = false): ?int
    {
        return SaleDateClock::parseFormBound($value, $endOfDay);
    }

    /** Quick-edit bound: Woo accepts only ''/Y-m-d; a timed
     *  string leaves the persisted bound unchanged (r7). */
    public static function parseQuickEditSaleDate(mixed $value, bool $endOfDay, ?int $persisted): ?int
    {
        $text = is_scalar($value) ? trim((string) $value) : '';
        if ('' === $text) {
            return null;
        }
        return 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)
            ? SaleDateClock::parseFormBound($text, $endOfDay) : $persisted;
    }

    /**
     * Audit + decide one sale-date change. True = may save.
     *
     * @param array<string,mixed>|null $row persisted currentRow
     * @param array<string,mixed> $confirmSource
     */
    private static function saleDatesAllowed(
        int $productId, ?array $row, ?int $newRegular, ?int $newSale,
        ?int $newFrom, ?int $newTo, array $confirmSource, string $surface
    ): bool {
        $oldFrom = isset($row['sale_date_from'])
            ? (null === $row['sale_date_from'] ? null
                : (int) $row['sale_date_from']) : null;
        $oldTo = isset($row['sale_date_to'])
            ? (null === $row['sale_date_to'] ? null
                : (int) $row['sale_date_to']) : null;
        if ($oldFrom === $newFrom && $oldTo === $newTo) {
            return true;
        }
        // Callers pass EFFECTIVE prices; null is a real clear
        // (type change), never fall back to the persisted row.
        $decision = self::saleDateDecision(
            $newRegular, $newSale,
            $oldFrom, $oldTo, $newFrom, $newTo,
            self::isAdmin(), self::confirmedWithReason($confirmSource));
        $details = [
            'product_id' => $productId, 'surface' => $surface,
            'old_sale_date_from' => $oldFrom,
            'new_sale_date_from' => $newFrom,
            'old_sale_date_to' => $oldTo,
            'new_sale_date_to' => $newTo,
            'gap_percent' => $decision['gap_percent'],
            'reasons' => $decision['reasons'],
        ];
        if ('allow' === $decision['decision']) {
            return AuditLog::record(
                self::confirmedWithReason($confirmSource)
                    && !self::isAdmin()
                    ? 'price_single_confirmed' : 'price_single_changed',
                self::actorId(), $details, 'product', $productId);
        }
        AuditLog::recordRejection('price_single_rejected',
            self::actorId(), $details, 'product', $productId);
        return false;
    }

    /** Restore posted sale dates to the persisted window. */
    private static function restorePostedSaleDates(
        array &$target, string $fromKey, string $toKey, ?array $row,
        int $id = 0
    ): void {
        $fmt = static fn (mixed $ts): string =>
            SaleDateClock::formatDate(null === $ts ? null : (int) $ts);
        $target[$fromKey] = $fmt($row['sale_date_from'] ?? null);
        $target[$toKey] = $fmt($row['sale_date_to'] ?? null);
        // Y-m-d truncates a midday bound in Woo's save; the
        // exact persisted epochs re-assert after it (r9).
        RestSaleDates::queueExactRestore($id, $row);
    }

    /**
     * Product meta save, before Woo writes prices (priority
     * 5; Woo reads $_POST at 10). Rejection restores the
     * persisted prices into $_POST and returns false; the
     * rest of the product form saves.
     */
    public static function guardSinglePrice(int $productId): bool
    {
        $row = WooPriceRepository::currentRow($productId);
        $typeClear = TypeClearSync::typeClears(
            self::unslash($_POST['product-type'] ?? null), $row);
        TypeClearSync::bindTypeClear($productId, false); // r11: new save supersedes stale purge
        TypeClearSync::bindSyncHeal($productId, false); // r16/r17: same stale rule for the sync queue
        if (!isset($_POST['_regular_price']) && !isset($_POST['_sale_price'])
            && !isset($_POST['_sale_price_dates_from'])
            && !isset($_POST['_sale_price_dates_to']) && !$typeClear) {
            // Routine save, no price surface: still queue
            // the unified grouped/variable sync (r17).
            self::bindSyncQueue($productId,
                self::unslash($_POST['product-type'] ?? null));
            return true;
        }
        $oldRegular = $row['regular_price'] ?? null;
        $oldSale = $row['sale_price'] ?? null;
        if (null === $oldRegular && null === $oldSale && !$typeClear) {
            $title = (string) self::unslash($_POST['post_title']
                ?? (function_exists('get_the_title') ? get_the_title($productId) : ''));
            $ok = self::substituteDecision($productId, $title,
                (string) self::unslash($_POST['_sku'] ?? ''),
                function_exists('get_post_meta')
                    ? (string) get_post_meta($productId, '_jaam_brand_key', true) : '',
                self::postedPrice('_regular_price'),
                self::postedPrice('_sale_price'), $_POST, 'product_meta_create');
        } else {
            $ok = self::priceDecision(
                $productId, $oldRegular,
                $typeClear ? null : self::postedPrice('_regular_price'),
                $oldSale, $typeClear ? null : self::postedPrice('_sale_price'),
                $_POST, $typeClear ? 'product_meta_type_clear' : 'product_meta'
            );
            if ($ok && ($typeClear || isset($_POST['_sale_price_dates_from'])
                    || isset($_POST['_sale_price_dates_to']))) {
                $ok = self::saleDatesAllowed($productId, $row,
                    $typeClear ? null : (self::postedPrice('_regular_price') ?? $oldRegular),
                    $typeClear ? null : (self::postedPrice('_sale_price') ?? $oldSale),
                    $typeClear ? null : self::parseFormSaleDate(self::unslash(
                        $_POST['_sale_price_dates_from'] ?? '')),
                    $typeClear ? null : self::parseFormSaleDate(self::unslash(
                        $_POST['_sale_price_dates_to'] ?? ''), true),
                    $_POST, $typeClear ? 'product_meta_type_clear_dates' : 'product_meta_sale_dates');
            }
        }
        // Admin type-clear purges retained meta too (r11); blank posted
        // prices + dates — Woo re-writes both, poisoning purge (r13).
        TypeClearSync::bindTypeClear($productId, $typeClear && $ok);
        // Sync binds even on price rejection: other fields
        // save, rows re-prove from children (r17).
        self::bindSyncQueue($productId,
            self::unslash($_POST['product-type'] ?? null));
        if ($typeClear && $ok) $_POST['_regular_price'] = $_POST['_sale_price'] = $_POST['_sale_price_dates_from'] = $_POST['_sale_price_dates_to'] = '';
        if (!$ok) {
            if ($typeClear) {
                unset($_POST['product-type']); // Woo keeps old type
            }
            $_POST['_regular_price'] = null === $oldRegular ? '' : (string) $oldRegular;
            $_POST['_sale_price'] = null === $oldSale ? '' : (string) $oldSale;
            self::restorePostedSaleDates($_POST,
                '_sale_price_dates_from', '_sale_price_dates_to', $row, $productId);
            self::priceRejectedNotice();
            return false;
        }
        return true;
    }

    public static function recordSinglePrice(int $productId): void
    {
        TypeClearSync::applyTypeClear($productId);
        TypeClearSync::applySyncHeal($productId); // r17 unified sync resync, zero audit
        $row = WooPriceRepository::currentRow($productId);
        if (null !== $row) {
            self::history()?->record($productId, $row['regular_price'],
                $row['sale_price'], 'single', self::actorId());
        }
    }

    /**
     * Bind the unified grouped/variable sync queue (r17):
     * form/REST apply it in record hooks; quick/bulk have
     * no post-save hook, so a needed sync registers the
     * shutdown-11 resync in EVERY branch (title/status,
     * bulk non-price, price-refused) — priority 11, after
     * Woo's deferred raw sync (10), re-binding at fire so
     * a later same-request save cannot consume it (r19).
     * Queues only — no history insert; simple never queue.
     */
    private static function bindSyncQueue(
        int $id, mixed $postedType, bool $shutdown = false
    ): void {
        $needed = TypeClearSync::syncNeeded($id, $postedType);
        TypeClearSync::bindSyncHeal($id, $needed);
        if ($needed && $shutdown) {
            GroupedChildSync::queueShutdownSync($id);
        } elseif ($needed) {
            GroupedChildSync::queueShutdownSyncOnConversion($id, $postedType);
        }
    }

    /**
     * Variation decision shared by the object hook and the
     * posted-values entry point. Returns true when the new
     * prices may persist.
     */
    private static function variationPriceAllowed(
        int $variationId, int $index, ?int $newRegular, ?int $newSale,
        ?int $newFrom = null, ?int $newTo = null, bool $datesPosted = false
    ): bool {
        $row = WooPriceRepository::currentRow($variationId);
        $oldRegular = $row['regular_price'] ?? null;
        $oldSale = $row['sale_price'] ?? null;
        if (null === $oldRegular && null === $oldSale) {
            $parentId = (int) ($row['parent_id'] ?? 0);
            $parent = $parentId > 0 ? WooPriceRepository::currentRow($parentId) : null;
            $sku = is_array($_POST['variable_sku'] ?? null)
                ? (string) self::unslash($_POST['variable_sku'][$index] ?? '') : '';
            return self::substituteDecision($variationId,
                (string) ($parent['title'] ?? ''), $sku, '',
                $newRegular, $newSale,
                self::variationConfirmSource($_POST, $variationId, $index),
                'variation_create');
        }
        $ok = self::priceDecision(
            $variationId, $oldRegular, $newRegular, $oldSale, $newSale,
            self::variationConfirmSource($_POST, $variationId, $index),
            'variation'
        );
        if ($ok && $datesPosted) {
            $ok = self::saleDatesAllowed($variationId, $row,
                $newRegular, $newSale,
                $newFrom, $newTo,
                self::variationConfirmSource($_POST, $variationId, $index),
                'variation_sale_dates');
        }
        return $ok;
    }

    /**
     * woocommerce_admin_process_variation_object: props are
     * set from $_POST, the variation is NOT yet saved.
     * Rejection restores persisted prices on the object; the
     * variation's other fields save normally.
     *
     * @param mixed $variation WC_Product_Variation @param mixed $index
     */
    public static function guardVariationPriceObject($variation = null, $index = 0): bool
    {
        if (!is_object($variation) || !method_exists($variation, 'get_id')) {
            return true;
        }
        $variationId = (int) $variation->get_id();
        $newRegular = method_exists($variation, 'get_regular_price')
            ? WooRequestParse::priceInt($variation->get_regular_price()) : null;
        $newSale = method_exists($variation, 'get_sale_price')
            ? WooRequestParse::priceInt($variation->get_sale_price()) : null;
        $newFrom = method_exists($variation, 'get_date_on_sale_from')
            ? self::parseSaleDate($variation->get_date_on_sale_from()) : null;
        $newTo = method_exists($variation, 'get_date_on_sale_to')
            ? self::parseSaleDate($variation->get_date_on_sale_to()) : null;
        if (self::variationPriceAllowed(
                $variationId, (int) $index, $newRegular, $newSale,
                $newFrom, $newTo, true)) {
            return true;
        }
        RestSaleDates::restoreVariationObject($variation,
            WooPriceRepository::currentRow($variationId));
        self::priceRejectedNotice();
        return false;
    }

    /**
     * Posted-values variation entry point (kept for direct
     * callers/tests): rejection restores $_POST prices.
     */
    public static function guardVariationPrice(int $variationId, int $index = 0): bool
    {
        $regulars = is_array($_POST['variable_regular_price'] ?? null)
            ? $_POST['variable_regular_price'] : [];
        $sales = is_array($_POST['variable_sale_price'] ?? null)
            ? $_POST['variable_sale_price'] : [];
        $regular = $regulars[$index] ?? null;
        $sale = $sales[$index] ?? null;
        $froms = is_array($_POST['variable_sale_price_dates_from'] ?? null)
            ? $_POST['variable_sale_price_dates_from'] : [];
        $tos = is_array($_POST['variable_sale_price_dates_to'] ?? null)
            ? $_POST['variable_sale_price_dates_to'] : [];
        $datesPosted = array_key_exists($index, $froms)
            || array_key_exists($index, $tos);
        if (null === $regular && null === $sale && !$datesPosted) {
            return true;
        }
        $ok = self::variationPriceAllowed($variationId, $index,
            WooRequestParse::priceInt($regular),
            WooRequestParse::priceInt($sale),
            self::parseFormSaleDate($froms[$index] ?? ''),
            self::parseFormSaleDate($tos[$index] ?? '', true), $datesPosted);
        if (!$ok) {
            $row = WooPriceRepository::currentRow($variationId);
            $_POST['variable_sale_price_dates_from'][$index] =
                SaleDateClock::formatDate($row['sale_date_from'] ?? null);
            $_POST['variable_sale_price_dates_to'][$index] =
                SaleDateClock::formatDate($row['sale_date_to'] ?? null);
            $_POST['variable_regular_price'][$index] =
                null === ($row['regular_price'] ?? null)
                    ? '' : (string) $row['regular_price'];
            $_POST['variable_sale_price'][$index] =
                null === ($row['sale_price'] ?? null)
                    ? '' : (string) $row['sale_price'];
            RestSaleDates::queueExactRestore($variationId, $row);
            self::priceRejectedNotice();
            return false;
        }
        return true;
    }

    public static function recordVariationPrice(int $variationId, int $index = 0): void
    {
        self::recordSinglePrice($variationId);
    }

    /**
     * woocommerce_product_bulk_and_quick_edit priority 5 —
     * before Woo's handler (10) reads $_REQUEST and saves.
     * Quick edit: price decision, rejection restores the
     * persisted prices in $_REQUEST/$_POST. Bulk edit:
     * seller price changes are refused by stripping the
     * price-change keys (other bulk fields still apply);
     * admin passes audited. One audit per affected product.
     *
     * @param mixed $postId @param mixed $post
     */
    public static function guardBulkQuickEditPrice($postId = 0, $post = null): bool
    {
        $postId = (int) $postId;
        if ($postId <= 0 || !is_object($post)
            || 'product' !== (string) ($post->post_type ?? '')) {
            return true;
        }
        if (!empty($_REQUEST['woocommerce_quick_edit'])) {
            return self::guardQuickEditValues($postId);
        }
        return self::guardBulkEditValues($postId);
    }

    private static function guardQuickEditValues(int $productId): bool
    {
        TypeClearSync::bindTypeClear($productId, false); // stale purge superseded; quick edit cannot type-clear
        self::bindSyncQueue($productId, null, true); // r17: heal/resync + shutdown record, title/status too
        if (!isset($_REQUEST['_regular_price'])
            && !isset($_REQUEST['_sale_price'])
            && !isset($_REQUEST['_sale_price_dates_from'])
            && !isset($_REQUEST['_sale_price_dates_to'])) {
            return true;
        }
        $row = WooPriceRepository::currentRow($productId);
        $oldRegular = $row['regular_price'] ?? null;
        $oldSale = $row['sale_price'] ?? null;
        $posted = static fn (string $key): ?int =>
            !isset($_REQUEST[$key]) || !is_scalar($_REQUEST[$key])
                ? null : WooRequestParse::priceInt($_REQUEST[$key]);
        $ok = self::priceDecision(
            $productId, $oldRegular, $posted('_regular_price'),
            $oldSale, $posted('_sale_price'), $_REQUEST, 'quick_edit'
        );
        if ($ok && (isset($_REQUEST['_sale_price_dates_from'])
                || isset($_REQUEST['_sale_price_dates_to']))) {
            $ok = self::saleDatesAllowed($productId, $row,
                $posted('_regular_price') ?? $oldRegular,
                $posted('_sale_price') ?? $oldSale,
                self::parseQuickEditSaleDate($_REQUEST['_sale_price_dates_from'] ?? '', false, $row['sale_date_from'] ?? null),
                self::parseQuickEditSaleDate($_REQUEST['_sale_price_dates_to'] ?? '', true, $row['sale_date_to'] ?? null),
                $_REQUEST, 'quick_edit_sale_dates');
        }
        if (!$ok) {
            $_REQUEST['_regular_price'] = $_POST['_regular_price'] =
                null === $oldRegular ? '' : (string) $oldRegular;
            $_REQUEST['_sale_price'] = $_POST['_sale_price'] =
                null === $oldSale ? '' : (string) $oldSale;
            self::restorePostedSaleDates($_REQUEST,
                '_sale_price_dates_from', '_sale_price_dates_to', $row, $productId);
            $_POST['_sale_price_dates_from'] =
                $_REQUEST['_sale_price_dates_from'];
            $_POST['_sale_price_dates_to'] =
                $_REQUEST['_sale_price_dates_to'];
            self::priceRejectedNotice();
            return false;
        }
        if (function_exists('add_action')) {
            // Priority 11: after Woo deferred raw sync (10), r19.
            add_action('shutdown', static function () use ($productId): void {
                self::recordSinglePrice($productId);
            }, 11);
        }
        return true;
    }

    /** @var array<int,bool> bulk price decision per product this request */
    private static array $bulkPriceDecided = [];

    private static function guardBulkEditValues(int $productId): bool
    {
        TypeClearSync::bindTypeClear($productId, false); // stale purge superseded; bulk edit cannot type-clear
        self::bindSyncQueue($productId, null, true); // r17: heal/resync + shutdown record, non-price/refused too
        $priceChange = false;
        foreach (['change_regular_price', 'change_sale_price'] as $key) {
            if (!empty($_REQUEST[$key])) {
                $priceChange = true;
                break;
            }
        }
        if (!$priceChange) {
            if (isset(self::$bulkPriceDecided[$productId])) {
                return self::$bulkPriceDecided[$productId];
            }
            // Keys already stripped for an earlier product in
            // this bulk request: still audit this product's
            // refused price change once.
            if (!empty(self::$bulkPriceDecided['_stripped'])) {
                AuditLog::recordRejection('price_single_rejected',
                    self::actorId(), [
                        'product_id' => $productId, 'surface' => 'bulk_edit',
                        'reasons' => ['bulk_edit_price_forbidden_for_seller'],
                    ], 'product', $productId);
                self::$bulkPriceDecided[$productId] = false;
                return false;
            }
            return true;
        }
        if (self::isAdmin()) {
            AuditLog::recordChecked('price_single_changed', self::actorId(), [
                'product_id' => $productId, 'surface' => 'bulk_edit',
            ], 'product', $productId);
            if (function_exists('add_action')) {
                add_action('shutdown', static function () use ($productId): void {
                    self::recordSinglePrice($productId);
                }, 11); // after Woo deferred raw sync (10), r19
            }
            return true;
        }
        AuditLog::recordRejection('price_single_rejected', self::actorId(), [
            'product_id' => $productId, 'surface' => 'bulk_edit',
            'reasons' => ['bulk_edit_price_forbidden_for_seller'],
        ], 'product', $productId);
        // Strip the price change; every other bulk field
        // (stock, category, ...) still applies to all rows.
        unset($_REQUEST['change_regular_price'], $_REQUEST['change_sale_price'],
            $_POST['change_regular_price'], $_POST['change_sale_price']);
        self::$bulkPriceDecided['_stripped'] = true;
        self::$bulkPriceDecided[$productId] = false;
        self::priceRejectedNotice();
        return false;
    }

    /**
     * Direct-caller quick-edit entry point (object shape):
     * same decision over $_POST, graceful restore.
     *
     * @param object $product WC_Product
     */
    public static function guardQuickEditPrice(object $product): bool
    {
        $id = method_exists($product, 'get_id') ? (int) $product->get_id() : 0;
        $_REQUEST['_regular_price'] = $_POST['_regular_price'] ?? null;
        $_REQUEST['_sale_price'] = $_POST['_sale_price'] ?? null;
        if (null === $_REQUEST['_regular_price']) {
            unset($_REQUEST['_regular_price']);
        }
        if (null === $_REQUEST['_sale_price']) {
            unset($_REQUEST['_sale_price']);
        }
        return self::guardQuickEditValues($id);
    }

    /**
     * Direct-caller bulk-edit entry point (object shape).
     *
     * @param object $product WC_Product
     */
    public static function guardBulkEditPrice(object $product): bool
    {
        $id = method_exists($product, 'get_id') ? (int) $product->get_id() : 0;
        // Legacy direct callers signalled a price change with
        // a bare _regular_price; Woo's real bulk form uses
        // change_*_price. Honour both in this entry point.
        if (empty($_REQUEST['change_regular_price'])
            && empty($_REQUEST['change_sale_price'])
            && (isset($_REQUEST['_regular_price'])
                || isset($_REQUEST['_sale_price']))) {
            $_REQUEST['change_regular_price'] = '1';
        }
        return self::guardBulkEditValues($id);
    }

    /** @var array<int,array<string,mixed>|null> pre-save REST price snapshots */
    private static array $restPriceSnapshots = [];

    /**
     * REST product guard (named pre-insert hook). Fix round 2
     * (security T2/T6): sensitive meta_data is rejected for
     * non-admins (Woo applies it after props — the live price
     * bypass), creation/first-pricing goes through the
     * substitute guard, and a pre-save snapshot is kept for the
     * post-save final-meta review.
     *
     * @param mixed $product WC_Product @param mixed $request @param mixed $creating
     * @return mixed
     */
    public static function guardProductRest($product, $request = null, $creating = false)
    {
        if (!is_object($request) || !method_exists($request, 'get_params')) {
            return $product;
        }
        $params = (array) $request->get_params();
        $id = is_object($product) && method_exists($product, 'get_id')
            ? (int) $product->get_id() : 0;
        if (!self::isAdmin()) {
            $idRefusal = self::restIdRefusal($request, $params, $creating,
                'price_single_rejected', 'product', 'price_guard_rejected');
            if (null !== $idRefusal) {
                return $idRefusal;
            }
        }
        $row = $id > 0 ? WooPriceRepository::priceSnapshot($id) : null; // r15: exact _price+dates
        self::$restPriceSnapshots[$id] = $row;
        if (!self::isAdmin()) {
            $sensitive = self::sensitiveMetaKeys($params, self::PRODUCT_SENSITIVE_META, self::persistedMetaByMid($product, $id));
            if ([] !== $sensitive) {
                AuditLog::recordRejection('price_single_rejected', self::actorId(), [
                    'product_id' => $id, 'surface' => 'rest_meta_data',
                    'reasons' => ['sensitive_meta_data'],
                    'meta_keys' => $sensitive,
                ], 'product', $id);
                if (class_exists('WP_Error')) {
                    return new \WP_Error('price_guard_rejected',
                        'تغییر قیمت از سقف مجاز گذشته است یا تأیید دوم با دلیل ندارد.',
                        ['status' => 403]);
                }
                return $product;
            }
        }
        $datesPosted = RestSaleDates::posted($params);
        $typeClear = TypeClearSync::typeClears($params['type'] ?? null, $row);
        TypeClearSync::bindTypeClear($id, false); // r11: supersede stale purge
        TypeClearSync::bindSyncHeal($id, false); // r16/r17: same stale rule for the sync queue
        if (!self::isAdmin() && RestSaleDates::refuseInvalid($params, $id, self::actorId(), 'rest_sale_dates')) {
            return class_exists('WP_Error') ? new \WP_Error('price_guard_rejected', 'تاریخ فروش با قالب نامعتبر ارسال شده است؛ چیزی ذخیره نشد.', ['status' => 403]) : $product;
        }
        if (!array_key_exists('regular_price', $params)
            && !array_key_exists('sale_price', $params)
            && !$datesPosted && !$typeClear) {
            // Routine save, no price surface (incl. no-type
            // grouped_products / title-only on a persisted
            // grouped/variable parent, wp-woo P1/P4): queue
            // the unified sync resync (r17).
            self::bindSyncQueue($id, $params['type'] ?? null);
            return $product;
        }
        $newRegular = $typeClear ? null : (array_key_exists('regular_price', $params)
            ? WooRequestParse::priceInt($params['regular_price'])
            : ($row['regular_price'] ?? null));
        $newSale = $typeClear ? null : (array_key_exists('sale_price', $params)
            ? WooRequestParse::priceInt($params['sale_price'])
            : ($row['sale_price'] ?? null));
        $firstPricing = !$typeClear && (!empty($creating) || $id <= 0
            || (null === ($row['regular_price'] ?? null)
                && null === ($row['sale_price'] ?? null)));
        if ($firstPricing) {
            $brand = '';
            foreach ((array) ($params['meta_data'] ?? []) as $entry) {
                if (is_array($entry) && '_jaam_brand_key' === (string) ($entry['key'] ?? '')) {
                    $brand = (string) ($entry['value'] ?? '');
                }
            }
            $ok = self::substituteDecision($id,
                (string) ($params['name'] ?? $row['title'] ?? ''),
                (string) ($params['sku'] ?? $row['sku'] ?? ''),
                $brand, $newRegular, $newSale, $params, 'rest_create');
        } else {
            $ok = self::priceDecision($id, $row['regular_price'] ?? null, $newRegular,
                $row['sale_price'] ?? null, $newSale, $params,
                $typeClear ? 'rest_type_clear' : 'rest');
        }
        if ($ok && ($datesPosted || $typeClear)) {
            $ok = self::saleDatesAllowed($id, $row, $newRegular, $newSale,
                $typeClear ? null : RestSaleDates::bound($params, 'from', $row['sale_date_from'] ?? null),
                $typeClear ? null : RestSaleDates::bound($params, 'to', $row['sale_date_to'] ?? null),
                $params, $typeClear ? 'rest_type_clear_dates' : 'rest_sale_dates');
        }
        TypeClearSync::bindTypeClear($id, $typeClear && $ok); if ($typeClear && $ok) TypeClearSync::clearTypeClearProps($product, $params['type'] ?? null); // r13 residue
        if ($ok) self::bindSyncQueue($id, $params['type'] ?? null); // r17 unified sync; refused REST saves nothing
        if (!$ok && class_exists('WP_Error')) {
            return new \WP_Error('price_guard_rejected',
                'تغییر قیمت از سقف مجاز گذشته است یا تأیید دوم با دلیل ندارد.',
                ['status' => 403]);
        }
        return $product;
    }

    /**
     * REST variation guard: same meta_data ruling + price /
     * substitute decision (seller variation edits are normally
     * cap-blocked by Woo; this is defence in depth).
     *
     * @param mixed $variation @param mixed $request @param mixed $creating
     * @return mixed
     */
    public static function guardVariationRest($variation, $request = null, $creating = false)
    {
        if (!is_object($request) || !method_exists($request, 'get_params')) {
            return $variation;
        }
        $params = (array) $request->get_params();
        $id = is_object($variation) && method_exists($variation, 'get_id')
            ? (int) $variation->get_id() : 0;
        if (!self::isAdmin()) {
            $idRefusal = self::restIdRefusal($request, $params, $creating,
                'price_single_rejected', 'product', 'price_guard_rejected');
            if (null !== $idRefusal) {
                return $idRefusal;
            }
        }
        if (!self::isAdmin()
            && [] !== self::sensitiveMetaKeys($params, self::PRODUCT_SENSITIVE_META, self::persistedMetaByMid($variation, $id))) {
            AuditLog::recordRejection('price_single_rejected', self::actorId(), [
                'product_id' => $id, 'surface' => 'rest_variation_meta_data',
                'reasons' => ['sensitive_meta_data'],
            ], 'product', $id);
            if (class_exists('WP_Error')) {
                return new \WP_Error('price_guard_rejected',
                    'تغییر قیمت از سقف مجاز گذشته است یا تأیید دوم با دلیل ندارد.',
                    ['status' => 403]);
            }
            return $variation;
        }
        $datesPosted = RestSaleDates::posted($params);
        if (!self::isAdmin() && RestSaleDates::refuseInvalid($params, $id, self::actorId(), 'rest_variation_sale_dates')) {
            return class_exists('WP_Error') ? new \WP_Error('price_guard_rejected', 'تاریخ فروش با قالب نامعتبر ارسال شده است؛ چیزی ذخیره نشد.', ['status' => 403]) : $variation;
        }
        if (!array_key_exists('regular_price', $params)
            && !array_key_exists('sale_price', $params)
            && !$datesPosted) {
            return $variation;
        }
        $row = $id > 0 ? WooPriceRepository::priceSnapshot($id) : null; // r15: exact _price+dates
        self::$restPriceSnapshots[$id] = $row;
        $newRegular = array_key_exists('regular_price', $params)
            ? WooRequestParse::priceInt($params['regular_price'])
            : ($row['regular_price'] ?? null);
        $newSale = array_key_exists('sale_price', $params)
            ? WooRequestParse::priceInt($params['sale_price'])
            : ($row['sale_price'] ?? null);
        if (!empty($creating) || null === ($row['regular_price'] ?? null)) {
            $parentId = is_object($variation) && method_exists($variation, 'get_parent_id')
                ? (int) $variation->get_parent_id() : (int) ($row['parent_id'] ?? 0);
            $parent = $parentId > 0 ? WooPriceRepository::currentRow($parentId) : null;
            $ok = self::substituteDecision($id, (string) ($parent['title'] ?? ''),
                (string) ($params['sku'] ?? ''), '', $newRegular, $newSale,
                $params, 'rest_variation_create');
        } else {
            $ok = self::priceDecision($id, $row['regular_price'] ?? null, $newRegular,
                $row['sale_price'] ?? null, $newSale, $params, 'rest_variation');
        }
        if ($ok && $datesPosted) {
            $ok = self::saleDatesAllowed($id, $row, $newRegular, $newSale,
                RestSaleDates::bound($params, 'from', $row['sale_date_from'] ?? null),
                RestSaleDates::bound($params, 'to', $row['sale_date_to'] ?? null),
                $params, 'rest_variation_sale_dates');
        }
        if (!$ok && class_exists('WP_Error')) {
            return new \WP_Error('price_guard_rejected',
                'تغییر قیمت از سقف مجاز گذشته است یا تأیید دوم با دلیل ندارد.',
                ['status' => 403]);
        }
        return $variation;
    }

    /**
     * Post-save final-meta review (T2) + history recording.
     * Final price AND sale window re-judged vs snapshot in
     * PostSavePriceReview::reviewPostSaveRest (r16 security
     * §3.1 padded dates-only activation); admins never enter.
     *
     * @param mixed $product @param mixed $request @param mixed $creating
     */
    public static function recordProductRest($product, $request = null, $creating = false): void
    {
        if (!is_object($product) || !method_exists($product, 'get_id')) {
            return;
        }
        $id = (int) $product->get_id();
        $snapshotKey = array_key_exists($id, self::$restPriceSnapshots) ? $id
            : (!empty($creating) && array_key_exists(0, self::$restPriceSnapshots) ? 0 : null);
        if (!self::isAdmin() && null !== $snapshotKey) {
            $snapshot = self::$restPriceSnapshots[$snapshotKey];
            unset(self::$restPriceSnapshots[$snapshotKey]);
            $final = WooPriceRepository::currentRow($id);
            if (null !== $final && null !== $snapshot) {
                $params = is_object($request) && method_exists($request, 'get_params')
                    ? (array) $request->get_params() : [];
                PostSavePriceReview::reviewPostSaveRest($id, $snapshot,
                    $final, self::history(),
                    self::confirmedWithReason($params), self::actorId());
            } elseif (null !== $final && null === $snapshot) {
                // Created product: final name/price re-judged.
                $params = is_object($request) && method_exists($request, 'get_params')
                    ? (array) $request->get_params() : [];
                $ok = self::substituteDecision($id,
                    (string) ($final['title'] ?? ''), (string) ($final['sku'] ?? ''),
                    function_exists('get_post_meta')
                        ? (string) get_post_meta($id, '_jaam_brand_key', true) : '',
                    $final['regular_price'] ?? null, $final['sale_price'] ?? null,
                    $params, 'rest_create_post_save');
                if (!$ok) {
                    PostSavePriceReview::revertPriceMeta($id, ['regular_price' => null, 'sale_price' => null]);
                    if (function_exists('wp_update_post')) {
                        wp_update_post(['ID' => $id, 'post_status' => 'draft']);
                    }
                }
            }
        }
        // r18: create sync bind (guard saw id 0) + response refresh.
        TypeClearSync::bindRestCreateSync($product, $creating);
        self::recordSinglePrice($id);
        PostSavePriceReview::refreshRestPrice($product);
    }

    /**
     * Duplicate product inherits the source cumulative baseline
     * (canon T56): seed its history with the source baseline so
     * a later cheap edit is judged against it, and record its
     * name in the 180-day history.
     *
     * @param mixed $duplicate @param mixed $source
     */
    public static function recordDuplicateBaseline($duplicate = null, $source = null): void
    {
        if (!is_object($duplicate) || !is_object($source)
            || !method_exists($duplicate, 'get_id') || !method_exists($source, 'get_id')) {
            return;
        }
        $history = self::history();
        if (null === $history) {
            return;
        }
        $sourceRow = WooPriceRepository::currentRow((int) $source->get_id());
        $baseline = $history->baseline((int) $source->get_id(),
            $sourceRow['regular_price'] ?? null,
            $sourceRow['sale_price'] ?? null, self::actorId());
        $history->record((int) $duplicate->get_id(),
            $baseline['regular'], $baseline['sale'],
            'duplicate_baseline', self::actorId());
        $title = method_exists($duplicate, 'get_name')
            ? (string) $duplicate->get_name() : '';
        if ('' !== $title) {
            $history->store()->recordName((int) $duplicate->get_id(), $title,
                SubstituteProductGuard::normalizeName($title), time());
        }
        AuditLog::recordChecked('price_single_confirmed', self::actorId(), [
            'product_id' => (int) $duplicate->get_id(),
            'surface' => 'duplicate',
            'similar_id' => (int) $source->get_id(),
            'baseline_regular' => $baseline['regular'],
            'baseline_sale' => $baseline['sale'],
        ], 'product', (int) $duplicate->get_id());
    }

    /** Name history for the substitute guard (180-day window). */
    public static function recordNameHistory(int $postId, mixed $postAfter = null, mixed $postBefore = null): void
    {
        if (!is_object($postAfter) || 'product' !== (string) ($postAfter->post_type ?? '')) {
            return;
        }
        $history = self::history();
        if (null === $history) {
            return;
        }
        $newTitle = (string) ($postAfter->post_title ?? '');
        $oldTitle = is_object($postBefore) ? (string) ($postBefore->post_title ?? '') : '';
        if ($newTitle === $oldTitle) {
            return;
        }
        if ('' !== $oldTitle) {
            $history->store()->abandonName($postId,
                SubstituteProductGuard::normalizeName($oldTitle), time());
        }
        $history->store()->recordName($postId, $newTitle,
            SubstituteProductGuard::normalizeName($newTitle), time());
    }

    public static function adminNotices(): void
    {
        if (!function_exists('get_transient')) {
            return;
        }
        foreach (['jaam_coupon_notice_', 'jaam_price_notice_'] as $prefix) {
            $notice = get_transient($prefix . self::actorId());
            if (!is_string($notice) || '' === $notice) {
                continue;
            }
            delete_transient($prefix . self::actorId());
            echo '<div class="notice notice-warning"><p>'
                . (function_exists('esc_html') ? esc_html($notice)
                    : htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'))
                . '</p></div>';
        }
    }
}
