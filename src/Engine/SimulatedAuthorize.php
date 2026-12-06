<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use SimpleSAML\Module\authorize\Auth\Process\Authorize;

use function array_filter;
use function array_values;
use function explode;
use function is_array;
use function is_string;

/**
 * The real authorize:Authorize filter, except that a denial throws instead of saving the state, redirecting
 * and calling exit: the filter keeps that redirect in a protected method meant to be overridden.
 */
final class SimulatedAuthorize extends Authorize
{
    /**
     * @param array<mixed> $state
     */
    protected function unauthorized(array &$state): void
    {
        $context = $state['authprocAuthorize_ctx'] ?? '';

        throw new AccessDenied(is_string($context) && $context !== '' ? explode(' ', $context) : []);
    }


    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = [];
        foreach ($this->valid_attribute_values as $attribute => $rule) {
            $rules[(string) $attribute] = self::strings($rule, 'values');
        }

        return $rules;
    }


    /**
     * @return array<string, list<string>>
     */
    public function spEntityIds(): array
    {
        $limits = [];
        foreach ($this->valid_attribute_values as $attribute => $rule) {
            $entityIds = self::strings($rule, 'spEntityIDs');
            if ($entityIds !== []) {
                $limits[(string) $attribute] = $entityIds;
            }
        }

        return $limits;
    }


    /**
     * The constructor already checked the values are strings.
     *
     * @return list<string>
     */
    private static function strings(mixed $rule, string $key): array
    {
        $values = is_array($rule) && is_array($rule[$key] ?? null) ? $rule[$key] : [];

        return array_values(array_filter($values, is_string(...)));
    }


    public function denies(): bool
    {
        return $this->deny;
    }


    public function usesRegex(): bool
    {
        return $this->regex;
    }
}
