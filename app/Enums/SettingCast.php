<?php

namespace App\Enums;

enum SettingCast: string
{
    case String = 'string';
    case Integer = 'integer';
    case Boolean = 'boolean';
    case Json = 'json';

    /**
     * Cast a stored string value to the type this setting declares.
     */
    public function cast(?string $value): string|int|bool|array|null
    {
        if ($value === null) {
            return $this === self::Boolean ? false : null;
        }

        return match ($this) {
            self::String => $value,
            self::Integer => (int) $value,
            self::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            self::Json => json_decode($value, associative: true) ?? [],
        };
    }

    /**
     * Prepare a value for storage as a string.
     */
    public function serialize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($this) {
            self::String, self::Integer => (string) $value,
            self::Boolean => $value ? '1' : '0',
            self::Json => json_encode($value),
        };
    }
}
