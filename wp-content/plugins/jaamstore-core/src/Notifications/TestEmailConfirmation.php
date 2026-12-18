<?php
declare(strict_types=1);

namespace JaamStoreCore\Notifications;

/**
 * Test-email receipt confirmation (JS-P2-T60, §7.2): the test email
 * carries a one-time confirmation link; the token is >=32 random
 * bytes, only its hash is stored, confirmation is POST-only and
 * one-time. No manual checkbox exists. Storage is injected
 * (option-backed live, array in tests).
 */
final class TestEmailConfirmation
{
    public const TTL = 86400; // 24h to click the link

    /** @var callable():int */
    private $clock;

    /**
     * @param callable():?array $load
     * @param callable(?array):void $save
     */
    public function __construct(private $load, private $save, ?callable $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /** Issue a token; returns the raw token for the email link only. */
    public function issue(string $recipient): string
    {
        $token = bin2hex(random_bytes(32));
        ($this->save)([
            'hash' => hash('sha256', $token),
            'recipient' => $recipient,
            'issued_at' => ($this->clock)(),
            'confirmed_at' => null,
        ]);
        return $token;
    }

    /** POST confirmation: one-time, expiry-checked, hash-compared. */
    public function confirm(string $token): bool
    {
        $record = ($this->load)();
        if (!is_array($record) || empty($record['hash'])
            || null !== ($record['confirmed_at'] ?? null)) {
            return false;
        }
        if (($this->clock)() - (int) ($record['issued_at'] ?? 0) > self::TTL) {
            return false;
        }
        if (!hash_equals((string) $record['hash'], hash('sha256', $token))) {
            return false;
        }
        $record['confirmed_at'] = ($this->clock)();
        ($this->save)($record);
        return true;
    }

    public function isConfirmed(): bool
    {
        $record = ($this->load)();
        return is_array($record) && null !== ($record['confirmed_at'] ?? null);
    }
}
