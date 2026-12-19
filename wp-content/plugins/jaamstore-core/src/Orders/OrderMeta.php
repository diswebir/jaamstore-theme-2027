<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

/**
 * Order meta keys owned by Orders (phase6 fix2 #19): the
 * mode/first-event markers were MerchantNotifications
 * constants, which forced Orders -> Notifications while
 * Notifications -> Orders (cycle). Orders stamps them,
 * Notifications reads them; the keys live here now.
 * MerchantNotifications::META_* remain as aliases.
 */
final class OrderMeta
{
    public const MODE = '_jaam_order_mode';
    public const FIRST_EVENT_STATE = '_jaam_first_event_state';
}
