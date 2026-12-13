<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Stores checkbox selections as a JSON array in a plain string column,
 * while still reading legacy single-value (radio) data such as "vat" as ["vat"].
 *
 * @implements CastsAttributes<array<int, string>, array<int, string>|string|null>
 */
class LegacyCheckboxList implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<int, string>
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        if (blank($value)) {
            return [];
        }

        if (is_string($value) && str_starts_with($value, '[')) {
            $decoded = json_decode($value, true);

            if (is_array($decoded)) {
                return array_values(array_filter($decoded, filled(...)));
            }
        }

        return [(string) $value];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if (blank($value)) {
            return null;
        }

        $values = array_values(array_filter((array) $value, filled(...)));

        return $values === [] ? null : json_encode($values, JSON_UNESCAPED_UNICODE);
    }
}
