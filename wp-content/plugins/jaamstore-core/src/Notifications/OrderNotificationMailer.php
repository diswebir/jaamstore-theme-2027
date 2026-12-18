<?php
declare(strict_types=1);

namespace JaamStoreCore\Notifications;

/**
 * Renders + sends the tab-6 notification email. The full tracking
 * code never enters an email: only its last 4 digits are substituted
 * (canon tab 6), including the test email. The order-event sender,
 * live badge and retry queue belong to phase 6 (JS-P6-T29); this
 * class is the settings/test-send layer and the channel extension
 * point is the single named filter jaam_order_notification_channels
 * (no SMS in v1).
 */
final class OrderNotificationMailer
{
    /** @var callable(string,string,string):bool */
    private $sender;

    public function __construct(?callable $sender = null)
    {
        $this->sender = $sender ?? static function (string $to, string $subject, string $body): bool {
            return function_exists('wp_mail') ? (bool) wp_mail($to, $subject, $body) : false;
        };
    }

    /**
     * Substitute validated placeholders. $trackingCode is reduced to
     * its last 4 characters here and nowhere else is it exposed.
     *
     * @param array{customer_name?:string,amount?:int|string,tracking_code?:string} $data
     */
    public static function render(string $template, array $data): string
    {
        $code = (string) ($data['tracking_code'] ?? '');
        $last4 = strlen($code) > 4 ? substr($code, -4) : $code;
        // Persian digits + «٬» separator (r7): the customer
        // email is Persian text, Latin digits/commas clash.
        $fa = static fn (string $t): string => strtr($t, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
            ',' => '٬', '-' => '−',
        ]);
        return strtr($template, [
            '{name}' => (string) ($data['customer_name'] ?? ''),
            '{amount}' => $fa(number_format((float) ($data['amount'] ?? 0))),
            '{tracking_last4}' => $fa($last4),
        ]);
    }

    /**
     * Send to configured recipients (admin) and optionally the
     * customer, honouring the toggles.
     *
     * @param array<string,mixed> $settings validated settings
     * @param array{customer_name?:string,amount?:int|string,tracking_code?:string,customer_email?:string} $data
     * @return array{sent:string[],failed:string[]}
     */
    public function send(array $settings, array $data): array
    {
        $channels = ['email'];
        if (function_exists('apply_filters')) {
            $channels = (array) apply_filters('jaam_order_notification_channels', $channels);
        }
        $sent = $failed = [];
        if (!in_array('email', $channels, true)) {
            return ['sent' => $sent, 'failed' => $failed];
        }
        $subject = self::render((string) $settings['subject'], $data);
        $body = self::render((string) $settings['body'], $data);
        $targets = [];
        if (!empty($settings['admin_enabled'])) {
            $targets = array_merge($targets, (array) $settings['recipients']);
        }
        if (!empty($settings['customer_enabled']) && !empty($data['customer_email'])) {
            $targets[] = (string) $data['customer_email'];
        }
        foreach (array_unique($targets) as $to) {
            if (($this->sender)($to, $subject, $body)) {
                $sent[] = $to;
            } else {
                $failed[] = $to;
            }
        }
        return ['sent' => $sent, 'failed' => $failed];
    }

    /** Test email from tab 6 (sample data, last-4 rule still applies). */
    public function sendTest(array $settings, string $extraLine = ''): array
    {
        $body = self::render((string) $settings['body'], [
            'customer_name' => 'مشتری آزمایشی',
            'amount' => 1000000,
            'tracking_code' => 'JM0000',
        ]);
        if ('' !== $extraLine) {
            $body .= "\n\n" . $extraLine;
        }
        $sent = $failed = [];
        foreach ((array) $settings['recipients'] as $to) {
            if (($this->sender)((string) $to, '[آزمایشی] ' . self::render((string) $settings['subject'], [
                'customer_name' => 'مشتری آزمایشی', 'amount' => 1000000, 'tracking_code' => 'JM0000',
            ]), $body)) {
                $sent[] = (string) $to;
            } else {
                $failed[] = (string) $to;
            }
        }
        return ['sent' => $sent, 'failed' => $failed];
    }
}
