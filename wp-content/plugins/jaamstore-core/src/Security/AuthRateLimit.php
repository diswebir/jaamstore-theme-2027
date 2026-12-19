<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

use JaamStoreCore\Roles\AuditLog;

/**
 * Login / registration / password-recovery rate rules (phase 6
 * doc 03 §2.4, governing rates 00/04 §5.4) on the atomic
 * jaam_rate_limits counter. One mechanism for my-account,
 * wp-login.php and checkout login because all pass `authenticate`
 * (priority 5, BEFORE the password is checked — no user-existence
 * oracle, no correct-password bypass inside the lock window).
 *
 * Anti seller-lockout: the primary counter is IP+account
 * (5 failures / 15 min); the account itself locks only when the
 * failures in that window came from >= 3 distinct IPs, so one
 * attacker IP cannot lock the seller out of the shop IP.
 * Registration answers are uniform for fresh/existing email
 * (no enumeration, no auto-login either way); recovery is keyed
 * by the RESOLVED account so username/email rotation cannot
 * dodge the cap. No 2FA in v1, no half-built path; seller
 * application passwords off, XML-RPC off (§2.4 negative tests).
 */
final class AuthRateLimit
{
    public const LOGIN_LIMIT = 5;
    public const LOGIN_WINDOW = 900; // 15 minutes
    public const LOCK_MIN_IPS = 3;
    public const REGISTER_LIMIT = 3;      // per hour per IP
    public const RECOVERY_LIMIT = 3;      // per hour per IP + account
    public const HOUR = 3600;
    public const UNIFORM_LOGIN_ERROR =
        'نام کاربری یا رمز عبور درست نیست.';
    public const UNIFORM_REGISTER_MESSAGE =
        'اگر حسابی با این ایمیل نباشد ساخته شد؛ برای ادامه وارد شوید.';

    private static ?BucketLimiter $limiter = null;
    /** @var array<string,true> accounts locked this request */
    private static array $lockedAccounts = [];

    public static function setLimiterForTests(?BucketLimiter $limiter): void
    {
        self::$limiter = $limiter;
    }

    private static function limiter(): ?BucketLimiter
    {
        return self::$limiter ??= BucketLimiter::make();
    }

    public static function register(): void
    {
        if (!function_exists('add_filter')) {
            return;
        }
        add_filter('authenticate', [self::class, 'authenticate'], 5, 3);
        add_action('wp_login_failed', [self::class, 'loginFailed']);
        add_action('wp_login', [self::class, 'loginSucceeded'], 10, 2);
        add_filter('registration_errors',
            [self::class, 'registrationErrors'], 10, 3);
        add_filter('woocommerce_process_registration_errors',
            [self::class, 'registrationErrors'], 10, 3);
        add_action('lostpassword_post', [self::class, 'lostPassword'], 10, 2);
        add_filter('send_retrieve_password_email',
            [self::class, 'sendRetrieveEmail'], 10, 3);
        // §2.4 outer auth surface: seller app passwords off, admin
        // app-password create/revoke audited, XML-RPC off.
        add_filter('wp_is_application_passwords_available_for_user',
            [self::class, 'appPasswordsAvailable'], 10, 2);
        add_action('wp_create_application_password',
            [self::class, 'appPasswordCreated'], 10, 2);
        add_action('wp_delete_application_password',
            [self::class, 'appPasswordRevoked'], 10, 2);
        add_filter('xmlrpc_enabled', '__return_false');
        add_filter('xmlrpc_methods', [self::class, 'xmlrpcMethods']);
    }

    /** Resolve a login identifier to a stable account key. */
    public static function accountKey(string $identifier): string
    {
        $identifier = strtolower(trim($identifier));
        if (function_exists('get_user_by')) {
            $user = str_contains($identifier, '@')
                ? get_user_by('email', $identifier)
                : get_user_by('login', $identifier);
            if (is_object($user) && !empty($user->ID)) {
                return 'user:' . (int) $user->ID;
            }
        }
        // Unresolved identifier: hashed key of itself (§2.4).
        return 'ident:' . hash('sha256', $identifier);
    }

    /**
     * Pure lock decision: IP+account at cap, or account failures
     * spread over >= 3 IPs at cap.
     */
    public static function isLocked(
        int $ipAccountFailures,
        int $accountFailures,
        int $distinctIps
    ): bool {
        if ($ipAccountFailures >= self::LOGIN_LIMIT) {
            return true;
        }
        return $accountFailures >= self::LOGIN_LIMIT
            && $distinctIps >= self::LOCK_MIN_IPS;
    }

    /**
     * authenticate @5: refuse before password check with the one
     * uniform credential error. Counter failure fails closed.
     *
     * @param mixed $user WP_User|WP_Error|null from earlier filters
     * @return mixed
     */
    public static function authenticate($user, $username = '', $password = '')
    {
        if (is_object($user) && class_exists('WP_User')
            && $user instanceof \WP_User) {
            return $user; // already authenticated upstream
        }
        $username = is_string($username) ? $username : '';
        if ('' === trim($username)) {
            return $user;
        }
        $limiter = self::limiter();
        $account = self::accountKey($username)
            . ':' . self::epochFor($username);
        $ip = BucketLimiter::clientIp($_SERVER ?? []);
        if (null === $limiter) {
            return self::uniformError();
        }
        $ipAccount = $limiter->count(
            "login:ip-account:{$ip}:{$account}", self::LOGIN_WINDOW);
        $accountFailures = $limiter->count(
            "login:account:{$account}", self::LOGIN_WINDOW);
        $distinct = $limiter->count(
            "login:account-ips:{$account}", self::LOGIN_WINDOW);
        if (null === $ipAccount || null === $accountFailures
            || null === $distinct) {
            return self::uniformError(); // fail closed, no oracle
        }
        if (self::isLocked($ipAccount, $accountFailures, $distinct)) {
            self::$lockedAccounts[$account] = true;
            return self::uniformError();
        }
        return $user;
    }

    /**
     * Success epoch: buckets carry it, so a successful login
     * rotates to fresh counters (fixed windows cannot decrement)
     * while old rows expire untouched.
     */
    private static function epochFor(string $identifier): string
    {
        if (function_exists('get_user_by') && function_exists('get_user_meta')) {
            $user = str_contains($identifier, '@')
                ? get_user_by('email', strtolower(trim($identifier)))
                : get_user_by('login', trim($identifier));
            if (is_object($user) && !empty($user->ID)) {
                $epoch = get_user_meta(
                    (int) $user->ID, '_jaam_login_epoch', true);
                return is_string($epoch) && '' !== $epoch ? $epoch : '0';
            }
        }
        return '0';
    }

    private static function uniformError(): object
    {
        if (class_exists('WP_Error')) {
            return new \WP_Error(
                'jaam_login_failed', self::UNIFORM_LOGIN_ERROR);
        }
        return (object) ['code' => 'jaam_login_failed',
                         'message' => self::UNIFORM_LOGIN_ERROR];
    }

    /** wp_login_failed: count IP+account, account, distinct IPs. */
    public static function loginFailed($username = ''): void
    {
        $limiter = self::limiter();
        if (null === $limiter || !is_string($username)
            || '' === trim($username)) {
            return;
        }
        $account = self::accountKey($username)
            . ':' . self::epochFor($username);
        $ip = BucketLimiter::clientIp($_SERVER ?? []);
        $limiter->hit("login:ip-account:{$ip}:{$account}",
            PHP_INT_MAX, self::LOGIN_WINDOW);
        $total = $limiter->hit("login:account:{$account}",
            PHP_INT_MAX, self::LOGIN_WINDOW);
        // Distinct-IP set rides the same table: one bucket per
        // account+IP; the set size is counted only on first hit.
        $seen = $limiter->hit("login:account-ip:{$account}:{$ip}",
            PHP_INT_MAX, self::LOGIN_WINDOW);
        if (1 === $seen['count']) {
            $limiter->hit("login:account-ips:{$account}",
                PHP_INT_MAX, self::LOGIN_WINDOW);
        }
        $distinct = $limiter->count(
            "login:account-ips:{$account}", self::LOGIN_WINDOW) ?? 0;
        if (self::isLocked(0, $total['count'], $distinct)
            && !isset(self::$lockedAccounts[$account])) {
            self::$lockedAccounts[$account] = true;
            // Admin alert + audit; recovery is admin-side (§2.4).
            if (function_exists('update_option')) {
                update_option('jaam_login_lock_alert', [
                    'account' => $account, 'at' => time(),
                ], false);
            }
            AuditLog::record('login_account_locked', 0,
                ['account' => $account], 'user',
                str_starts_with($account, 'user:')
                    ? (int) substr($account, 5) : 0);
        }
    }

    /**
     * wp_login success clears IP+account and the account set —
     * never the bare-IP bucket (there is none to clear here).
     * Fixed-window counters cannot decrement, so success rotates
     * the account epoch: buckets keyed by epoch, old window rows
     * expire on their own. Epoch lives in user meta.
     */
    public static function loginSucceeded($userLogin = '', $user = null): void
    {
        if (is_object($user) && !empty($user->ID)
            && function_exists('update_user_meta')) {
            update_user_meta((int) $user->ID, '_jaam_login_epoch',
                (string) time());
        }
        unset(self::$lockedAccounts[
            self::accountKey(is_string($userLogin) ? $userLogin : '')]);
    }

    /**
     * Registration: rate first (3/hour/IP), then uniform answer.
     * Existing email/username never surfaces as a field error;
     * only format errors (bad email, weak password) stay inline.
     * The caller (WP/Woo) still creates fresh accounts; for an
     * existing email we add the notice mail to the owner and
     * block creation with the uniform message, no auto-login.
     *
     * @param mixed $errors WP_Error
     * @return mixed
     */
    public static function registrationErrors($errors, $username = '', $email = '')
    {
        $limiter = self::limiter();
        $ip = BucketLimiter::clientIp($_SERVER ?? []);
        if (null === $limiter) {
            return self::addError($errors, 'jaam_rate_limited',
                'درخواست‌های زیادی فرستاده شده است؛ کمی بعد دوباره تلاش کنید.');
        }
        $hit = $limiter->hit("register:ip:{$ip}",
            self::REGISTER_LIMIT, self::HOUR);
        if (!$hit['allowed']) {
            return self::addError($errors, 'jaam_rate_limited',
                'درخواست‌های زیادی فرستاده شده است؛ کمی بعد دوباره تلاش کنید.');
        }
        $email = is_string($email) ? strtolower(trim($email)) : '';
        $exists = '' !== $email && function_exists('email_exists')
            && email_exists($email);
        $usernameExists = is_string($username) && '' !== trim($username)
            && function_exists('username_exists')
            && username_exists(trim($username));
        if ($exists || $usernameExists) {
            if ($exists && function_exists('wp_mail')) {
                // Notice to the account owner only, with login /
                // recovery links; never to the requester (§2.4).
                $login = function_exists('wp_login_url')
                    ? wp_login_url() : '';
                wp_mail($email, 'تلاش برای ساخت حساب با ایمیل شما',
                    "برای این ایمیل حسابی وجود دارد.\n"
                    . "ورود: {$login}\n"
                    . 'اگر رمز را فراموش کرده‌اید از همان صفحه بازیابی کنید.');
            }
            return self::addError($errors, 'jaam_register_uniform',
                self::UNIFORM_REGISTER_MESSAGE);
        }
        return $errors;
    }

    /** @param mixed $errors @return mixed */
    private static function addError($errors, string $code, string $message)
    {
        if (is_object($errors) && method_exists($errors, 'add')) {
            $errors->add($code, $message);
            return $errors;
        }
        if (class_exists('WP_Error')) {
            return new \WP_Error($code, $message);
        }
        return $errors;
    }

    /**
     * Recovery: count in lostpassword_post keyed by IP and by the
     * resolved account; send_retrieve_password_email closes the
     * mail when over cap. Answer stays uniform either way.
     *
     * @param mixed $errors WP_Error from WP
     */
    public static function lostPassword($errors = null, $userData = null): void
    {
        $limiter = self::limiter();
        if (null === $limiter) {
            self::$lockedAccounts['recovery:closed'] = true;
            return;
        }
        $ip = BucketLimiter::clientIp($_SERVER ?? []);
        $identifier = '';
        if (is_object($userData) && !empty($userData->ID)) {
            $identifier = 'user:' . (int) $userData->ID;
        } elseif (isset($_POST['user_login'])
            && is_string($_POST['user_login'])) {
            $identifier = self::accountKey(
                function_exists('wp_unslash')
                    ? (string) wp_unslash($_POST['user_login'])
                    : $_POST['user_login']);
        }
        $byIp = $limiter->hit("recovery:ip:{$ip}",
            self::RECOVERY_LIMIT, self::HOUR);
        $byAccount = '' !== $identifier
            ? $limiter->hit("recovery:account:{$identifier}",
                self::RECOVERY_LIMIT, self::HOUR)
            : ['allowed' => true];
        if (!$byIp['allowed'] || !$byAccount['allowed']) {
            self::$lockedAccounts['recovery:closed'] = true;
        }
    }

    /** @param mixed $send @return mixed */
    public static function sendRetrieveEmail($send, $userLogin = '', $userData = null)
    {
        return isset(self::$lockedAccounts['recovery:closed'])
            ? false : $send;
    }

    /** Seller role: no application passwords (§2.4). */
    public static function appPasswordsAvailable($available, $user = null)
    {
        if (is_object($user) && isset($user->roles)
            && in_array('jaam_shop_manager', (array) $user->roles, true)
            && !(function_exists('user_can')
                && user_can($user, 'manage_options'))) {
            return false;
        }
        return $available;
    }

    public static function appPasswordCreated($userId = 0, $item = []): void
    {
        AuditLog::record('app_password_created', (int) $userId,
            [], 'user', (int) $userId);
    }

    public static function appPasswordRevoked($userId = 0, $item = []): void
    {
        AuditLog::record('app_passwords_revoked', (int) $userId,
            [], 'user', (int) $userId);
    }

    /** XML-RPC fully off incl. pingback (§2.4). */
    public static function xmlrpcMethods($methods): array
    {
        return [];
    }
}
