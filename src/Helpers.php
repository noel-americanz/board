<?php

declare(strict_types=1);

/**
 * Pure static formatting and math helpers.
 * No I/O, no side effects — easy to unit-test.
 */
final class Helpers
{
    /**
     * Parse a money string like "$1,234.56" or "1234" → float.
     * Handles various separators and currency symbols.
     */
    public static function parseMoney(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        $clean = preg_replace('/[^0-9.,]/', '', (string)$value);
        $onlyNums = preg_replace('/[^0-9]/', '', (string)$value);

        $separatorsToErase = strlen($clean) - strlen($onlyNums) - 1;
        if ($separatorsToErase > 0) {
            $clean = preg_replace('/[,.]/', '', $clean, $separatorsToErase);
        }

        // Remove thousands separator (dot or comma before 3+ digits at end)
        $clean = preg_replace('/(\.|,)(?=[0-9]{3,}$)/', '', $clean ?? '');

        return (float)str_replace(',', '.', $clean ?? '');
    }

    /** Normalize an email for storage/lookup: lowercased and trimmed. */
    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /**
     * Split a comma-separated string into a list of non-empty, trimmed values.
     * When $upper is true each value is upper-cased; duplicates are removed.
     */
    public static function splitCsv(string $csv, bool $upper = false): array
    {
        $parts = array_map(
            static fn($s) => $upper ? strtoupper(trim($s)) : trim($s),
            explode(',', $csv)
        );
        return array_values(array_unique(array_filter($parts, static fn($s) => $s !== '')));
    }

    /** Format a float as a USD dollar string: $1,234.56 */
    public static function formatMoney(float $amount): string
    {
        return '$' . number_format($amount, 2, '.', ',');
    }

    /** Round down to given decimal precision. */
    public static function roundDown(float $number, int $precision = 3): float
    {
        $factor = (int)str_pad('1', $precision + 1, '0');
        return floor($number * $factor) / $factor;
    }

    /** Safe division — returns $default on divide-by-zero. */
    public static function safeDivide(float $numerator, float $denominator, float $default = 0.0): float
    {
        return $denominator != 0 ? $numerator / $denominator : $default;
    }

    /**
     * Project a month-end total from current pace.
     *   projected = (actual / daysWorked) * totalDays
     */
    public static function projectTotal(float $actual, int $daysWorked, int $totalDays): float
    {
        return self::safeDivide($actual, (float)$daysWorked) * $totalDays;
    }

    /** Wrap a value in a green or red font tag based on a boolean condition. */
    public static function colorize(mixed $value, bool $isGood): string
    {
        $color = $isGood ? 'green' : 'red';
        return "<font color='{$color}'>{$value}</font>";
    }

    /** Return true if a string contains a green font tag. */
    public static function isGreen(string $html): bool
    {
        return strpos($html, 'green') !== false;
    }

    /** Strip all font color tags from a value (for numeric comparisons). */
    public static function stripColor(string $html): string
    {
        return strip_tags($html);
    }

    /**
     * Perform str_replace on a JSON-encoded structure (used for nested arrays).
     * Preserves array structure while replacing string values.
     */
    public static function arrayStrReplace(mixed $search, mixed $replace, mixed $subject): mixed
    {
        return json_decode(
            str_replace($search, $replace, json_encode($subject)),
            true
        );
    }
}
