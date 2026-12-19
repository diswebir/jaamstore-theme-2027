<?php
declare(strict_types=1);

namespace JaamStoreCore\Notifications;

require_once __DIR__ . '/JaamEmailBase.php';

/** Seller order email (doc 03 §8); settings only from panel tab 6. */
final class JaamSellerEmail extends JaamEmailBase
{
    public function __construct()
    {
        $this->id = 'jaam_seller_order';
        $this->title = 'اعلان سفارش جم‌استور (فروشنده)';
        $this->description = 'تنظیمات فقط در تب ۶ پنل جم‌استور است.';
        parent::__construct();
    }

    public function init_form_fields(): void
    {
        $this->form_fields = [];
    }

    public function is_enabled(): bool
    {
        $settings = OrderNotificationSettings::load();
        return !empty($settings['admin_enabled']);
    }

    public function get_recipient(): string
    {
        $settings = OrderNotificationSettings::load();
        return implode(',', (array) $settings['recipients']);
    }
}
