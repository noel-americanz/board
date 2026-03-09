<?php
declare(strict_types=1);

/**
 * Parses a commodity/parts sales file to count sold items per advisor.
 *
 * File format (one line per transaction):
 *   ... {empNum}  {partPrefix}-{rest} ...
 *
 * Each CommodityItem defines one or more part prefixes and a threshold mode.
 */
final class CommodityParser
{
    /**
     * Parse a commodity file for all advisors against all items.
     *
     * @param  string $fileText     Raw text content of the commodity file
     * @param  array  $items        Active commodity items from CommodityRepository::getAll()
     * @param  array  $advisorRos   Map of empNum => cpRoCount (for percent mode)
     * @return array  Keyed by empNum => [ itemId => ['count'=>int,'green'=>bool,'perc'=>float,'label'=>string] ]
     */
    public static function parse(string $fileText, array $items, array $advisorRos): array
    {
        $results = [];

        foreach ($advisorRos as $empNum => $cpRos) {
            $results[$empNum] = [];

            foreach ($items as $item) {
                $count = self::countForAdvisor($fileText, (string)$empNum, $item['part_prefixes']);

                $cpRos  = max((int)$cpRos, 1); // avoid div/0
                $perc   = round($count / $cpRos * 100, 1);
                $target = (int)$item['monthly_target'];
                $minPct = (float)$item['min_percent'];
                $mode   = $item['bonus_mode'];

                $green = ($mode === 'percent')
                    ? ($perc >= $minPct)
                    : ($count >= $target);

                // "X left" or "0 left" label
                if ($mode === 'count') {
                    $left  = max(0, $target - $count);
                    $label = $left === 0 ? '0 left' : "{$left} left";
                } else {
                    $needed = max(0.0, $minPct - $perc);
                    $label  = $needed < 0.1 ? '0 left' : round($needed, 1) . '% needed';
                }

                $colored = Helpers::colorize($perc . '%', $green);

                $results[$empNum][$item['id']] = [
                    'count'  => $count,
                    'green'  => $green,
                    'perc'   => $perc,
                    'label'  => $label,
                    'colored' => $colored,
                    'name'   => $item['name'],
                    'bonus_eligible' => (bool)$item['bonus_eligible'],
                    'bonus_amount'   => (float)$item['bonus_amount'],
                ];
            }
        }

        return $results;
    }

    /**
     * Store-level totals for each commodity item.
     *
     * @param  array $advisorResults  Output from self::parse()
     * @param  array $items           Active commodity items
     * @return array  itemId => ['total'=>int, 'green'=>bool]
     */
    public static function storeTotals(array $advisorResults, array $items): array
    {
        $totals = [];
        foreach ($items as $item) {
            $id    = $item['id'];
            $total = 0;
            foreach ($advisorResults as $empData) {
                $total += (int)($empData[$id]['count'] ?? 0);
            }
            $totals[$id] = ['total' => $total, 'name' => $item['name']];
        }
        return $totals;
    }

    /**
     * Count occurrences of any prefix match for a given employee number.
     *
     * Pattern: {empNum}\s+{prefix}-
     */
    private static function countForAdvisor(string $text, string $empNum, string $prefixesCsv): int
    {
        $total    = 0;
        $prefixes = array_filter(array_map('trim', explode(',', $prefixesCsv)));

        foreach ($prefixes as $prefix) {
            $prefix  = preg_quote(strtoupper(trim($prefix)), '/');
            $empNum  = preg_quote($empNum, '/');
            preg_match_all("/{$empNum}\s+{$prefix}-/i", $text, $matches);
            $total  += count($matches[0] ?? []);
        }

        return $total;
    }
}
