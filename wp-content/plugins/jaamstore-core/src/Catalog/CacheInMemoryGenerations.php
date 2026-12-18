<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/CacheGenerations.php';

/** In-memory CacheGenerations for unit tests. */
final class CacheInMemoryGenerations implements CacheGenerations
{
    /** @var array<string, int> "scope|family" => generation */
    private array $values = [];

    public function current(array $scopes, array $families): array
    {
        $out = [];
        foreach ($scopes as $scope) {
            foreach ($families as $family) {
                $key = $scope . '|' . $family;
                $out[$key] = $this->values[$key] ?? 0;
            }
        }
        return $out;
    }

    public function bump(string $scope, string $family): void
    {
        $key = $scope . '|' . $family;
        $this->values[$key] = ($this->values[$key] ?? 0) + 1;
    }
}
