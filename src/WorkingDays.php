<?php

declare(strict_types=1);

/**
 * Working-day calculator.
 *
 * Working days = Monday–Saturday (excludes Sunday and configured holidays).
 * Holiday keys match the values stored in Scott_Board.HOLIDAYS (CSV).
 */
final class WorkingDays
{
    /** Convert named holiday keys → concrete YYYY-MM-DD dates for a given year. */
    public static function resolveDates(int $year, array $holidayKeys): array
    {
        $dates = [];

        foreach ($holidayKeys as $key) {
            $key = strtolower(trim((string)$key));

            switch ($key) {
                case 'new_years':
                    $dates[] = sprintf('%04d-01-01', $year);
                    break;

                case 'mlk':
                case 'mlk_day':
                case 'martin_luther_king':
                    $dates[] = self::nthWeekday($year, 1, 1, 3); // 3rd Monday of Jan
                    break;

                case 'presidents':
                case 'presidents_day':
                case 'washingtons_birthday':
                    $dates[] = self::nthWeekday($year, 2, 1, 3); // 3rd Monday of Feb
                    break;

                case 'memorial_day':
                    $dates[] = self::lastWeekday($year, 5, 1); // Last Monday of May
                    break;

                case 'juneteenth':
                    $dates[] = sprintf('%04d-06-19', $year);
                    break;

                case 'fourth_july':
                case 'independence_day':
                    $dates[] = sprintf('%04d-07-04', $year);
                    break;

                case 'labor_day':
                    $dates[] = self::nthWeekday($year, 9, 1, 1); // 1st Monday of Sep
                    break;

                case 'columbus_day':
                case 'indigenous_day':
                    $dates[] = self::nthWeekday($year, 10, 1, 2); // 2nd Monday of Oct
                    break;

                case 'veterans_day':
                    $dates[] = sprintf('%04d-11-11', $year);
                    break;

                case 'thanksgiving':
                    $dates[] = self::nthWeekday($year, 11, 4, 4); // 4th Thursday of Nov
                    break;

                case 'christmas':
                    $dates[] = sprintf('%04d-12-25', $year);
                    break;

                default:
                    // Legacy exact date formats: YYYY-MM-DD or MM-DD
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $key)) {
                        $dates[] = $key;
                    } elseif (preg_match('/^\d{2}-\d{2}$/', $key)) {
                        $dates[] = $year . '-' . $key;
                    }
                    break;
            }
        }

        return array_values(array_unique(array_filter($dates)));
    }

    /**
     * Count working days (Mon–Sat) between two dates, inclusive of both endpoints,
     * excluding any holidays resolved from $holidayKeys.
     */
    public static function count(string $from, string $to, array $holidayKeys = []): int
    {
        $start = new DateTime($from);
        $end   = new DateTime($to);

        $startYear = (int)$start->format('Y');
        $endYear   = (int)$end->format('Y');

        $holidays = [];
        for ($y = $startYear; $y <= $endYear; $y++) {
            $holidays = array_merge($holidays, self::resolveDates($y, $holidayKeys));
        }
        $holidays = array_flip(array_unique($holidays)); // flip for O(1) lookup

        $end->modify('+1 day'); // make DatePeriod inclusive of end
        $period = new DatePeriod($start, new DateInterval('P1D'), $end);

        $count = 0;
        foreach ($period as $date) {
            $dow = (int)$date->format('N'); // 1=Mon … 7=Sun
            if ($dow === 7) {
                continue; // skip Sundays
            }
            if (isset($holidays[$date->format('Y-m-d')])) {
                continue; // skip holidays
            }
            $count++;
        }

        return $count;
    }

    // ── Private helpers ───────────────────────────────────────────

    /** Return the date of the Nth occurrence of a weekday in a given month/year. */
    private static function nthWeekday(int $year, int $month, int $weekday, int $nth): string
    {
        // weekday: 1=Mon … 7=Sun (ISO-8601)
        $d = new DateTime(sprintf('%04d-%02d-01', $year, $month));
        while ((int)$d->format('N') !== $weekday) {
            $d->modify('+1 day');
        }
        $d->modify(sprintf('+%d weeks', $nth - 1));
        return $d->format('Y-m-d');
    }

    /** Return the date of the last occurrence of a weekday in a given month/year. */
    private static function lastWeekday(int $year, int $month, int $weekday): string
    {
        // Start from the last day of the month and work backwards
        $d = new DateTime(sprintf('%04d-%02d-01', $year, $month));
        $d->modify('last day of this month');
        while ((int)$d->format('N') !== $weekday) {
            $d->modify('-1 day');
        }
        return $d->format('Y-m-d');
    }
}
