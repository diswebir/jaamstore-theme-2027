<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Second-level degrade (§3.4): a waiter that could not get the
 * single-flight lock, a degrade slot, or degrade rate budget, and
 * has no same-generation stale copy. The REST layer maps this to
 * empty+degrade-meta for context=search and 503+Retry-After: 1
 * for context=catalog. Never a data-corruption signal.
 */
final class CacheDegraded extends \RuntimeException
{
}
