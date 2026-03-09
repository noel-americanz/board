<?php

declare(strict_types=1);

/**
 * Processes the uploaded CXI (Customer Experience Index) CSV file.
 *
 * Returns per-advisor CXI scores and store-level totals.
 *
 * Expected CSV columns (dynamically located):
 *   - "Advisor ID"
 *   - "Overall Experience (Service)"
 */
final class CxiProcessor
{
    /**
     * Parse the CXI CSV file and return structured results.
     *
     * @param  string $filePath  Absolute path to the uploaded CSV file.
     * @return array {
     *   advisors: array<advisorId, array{totalScore, surveyCount, cxiScore}>,
     *   storeTotalScore: float,
     *   storeTotalSurveys: int,
     *   storeCxiScore: float
     * }
     */
    public static function process(string $filePath): array
    {
        $result = [
            'advisors'          => [],
            'storeTotalScore'   => 0.0,
            'storeTotalSurveys' => 0,
            'storeCxiScore'     => 0.0,
        ];

        if (!file_exists($filePath) || !is_readable($filePath)) {
            return $result;
        }

        $rows = array_map('str_getcsv', file($filePath));
        if (empty($rows)) {
            return $result;
        }

        // Dynamically locate the required column indices
        $advisorIdCol  = null;
        $experienceCol = null;
        $headerParsed  = false;

        foreach ($rows as $rowIndex => $row) {
            if (!$headerParsed) {
                foreach ($row as $colIndex => $header) {
                    if (strcasecmp(trim($header), 'Advisor ID') === 0) {
                        $advisorIdCol = $colIndex;
                    }
                    if (strcasecmp(trim($header), 'Overall Experience (Service)') === 0) {
                        $experienceCol = $colIndex;
                    }
                }
                $headerParsed = true;
                continue;
            }

            // Skip if required columns were not found
            if ($advisorIdCol === null || $experienceCol === null) {
                break;
            }

            // Skip repeated header rows embedded in the data
            if (($row[$advisorIdCol] ?? '') === 'Advisor ID') {
                continue;
            }

            $advisorId  = trim($row[$advisorIdCol] ?? '');
            $experience = (float)($row[$experienceCol] ?? 0);

            if ($advisorId === '') {
                continue;
            }

            if (!isset($result['advisors'][$advisorId])) {
                $result['advisors'][$advisorId] = [
                    'totalScore'  => 0.0,
                    'surveyCount' => 0,
                    'cxiScore'    => 0.0,
                ];
            }

            $result['advisors'][$advisorId]['totalScore']  += $experience;
            $result['advisors'][$advisorId]['surveyCount'] += 1;
            $result['advisors'][$advisorId]['cxiScore'] = number_format(
                Helpers::safeDivide(
                    $result['advisors'][$advisorId]['totalScore'],
                    (float)$result['advisors'][$advisorId]['surveyCount']
                ),
                2, '.', ''
            );

            if ($experience != 0) {
                $result['storeTotalSurveys']++;
                $result['storeTotalScore'] += $experience;
            }
        }

        // Calculate store CXI score
        if ($result['storeTotalSurveys'] > 0) {
            $raw = $result['storeTotalScore'] / $result['storeTotalSurveys'];
            $raw = Helpers::roundDown($raw);
            $result['storeCxiScore'] = round($raw, 1);
        }

        return $result;
    }
}
