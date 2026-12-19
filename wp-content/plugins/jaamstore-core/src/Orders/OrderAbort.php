<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

/** Internal abort carrying the governing error shape. */
final class OrderAbort extends \RuntimeException
{
    public function __construct(
        public int $status,
        public string $errorCode,
        string $message,
        public ?array $details = null,
    ) {
        parent::__construct($message);
    }
}
