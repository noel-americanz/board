<?php
/**
 * Lane Commander - Commission Diagnostic Tool
 * Replicates board.php logic exactly, showing every intermediate value
 * POST fields: RAP, NUM, ALIGNTIRES, ZAK, WTNUM, CXI (file), MPI (file)
 */

$processed = false;
$advisors = [];
$storeData = [];
$diagnosticLog = [];

// ══════════════════════════════════════════════════════════════
// HELPER FUNCTIONS (exact copies from board.php)
// ══════════════════════════════════════════════════════════════
function getAmount($money) {
    $cleanString = preg_replace('/([^0-9\.,])/i', '', $money);
    $onlyNumbersString = preg_replace('/([^0-9])/i', '', $money);
    $separatorsCountToBeErased = strlen($cleanString) - strlen($onlyNumbersString) - 1;
    $stringWithCommaOrDot = preg_replace('/([,\.])/', '', $cleanString, $separatorsCountToBeErased);
    $removedThousendSeparator = preg_replace('/(\.|,)(?=[0-9]{3,}$)/', '', $stringWithCommaOrDot);
    return (float) str_replace(',', '.', $removedThousendSeparator);
}

function str_replace_json($search, $replace, $subject) {
    return json_decode(str_replace($search, $replace, json_encode($subject)));
}

function number_of_working_days($from, $to) {
    $workingDays = [1, 2, 3, 4, 5, 6];
    $holidayDays = ['*-12-25', '*-01-01', '*-07-04'];
    $from = new DateTime($from);
    $to = new DateTime($to);
    $to->modify('+1 day');
    $interval = new DateInterval('P1D');
    $periods = new DatePeriod($from, $interval, $to);
    $days = 0;
    foreach ($periods as $period) {
        if (!in_array($period->format('N'), $workingDays)) continue;
        if (in_array($period->format('Y-m-d'), $holidayDays)) continue;
        if (in_array($period->format('*-m-d'), $holidayDays)) continue;
        $days++;
    }
    return $days;
}

function round_down($number, $precision = 3) {
    $fig = (int) str_pad('1', $precision, '0');
    return (floor($number * $fig) / $fig);
}

// ══════════════════════════════════════════════════════════════
// PROCESS POST DATA
// ══════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['RAP'])) {
    $processed = true;
    $BoardTotals = [];
    $MPI = [];
    $CXIArray = [];
    $Names = [];

    // ── STEP 1: Working Days ──
    $FirstDayofMonth = new DateTime('first day of this month');
    $LastDayofMonth = new DateTime('last day of this month');
    $Today = new DateTime('today');
    $FirstDayofMonth_str = $FirstDayofMonth->format('Y-m-d');
    $LastDayofMonth_str = $LastDayofMonth->format('Y-m-d');
    $Today_str = $Today->format('Y-m-d');

    $TotalWorkingDaysUsed = number_of_working_days($FirstDayofMonth_str, $Today_str) - 1;
    $WorkingDaysLeft = number_of_working_days($Today_str, $LastDayofMonth_str);
    $TotalWorkingDays = number_of_working_days($FirstDayofMonth_str, $LastDayofMonth_str);

    $storeData = [
        'days_worked' => $TotalWorkingDaysUsed,
        'days_left' => $WorkingDaysLeft,
        'total_working_days' => $TotalWorkingDays,
    ];

    $diagnosticLog['working_days'] = [
        'first_day' => $FirstDayofMonth_str,
        'last_day' => $LastDayofMonth_str,
        'today' => $Today_str,
        'days_worked' => $TotalWorkingDaysUsed,
        'days_left' => $WorkingDaysLeft,
        'total_days' => $TotalWorkingDays,
    ];

    // ── STEP 2: Parse NUM (Advisor Sales Summary) for Store ELR ──
    $ELRLABORSALES = 0;
    $ELRLABORDISCOUNT = 0;
    $ELRLABORHOURS = 0;
    $numLines = [];

    if (!empty($_POST['NUM'])) {
        $ELRCALC = explode("\n", $_POST['NUM']);
        foreach ($ELRCALC as $LINE) {
            $origLine = $LINE;
            $LINE = preg_replace('/[A-Z]+/', '', $LINE);
            $LINE = str_replace(',', '', $LINE);
            $LINE = str_replace('-', '', $LINE);
            $ERLCALC_CONT = preg_split('/\s+/', $LINE);

            $labor = getAmount($ERLCALC_CONT[2] ?? '0');
            $discount = getAmount($ERLCALC_CONT[7] ?? '0');
            $hours = (float)($ERLCALC_CONT[9] ?? 0);

            $numLines[] = [
                'raw' => trim($origLine),
                'cleaned' => trim($LINE),
                'tokens' => $ERLCALC_CONT,
                'labor_[2]' => $labor,
                'discount_[7]' => $discount,
                'hours_[9]' => $hours,
            ];

            $ELRLABORSALES += $labor;
            $ELRLABORDISCOUNT += $discount;
            $ELRLABORHOURS += $hours;
        }
    }

    $FINALELR = ($ELRLABORHOURS > 0) ? ($ELRLABORSALES - $ELRLABORDISCOUNT) / $ELRLABORHOURS : 0;

    $diagnosticLog['store_elr'] = [
        'total_labor_sales' => $ELRLABORSALES,
        'total_labor_discount' => $ELRLABORDISCOUNT,
        'total_labor_hours' => $ELRLABORHOURS,
        'formula' => "($ELRLABORSALES - $ELRLABORDISCOUNT) / $ELRLABORHOURS",
        'result' => $FINALELR,
        'lines' => $numLines,
    ];

    // ── STEP 3: Parse MPI file ──
    $mpiLog = [];
    if (!empty($_FILES['MPI']['tmp_name']) && is_uploaded_file($_FILES['MPI']['tmp_name'])) {
        $file = file_get_contents($_FILES['MPI']['tmp_name']);
        $MPIArray = explode("\n", $file);
        foreach ($MPIArray as $value) {
            $MPILine = explode(",", $value);
            $MPIUsage = str_replace(' %', '', $MPILine[10] ?? '');
            $MPIGiven = str_replace(' %', '', $MPILine[19] ?? '');
            if (strpos($MPILine[0] ?? '', "sage") !== false) {
                $MPILINEDATA = str_replace('"', '', $MPILine[1] ?? '');
                $MPILINEDATA = str_replace('-', '', $MPILINEDATA);
                $line = explode(' ', $MPILINEDATA);
                $MPILINEDATA = $line[0];
                $MPI[$MPILINEDATA]['Usage'] = $MPIUsage;
                $MPI[$MPILINEDATA]['Given'] = $MPIGiven;
                $mpiLog[] = ['name' => $MPILINEDATA, 'usage' => $MPIUsage, 'given' => $MPIGiven];
            }
        }
    }
    $diagnosticLog['mpi'] = $mpiLog;

    // ── STEP 4: Parse CXI file ──
    $cxiLog = [];
    $StoreTotalSurveys = 0;
    $StoreTotalSurveyScore = 0;
    if (!empty($_FILES['CXI']['tmp_name']) && is_uploaded_file($_FILES['CXI']['tmp_name'])) {
        $CXIArray = array_map('str_getcsv', file($_FILES['CXI']['tmp_name']));
        foreach ($CXIArray as $value) {
            if (($value[23] ?? '') == 'Advisor ID') continue;
            if (($value[82] ?? '') == '') continue;
            $advisorNum = $value[23];
            $score = $value[82];
            $BoardTotals[$advisorNum]['CXI'] = ($BoardTotals[$advisorNum]['CXI'] ?? 0) + $score;
            $BoardTotals[$advisorNum]['SurveyCount'] = ($BoardTotals[$advisorNum]['SurveyCount'] ?? 0) + 1;
            $StoreTotalSurveys++;
            $StoreTotalSurveyScore += $score;
            $BoardTotals[$advisorNum]['CXIScore'] = number_format($BoardTotals[$advisorNum]['CXI'] / $BoardTotals[$advisorNum]['SurveyCount'], 2, '.', '');
            $cxiLog[$advisorNum][] = ['score' => $score, 'running_avg' => $BoardTotals[$advisorNum]['CXIScore'], 'survey_count' => $BoardTotals[$advisorNum]['SurveyCount']];
        }
    }
    $STORECXISCORE = ($StoreTotalSurveys > 0) ? round(round_down($StoreTotalSurveyScore / $StoreTotalSurveys), 1) : 0;
    $diagnosticLog['cxi'] = $cxiLog;
    $diagnosticLog['store_cxi'] = $STORECXISCORE;

    // ── STEP 5: Parse RECAP TOTAL line ──
    $linesa = preg_grep('/(RECAP TOTAL) ([A-Z]) ([0-9]+) ([0-9]+) ([0-9]+.?[0-9]+?) ([0-9]+.?[0-9]+?) /', explode("\n", $_POST['RAP']));
    $TOTALCPLABORSALES = 0;
    $STOREHOURSPER = 0;
    foreach ($linesa as $linea) {
        $AdvisorLinea = explode(' ', $linea);
        if ($AdvisorLinea[0] == "RECAP" && $AdvisorLinea[2] == "C") {
            $STOREHOURSPER = $AdvisorLinea[6];
            $TOTALCPLABORSALES = $AdvisorLinea[7];
        }
    }
    $diagnosticLog['recap_c'] = ['store_hrs_ro' => $STOREHOURSPER, 'total_cp_labor_sales' => $TOTALCPLABORSALES];

    // ── STEP 6: Parse individual advisor lines from RAP ──
    $lines = preg_grep('/([0-9][0-9][0-9][0-9]?) ([A-Z]+\s?\-?[A-Z]+?) ([A-Z]) ([0-9]+) ([0-9].*) /', explode("\n", $_POST['RAP']));
    $lines = str_replace_json("PANTOJA C", "PANTOJA_CASTILLO", $lines);

    $skipNames = [];
    if (!empty($_POST['NAMES'])) {
        $skipNames = array_map('trim', explode(",", strtoupper(trim($_POST['NAMES']))));
    }

    $LASTADVISOR = '';
    $CountAdvisor = 0;
    $TOTALCPROS = 0;
    $HRSROMIN = (float)($_POST['HRSRO_MIN'] ?? 1.2);

    foreach ($lines as $line) {
        $AdvisorLine = explode(' ', $line);
        $shifted = false;

        if ($AdvisorLine[2] !== "C" && $AdvisorLine[2] !== "W" && $AdvisorLine[2] !== "I") {
            $shifted = true;
            $EMPNUM = $AdvisorLine[0]; $Name = $AdvisorLine[1]; $Type = $AdvisorLine[3];
            $RO = $AdvisorLine[4]; $HRSSOLD = $AdvisorLine[6]; $HRSRO = $AdvisorLine[7];
            $LABORSALE = $AdvisorLine[8]; $LBRRO = $AdvisorLine[9]; $PTSSALE = $AdvisorLine[10];
            $TOTSALES = $AdvisorLine[14]; $DOLLARSPERRO = $AdvisorLine[15]; $ELR = $AdvisorLine[16];
        } else {
            $EMPNUM = $AdvisorLine[0]; $Name = $AdvisorLine[1]; $Type = $AdvisorLine[2];
            $RO = $AdvisorLine[3]; $HRSSOLD = $AdvisorLine[5]; $HRSRO = $AdvisorLine[6];
            $LABORSALE = $AdvisorLine[7]; $LBRRO = $AdvisorLine[8]; $PTSSALE = $AdvisorLine[9];
            $TOTSALES = $AdvisorLine[13]; $DOLLARSPERRO = $AdvisorLine[14]; $ELR = $AdvisorLine[15];
        }

        if (in_array($Name, $skipNames) || in_array($EMPNUM, $skipNames)) continue;

        $NUMHRSRO = $HRSRO;

        if (!isset($advisors[$EMPNUM])) {
            $advisors[$EMPNUM] = ['name' => $Name, 'empnum' => $EMPNUM, 'lines' => [], 'rap_parsing' => [],
                'num_parsing' => [], 'align_parsing' => [], 'tire_parsing' => [], 'zak_parsing' => [],
                'wt_parsing' => [], 'commission' => []];
        }

        $advisors[$EMPNUM]['rap_parsing'][$Type] = [
            'raw_line' => trim($line), 'tokens' => $AdvisorLine, 'shifted' => $shifted,
            'extracted' => compact('EMPNUM', 'Name', 'Type', 'RO', 'HRSSOLD', 'HRSRO', 'LABORSALE', 'LBRRO', 'PTSSALE', 'TOTSALES', 'DOLLARSPERRO', 'ELR'),
        ];

        // Store into BoardTotals
        $BoardTotals[$EMPNUM]['Name'] = $Name;
        $BoardTotals[$EMPNUM][$Type]['RO'] = $RO;
        $BoardTotals[$EMPNUM][$Type]['HRSSOLD'] = $HRSSOLD;
        $BoardTotals[$EMPNUM][$Type]['LABORSALE'] = $LABORSALE;
        $BoardTotals[$EMPNUM][$Type]['LBRRO'] = $LBRRO;
        $BoardTotals[$EMPNUM][$Type]['PTSSALE'] = $PTSSALE;
        $BoardTotals[$EMPNUM][$Type]['ELR'] = $ELR;
        $BoardTotals[$EMPNUM][$Type]['DOLLARSPERRO'] = $DOLLARSPERRO;
        $BoardTotals[$EMPNUM]['DOLLARSPERRO'] = $DOLLARSPERRO;

        // HRS/RO color
        $hrsroColor = ((float)$HRSRO < $HRSROMIN) ? 'red' : 'green';
        $BoardTotals[$EMPNUM][$Type]['HRSRO'] = "<font color='$hrsroColor'>$HRSRO</font>";

        // CXI color (board.php does this here, in the RAP loop)
        if (($BoardTotals[$EMPNUM]['CXIScore'] ?? 0) > 4.59999999) {
            $BoardTotals[$EMPNUM]['CXINUMBER'] = $BoardTotals[$EMPNUM]['CXIScore'];
            $BoardTotals[$EMPNUM]['CXIScore'] = "<font color='green'>" . $BoardTotals[$EMPNUM]['CXIScore'] . "</font>";
        } elseif (isset($BoardTotals[$EMPNUM]['CXIScore'])) {
            $BoardTotals[$EMPNUM]['CXINUMBER'] = $BoardTotals[$EMPNUM]['CXIScore'];
            $BoardTotals[$EMPNUM]['CXIScore'] = "<font color='red'>" . $BoardTotals[$EMPNUM]['CXIScore'] . "</font>";
        }

        if ($Type == 'W') {
            $BoardTotals[$EMPNUM][$Type]['WTSALES'] = $TOTSALES;
            $BoardTotals[$EMPNUM][$Type]['WTTRACK'] = (getAmount($TOTSALES) / max($TotalWorkingDaysUsed, 1)) * $TotalWorkingDays;
        } elseif ($Type == 'C') {
            $BoardTotals[$EMPNUM][$Type]['TOTALCPSALES'] = $TOTSALES;
            $BoardTotals[$EMPNUM][$Type]['CPTRACK'] = (getAmount($TOTSALES) / max($TotalWorkingDaysUsed, 1)) * $TotalWorkingDays;
            $LaborTrack = (getAmount($LABORSALE) / max($TotalWorkingDaysUsed, 1)) * $TotalWorkingDays;
            $BoardTotals[$EMPNUM][$Type]['LABORTRACK'] = $LaborTrack;
            $ROTrack = round(($RO / max($TotalWorkingDaysUsed, 1)) * $TotalWorkingDays, 0);
            $BoardTotals[$EMPNUM][$Type]['ROTRACK'] = $ROTrack;
        }

        // BUG: if($Type = 'C') — assignment, always true
        // This means everything below runs for EVERY line type
        if ($EMPNUM !== $LASTADVISOR) {
            $LASTADVISOR = $EMPNUM;
            $cpRO = $BoardTotals[$EMPNUM]['C']['RO'] ?? $RO;
            $TOTALCPROS += (int)$cpRO;

            // ALIGNMENTS
            $AlignMin = (int)($_POST['ALIGN_MIN'] ?? 5);
            if (!empty($_POST['ALIGNTIRES'])) {
                preg_match_all("/(4WA) [\d]+ [\d]+ [\w]+ $EMPNUM [\w]+ ([\w]+)/", $_POST['ALIGNTIRES'], $Alignments);
                $AlignCount = count($Alignments[0]);
                $AlignPerc = ($cpRO > 0) ? round(($AlignCount / $cpRO) * 100) : 0;
                $alignColor = ($AlignCount < $AlignMin) ? 'red' : 'green';
                $Aligntotal = max($AlignMin - $AlignCount, 0);
                $BoardTotals[$EMPNUM]['ALIGN'] = ($Aligntotal <= 0) ? '0 left' : "$Aligntotal left";
                $BoardTotals[$EMPNUM]['ALIGNPERC'] = "<font color='$alignColor'>$AlignPerc%</font>";
                $advisors[$EMPNUM]['align_parsing'] = [
                    'regex' => "/(4WA) [\\d]+ [\\d]+ [\\w]+ $EMPNUM [\\w]+ ([\\w]+)/",
                    'matches_found' => $AlignCount, 'cp_ro_used' => $cpRO,
                    'percentage' => $AlignPerc, 'min_required' => $AlignMin,
                    'remaining' => $Aligntotal, 'color' => $alignColor, 'raw_matches' => $Alignments[0],
                ];
            }

            // TIRES
            $Tires = 0; $tireBreakdown = [];
            if (!empty($_POST['ALIGNTIRES'])) {
                $tireCodes = ['MB1' => 1, 'MB2' => 2, 'MB3' => 3, 'B3G1' => 1, 'MB4' => 4, 'FR' => 1];
                foreach ($tireCodes as $code => $mult) {
                    preg_match_all("/$code .*$EMPNUM /", $_POST['ALIGNTIRES'], $matches);
                    $cnt = count($matches[0]);
                    $Tires += $mult * $cnt;
                    $tireBreakdown[$code] = ['matches' => $cnt, 'multiplier' => $mult, 'tires' => $mult * $cnt];
                }
                $TiresMin = (int)($_POST['TIRES_MIN'] ?? 15);
                $tiresLeft = max($TiresMin - $Tires, 0);
                $tireColor = ($tiresLeft > 0) ? 'red' : 'green';
                $TiresPerc = ($cpRO > 0) ? round(($Tires / $cpRO) * 100) : 0;
                $BoardTotals[$EMPNUM]['TIRES'] = "<font color='$tireColor'>" . ($tiresLeft <= 0 ? '0 left' : "$tiresLeft left") . "</font>";
                $BoardTotals[$EMPNUM]['TIREPERC'] = $TiresPerc . "%";
                $advisors[$EMPNUM]['tire_parsing'] = [
                    'breakdown' => $tireBreakdown, 'total_tires' => $Tires, 'min_required' => $TiresMin,
                    'remaining' => $tiresLeft, 'cp_ro_used' => $cpRO, 'percentage' => $TiresPerc, 'color' => $tireColor,
                ];
            }

            // WARRANTY SUBLET
            if (!empty($_POST['WTNUM'])) {
                foreach (explode("\n", $_POST['WTNUM']) as $NumWTline) {
                    if (strpos($NumWTline, $Name) !== false) {
                        $sublet = preg_split('/ /', $NumWTline);
                        $BoardTotals[$EMPNUM]['WARRANTYSUBLET'] = $sublet[9] ?? 'N/A';
                        $advisors[$EMPNUM]['wt_parsing'] = [
                            'matched_line' => trim($NumWTline), 'tokens' => $sublet, 'sublet_[9]' => $sublet[9] ?? 'MISSING',
                        ];
                    }
                }
            }

            // NUM: Per-advisor discount/ELR
            if (!empty($_POST['NUM'])) {
                foreach (explode("\n", $_POST['NUM']) as $SalesLine) {
                    if (strpos($SalesLine, $Name) !== false) {
                        $ASL = preg_split('/\s+/', $SalesLine);
                        $DiscountsP = getAmount($ASL[7] ?? '0');
                        $DiscountsL = getAmount($ASL[8] ?? '0');
                        $laborBefore = getAmount($BoardTotals[$EMPNUM]['C']['LABORSALE'] ?? '0');
                        $laborAfter = $laborBefore - $DiscountsL;
                        $hrsSold = (float)($BoardTotals[$EMPNUM]['C']['HRSSOLD'] ?? 0);

                        $BoardTotals[$EMPNUM]['C']['LABORSALE'] = $laborAfter;
                        $newELR = ($hrsSold > 0) ? $laborAfter / $hrsSold : 0;
                        $BoardTotals[$EMPNUM]['C']['ELRB'] = $newELR;
                        $BoardTotals[$EMPNUM]['C']['ELR'] = number_format($newELR, 2);

                        $ELRMIN_VAL = (float)($_POST['ELR_MIN'] ?? 110);
                        $elrColor = ($newELR < $ELRMIN_VAL) ? 'red' : 'green';
                        $BoardTotals[$EMPNUM]['C']['ELR'] = "<font color='$elrColor'>" . number_format($newELR, 2) . "</font>";

                        $Sales = getAmount($ASL[15] ?? '0');
                        $DiscPct = ($Sales > 0) ? round(($DiscountsL + $DiscountsP) / $Sales * 100) : 0;
                        $BoardTotals[$EMPNUM]['DISCOUNTS'] = $DiscPct . "%";

                        preg_match_all('/\d+\,?\d+?\.\d+/', $SalesLine, $match);
                        $BoardTotals[$EMPNUM]['TOTALSALES'] = $match[0][8] ?? 'MISSING';

                        $advisors[$EMPNUM]['num_parsing'] = [
                            'matched_line' => trim($SalesLine), 'tokens' => $ASL,
                            'discountsP_[7]' => ['raw' => $ASL[7] ?? 'N/A', 'parsed' => $DiscountsP],
                            'discountsL_[8]' => ['raw' => $ASL[8] ?? 'N/A', 'parsed' => $DiscountsL],
                            'labor_before' => $laborBefore, 'labor_after' => $laborAfter,
                            'hrs_sold' => $hrsSold, 'elr_recalc' => $newELR, 'discount_pct' => $DiscPct . "%",
                            'totalsales_regex' => $match[0] ?? [], 'totalsales_picked' => $match[0][8] ?? 'MISSING',
                        ];
                    }
                }
            }

            // ZAK
            if (!empty($_POST['ZAK'])) {
                foreach (explode("\n", $_POST['ZAK']) as $ZakLine) {
                    if (strpos($ZakLine, $Name) !== false) {
                        preg_match_all('/[0-9]+.?/', $ZakLine, $ZAKS);
                        $ZakTotal = rtrim($ZAKS[0][9] ?? '0');
                        $ZAKMIN = (int)($_POST['ZAK_MIN'] ?? 30);
                        $ZakPen = ($cpRO > 0) ? round(($ZakTotal / $cpRO) * 100) : 0;
                        $zakColor = ($ZakPen < $ZAKMIN) ? 'red' : 'green';
                        $BoardTotals[$EMPNUM]['ZAK'] = "<font color='$zakColor'>$ZakPen%</font>";
                        $BoardTotals[$EMPNUM]['ZAKTOTAL'] = $ZakTotal;
                        $advisors[$EMPNUM]['zak_parsing'] = [
                            'matched_line' => trim($ZakLine), 'regex_matches' => $ZAKS[0] ?? [],
                            'zak_total_[9]' => $ZakTotal, 'cp_ro_used' => $cpRO,
                            'percentage' => $ZakPen, 'min_required' => $ZAKMIN, 'color' => $zakColor,
                        ];
                    }
                }
            }

            $CountAdvisor++;
        }
    }

    // ── STEP 7: Commission Calculation ──
    $RANKINGS = [];
    foreach ($BoardTotals as $key => $row) {
        if (!is_numeric($key)) continue;
        $cpS = getAmount($row['C']['TOTALCPSALES'] ?? '0');
        $wS = getAmount($row['W']['WTSALES'] ?? '0');
        if ($cpS > 0) $RANKINGS[$key] = $cpS + $wS;
    }
    arsort($RANKINGS);

    $RANK = 1;
    foreach ($RANKINGS as $key => $totalRanked) {
        $Adv = $BoardTotals[$key];
        $Name = $Adv['Name'];
        $ADVCXISCORE = $Adv['CXIScore'] ?? '';

        $cpTotSales = getAmount($Adv['C']['TOTALCPSALES'] ?? '0');
        $wTotSales = getAmount($Adv['W']['WTSALES'] ?? '0');
        $TotalSales = $cpTotSales + $wTotSales;
        $OldCommission = 0.065 * $TotalSales;
        $WarrantyPortion = 0.03 * $wTotSales;

        $Multiplier = 4;
        $mLog = [];
        $mLog[] = ['step' => 'Base', 'change' => '4', 'val' => 4];

        // CXI
        if (strpos($ADVCXISCORE, 'green') !== false) {
            $Multiplier += 0.5;
            $mLog[] = ['step' => 'CXI ✓ green (' . strip_tags($ADVCXISCORE) . ')', 'change' => '+0.5', 'val' => $Multiplier];
        } else {
            $Multiplier -= 0.5;
            $mLog[] = ['step' => 'CXI ✗ (' . strip_tags($ADVCXISCORE ?: 'no data') . ')', 'change' => '-0.5', 'val' => $Multiplier];
        }

        // MPI
        $mpiName = ucfirst(strtolower($Name));
        $mG = (float)($MPI[$mpiName]['Given'] ?? 0);
        $mU = (float)($MPI[$mpiName]['Usage'] ?? 0);
        if ($mG >= 90 && $mU >= 90) {
            $Multiplier += 1;
            $mLog[] = ['step' => "MPI Given={$mG}% Usage={$mU}% ✓", 'change' => '+1', 'val' => $Multiplier];
        } else {
            $mLog[] = ['step' => "MPI Given={$mG}% Usage={$mU}% ✗ (both need ≥90)", 'change' => '+0', 'val' => $Multiplier];
        }

        // Commodity (not available without additional data)
        $mLog[] = ['step' => 'Commodity (all 6 green) — N/A without data', 'change' => '??', 'val' => $Multiplier];

        // ZAK
        if (strpos($Adv['ZAK'] ?? '', 'green') !== false) {
            $Multiplier += 1;
            $mLog[] = ['step' => 'ZAK ✓ green', 'change' => '+1', 'val' => $Multiplier];
        } else {
            $mLog[] = ['step' => 'ZAK ✗ (' . strip_tags($Adv['ZAK'] ?? 'N/A') . ')', 'change' => '+0', 'val' => $Multiplier];
        }

        // Tires
        if (strpos($Adv['TIRES'] ?? '', 'green') !== false) {
            $Multiplier += 0.5;
            $mLog[] = ['step' => 'Tires ✓ green', 'change' => '+0.5', 'val' => $Multiplier];
        } else {
            $mLog[] = ['step' => 'Tires ✗ (' . strip_tags($Adv['TIRES'] ?? 'N/A') . ')', 'change' => '+0', 'val' => $Multiplier];
        }

        // Alignments
        if (strpos($Adv['ALIGNPERC'] ?? '', 'green') !== false) {
            $Multiplier += 1;
            $mLog[] = ['step' => 'Align ✓ green', 'change' => '+1', 'val' => $Multiplier];
        } else {
            $mLog[] = ['step' => 'Align ✗ (' . strip_tags($Adv['ALIGNPERC'] ?? 'N/A') . ')', 'change' => '+0', 'val' => $Multiplier];
        }

        // ELR > 110 AND HRS/RO green
        $ELRB = (float)($Adv['C']['ELRB'] ?? 0);
        $hrsroGreen = strpos($Adv['C']['HRSRO'] ?? '', 'green') !== false;
        if ($ELRB > 110 && $hrsroGreen) {
            $Multiplier += 1;
            $mLog[] = ['step' => "ELR " . number_format($ELRB, 2) . " > 110 AND HRS/RO ✓ green", 'change' => '+1', 'val' => $Multiplier];
        } else {
            $mLog[] = ['step' => "ELR=" . number_format($ELRB, 2) . " (>110?) HRS/RO green=" . ($hrsroGreen ? 'yes' : 'no'), 'change' => '+0', 'val' => $Multiplier];
        }

        // CP Labor > 30000
        $cpLabor = is_numeric($Adv['C']['LABORSALE'] ?? '') ? (float)$Adv['C']['LABORSALE'] : getAmount($Adv['C']['LABORSALE'] ?? '0');
        if ($cpLabor > 30000) {
            $Multiplier += 1;
            $mLog[] = ['step' => 'CP Labor $' . number_format($cpLabor, 2) . ' > $30k ✓', 'change' => '+1', 'val' => $Multiplier];
        } else {
            $mLog[] = ['step' => 'CP Labor $' . number_format($cpLabor, 2) . ' (need >$30k)', 'change' => '+0', 'val' => $Multiplier];
        }

        $preMulti = $Multiplier;
        $cpPortion = ($preMulti / 100) * $cpTotSales;
        $NewCommission = $WarrantyPortion + $cpPortion;
        $PossibleCommission = (0.10 * $cpTotSales) + (0.03 * $wTotSales);

        $advisors[$key]['commission'] = [
            'rank' => $RANK,
            'cp_totsales' => $cpTotSales, 'w_totsales' => $wTotSales, 'combined' => $TotalSales,
            'old_commission' => $OldCommission, 'warranty_portion' => $WarrantyPortion,
            'multiplier_steps' => $mLog, 'multiplier_final' => $preMulti,
            'cp_portion' => $cpPortion, 'new_commission' => $NewCommission,
            'possible_commission' => $PossibleCommission,
            'cp_labor_adjusted' => $cpLabor, 'elrb_adjusted' => $ELRB,
        ];
        $RANK++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Lane Commander Diagnostic</title>
    <style>
        *{box-sizing:border-box;margin:0;padding:0}
        body{font-family:'Segoe UI',Tahoma,sans-serif;background:#0d1117;color:#c9d1d9;font-size:13px}
        .container{max-width:1400px;margin:0 auto;padding:20px}
        h1{color:#58a6ff;margin-bottom:5px;font-size:1.4rem}
        h2{color:#f0883e;font-size:1rem;margin:15px 0 8px}
        .sub{color:#8b949e;margin-bottom:15px;font-size:.8rem}
        .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
        .form-full{grid-column:1/-1}
        label{color:#58a6ff;font-weight:bold;font-size:.8rem;display:block;margin-bottom:3px}
        textarea{width:100%;height:120px;background:#161b22;color:#7ee787;border:1px solid #30363d;border-radius:4px;padding:8px;font-family:'Courier New',monospace;font-size:11px;resize:vertical}
        textarea:focus{outline:none;border-color:#58a6ff}
        textarea.tall{height:200px}
        input[type="text"],input[type="number"]{background:#161b22;color:#c9d1d9;border:1px solid #30363d;border-radius:4px;padding:6px 8px;width:100%}
        input[type="file"]{color:#8b949e}
        button{margin-top:12px;padding:10px 30px;background:#238636;color:#fff;border:none;border-radius:6px;font-weight:bold;cursor:pointer;font-size:.95rem}
        button:hover{background:#2ea043}
        .mins-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px}
        .days-bar{background:#161b22;border:1px solid #30363d;border-radius:6px;padding:10px 16px;margin:15px 0;display:flex;gap:30px;flex-wrap:wrap}
        .days-bar span{color:#8b949e}.days-bar strong{color:#58a6ff}
        .advisor-block{background:#161b22;border:1px solid #30363d;border-radius:8px;margin:15px 0;overflow:hidden}
        .advisor-header{background:#21262d;padding:10px 16px;font-size:1rem;color:#58a6ff;cursor:pointer;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px}
        .advisor-header:hover{background:#292e36}
        .advisor-header .commission{color:#7ee787;font-weight:bold;font-size:.85rem}
        .advisor-body{padding:12px 16px;display:none}
        .advisor-body.open{display:block}
        .section{margin:10px 0;padding:10px;background:#0d1117;border-radius:6px}
        .section-title{color:#f0883e;font-weight:bold;font-size:.85rem;margin-bottom:8px;border-bottom:1px solid #21262d;padding-bottom:4px}
        table{border-collapse:collapse;width:100%;margin:6px 0}
        th{background:#21262d;color:#58a6ff;padding:5px 8px;text-align:left;font-size:.7rem;white-space:nowrap}
        td{padding:5px 8px;border-bottom:1px solid #161b22;font-size:.75rem}
        .mono{font-family:'Courier New',monospace;color:#7ee787}
        .warn{color:#f85149}.good{color:#7ee787}.note{color:#d29922;font-style:italic}
        .math{background:#161b22;padding:6px 10px;margin:3px 0;border-left:3px solid #30363d;border-radius:0 4px 4px 0;font-size:.8rem}
        .math.result{border-left-color:#58a6ff;background:#1a2332}
        .math.warn-row{border-left-color:#f85149}
        .raw{background:#0d1117;padding:6px;border-radius:4px;font-family:monospace;font-size:10px;color:#7ee787;overflow-x:auto;white-space:nowrap;margin:4px 0}
        .token-grid{display:flex;flex-wrap:wrap;gap:3px;margin:4px 0}
        .token{background:#21262d;padding:2px 5px;border-radius:3px;font-family:monospace;font-size:10px}
        .token .idx{color:#484f58;font-size:8px}
        .token.highlight{border:1px solid #58a6ff;background:#1a2332}
        .bug-tag{display:inline-block;background:#f851491a;color:#f85149;border:1px solid #f85149;border-radius:3px;padding:1px 5px;font-size:.65rem;font-weight:bold;margin-left:6px}
        hr.sep{border:none;border-top:1px solid #21262d;margin:8px 0}
    </style>
</head>
<body>
<div class="container">
<h1>Lane Commander &mdash; Commission Diagnostic</h1>
<p class="sub">Paste the same data you'd put into board.php — this shows every step of every calculation.</p>

<form method="POST" enctype="multipart/form-data">
    <h2>Minimums</h2>
    <div class="mins-grid">
        <div><label>HRS/RO Min</label><input type="text" name="HRSRO_MIN" value="<?= htmlspecialchars($_POST['HRSRO_MIN'] ?? '1.2') ?>"></div>
        <div><label>ELR Min</label><input type="text" name="ELR_MIN" value="<?= htmlspecialchars($_POST['ELR_MIN'] ?? '110') ?>"></div>
        <div><label>Align Min (count)</label><input type="text" name="ALIGN_MIN" value="<?= htmlspecialchars($_POST['ALIGN_MIN'] ?? '5') ?>"></div>
        <div><label>ZAK Min (%)</label><input type="text" name="ZAK_MIN" value="<?= htmlspecialchars($_POST['ZAK_MIN'] ?? '30') ?>"></div>
        <div><label>Tires Min (count)</label><input type="text" name="TIRES_MIN" value="<?= htmlspecialchars($_POST['TIRES_MIN'] ?? '15') ?>"></div>
        <div><label>CXI Min</label><input type="text" name="CXI_MIN" value="<?= htmlspecialchars($_POST['CXI_MIN'] ?? '4.6') ?>"></div>
    </div>

    <h2>Data Fields (same as board.php form)</h2>
    <div class="form-grid">
        <div class="form-full">
            <label>RAP — Full RAP Report</label>
            <textarea name="RAP" class="tall" placeholder="Paste full RAP report..."><?= htmlspecialchars($_POST['RAP'] ?? '') ?></textarea>
        </div>
        <div><label>NUM — Advisor Sales Summary (CP)</label><textarea name="NUM" placeholder="Paste NUM data..."><?= htmlspecialchars($_POST['NUM'] ?? '') ?></textarea></div>
        <div><label>ALIGNTIRES — Alignment &amp; Tire Op Codes</label><textarea name="ALIGNTIRES" placeholder="Paste ALIGNTIRES..."><?= htmlspecialchars($_POST['ALIGNTIRES'] ?? '') ?></textarea></div>
        <div><label>ZAK</label><textarea name="ZAK" placeholder="Paste ZAK data..."><?= htmlspecialchars($_POST['ZAK'] ?? '') ?></textarea></div>
        <div><label>WTNUM — Warranty Numbers</label><textarea name="WTNUM" placeholder="Paste WTNUM data..."><?= htmlspecialchars($_POST['WTNUM'] ?? '') ?></textarea></div>
        <div><label>CXI File (CSV)</label><input type="file" name="CXI" accept=".csv"></div>
        <div><label>MPI File (CSV)</label><input type="file" name="MPI" accept=".csv"></div>
        <div><label>Names to Exclude (comma-sep)</label><input type="text" name="NAMES" value="<?= htmlspecialchars($_POST['NAMES'] ?? '') ?>" placeholder="GONZALEZ,SCHULZE,LEON"></div>
    </div>
    <button type="submit">Diagnose All Calculations</button>
</form>

<?php if ($processed): ?>

<div class="days-bar">
    <span>Today: <strong><?= $diagnosticLog['working_days']['today'] ?></strong></span>
    <span>Days Worked: <strong><?= $storeData['days_worked'] ?></strong></span>
    <span>Days Left: <strong><?= $storeData['days_left'] ?></strong></span>
    <span>Total Working Days: <strong><?= $storeData['total_working_days'] ?></strong></span>
    <span>Store CXI: <strong><?= $diagnosticLog['store_cxi'] ?></strong></span>
</div>

<!-- STORE ELR -->
<?php if (!empty($diagnosticLog['store_elr']['lines'])): ?>
<div class="advisor-block">
    <div class="advisor-header" onclick="this.nextElementSibling.classList.toggle('open')">
        <span>Store ELR from NUM</span>
        <span>ELR = <strong><?= number_format($diagnosticLog['store_elr']['result'], 2) ?></strong></span>
    </div>
    <div class="advisor-body">
        <div class="section">
            <div class="section-title">NUM Lines (after stripping letters/commas/dashes)</div>
            <table>
                <tr><th>#</th><th>Raw Line</th><th>Labor [2]</th><th>Discount [7]</th><th>Hours [9]</th></tr>
                <?php foreach ($diagnosticLog['store_elr']['lines'] as $i => $nl): ?>
                <tr>
                    <td><?= $i ?></td>
                    <td style="max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:10px;" class="mono"><?= htmlspecialchars(substr($nl['raw'], 0, 80)) ?></td>
                    <td class="mono">$<?= number_format($nl['labor_[2]'], 2) ?></td>
                    <td class="mono">$<?= number_format($nl['discount_[7]'], 2) ?></td>
                    <td class="mono"><?= $nl['hours_[9]'] ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
            <div class="math result">ELR = ($<?= number_format($diagnosticLog['store_elr']['total_labor_sales'], 2) ?> - $<?= number_format($diagnosticLog['store_elr']['total_labor_discount'], 2) ?>) / <?= $diagnosticLog['store_elr']['total_labor_hours'] ?> = <strong><?= number_format($diagnosticLog['store_elr']['result'], 2) ?></strong></div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- CXI SCORES -->
<?php if (!empty($diagnosticLog['cxi'])): ?>
<div class="advisor-block">
    <div class="advisor-header" onclick="this.nextElementSibling.classList.toggle('open')">
        <span>CXI Scores from File</span>
        <span>Store Avg: <strong><?= $diagnosticLog['store_cxi'] ?></strong></span>
    </div>
    <div class="advisor-body">
        <div class="section">
            <table>
                <tr><th>Advisor #</th><th>Surveys</th><th>Average Score</th><th>Color</th></tr>
                <?php foreach ($diagnosticLog['cxi'] as $anum => $scores):
                    $last = end($scores); $color = ($last['running_avg'] >= 4.6) ? 'green' : 'red';
                ?>
                <tr>
                    <td><?= $anum ?></td>
                    <td><?= $last['survey_count'] ?></td>
                    <td class="mono"><?= $last['running_avg'] ?></td>
                    <td style="color:<?= $color ?>"><?= strtoupper($color) ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- MPI SCORES -->
<?php if (!empty($diagnosticLog['mpi'])): ?>
<div class="advisor-block">
    <div class="advisor-header" onclick="this.nextElementSibling.classList.toggle('open')">
        <span>MPI Scores from File</span>
    </div>
    <div class="advisor-body">
        <div class="section">
            <table>
                <tr><th>Name</th><th>Usage %</th><th>Given %</th><th>Both ≥ 90?</th></tr>
                <?php foreach ($diagnosticLog['mpi'] as $mp):
                    $both = ((float)$mp['usage'] >= 90 && (float)$mp['given'] >= 90);
                ?>
                <tr>
                    <td><?= htmlspecialchars($mp['name']) ?></td>
                    <td class="mono"><?= $mp['usage'] ?>%</td>
                    <td class="mono"><?= $mp['given'] ?>%</td>
                    <td style="color:<?= $both ? 'green' : 'red' ?>"><?= $both ? 'YES' : 'NO' ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- PER-ADVISOR -->
<?php foreach ($advisors as $empnum => $adv):
    if (empty($adv['commission'])) continue;
    $c = $adv['commission'];
?>
<div class="advisor-block">
    <div class="advisor-header" onclick="this.nextElementSibling.classList.toggle('open')">
        <span>#<?= $c['rank'] ?> — <?= htmlspecialchars($adv['name']) ?> (<?= $empnum ?>)</span>
        <span class="commission">
            Commission: $<?= number_format($c['new_commission'], 2) ?>
            | Possible: $<?= number_format($c['possible_commission'], 2) ?>
            | Multi: <?= $c['multiplier_final'] ?>
        </span>
    </div>
    <div class="advisor-body">

        <!-- RAP LINES -->
        <?php foreach (['C' => 'Customer Pay', 'W' => 'Warranty', 'I' => 'Internal'] as $type => $label):
            if (!isset($adv['rap_parsing'][$type])) continue;
            $rp = $adv['rap_parsing'][$type];
        ?>
        <div class="section">
            <div class="section-title">RAP: <?= $label ?> (<?= $type ?>)
                <?php if ($rp['shifted']): ?><span class="bug-tag">INDEX SHIFTED</span><?php endif; ?>
            </div>
            <div class="raw"><?= htmlspecialchars($rp['raw_line']) ?></div>
            <div class="token-grid">
                <?php foreach ($rp['tokens'] as $i => $tok): ?>
                <div class="token"><span class="idx">[<?= $i ?>]</span> <?= htmlspecialchars($tok) ?></div>
                <?php endforeach; ?>
            </div>
            <table>
                <tr><th>Field</th><th>Raw</th><th>Parsed</th></tr>
                <?php foreach ($rp['extracted'] as $f => $v): ?>
                <tr><td><?= $f ?></td><td class="mono"><?= htmlspecialchars($v) ?></td><td class="mono"><?= is_numeric(str_replace(',', '', $v)) ? '$' . number_format(getAmount($v), 2) : $v ?></td></tr>
                <?php endforeach; ?>
            </table>
        </div>
        <?php endforeach; ?>

        <!-- NUM DISCOUNT/ELR -->
        <?php if (!empty($adv['num_parsing'])): $np = $adv['num_parsing']; ?>
        <div class="section">
            <div class="section-title">NUM: Discount &amp; ELR Adjustment <span class="bug-tag">MODIFIES LABOR &amp; ELR</span></div>
            <div class="raw"><?= htmlspecialchars($np['matched_line']) ?></div>
            <div class="token-grid">
                <?php foreach ($np['tokens'] as $i => $tok): ?>
                <div class="token <?= in_array($i, [7, 8, 15]) ? 'highlight' : '' ?>"><span class="idx">[<?= $i ?>]</span> <?= htmlspecialchars($tok) ?></div>
                <?php endforeach; ?>
            </div>
            <div class="math">Parts Disc [7]: <?= $np['discountsP_[7]']['raw'] ?> → $<?= number_format($np['discountsP_[7]']['parsed'], 2) ?></div>
            <div class="math">Labor Disc [8]: <?= $np['discountsL_[8]']['raw'] ?> → $<?= number_format($np['discountsL_[8]']['parsed'], 2) ?></div>
            <div class="math warn-row">Labor BEFORE: $<?= number_format($np['labor_before'], 2) ?></div>
            <div class="math result">Labor AFTER: $<?= number_format($np['labor_before'], 2) ?> − $<?= number_format($np['discountsL_[8]']['parsed'], 2) ?> = <strong>$<?= number_format($np['labor_after'], 2) ?></strong></div>
            <div class="math result">ELR Recalc: $<?= number_format($np['labor_after'], 2) ?> / <?= $np['hrs_sold'] ?> = <strong><?= number_format($np['elr_recalc'], 2) ?></strong></div>
            <div class="math">Discount %: <?= $np['discount_pct'] ?></div>
            <hr class="sep">
            <div class="math">TOTALSALES regex matches: [<?= implode(', ', $np['totalsales_regex']) ?>]</div>
            <div class="math result">Picked [8]: <strong><?= $np['totalsales_picked'] ?></strong></div>
        </div>
        <?php endif; ?>

        <!-- ALIGNMENTS -->
        <?php if (!empty($adv['align_parsing'])): $ap = $adv['align_parsing']; ?>
        <div class="section">
            <div class="section-title">Alignments</div>
            <div class="math">Regex: <code style="font-size:10px"><?= htmlspecialchars($ap['regex']) ?></code></div>
            <div class="math">Found: <strong><?= $ap['matches_found'] ?></strong> | CP ROs: <?= $ap['cp_ro_used'] ?> | Pct: <?= $ap['percentage'] ?>% | Min: <?= $ap['min_required'] ?></div>
            <div class="math <?= $ap['color'] === 'green' ? 'result' : 'warn-row' ?>">
                <strong style="color:<?= $ap['color'] ?>"><?= strtoupper($ap['color']) ?></strong> — <?= $ap['remaining'] ?> left
            </div>
            <?php if (!empty($ap['raw_matches'])): ?>
            <details style="margin-top:4px"><summary style="color:#8b949e;font-size:.75rem;cursor:pointer">Show matches</summary>
            <div class="raw"><?php foreach ($ap['raw_matches'] as $m) echo htmlspecialchars($m) . "\n"; ?></div></details>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- TIRES -->
        <?php if (!empty($adv['tire_parsing'])): $tp = $adv['tire_parsing']; ?>
        <div class="section">
            <div class="section-title">Tires</div>
            <table>
                <tr><th>Code</th><th>Matches</th><th>× Mult</th><th>= Tires</th></tr>
                <?php foreach ($tp['breakdown'] as $code => $td): ?>
                <tr><td><?= $code ?></td><td><?= $td['matches'] ?></td><td>× <?= $td['multiplier'] ?></td><td class="mono"><?= $td['tires'] ?></td></tr>
                <?php endforeach; ?>
            </table>
            <div class="math <?= $tp['color'] === 'green' ? 'result' : 'warn-row' ?>">
                Total: <strong><?= $tp['total_tires'] ?></strong> | Min: <?= $tp['min_required'] ?> | <?= $tp['remaining'] ?> left | <?= $tp['percentage'] ?>% | <strong style="color:<?= $tp['color'] ?>"><?= strtoupper($tp['color']) ?></strong>
            </div>
        </div>
        <?php endif; ?>

        <!-- ZAK -->
        <?php if (!empty($adv['zak_parsing'])): $zp = $adv['zak_parsing']; ?>
        <div class="section">
            <div class="section-title">ZAK</div>
            <div class="raw"><?= htmlspecialchars($zp['matched_line']) ?></div>
            <div class="math">Regex matches: [<?= implode(', ', $zp['regex_matches']) ?>]</div>
            <div class="math">Total [9]: <strong><?= $zp['zak_total_[9]'] ?></strong> | ROs: <?= $zp['cp_ro_used'] ?> | Pct: <?= $zp['percentage'] ?>% | Min: <?= $zp['min_required'] ?>%</div>
            <div class="math <?= $zp['color'] === 'green' ? 'result' : 'warn-row' ?>"><strong style="color:<?= $zp['color'] ?>"><?= strtoupper($zp['color']) ?></strong></div>
        </div>
        <?php endif; ?>

        <!-- WARRANTY SUBLET -->
        <?php if (!empty($adv['wt_parsing'])): $wp = $adv['wt_parsing']; ?>
        <div class="section">
            <div class="section-title">Warranty Sublet (WTNUM)</div>
            <div class="raw"><?= htmlspecialchars($wp['matched_line']) ?></div>
            <div class="math">Sublet [9]: <strong><?= $wp['sublet_[9]'] ?></strong></div>
        </div>
        <?php endif; ?>

        <!-- COMMISSION -->
        <div class="section">
            <div class="section-title">Commission Calculation</div>
            <div class="math">CP Total Sales: <strong>$<?= number_format($c['cp_totsales'], 2) ?></strong></div>
            <div class="math">Warranty Sales: <strong>$<?= number_format($c['w_totsales'], 2) ?></strong></div>
            <div class="math">Combined: $<?= number_format($c['combined'], 2) ?></div>
            <hr class="sep">
            <div class="math">Old Commission = 6.5% × $<?= number_format($c['combined'], 2) ?> = <strong>$<?= number_format($c['old_commission'], 2) ?></strong></div>
            <hr class="sep">
            <div class="math">Warranty Portion = 3% × $<?= number_format($c['w_totsales'], 2) ?> = <strong>$<?= number_format($c['warranty_portion'], 2) ?></strong></div>
            <hr class="sep">
            <div class="math"><strong>Multiplier Build-Up:</strong></div>
            <table>
                <tr><th>Step</th><th>Change</th><th>Running</th></tr>
                <?php foreach ($c['multiplier_steps'] as $step): ?>
                <tr><td><?= $step['step'] ?></td><td class="mono"><?= $step['change'] ?></td><td class="mono"><strong><?= $step['val'] ?></strong></td></tr>
                <?php endforeach; ?>
            </table>
            <div class="math result">Final Multiplier: <strong><?= $c['multiplier_final'] ?></strong> → <?= $c['multiplier_final'] ?>/100 = <?= $c['multiplier_final'] / 100 ?></div>
            <hr class="sep">
            <div class="math">CP Portion = <?= $c['multiplier_final'] ?>/100 × $<?= number_format($c['cp_totsales'], 2) ?> = <strong>$<?= number_format($c['cp_portion'], 2) ?></strong></div>
            <div class="math result"><strong>NEW COMMISSION</strong> = $<?= number_format($c['warranty_portion'], 2) ?> + $<?= number_format($c['cp_portion'], 2) ?> = <strong style="color:#7ee787">$<?= number_format($c['new_commission'], 2) ?></strong></div>
            <div class="math">Possible (10% CP + 3% W) = <strong>$<?= number_format($c['possible_commission'], 2) ?></strong></div>
            <hr class="sep">
            <div class="math">CP Labor (after NUM discount): <strong>$<?= number_format($c['cp_labor_adjusted'], 2) ?></strong></div>
            <div class="math">ELR (after NUM discount): <strong><?= number_format($c['elrb_adjusted'], 2) ?></strong></div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- BUGS -->
<div class="advisor-block">
    <div class="advisor-header" onclick="this.nextElementSibling.classList.toggle('open')" style="color:#f85149">Known Bugs in board.php</div>
    <div class="advisor-body open">
        <div class="math warn-row"><strong>1. if($Type = 'C')</strong> — Uses = (assignment) not == (comparison). Forces $Type to 'C' every iteration. Alignment/tire/ZAK/NUM processing runs for ALL line types, not just CP.</div>
        <div class="math warn-row"><strong>2. $BoardTotals[SUBLET]</strong> — SUBLET is an undefined constant, evaluates to string 'SUBLET', key doesn't exist, subtraction does nothing.</div>
        <div class="math warn-row"><strong>3. NUM name match</strong> — Uses strpos($SalesLine, $Name) which can match partial names (e.g., "SMITH" inside "GOLDSMITH"). If multiple lines match, discounts subtract MULTIPLE TIMES.</div>
        <div class="math warn-row"><strong>4. CXI color applied in RAP loop</strong> — CXI score gets wrapped in font tags INSIDE the RAP foreach loop. This means it gets re-wrapped on EVERY line (C, W, I), potentially nesting font tags.</div>
        <div class="math warn-row"><strong>5. PAYSHEET multiplier differs</strong> — The PAYSHEET block recalculates commission with different rules: checks $Advisor['MPI'] (key doesn't exist), Tires >= 40 (count not percentage), no commodity/ELR/labor checks.</div>
        <div class="math warn-row"><strong>6. $RO scope</strong> — Inside the name-match block, uses $BoardTotals[$EMPNUM]['C']['RO'] for align/tire percentages. If C line hasn't processed yet, this is NULL → division issues.</div>
        <div class="math warn-row"><strong>7. DB query in loop</strong> — Scott_NAMES query runs INSIDE the foreach loop on every iteration instead of once before the loop.</div>
    </div>
</div>

<?php endif; ?>
</div>
</body>
</html>
