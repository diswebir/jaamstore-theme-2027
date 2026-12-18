<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/CacheGenerations.php';

/** In-memory CacheGenerations for unit tests. */
final class CacheInMemoryGenerations implements CacheGenerations
{
    /** @var array<string, int> "scope|family" => generation */
    private array $values = [];
    /** @var array<string, true> scopes seen via current()/bump() */
    private array $seen = ['all' => true];

    public function current(array $scopes, array $families): array
    {
        $out = [];
        foreach ($scopes as $scope) {
            $this->seen[$scope] = true;
            foreach ($families as $family) {
                $key = $scope . '|' . $family;
                $out[$key] = $this->values[$key] ?? 0;
            }
        }
        return $out;
    }

    public function bump(string $scope, string $family): void
    {
        $this->seen[$scope] = true;
        $key = $scope . '|' . $family;
        $this->values[$key] = ($this->values[$key] ?? 0) + 1;
    }

    public function scopes(): array
    {
        return array_keys($this->seen);
    }
}
