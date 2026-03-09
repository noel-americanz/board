<?php

declare(strict_types=1);

/**
 * Processes the uploaded MPI (Multi-Point Inspection) CSV file.
 *
 * Expected CSV structure:
 *   - Column 0:  row type — rows containing "sage" are advisor data rows
 *   - Column 1:  advisor identifier (name, stripped of quotes/dashes)
 *   - Column 10: MPI Usage %
 *   - Column 19: MPI Given %
 *
 * Returns a map of advisor name → ['Usage' => string, 'Given' => string].
 */
final class MpiProcessor
{
    /**
     * Parse the MPI file and return per-advisor stats.
     *
     * @param  string $filePath  Absolute path to the uploaded MPI file.
     * @return array<string, array{Usage: string, Given: string}>
     */
    public static function process(string $filePath): array
    {
        $data = [];

        if (!file_exists($filePath) || !is_readable($filePath)) {
            return $data;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        foreach ($lines as $line) {
            $cols = explode(',', $line);

            // Rows of interest contain "sage" in column 0 (matches "Advisor Usage" etc.)
            if (isset($cols[0]) && stripos($cols[0], 'sage') !== false) {
                $raw = str_replace(['"', '-'], '', $cols[1] ?? '');
                $parts = explode(' ', trim($raw));
                $advisorKey = $parts[0] ?? '';

                if ($advisorKey === '') {
                    continue;
                }

                $usage = str_replace(' %', '', $cols[10] ?? '0');
                $given = str_replace(' %', '', $cols[19] ?? '0');

                $data[$advisorKey] = [
                    'Usage' => (string)$usage,
                    'Given' => (string)$given,
                ];
            }
        }

        return $data;
    }

    /**
     * Apply green/red coloring to parsed MPI data based on the threshold.
     *
     * @param  array $mpiData  Output of self::process()
     * @param  float $threshold  Minimum % to be considered green (default 90)
     * @return array  Same structure but values replaced with colorized HTML strings
     */
    public static function colorize(array $mpiData, float $threshold = null): array
    {
        $threshold = $threshold ?? Config::MPI_THRESHOLD;
        $colored = [];

        foreach ($mpiData as $advisor => $stats) {
            $given = (float)($stats['Given'] ?? 0);
            $usage = (float)($stats['Usage'] ?? 0);

            $colored[$advisor] = [
                'Given' => Helpers::colorize(
                    ($stats['Given'] ?? '0') . '%',
                    $given >= $threshold
                ),
                'Usage' => Helpers::colorize(
                    ($stats['Usage'] ?? '0') . '%',
                    $usage >= $threshold
                ),
                'GivenRaw' => $given,
                'UsageRaw' => $usage,
            ];
        }

        return $colored;
    }
}
