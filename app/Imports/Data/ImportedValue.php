<?php

namespace App\Imports\Data;

use App\Imports\Exceptions\InvalidImportedDataException;
use App\Support\Decimal;

/**
 * Normalization shared by the import DTOs: monetary values become 2-place decimal strings and
 * required texts are trimmed, rejecting anything that cannot be stored.
 */
final class ImportedValue
{
    /**
     * Normalize a monetary value to a 2-place decimal string (half-up).
     *
     * @throws InvalidImportedDataException when the value is not numeric.
     */
    public static function money(string|int $value, string $field, bool $allowNegative = false): string
    {
        $value = trim((string) $value);

        if (! is_numeric($value) || str_contains(strtolower($value), 'e')) {
            throw new InvalidImportedDataException("Valor inválido em {$field}: \"{$value}\".");
        }

        $money = Decimal::money($value);

        if (! $allowNegative && Decimal::isNegative($money)) {
            throw new InvalidImportedDataException("Valor negativo em {$field}: \"{$value}\".");
        }

        return $money;
    }

    /**
     * Normalize an optional monetary value, keeping `null`.
     *
     * @throws InvalidImportedDataException when the value is not numeric.
     */
    public static function optionalMoney(string|int|null $value, string $field): ?string
    {
        return $value === null || trim((string) $value) === '' ? null : self::money($value, $field);
    }

    /**
     * Trim a required text, rejecting it when empty.
     *
     * @throws InvalidImportedDataException when the text is empty.
     */
    public static function requiredText(string $value, string $field): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidImportedDataException("Campo obrigatório vazio: {$field}.");
        }

        return $value;
    }
}
