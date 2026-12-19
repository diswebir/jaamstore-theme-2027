<?php
declare(strict_types=1);

namespace JaamStoreCore\Session;

use JaamStoreCore\Api\IdempotencyStore;

/**
 * Session lifecycle (JS-P6-T02; 06/01 §4.2, 00/04 §6): login
 * merge + guest invalidation, logout without leaking account
 * data, cookie issuance. The cookie is a bearer token — no
 * cross-browser adoption prevention is claimed; rotation on
 * login and deleting the guest row are the real defence.
 * Account rows are read by user_id only; their hash token is
 * never cookied. Cookies queue here and are emitted by
 * RestBootstrap on rest_pre_serve_request (REST) or directly
 * on the login/logout response (classic form flow).
 */
final class SessionLifecycle
{
    /** @var list<string> queued Set-Cookie header values */
    private static array $queuedCookies = [];
    private static bool $hooksRegistered = false;

    public function __construct(
        private SessionStore $store,
        private ?IdempotencyStore $idempotency = null,
    ) {
    }

    public static function fromGlobals(): self
    {
        global $wpdb;
        return new self(
            new SessionStore($wpdb),
            new IdempotencyStore($wpdb)
        );
    }

    /** wp_login / wp_logout rotation + daily cleanup cron. */
    public static function register(): void
    {
        if (self::$hooksRegistered || !function_exists('add_action')) {
            return;
        }
        self::$hooksRegistered = true;
        add_action('wp_login', static function ($login, $user): void {
            $userId = is_object($user) ? (int) ($user->ID ?? 0) : 0;
            if ($userId > 0) {
                self::fromGlobals()->onLogin($userId);
            }
        }, 10, 2);
        add_action('wp_logout', static function (): void {
            self::fromGlobals()->onLogout();
        });
        add_action('jaam_session_cleanup', static function (): void {
            global $wpdb;
            (new SessionStore($wpdb))->cleanupExpired();
            (new IdempotencyStore($wpdb))->cleanupExpired();
        });
        if (function_exists('wp_next_scheduled')
            && function_exists('wp_schedule_event')
            && !wp_next_scheduled('jaam_session_cleanup')) {
            wp_schedule_event(time(), 'daily', 'jaam_session_cleanup');
        }
    }

    /** Raw cookie value as sent (untrusted until store lookup). */
    public static function requestToken(): ?string
    {
        $token = $_COOKIE[SessionStore::COOKIE] ?? null;
        return is_string($token) && '' !== $token ? $token : null;
    }

    /**
     * Current identity for a request: logged-in user row, guest
     * row, or none. Never creates anything (GET /state guest
     * without a session stays session-less, §3.3).
     *
     * @return array{kind:string,user_id:int,row:?array,token:?string}
     */
    public function resolve(): array
    {
        $userId = function_exists('get_current_user_id')
            ? (int) get_current_user_id() : 0;
        if ($userId > 0) {
            return ['kind' => 'user', 'user_id' => $userId,
                    'row' => $this->store->findByUser($userId),
                    'token' => null];
        }
        $token = self::requestToken();
        $row = null !== $token ? $this->store->findByToken($token) : null;
        // A guest cookie pointing at an account row is not a
        // guest identity (account hashes are never cookied).
        if (null !== $row && null !== $row['user_id']) {
            $row = null;
        }
        return ['kind' => null !== $row ? 'guest' : 'none',
                'user_id' => 0, 'row' => $row,
                'token' => null !== $row ? $token : null];
    }

    /**
     * Row for a mutating request, creating it on first POST:
     * account row for users; for guests a server-minted token
     * (client-proposed ids are never adopted) whose cookie is
     * queued for the response. $mayCreate=false (rate cap hit)
     * returns null instead of creating.
     *
     * @return null|array{row:array,created:bool,scope:string}
     */
    public function ensureForMutation(bool $mayCreate = true): ?array
    {
        $identity = $this->resolve();
        if ('user' === $identity['kind']) {
            $row = $identity['row']
                ?? ($mayCreate
                    ? $this->store->ensureAccountRow($identity['user_id'])
                    : null);
            return null === $row ? null : [
                'row' => $row, 'created' => null === $identity['row'],
                'scope' => 'user:' . $identity['user_id'],
            ];
        }
        if ('guest' === $identity['kind']) {
            return ['row' => $identity['row'], 'created' => false,
                    'scope' => 'guest:' . $identity['row']['session_hash']];
        }
        if (!$mayCreate) {
            return null;
        }
        $token = SessionStore::mintToken();
        $row = $this->store->createGuest($token);
        if (null === $row) {
            return null;
        }
        self::queueCookie($token, time() + SessionStore::TTL_SECONDS);
        return ['row' => $row, 'created' => true,
                'scope' => 'guest:' . $row['session_hash']];
    }

    /**
     * Login: merge guest lists into the unique account row
     * (CAS), transfer idempotency scope in the same flow,
     * delete the guest row and expire its cookie so the old
     * cookie can never reach account data. Idempotent: a
     * second login without a guest cookie changes nothing and
     * issues no jaam cookie (00/04 §6).
     */
    public function onLogin(int $userId): void
    {
        $token = self::requestToken();
        $guest = null !== $token ? $this->store->findByToken($token) : null;
        if (null === $guest || null !== $guest['user_id']) {
            return;
        }
        $account = $this->store->ensureAccountRow($userId);
        if (null === $account) {
            return; // keep guest row; next login retries the merge
        }
        // Merge + scope transfer + guest delete in ONE
        // transaction (phase6 fix1 #18): a failed transfer
        // rolls the merge back and keeps the guest row, so a
        // post-login retry can never mint a second order.
        $done = $this->store->transaction(
            function () use ($account, $guest, $userId): bool {
                $merged = $this->store->mutate(
                    $account['session_hash'],
                    static fn (array $wish, array $compare): array =>
                        SessionStore::mergeLists(
                            $wish, $guest['wishlist'],
                            $compare, $guest['compare'])
                );
                if (!$merged['ok']) {
                    return false;
                }
                if (null !== $this->idempotency
                    && !$this->idempotency->transferScope(
                        'guest:' . $guest['session_hash'],
                        'user:' . $userId)) {
                    return false;
                }
                return $this->store->delete($guest['session_hash']);
            }
        );
        if (true !== $done) {
            return; // keep guest row + cookie; next login retries
        }
        self::queueCookie('', time() - 3600);
        self::emitQueuedCookies();
    }

    /**
     * Logout: account data never leaks into a guest session.
     * Any guest cookie present is expired; a fresh guest row is
     * only minted by the next mutating POST (rotation).
     */
    public function onLogout(): void
    {
        $token = self::requestToken();
        if (null !== $token) {
            // Invalidate the guest ROW too (phase6 fix1 #18):
            // expiring only the client cookie left a replayed
            // old cookie fully valid.
            $row = $this->store->findByToken($token);
            if (null !== $row && null === $row['user_id']) {
                $this->store->delete($row['session_hash']);
            }
            self::queueCookie('', time() - 3600);
            self::emitQueuedCookies();
        }
    }

    /** Queue a jaam_session Set-Cookie for this response. */
    public static function queueCookie(string $token, int $expires): void
    {
        $secure = function_exists('is_ssl') && is_ssl();
        $cookie = SessionStore::COOKIE . '=' . $token
            . '; Path=/; Expires=' . gmdate('D, d M Y H:i:s', $expires) . ' GMT'
            . '; Max-Age=' . max(0, $expires - time())
            . '; HttpOnly; SameSite=Lax'
            . ($secure ? '; Secure' : '');
        self::$queuedCookies[] = $cookie;
    }

    /** @return list<string> drain queued cookies (REST emitter) */
    public static function drainCookies(): array
    {
        $cookies = self::$queuedCookies;
        self::$queuedCookies = [];
        return $cookies;
    }

    /** Emit queued cookies now (classic login/logout response). */
    public static function emitQueuedCookies(): void
    {
        if (headers_sent()) {
            return; // REST path drains via rest_pre_serve_request
        }
        foreach (self::drainCookies() as $cookie) {
            header('Set-Cookie: ' . $cookie, false);
        }
    }
}
