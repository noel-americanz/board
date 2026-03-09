<?php

declare(strict_types=1);

/**
 * Parses the ZAK menu presentation text to extract penetration rates per advisor.
 *
 * ZAK text format:
 *   <ADVISOR NAME> JOE ... <numbers...>
 *   col 9 = total ZAK presentations
 */
final class ZakParser
{
    /**
     * Extract ZAK data for all advisors from the ZAK text.
     *
     * Returns map of advisorName → ['total' => int, 'penetration' => float]
     *
     * @param  string $zakText    Raw text from the ZAK POST field
     * @param  array  $roMap      Map of advisorName → RO count (for penetration calc)
     * @return array<string, array{total: int, penetrationRaw: float}>
     */
    public static function parse(string $zakText, array $roMap = []): array
    {
        $results  = [];
        $seenNames = [];
        $remaining = $zakText;

        $lines = explode("\n", $zakText);

        foreach ($lines as $line) {
            // Lines starting at position 0 with an advisor name we haven't seen
            if (!preg_match('/^([A-Z][A-Z_\-]+)/', $line, $nameCheck)) {
                continue;
            }

            $name = $nameCheck[1];

            if (isset($seenNames[$name])) {
                continue;
            }
            $seenNames[$name] = true;

            // Remove this name block from remaining text to prevent double-counting
            preg_match('/(.*) JOE/', $line, $nameData);
            if (!empty($nameData[0])) {
                $remaining = str_replace($nameData[0], '', $remaining);
            }

            // Extract all numbers from the line
            preg_match_all('/[0-9]+\.?/', $line, $nums);
            $zakTotal = (int)rtrim((string)($nums[0][9] ?? 0));

            $ro = (int)($roMap[$name] ?? 0);
            $penetration = ($ro > 0) ? $zakTotal / $ro : 0.0;

            $results[$name] = [
                'total'           => $zakTotal,
                'penetrationRaw'  => $penetration,
            ];
        }

        return $results;
    }

    /**
     * Colorize a penetration rate against the minimum threshold.
     *
     * @return array{colored: string, total: int}
     */
    public static function colorize(float $penetration, int $total, float $minimum): array
    {
        $pct = (int)round($penetration * 100);
        $colored = Helpers::colorize($pct . '%', $pct >= $minimum);

        return [
            'colored' => $colored,
            'total'   => $total,
        ];
    }
}
