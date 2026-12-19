<?php
declare(strict_types=1);

namespace JaamStoreCore\Notifications;

require_once __DIR__ . '/JaamEmailBase.php';

/** Customer order receipt (doc 03 §8); last4 only, never full code. */
final class JaamCustomerEmail extends JaamEmailBase
{
    public function __construct()
    {
        $this->id = 'jaam_customer_order';
        $this->title = 'رسید سفارش جم‌استور (مشتری)';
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
        return !empty($settings['customer_enabled']);
    }
}
