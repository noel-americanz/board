<?php

declare(strict_types=1);

/**
 * Calculates Effective Labor Rate (ELR) and per-advisor discount amounts
 * from the "NUM" field (Advisor Sales Summary – CP).
 *
 * NUM format (space-delimited columns after stripping letters and commas):
 *   col 2  = labor sales
 *   col 7  = parts discount
 *   col 8  = labor discount
 *   col 9  = hours sold
 *   col 15 = total sales
 */
final class ElrCalculator
{
    /**
     * Calculate store-level ELR from all lines in the NUM field.
     *
     * @return array{elr: float, laborSales: float, laborDiscount: float, hours: float}
     */
    public static function calculateStore(string $numText): array
    {
        $totalLaborSales    = 0.0;
        $totalLaborDiscount = 0.0;
        $totalHours         = 0.0;

        $lines = explode("\n", trim($numText));

        foreach ($lines as $line) {
            // Strip letters, commas, dashes — leave numbers and whitespace
            $line = preg_replace('/[A-Z]+/', '', $line);
            $line = str_replace([',', '-'], '', $line);
            $parts = preg_split('/\s+/', trim($line));

            $totalLaborSales    += Helpers::parseMoney($parts[2] ?? '');
            $totalLaborDiscount += Helpers::parseMoney($parts[8] ?? ''); // col 8 = labor discount (col 7 = parts discount)
            $totalHours         += (float)($parts[9] ?? 0);
        }

        $elr = Helpers::safeDivide($totalLaborSales - $totalLaborDiscount, $totalHours);

        return [
            'elr'          => $elr,
            'laborSales'   => $totalLaborSales,
            'laborDiscount'=> $totalLaborDiscount,
            'hours'        => $totalHours,
        ];
    }

    /**
     * Extract per-advisor data (discount amounts, adjusted labor, ELR) for a
     * specific advisor name from the NUM field.
     *
     * @return array{
     *   laborSaleAdjusted: float,
     *   elr: float,
     *   partsDiscount: float,
     *   laborDiscount: float,
     *   totalDiscount: float,
     *   totalSales: float,
     *   discountPct: string,
     *   elrColored: string,
     *   firstName: string
     * }|null  Returns null if advisor not found in NUM text.
     */
    public static function getAdvisorData(
        string $numText,
        string $advisorName,
        float  $hrsSold,
        float  $laborSale,
        float  $elrMin
    ): ?array {
        $firstName = '';
        $result    = null;

        $lines = explode("\n", $numText);

        foreach ($lines as $line) {
            if (stripos($line, $advisorName) === false) {
                continue;
            }

            $parts = preg_split('/\s+/', trim($line));

            // Extract first name from "LASTNAME,FIRSTNAME" pattern
            if (preg_match('/[a-zA-Z]+,([a-zA-Z]+)/', $line, $nameMatch)) {
                $firstName = $nameMatch[1];
            }

            $partsDiscount  = Helpers::parseMoney($parts[7] ?? '');
            $laborDiscount  = Helpers::parseMoney($parts[8] ?? '');
            $totalSales     = Helpers::parseMoney($parts[15] ?? '');

            $laborSaleAdjusted = $laborSale - $laborDiscount;

            $elr = ($hrsSold > 0)
                ? Helpers::safeDivide($laborSaleAdjusted, $hrsSold)
                : 0.0;

            $totalDiscount = $partsDiscount + $laborDiscount;
            $discountPct   = round(Helpers::safeDivide($totalDiscount, max($totalSales, 1)) * 100) . '%';

            $elrColored = Helpers::colorize(
                Helpers::formatMoney($elr),
                $elr >= $elrMin
            );

            $result = [
                'laborSaleAdjusted' => $laborSaleAdjusted,
                'elr'               => $elr,
                'elrColored'        => $elrColored,
                'partsDiscount'     => $partsDiscount,
                'laborDiscount'     => $laborDiscount,
                'totalDiscount'     => $totalDiscount,
                'totalSales'        => $totalSales,
                'discountPct'       => $discountPct,
                'firstName'         => $firstName,
            ];

            // Use the last matching line (same behavior as original)
        }

        return $result;
    }

    /**
     * Parse total sales for an advisor from the NUM field.
     * Used for the TOTALSALES sort key.
     *
     * @return array{totalSales: float, totalSalesFormatted: string}
     */
    public static function getTotalSales(string $numText, string $advisorName): array
    {
        $lines = explode("\n", $numText);

        foreach ($lines as $line) {
            if (stripos($line, $advisorName) === false) {
                continue;
            }

            preg_match_all('/\d+,?\d*\.\d+/', $line, $matches);
            $raw = $matches[0][8] ?? '0';
            $amount = Helpers::parseMoney($raw);

            return [
                'totalSales'          => $amount,
                'totalSalesFormatted' => (string)$raw,
            ];
        }

        return ['totalSales' => 0.0, 'totalSalesFormatted' => '0'];
    }
}
