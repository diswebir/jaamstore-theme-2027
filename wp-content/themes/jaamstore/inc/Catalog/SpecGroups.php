<?php
namespace JaamStore\Catalog;

/** Compile the dashboard rules once per configuration, not once per attribute. */
final class SpecGroups
{
    private array $rules = [];

    public function __construct(array $groups)
    {
        foreach ($groups as $group) {
            $title = trim($group['title']);
            if ($title === '') {
                continue;
            }
            foreach (preg_split('/[,،\n]/u', $group['keys']) as $key) {
                $token = AttributeMapper::key($key);
                if ($token !== '') {
                    $this->rules[$title][] = $token;
                }
            }
        }
    }

    public function resolve(array $keys): string
    {
        foreach ($this->rules as $title => $tokens) {
            foreach ($tokens as $token) {
                foreach ($keys as $key) {
                    if (str_contains($key, $token)) {
                        return $title;
                    }
                }
            }
        }
        return 'سایر مشخصات';
    }

    public function ordered(array $groups): array
    {
        $other = $groups['سایر مشخصات'] ?? [];
        unset($groups['سایر مشخصات']);
        $result = [];
        foreach ($this->rules as $title => $_) {
            if (!empty($groups[$title])) {
                $result[$title] = $groups[$title];
            }
        }
        $result += $groups;
        if ($other) {
            $result['سایر مشخصات'] = $other;
        }
        return $result;
    }
}
