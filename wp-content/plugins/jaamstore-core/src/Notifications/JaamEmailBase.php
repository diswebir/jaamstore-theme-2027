<?php
declare(strict_types=1);

namespace JaamStoreCore\Notifications;

/**
 * Parent seam for the two custom order emails (phase 6 doc 03
 * §8): when WooCommerce is loaded the base IS WC_Email (alias),
 * so JaamSellerEmail/JaamCustomerEmail are real WC_Email
 * subclasses; without Woo (unit seam) a plain base carries the
 * same id/title/form_fields contract. The subclasses are never
 * added to woocommerce_email_classes — no Woo settings row.
 */
if (class_exists('WC_Email')) {
    class_alias('WC_Email', JaamEmailBase::class);
} else {
class JaamEmailBase
    {
        public string $id = '';
        public string $title = '';
        public string $description = '';
        /** @var array<string,mixed> */
        public array $form_fields = [];

        public function __construct()
        {
        }

        public function init_form_fields(): void
        {
            $this->form_fields = [];
        }
    }
}
