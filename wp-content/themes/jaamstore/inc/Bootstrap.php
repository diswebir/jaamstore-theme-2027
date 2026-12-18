<?php
declare(strict_types=1);

namespace JaamStore;

use JaamStore\Setup\ClassicMode;
use JaamStore\Setup\Enqueue;
use JaamStore\Setup\PreviewDocument;
use JaamStore\Setup\ThemeSetup;
use JaamStore\Setup\WooCompat;

/**
 * Service registration, split by request context (phase 1 step 1, §3.1).
 *
 * Front services always register; admin-only hooks register only under
 * is_admin(), so no Admin\ class is ever loaded on a front request.
 * Domain logic lives in jaamstore-core; this theme only presents. When
 * core or WooCommerce is absent the theme degrades with a clear Persian
 * admin notice instead of a fatal (README §6, step 1 §3.2).
 *
 * Degrade contract (fix round 1, architect #6 / merchant D4): the
 * presentation-only services (ThemeSetup, ClassicMode, Enqueue and the
 * classic WooCompat cart/checkout wiring) are core-independent and
 * always register — that is the "base WooCommerce catalog" degrade
 * mode. Anything that needs jaamstore-core domain services MUST go
 * through register_core_dependent_service(): when core is absent or
 * version-incompatible the registrar is never invoked (the service is
 * recorded in gated_services() for the admin notice/tests) instead of
 * half-registering and failing later. Phase 1 has no core-dependent
 * theme service yet; the first consumer (phase 2 panel / phase 6
 * inquiry checkout) registers through this gate, not directly.
 */
final class Bootstrap
{
    /**
     * Capabilities that may see degrade notices. One consistent list
     * for theme and core notices (merchant D4): the site admin who can
     * fix it, the WooCommerce shop manager, and the future JaamStore
     * operator capability (phase 2) who must at least see the cause.
     *
     * @var string[]
     */
    public const NOTICE_CAPABILITIES = [
        'activate_plugins',
        'manage_woocommerce',
        'jaam_manage_storefront',
    ];

    private static bool $booted = false;

    /** @var string[] Core-dependent services withheld in degrade mode. */
    private static array $gatedServices = [];

    /** @var array<string,string> Internal service name => Persian display label. */
    private static array $gatedServiceLabels = [];

    /** @var string[] Services already registered in healthy mode. */
    private static array $registeredServices = [];

    /**
     * Known internal service names and their Persian display labels
     * (fix round 3, merchant N2 / architect #6): the degrade notice
     * is read by the shop operator, so it names services in Persian,
     * never by internal slug. Phase-2+ registrants either use a name
     * from this map or pass their own Persian $label_fa; an unknown
     * slug without a label is shown as a generic Persian phrase,
     * not leaked raw.
     *
     * @var array<string,string>
     */
    public const SERVICE_LABELS_FA = [
        'inquiry-checkout' => 'ثبت درخواست سفارش',
        'panel' => 'پنل مدیریت فروشگاه',
        'live-search' => 'جستجوی زنده',
        'compare' => 'مقایسه کالا',
        'wishlist' => 'علاقه‌مندی‌ها',
        'daily-price' => 'قیمت روز',
        'order-tracking' => 'پیگیری سفارش',
    ];

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        ThemeSetup::register();
        ClassicMode::register();
        Enqueue::register();
        PreviewDocument::register(); // ?jaam_preview=1 panel iframe doc (T13)
        WooCompat::register();

        if (is_admin()) {
            ClassicMode::register_admin();
            add_action('admin_notices', [self::class, 'degrade_notices']);
            // Phase 2 panel: core-dependent, registered only through
            // the gate (name 'panel'); in degrade it is withheld and
            // named in the notice above, never half-registered.
            self::register_core_dependent_service('panel', [\JaamStore\Admin\Panel::class, 'register']);
            // Phase 2 metaboxes (builder C): core-dependent gate.
            self::register_core_dependent_service('metaboxes', [\JaamStore\Admin\Metaboxes::class, 'register'], 'متاباکس‌های جم استور');
            // Phase 2 builder D: tab5 price editor + tab6 notifications.
            self::register_core_dependent_service('price-editor', [\JaamStore\Admin\PriceEditor::class, 'register'], 'ویرایشگر گروهی قیمت');
            self::register_core_dependent_service('order-notifications', [\JaamStore\Admin\NotificationsTab::class, 'register'], 'اعلان سفارش');
        }
    }

    /**
     * True only when jaamstore-core passed its own guards (it defines
     * JAAMSTORE_CORE_VERSION solely after the multisite/version/Woo/
     * theme guards) AND its version satisfies this theme's
     * "Requires JaamStore Core" header constraint.
     */
    public static function core_available(): bool
    {
        return defined('JAAMSTORE_CORE_VERSION')
            && self::core_version_compatible((string) JAAMSTORE_CORE_VERSION);
    }

    /**
     * The degrade gate for core-dependent theme services. Returns true
     * when the registrar ran, false when it was withheld.
     *
     * Contract for registrants (fix round 3, architect #6 — phase 1
     * has no production caller yet; the first phase-2 consumer MUST
     * register through here, not directly):
     * - $name is a stable internal slug (e.g. 'inquiry-checkout'),
     *   used for dedupe/tests; it is never shown to the operator.
     * - $label_fa is the Persian display name shown in the degrade
     *   notice. Pass it unless $name is in SERVICE_LABELS_FA. A
     *   Persian $name is accepted as its own label for convenience.
     *   A $label_fa without any Persian/Arabic-script letter is
     *   rejected and the mapped/generic Persian label is used
     *   instead (fix round 4, merchant M3: the Persian contract was
     *   docblock-only and an English label reached the operator).
     * - Registering the same $name twice runs the registrar once,
     *   in healthy and degrade mode alike (architect r4 #7).
     * - $registrar runs only when core is available and compatible;
     *   in degrade it is never invoked and the service is recorded
     *   once for the notice.
     */
    public static function register_core_dependent_service(
        string $name,
        callable $registrar,
        ?string $label_fa = null
    ): bool {
        $name = trim($name);
        if (!self::core_available()) {
            // Recorded once, surfaced in the degrade notice below
            // (architect round 2 #4: the gated list was invisible and
            // duplicate names were not contained).
            if ('' !== $name && !in_array($name, self::$gatedServices, true)) {
                self::$gatedServices[] = $name;
                self::$gatedServiceLabels[$name] = self::service_label_fa($name, $label_fa);
            }
            return false;
        }
        if ('' !== $name && in_array($name, self::$registeredServices, true)) {
            return true; // Already registered: registrar runs once.
        }
        if ('' !== $name) {
            self::$registeredServices[] = $name;
        }
        $registrar();
        return true;
    }

    /** Persian display label for a gated service (never a raw slug). */
    private static function service_label_fa(string $name, ?string $label_fa): string
    {
        if (null !== $label_fa && '' !== trim($label_fa)
            && preg_match('/\p{Arabic}/u', $label_fa)) {
            return trim($label_fa);
        }
        if (isset(self::SERVICE_LABELS_FA[$name])) {
            return self::SERVICE_LABELS_FA[$name];
        }
        if (preg_match('/\p{Arabic}/u', $name)) {
            return $name; // Already a Persian display name.
        }
        return 'یک سرویس جم استور';
    }

    /** @return string[] Internal names of withheld services. */
    public static function gated_services(): array
    {
        return self::$gatedServices;
    }

    /**
     * Persian labels of withheld services, for display. Unknown
     * slugs share the generic label, so they are counted instead
     * of deduplicated into one ambiguous «یک سرویس جم استور»
     * (fix round 4, merchant M3): the operator sees how many
     * unnamed services are off.
     *
     * @return string[]
     */
    public static function gated_service_labels(): array
    {
        $labels = [];
        $unknown = 0;
        foreach (self::$gatedServices as $name) {
            $label = self::$gatedServiceLabels[$name]
                ?? self::service_label_fa($name, null);
            if ('یک سرویس جم استور' === $label) {
                $unknown++;
                continue;
            }
            $labels[] = $label;
        }
        if (1 === $unknown) {
            $labels[] = 'یک سرویس جم استور';
        } elseif ($unknown > 1) {
            $labels[] = strtr((string) $unknown, [
                '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
                '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
            ]) . ' سرویس جم استور';
        }
        return array_values(array_unique($labels));
    }

    public static function can_see_degrade_notices(): bool
    {
        foreach (self::NOTICE_CAPABILITIES as $capability) {
            if (current_user_can($capability)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Admin warnings for missing/incompatible companions. Never fatal:
     * the shop falls back to the base WooCommerce catalog without live
     * search, compare, wishlist or JM orders until core is active.
     */
    public static function degrade_notices(): void
    {
        if (!self::can_see_degrade_notices()) {
            return;
        }
        // The action inside the text must be one the reader can take
        // (merchant round 2 R1): an operator without activate_plugins
        // is told to coordinate with the store admin, not ordered to
        // install a plugin they cannot install.
        $can_install = current_user_can('activate_plugins');
        $gated = [] !== self::$gatedServices
            ? ' ' . sprintf(
                /* translators: %s: comma-separated withheld service names (Persian labels). */
                __('سرویس‌های غیرفعال در این حالت: %s.', 'jaamstore'),
                implode('، ', self::gated_service_labels())
            )
            : '';

        if (!defined('JAAMSTORE_CORE_VERSION')) {
            self::notice(
                __('افزونه همراه «جم استور کور» فعال نیست. قالب در حالت کاهش‌یافته کار می‌کند: کاتالوگ پایه ووکامرس نمایش داده می‌شود، اما جستجوی زنده، مقایسه، علاقه‌مندی و سفارش جم استور غیرفعال‌اند.', 'jaamstore')
                . ' ' . ($can_install
                    ? __('لطفاً افزونه jaamstore-core را نصب و فعال کنید.', 'jaamstore')
                    : __('لطفاً برای فعال‌سازی آن با مدیر فروشگاه هماهنگ کنید.', 'jaamstore'))
                . $gated
            );
        } elseif (!self::core_version_compatible((string) JAAMSTORE_CORE_VERSION)) {
            self::notice(
                sprintf(
                    /* translators: %s: active jaamstore-core version. */
                    __('نسخه افزونه همراه «جم استور کور» (%s) با این قالب سازگار نیست. قالب در حالت کاهش‌یافته کار می‌کند.', 'jaamstore'),
                    (string) JAAMSTORE_CORE_VERSION
                )
                . ' ' . ($can_install
                    ? __('لطفاً نسخه سازگار افزونه را فعال کنید.', 'jaamstore')
                    : __('لطفاً برای فعال‌سازی نسخه سازگار با مدیر فروشگاه هماهنگ کنید.', 'jaamstore'))
                . $gated
            );
        }

        if (!class_exists('WooCommerce')) {
            self::notice(
                __('ووکامرس نصب یا فعال نیست. بخش‌های فروشگاهی قالب با وضعیت خالی نمایش داده می‌شوند و هیچ سفارشی ثبت نمی‌شود.', 'jaamstore')
                . ' ' . ($can_install
                    ? __('لطفاً ووکامرس را نصب و فعال کنید.', 'jaamstore')
                    : __('لطفاً برای فعال‌سازی آن با مدیر فروشگاه هماهنگ کنید.', 'jaamstore'))
            );
        }
    }

    /**
     * Compatibility is read from the theme's own
     * "Requires JaamStore Core: >=1.0 <2.0" header via get_file_data()
     * with the 'theme' context (the header is registered through the
     * extra_theme_headers filter in functions.php; 00/02 §2) — never a
     * hard-coded assumption or a hand regex over the whole file. Only
     * the ">=X <Y" shape the header contract uses is evaluated; an
     * unreadable header fails closed (degrade).
     */
    public static function core_version_compatible(string $core_version): bool
    {
        $headers = get_file_data(
            get_template_directory() . '/style.css',
            ['core' => 'Requires JaamStore Core'],
            'theme'
        );
        $constraint = trim((string) ($headers['core'] ?? ''));
        if (!preg_match('/^>=\s*([0-9][0-9A-Za-z.\-]*)\s+<\s*([0-9][0-9A-Za-z.\-]*)$/', $constraint, $m)) {
            return false;
        }
        return version_compare($core_version, $m[1], '>=')
            && version_compare($core_version, $m[2], '<');
    }

    private static function notice(string $message): void
    {
        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html($message)
        );
    }
}
