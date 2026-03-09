<?php
/**
 * Lane Commander — Side-by-Side Commission Diagnostic
 * Runs BOTH old board.php and new scott_board.php logic on the same data
 * Highlights every divergence
 */

// ═══════════════════════════════════════════════════════
// SHARED HELPERS
// ═══════════════════════════════════════════════════════
function getAmount($money) {
    $money = $money ?? '';
    $cleanString = preg_replace('/([^0-9\.,])/i', '', $money);
    $onlyNumbersString = preg_replace('/([^0-9])/i', '', $money);
    $separatorsCountToBeErased = strlen($cleanString) - strlen($onlyNumbersString) - 1;
    $stringWithCommaOrDot = preg_replace('/([,\.])/', '', $cleanString, $separatorsCountToBeErased);
    $removedThousendSeparator = preg_replace('/(\.|,)(?=[0-9]{3,}$)/', '', $stringWithCommaOrDot ?? '');
    return (float) str_replace(',', '.', $removedThousendSeparator);
}

function money_fmt($amount) {
    return '$' . number_format((float)($amount ?? 0), 2, '.', ',');
}

function round_down($number, $precision = 3) {
    $fig = (int) str_pad('1', $precision, '0');
    return (floor($number * $fig) / $fig);
}

function str_replace_json($search, $replace, $subject) {
    return json_decode(str_replace($search, $replace, json_encode($subject)));
}

// OLD working days (hardcoded holidays, Mon-Sat)
function working_days_old($from, $to) {
    $workingDays = [1,2,3,4,5,6];
    $holidayDays = ['*-12-25','*-01-01','*-07-04'];
    $f = new DateTime($from); $t = new DateTime($to); $t->modify('+1 day');
    $period = new DatePeriod($f, new DateInterval('P1D'), $t);
    $days = 0;
    foreach ($period as $d) {
        if (!in_array($d->format('N'), $workingDays)) continue;
        if (in_array($d->format('Y-m-d'), $holidayDays)) continue;
        if (in_array($d->format('*-m-d'), $holidayDays)) continue;
        $days++;
    }
    return $days;
}

// NEW working days (configurable holidays, Mon-Sat)
function getHolidayDatesForYear($year, $sel) {
    $dates = [];
    foreach ((array)$sel as $h) {
        switch ($h) {
            case 'new_years': $dates[] = "$year-01-01"; break;
            case 'mlk': $d = new DateTime("$year-01-01"); while ($d->format('N')!=1) $d->modify('+1 day'); $d->modify('+2 weeks'); $dates[] = $d->format('Y-m-d'); break;
            case 'presidents_day': $d = new DateTime("$year-02-01"); while ($d->format('N')!=1) $d->modify('+1 day'); $d->modify('+2 weeks'); $dates[] = $d->format('Y-m-d'); break;
            case 'memorial_day': $d = new DateTime("$year-05-31"); while ($d->format('N')!=1) $d->modify('-1 day'); $dates[] = $d->format('Y-m-d'); break;
            case 'juneteenth': $dates[] = "$year-06-19"; break;
            case 'fourth_july': $dates[] = "$year-07-04"; break;
            case 'labor_day': $d = new DateTime("$year-09-01"); while ($d->format('N')!=1) $d->modify('+1 day'); $dates[] = $d->format('Y-m-d'); break;
            case 'thanksgiving': $d = new DateTime("$year-11-01"); while ($d->format('N')!=4) $d->modify('+1 day'); $d->modify('+3 weeks'); $dates[] = $d->format('Y-m-d'); break;
            case 'christmas': $dates[] = "$year-12-25"; break;
        }
    }
    return array_unique($dates);
}

function working_days_new($from, $to, $holidays = []) {
    $workingDays = [1,2,3,4,5,6];
    $f = new DateTime($from); $t = new DateTime($to);
    $sy = (int)$f->format('Y'); $ey = (int)$t->format('Y');
    $hDates = [];
    for ($y=$sy; $y<=$ey; $y++) $hDates = array_merge($hDates, getHolidayDatesForYear($y, $holidays));
    $hDates = array_map(fn($d) => (new DateTime($d))->format('Y-m-d'), array_unique(array_filter($hDates)));
    $t->modify('+1 day');
    $period = new DatePeriod($f, new DateInterval('P1D'), $t);
    $days = 0;
    foreach ($period as $d) {
        if (!in_array($d->format('N'), $workingDays)) continue;
        if (in_array($d->format('Y-m-d'), $hDates)) continue;
        $days++;
    }
    return $days;
}

$processed = false;
$advisors = [];

// ═══════════════════════════════════════════════════════
// PROCESS
// ═══════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['RAP'])) {
    $processed = true;

    $holidays = $_POST['holidays'] ?? [];

    $FD = (new DateTime('first day of this month'))->format('Y-m-d');
    $LD = (new DateTime('last day of this month'))->format('Y-m-d');
    $TD = (new DateTime('today'))->format('Y-m-d');

    // OLD working days
    $oldDW = working_days_old($FD, $TD) - 1;
    $oldDL = working_days_old($TD, $LD);
    $oldDT = working_days_old($FD, $LD);

    // NEW working days
    $newDW = working_days_new($FD, $TD, $holidays) - 1;
    $newDL = working_days_new($TD, $LD, $holidays);
    $newDT = working_days_new($FD, $LD, $holidays);

    $HRSROMIN = (float)($_POST['HRSRO_MIN'] ?? 1.2);
    $ELRMIN = (float)($_POST['ELR_MIN'] ?? 110);
    $AlignMin = (int)($_POST['ALIGN_MIN'] ?? 5);
    $TiresMin = (int)($_POST['TIRES_MIN'] ?? 15);
    $ZAKMIN = (int)($_POST['ZAK_MIN'] ?? 30);

    // ── Parse NUM for store ELR ──
    $ELRLABORSALES = 0; $ELRLABORDISCOUNT = 0; $ELRLABORHOURS = 0;
    if (!empty($_POST['NUM'])) {
        foreach (explode("\n", trim($_POST['NUM'])) as $LINE) {
            $LINE = preg_replace('/[A-Z]+/', '', $LINE);
            $LINE = str_replace(',', '', $LINE);
            $LINE = str_replace('-', '', $LINE);
            $C = preg_split('/\s+/', $LINE);
            $ELRLABORSALES += getAmount($C[2] ?? '0');
            $ELRLABORDISCOUNT += getAmount($C[7] ?? '0');
            $ELRLABORHOURS += (float)($C[9] ?? 0);
        }
    }
    $FINALELR = ($ELRLABORHOURS > 0) ? ($ELRLABORSALES - $ELRLABORDISCOUNT) / $ELRLABORHOURS : 0;

    // ── Parse CXI ──
    $BoardTotals_old = []; $BoardTotals_new = [];
    $StoreTotalSurveys = 0; $StoreTotalSurveyScore = 0;
    if (!empty($_FILES['CXI']['tmp_name']) && is_uploaded_file($_FILES['CXI']['tmp_name'])) {
        $CXIArray = array_map('str_getcsv', file($_FILES['CXI']['tmp_name']));
        $aidCol = null; $expCol = null;
        foreach ($CXIArray as $ri => $row) {
            if ($ri === 0) {
                foreach ($row as $ci => $h) {
                    if (strcasecmp($h, 'Advisor ID') === 0) $aidCol = $ci;
                    if (strcasecmp($h, 'Overall Experience (Service)') === 0) $expCol = $ci;
                }
                continue;
            }
            if ($aidCol === null || $expCol === null) break;
            $an = $row[$aidCol] ?? ''; $sc = $row[$expCol] ?? 0;
            if ($an == 'Advisor ID' || $sc == '') continue;
            foreach (['BoardTotals_old','BoardTotals_new'] as $bt) {
                if (!isset($$bt[$an])) $$bt[$an] = [];
                $$bt[$an]['CXI'] = ($$bt[$an]['CXI'] ?? 0) + $sc;
                $$bt[$an]['SurveyCount'] = ($$bt[$an]['SurveyCount'] ?? 0) + 1;
                $$bt[$an]['CXIScore'] = number_format($$bt[$an]['CXI'] / $$bt[$an]['SurveyCount'], 2, '.', '');
            }
            if ($sc != 0) { $StoreTotalSurveys++; $StoreTotalSurveyScore += $sc; }
        }
    }

    // ── Parse MPI ──
    $MPI = [];
    if (!empty($_FILES['MPI']['tmp_name']) && is_uploaded_file($_FILES['MPI']['tmp_name'])) {
        $file = file_get_contents($_FILES['MPI']['tmp_name']);
        foreach (explode("\n", $file) as $value) {
            $MPILine = explode(",", $value);
            $MPIUsage = str_replace(' %', '', $MPILine[10] ?? '');
            $MPIGiven = str_replace(' %', '', $MPILine[19] ?? '');
            if (strpos($MPILine[0] ?? '', "sage") !== false) {
                $MPILINEDATA = str_replace('"', '', $MPILine[1] ?? '');
                $MPILINEDATA = str_replace('-', '', $MPILINEDATA);
                $line = explode(' ', $MPILINEDATA);
                $MPILINEDATA = $line[0] ?? '';
                $MPI[$MPILINEDATA]['Usage'] = $MPIUsage;
                $MPI[$MPILINEDATA]['Given'] = $MPIGiven;
            }
        }
    }

    // ── Parse RAP lines ──
    $RAPContent = $_POST['RAP'] ?? '';
    $lines = preg_grep('/([0-9][0-9][0-9][0-9]?) ([A-Z]+\s?\-?[A-Z]+?) ([A-Z]) ([0-9]+) ([0-9].*) /', explode("\n", $RAPContent));
    $lines = str_replace_json("PANTOJA C", "PANTOJA_CASTILLO", $lines);

    $skipNames = [];
    if (!empty($_POST['NAMES'])) $skipNames = array_map('trim', explode(",", strtoupper(trim($_POST['NAMES']))));

    // Run through RAP lines identically for both, storing into both BoardTotals
    $LASTADV_old = ''; $LASTADV_new = '';

    foreach ($lines as $line) {
        $AL = explode(' ', $line);
        $shifted = false;

        if ($AL[2] !== "C" && $AL[2] !== "W" && $AL[2] !== "I") {
            $shifted = true;
            $EMPNUM=$AL[0]; $Name=$AL[1]; $Type=$AL[3]; $RO=$AL[4]; $HRSSOLD=$AL[6]; $HRSRO=$AL[7];
            $LABORSALE=$AL[8]; $LBRRO=$AL[9]; $PTSSALE=$AL[10]; $TOTSALES=$AL[14]; $DOLLARSPERRO=$AL[15]; $ELR=$AL[16];
        } else {
            $EMPNUM=$AL[0]; $Name=$AL[1]; $Type=$AL[2]; $RO=$AL[3]; $HRSSOLD=$AL[5]; $HRSRO=$AL[6];
            $LABORSALE=$AL[7]; $LBRRO=$AL[8]; $PTSSALE=$AL[9]; $TOTSALES=$AL[13]; $DOLLARSPERRO=$AL[14]; $ELR=$AL[15];
        }

        if (in_array($Name, $skipNames) || in_array($EMPNUM, $skipNames)) continue;

        // Store into BOTH BoardTotals identically
        foreach (['old','new'] as $ver) {
            $bt = &${"BoardTotals_$ver"};
            if (!isset($bt[$EMPNUM]) || !is_array($bt[$EMPNUM])) $bt[$EMPNUM] = [];
            $bt[$EMPNUM]['Name'] = $Name;
            $bt[$EMPNUM][$Type]['RO'] = $RO;
            $bt[$EMPNUM][$Type]['HRSSOLD'] = $HRSSOLD;
            $bt[$EMPNUM][$Type]['LABORSALE'] = $LABORSALE;
            $bt[$EMPNUM][$Type]['LBRRO'] = $LBRRO;
            $bt[$EMPNUM][$Type]['PTSSALE'] = $PTSSALE;
            $bt[$EMPNUM][$Type]['ELR'] = $ELR;
            $bt[$EMPNUM][$Type]['DOLLARSPERRO'] = $DOLLARSPERRO;
            $bt[$EMPNUM]['DOLLARSPERRO'] = $DOLLARSPERRO;

            // CXI color
            if (($bt[$EMPNUM]['CXIScore'] ?? 0) > 4.59999999) {
                $bt[$EMPNUM]['CXINUMBER'] = $bt[$EMPNUM]['CXIScore'];
                $bt[$EMPNUM]['CXIScore'] = "<font color='green'>" . $bt[$EMPNUM]['CXIScore'] . "</font>";
            } elseif (isset($bt[$EMPNUM]['CXIScore'])) {
                $bt[$EMPNUM]['CXINUMBER'] = $bt[$EMPNUM]['CXIScore'] ?? 0;
                $bt[$EMPNUM]['CXIScore'] = "<font color='red'>" . ($bt[$EMPNUM]['CXIScore'] ?? 0) . "</font>";
            }

            $hc = ((float)$HRSRO < $HRSROMIN) ? 'red' : 'green';
            $bt[$EMPNUM][$Type]['HRSRO'] = "<font color='$hc'>$HRSRO</font>";

            $DW = ($ver === 'old') ? $oldDW : $newDW;
            $DT = ($ver === 'old') ? $oldDT : $newDT;

            if ($Type == 'W') {
                $bt[$EMPNUM][$Type]['WTSALES'] = $TOTSALES;
                $bt[$EMPNUM][$Type]['WTTRACK'] = ($DW > 0) ? (getAmount($TOTSALES) / $DW) * $DT : 0;
            } elseif ($Type == 'C') {
                $bt[$EMPNUM][$Type]['TOTALCPSALES'] = $TOTSALES;
                $bt[$EMPNUM][$Type]['CPTRACK'] = ($DW > 0) ? (getAmount($TOTSALES) / $DW) * $DT : 0;
                $bt[$EMPNUM][$Type]['LABORTRACK'] = ($DW > 0) ? (getAmount($LABORSALE) / $DW) * $DT : 0;
                $bt[$EMPNUM][$Type]['ROTRACK'] = ($DW > 0) ? round(($RO / $DW) * $DT, 0) : 0;
            }
            unset($bt);
        }

        // ── OLD: if($Type = 'C') BUG — always runs, $Type forced to 'C' ──
        // We simulate: runs for every line, $Type is forced to 'C'
        if ($EMPNUM !== $LASTADV_old) {
            $LASTADV_old = $EMPNUM;
            $bt = &$BoardTotals_old;
            $cpRO = $bt[$EMPNUM]['C']['RO'] ?? $RO;

            // Alignments, Tires, ZAK, NUM — same code for old
            processMetrics($bt, $EMPNUM, $Name, $cpRO, $AlignMin, $TiresMin, $ZAKMIN, $ELRMIN);
            unset($bt);
        }

        // ── NEW: fixed condition — only runs once per advisor with proper check ──
        if (($Type == 'C' || $Type == 'W' || $Type == 'I') && $EMPNUM !== $LASTADV_new) {
            $LASTADV_new = $EMPNUM;
            $bt = &$BoardTotals_new;
            $cpRO = $bt[$EMPNUM]['C']['RO'] ?? 0;

            processMetrics($bt, $EMPNUM, $Name, $cpRO, $AlignMin, $TiresMin, $ZAKMIN, $ELRMIN);
            unset($bt);
        }
    }

    // ── Commission: OLD method ──
    $RANKINGS_old = []; $RANKINGS_new = [];
    foreach ($BoardTotals_old as $k => $r) {
        if (!is_numeric($k)) continue;
        $cp = getAmount($r['C']['TOTALCPSALES'] ?? '0');
        $wt = getAmount($r['W']['WTSALES'] ?? '0');
        if ($cp > 0 || $wt > 0) $RANKINGS_old[$k] = $cp + $wt;
    }
    foreach ($BoardTotals_new as $k => $r) {
        if (!is_numeric($k)) continue;
        $cp = getAmount($r['C']['TOTALCPSALES'] ?? '0');
        $wt = getAmount($r['W']['WTSALES'] ?? '0');
        if ($cp > 0 || $wt > 0) $RANKINGS_new[$k] = $cp + $wt;
    }
    arsort($RANKINGS_old); arsort($RANKINGS_new);

    // OLD commission — $MPI1/$MPI2 never reset (bug)
    $MPI1_old = false; $MPI2_old = false;
    $rank = 1;
    foreach ($RANKINGS_old as $key => $tot) {
        $A = $BoardTotals_old[$key];
        $advisors[$key]['name'] = $A['Name'];
        $advisors[$key]['empnum'] = $key;

        $cpS = getAmount($A['C']['TOTALCPSALES'] ?? '0');
        $wtS = getAmount($A['W']['WTSALES'] ?? '0');
        $TS = $cpS + $wtS;

        // OLD multiplier
        $M = 4; $steps = []; $steps[] = ['Base', 4, 4];
        $CXI = $A['CXIScore'] ?? '';
        if (strpos($CXI, 'green') !== false) { $M += 0.5; $steps[] = ['CXI green', '+0.5', $M]; }
        else { $M -= 0.5; $steps[] = ['CXI not green', '-0.5', $M]; }

        // OLD: MPI1/MPI2 NEVER RESET — accumulate across advisors
        $NL = ucfirst(strtolower($A['Name']));
        if (($MPI[$NL]['Given'] ?? 0) >= 90) $MPI1_old = true;
        if (($MPI[$NL]['Usage'] ?? 0) >= 90) $MPI2_old = true;
        // BUG: uses stale $MPI1_old/$MPI2_old from previous advisors
        if ($MPI1_old && $MPI2_old) { $M += 1; $steps[] = ['MPI (BUG: never resets)', '+1', $M]; }
        else { $steps[] = ['MPI Given=' . ($MPI[$NL]['Given'] ?? 0) . '% Usage=' . ($MPI[$NL]['Usage'] ?? 0) . '%', '+0', $M]; }

        // Commodity
        if (strpos($A['BATTPERC'] ?? '', 'green') !== false && strpos($A['WIPERPERC'] ?? '', 'green') !== false &&
            strpos($A['CABINPERC'] ?? '', 'green') !== false && strpos($A['AIRFILTERPERC'] ?? '', 'green') !== false &&
            strpos($A['BRAKEPERC'] ?? '', 'green') !== false && strpos($A['TIREPERC'] ?? '', 'green') !== false) {
            $M += 1; $steps[] = ['Commodity all green', '+1', $M];
        } else { $steps[] = ['Commodity (not all green)', '+0', $M]; }

        if (strpos($A['ZAK'] ?? '', 'green') !== false) { $M += 1; $steps[] = ['ZAK green', '+1', $M]; }
        else { $steps[] = ['ZAK (' . strip_tags($A['ZAK'] ?? 'N/A') . ')', '+0', $M]; }

        if (strpos($A['TIRES'] ?? '', 'green') !== false) { $M += 0.5; $steps[] = ['Tires green', '+0.5', $M]; }
        else { $steps[] = ['Tires (' . strip_tags($A['TIRES'] ?? 'N/A') . ')', '+0', $M]; }

        if (strpos($A['ALIGNPERC'] ?? '', 'green') !== false) { $M += 1; $steps[] = ['Align green', '+1', $M]; }
        else { $steps[] = ['Align (' . strip_tags($A['ALIGNPERC'] ?? 'N/A') . ')', '+0', $M]; }

        $ELRB = (float)($A['C']['ELRB'] ?? 0);
        if ($ELRB > 110 && strpos($A['C']['HRSRO'] ?? '', 'green') !== false) {
            $M += 1; $steps[] = ['ELR(' . number_format($ELRB,2) . ') + HRS/RO green', '+1', $M];
        } else { $steps[] = ['ELR=' . number_format($ELRB,2) . ' HRS/RO=' . (strpos($A['C']['HRSRO']??'','green')!==false?'green':'red'), '+0', $M]; }

        $cpLab = is_numeric($A['C']['LABORSALE'] ?? '') ? (float)$A['C']['LABORSALE'] : getAmount($A['C']['LABORSALE'] ?? '0');
        if ($cpLab > 30000) { $M += 1; $steps[] = ['Labor $' . number_format($cpLab,2) . ' > 30k', '+1', $M]; }
        else { $steps[] = ['Labor $' . number_format($cpLab,2), '+0', $M]; }

        $preM = $M;
        $NC = (0.03 * $wtS) + (($M / 100) * $cpS);
        $PC = (0.10 * $cpS) + (0.03 * $wtS);

        // PAYSHEET (old — same as board, has the /100)
        $PM = 4;
        if (strpos($CXI, 'green') !== false) $PM += 0.5;
        // old paysheet also had MPI1/MPI2 bug? Actually old board.php didn't have the fixed condition,
        // and PAYSHEET section was simpler. Let's trace it exactly:
        if (strpos($A['MPI'] ?? '', 'green') !== false) $PM += 1; // always fails — key doesn't exist
        if (strpos($A['ZAK'] ?? '', 'green') !== false) $PM += 1;
        if (($A['TIRES'] ?? 0) >= 40) $PM += 0.5; // compares HTML to 40, always fails
        if (strpos($A['ALIGN'] ?? '', 'green') !== false) $PM += 1; // checks ALIGN not ALIGNPERC
        $PayNC_old = (0.03 * $wtS) + ($PM * $cpS); // BUG: no /100

        $advisors[$key]['old'] = [
            'rank' => $rank, 'cp_sales' => $cpS, 'wt_sales' => $wtS, 'total' => $TS,
            'old_comm' => 0.065 * $TS, 'steps' => $steps, 'multiplier' => $preM,
            'warr_portion' => 0.03 * $wtS, 'cp_portion' => ($preM/100) * $cpS,
            'new_commission' => $NC, 'possible' => $PC,
            'labor_adj' => $cpLab, 'elrb' => $ELRB,
            'pay_multi' => $PM, 'pay_commission' => $PayNC_old,
            'days_worked' => $oldDW, 'days_total' => $oldDT,
        ];
        $rank++;
    }

    // NEW commission — $MPI1/$MPI2 reset properly per advisor
    $rank = 1;
    foreach ($RANKINGS_new as $key => $tot) {
        $A = $BoardTotals_new[$key];

        $cpS = getAmount($A['C']['TOTALCPSALES'] ?? '0');
        $wtS = getAmount($A['W']['WTSALES'] ?? '0');
        $TS = $cpS + $wtS;

        $M = 4; $steps = []; $steps[] = ['Base', 4, 4];
        $CXI = $A['CXIScore'] ?? '';
        if (strpos($CXI, 'green') !== false) { $M += 0.5; $steps[] = ['CXI green', '+0.5', $M]; }
        else { $M -= 0.5; $steps[] = ['CXI not green', '-0.5', $M]; }

        // NEW: Reset MPI per advisor
        $MPI1 = false; $MPI2 = false;
        $NL = ucfirst(strtolower($A['Name']));
        if (($MPI[$NL]['Given'] ?? 0) >= 90) $MPI1 = true;
        if (($MPI[$NL]['Usage'] ?? 0) >= 90) $MPI2 = true;
        if ($MPI1 && $MPI2) { $M += 1; $steps[] = ['MPI Given=' . ($MPI[$NL]['Given'] ?? 0) . '% Usage=' . ($MPI[$NL]['Usage'] ?? 0) . '%', '+1', $M]; }
        else { $steps[] = ['MPI Given=' . ($MPI[$NL]['Given'] ?? 0) . '% Usage=' . ($MPI[$NL]['Usage'] ?? 0) . '%', '+0', $M]; }

        // Commodity
        $steps[] = ['Commodity (N/A)', '+0', $M];

        if (strpos($A['ZAK'] ?? '', 'green') !== false) { $M += 1; $steps[] = ['ZAK green', '+1', $M]; }
        else { $steps[] = ['ZAK (' . strip_tags($A['ZAK'] ?? 'N/A') . ')', '+0', $M]; }

        if (strpos($A['TIRES'] ?? '', 'green') !== false) { $M += 0.5; $steps[] = ['Tires green', '+0.5', $M]; }
        else { $steps[] = ['Tires (' . strip_tags($A['TIRES'] ?? 'N/A') . ')', '+0', $M]; }

        if (strpos($A['ALIGNPERC'] ?? '', 'green') !== false) { $M += 1; $steps[] = ['Align green', '+1', $M]; }
        else { $steps[] = ['Align (' . strip_tags($A['ALIGNPERC'] ?? 'N/A') . ')', '+0', $M]; }

        $ELRB = (float)($A['C']['ELRB'] ?? 0);
        if ($ELRB > 110 && strpos($A['C']['HRSRO'] ?? '', 'green') !== false) {
            $M += 1; $steps[] = ['ELR(' . number_format($ELRB,2) . ') + HRS/RO green', '+1', $M];
        } else { $steps[] = ['ELR=' . number_format($ELRB,2) . ' HRS/RO=' . (strpos($A['C']['HRSRO']??'','green')!==false?'green':'red'), '+0', $M]; }

        $cpLab = is_numeric($A['C']['LABORSALE'] ?? '') ? (float)$A['C']['LABORSALE'] : getAmount($A['C']['LABORSALE'] ?? '0');
        if ($cpLab > 30000) { $M += 1; $steps[] = ['Labor $' . number_format($cpLab,2) . ' > 30k', '+1', $M]; }
        else { $steps[] = ['Labor $' . number_format($cpLab,2), '+0', $M]; }

        $preM = $M;
        $NC = (0.03 * $wtS) + (($M / 100) * $cpS);
        $PC = (0.10 * $cpS) + (0.03 * $wtS);

        // PAYSHEET new — STILL has bugs (no /100, checks wrong keys)
        $PM = 4;
        if (strpos($CXI, 'green') !== false) $PM += 0.5;
        if (strpos($A['MPI'] ?? '', 'green') !== false) $PM += 1; // always fails
        if (strpos($A['ZAK'] ?? '', 'green') !== false) $PM += 1;
        if (($A['TIRES'] ?? 0) >= 40) $PM += 0.5; // compares HTML to 40
        if (strpos($A['ALIGN'] ?? '', 'green') !== false) $PM += 1; // ALIGN not ALIGNPERC
        $PayNC_new = (0.03 * $wtS) + ($PM * $cpS); // BUG STILL PRESENT: no /100

        // PAYSHEET corrected — what it SHOULD calculate
        $PM_fix = 4;
        if (strpos($CXI, 'green') !== false) $PM_fix += 0.5;
        if ($MPI1 && $MPI2) $PM_fix += 1;
        if (strpos($A['ZAK'] ?? '', 'green') !== false) $PM_fix += 1;
        if (strpos($A['TIRES'] ?? '', 'green') !== false) $PM_fix += 0.5;
        if (strpos($A['ALIGNPERC'] ?? '', 'green') !== false) $PM_fix += 1;
        if ($ELRB > 110 && strpos($A['C']['HRSRO'] ?? '', 'green') !== false) $PM_fix += 1;
        if ($cpLab > 30000) $PM_fix += 1;
        $PayNC_fix = (0.03 * $wtS) + (($PM_fix / 100) * $cpS);

        $advisors[$key]['new'] = [
            'rank' => $rank, 'cp_sales' => $cpS, 'wt_sales' => $wtS, 'total' => $TS,
            'old_comm' => 0.065 * $TS, 'steps' => $steps, 'multiplier' => $preM,
            'warr_portion' => 0.03 * $wtS, 'cp_portion' => ($preM/100) * $cpS,
            'new_commission' => $NC, 'possible' => $PC,
            'labor_adj' => $cpLab, 'elrb' => $ELRB,
            'pay_multi' => $PM, 'pay_commission' => $PayNC_new,
            'pay_multi_fix' => $PM_fix, 'pay_commission_fix' => $PayNC_fix,
            'days_worked' => $newDW, 'days_total' => $newDT,
        ];
        $rank++;
    }
}

// ═══════════════════════════════════════════════════════
// SHARED: processMetrics
// ═══════════════════════════════════════════════════════
function processMetrics(&$bt, $EMPNUM, $Name, $cpRO, $AlignMin, $TiresMin, $ZAKMIN, $ELRMIN) {
    // Alignments
    if (!empty($_POST['ALIGNTIRES'])) {
        preg_match_all("/(4WA) [\d]+ [\d]+ [\w]+ $EMPNUM [\w]+ ([\w]+)/", $_POST['ALIGNTIRES'], $Aligns);
        $AC = count($Aligns[0]);
        $AP = ($cpRO > 0) ? round(($AC / $cpRO) * 100) : 0;
        $col = ($AC < $AlignMin) ? 'red' : 'green';
        $bt[$EMPNUM]['ALIGNPERC'] = "<font color='$col'>$AP%</font>";
        $bt[$EMPNUM]['ALIGN'] = max($AlignMin - $AC, 0) <= 0 ? '0 left' : (max($AlignMin - $AC, 0) . ' left');
        $bt[$EMPNUM]['ALIGNTRACK'] = $AC;
    }

    // Tires
    $Tires = 0;
    if (!empty($_POST['ALIGNTIRES'])) {
        foreach (['MB1'=>1,'MB2'=>2,'MB3'=>3,'B3G1'=>1,'MB4'=>4,'FR'=>1] as $code => $mult) {
            preg_match_all("/$code .*$EMPNUM /", $_POST['ALIGNTIRES'], $m);
            $Tires += $mult * count($m[0]);
        }
        $tLeft = max($TiresMin - $Tires, 0);
        $tCol = ($tLeft > 0) ? 'red' : 'green';
        $bt[$EMPNUM]['TIRES'] = "<font color='$tCol'>" . ($tLeft <= 0 ? '0 left' : "$tLeft left") . "</font>";
        $TP = ($cpRO > 0) ? round(($Tires / $cpRO) * 100) : 0;
        $bt[$EMPNUM]['TIREPERC'] = $TP . "%";
    }

    // WTNUM
    if (!empty($_POST['WTNUM'])) {
        foreach (explode("\n", $_POST['WTNUM']) as $wl) {
            if (strpos($wl, $Name) !== false) {
                $s = preg_split('/ /', $wl);
                $bt[$EMPNUM]['WARRANTYSUBLET'] = $s[9] ?? 0;
            }
        }
    }

    // NUM discount/ELR
    if (!empty($_POST['NUM'])) {
        foreach (explode("\n", $_POST['NUM']) as $sl) {
            if (strpos($sl, $Name) !== false) {
                $asl = preg_split('/\s+/', $sl);
                $dP = getAmount($asl[7] ?? '0');
                $dL = getAmount($asl[8] ?? '0');
                $labBefore = is_numeric($bt[$EMPNUM]['C']['LABORSALE'] ?? '') ? (float)($bt[$EMPNUM]['C']['LABORSALE']) : getAmount($bt[$EMPNUM]['C']['LABORSALE'] ?? '0');
                $labAfter = $labBefore - $dL;
                $bt[$EMPNUM]['C']['LABORSALE'] = $labAfter;
                $hrs = (float)($bt[$EMPNUM]['C']['HRSSOLD'] ?? 0);
                $elr = ($hrs > 0) ? $labAfter / $hrs : 0;
                $bt[$EMPNUM]['C']['ELRB'] = $elr;
                $ec = ($elr < $ELRMIN) ? 'red' : 'green';
                $bt[$EMPNUM]['C']['ELR'] = "<font color='$ec'>" . number_format($elr, 2) . "</font>";

                $sales = getAmount($asl[15] ?? '0');
                $bt[$EMPNUM]['DISCOUNTS'] = ($sales > 0) ? round(($dL + $dP) / $sales * 100) . "%" : "0%";

                preg_match_all('/\d+\,?\d+?\.\d+/', $sl, $match);
                $bt[$EMPNUM]['TOTALSALES'] = $match[0][8] ?? 'MISSING';
            }
        }
    }

    // ZAK
    if (!empty($_POST['ZAK'])) {
        foreach (explode("\n", $_POST['ZAK']) as $zl) {
            if (strpos($zl, $Name) !== false) {
                preg_match_all('/[0-9]+.?/', $zl, $ZAKS);
                $zt = rtrim($ZAKS[0][9] ?? '0');
                $zp = ($cpRO > 0) ? round(($zt / $cpRO) * 100) : 0;
                $zc = ($zp < $ZAKMIN) ? 'red' : 'green';
                $bt[$EMPNUM]['ZAK'] = "<font color='$zc'>$zp%</font>";
                $bt[$EMPNUM]['ZAKTOTAL'] = $zt;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Side-by-Side Commission Diagnostic</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',Tahoma,sans-serif;background:#0d1117;color:#c9d1d9;font-size:13px}
.ctr{max-width:1500px;margin:0 auto;padding:20px}
h1{color:#58a6ff;font-size:1.4rem;margin-bottom:4px}
h2{color:#f0883e;font-size:1rem;margin:15px 0 8px}
.sub{color:#8b949e;font-size:.8rem;margin-bottom:15px}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.form-full{grid-column:1/-1}
label{color:#58a6ff;font-weight:bold;font-size:.8rem;display:block;margin-bottom:3px}
textarea{width:100%;height:120px;background:#161b22;color:#7ee787;border:1px solid #30363d;border-radius:4px;padding:8px;font-family:'Courier New',monospace;font-size:11px;resize:vertical}
textarea:focus{outline:none;border-color:#58a6ff}
textarea.tall{height:200px}
input[type=text],input[type=number]{background:#161b22;color:#c9d1d9;border:1px solid #30363d;border-radius:4px;padding:6px 8px;width:100%}
input[type=file]{color:#8b949e}
input[type=checkbox]{accent-color:#58a6ff}
button{margin-top:12px;padding:10px 30px;background:#238636;color:#fff;border:none;border-radius:6px;font-weight:bold;cursor:pointer;font-size:.95rem}
button:hover{background:#2ea043}
.mins-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px}
.hol-grid{display:flex;flex-wrap:wrap;gap:10px;margin:6px 0}
.hol-grid label{font-weight:normal;font-size:.8rem;color:#c9d1d9}
.days-bar{background:#161b22;border:1px solid #30363d;border-radius:6px;padding:10px 16px;margin:15px 0}
.days-bar table{width:100%}.days-bar th{text-align:left;color:#8b949e;font-size:.75rem;padding:3px 8px}
.days-bar td{padding:3px 8px;font-size:.85rem}.days-bar .diff{color:#f85149;font-weight:bold}
.ab{background:#161b22;border:1px solid #30363d;border-radius:8px;margin:15px 0;overflow:hidden}
.ah{background:#21262d;padding:10px 16px;font-size:1rem;color:#58a6ff;cursor:pointer;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px}
.ah:hover{background:#292e36}
.ah .com{font-size:.85rem;font-weight:bold}
.abody{padding:12px 16px;display:none}.abody.open{display:block}
.cols{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.col{background:#0d1117;border-radius:6px;padding:10px;border:1px solid #21262d}
.col-title{font-weight:bold;font-size:.85rem;margin-bottom:8px;padding-bottom:4px;border-bottom:1px solid #21262d}
.col-title.old{color:#d29922}.col-title.new{color:#58a6ff}
table{border-collapse:collapse;width:100%;margin:6px 0}
th{background:#21262d;color:#58a6ff;padding:4px 6px;text-align:left;font-size:.7rem;white-space:nowrap}
td{padding:4px 6px;border-bottom:1px solid #161b22;font-size:.75rem}
.mono{font-family:'Courier New',monospace;color:#7ee787}
.warn{color:#f85149}.good{color:#7ee787}.note{color:#d29922;font-style:italic}
.math{background:#161b22;padding:5px 8px;margin:2px 0;border-left:3px solid #30363d;border-radius:0 4px 4px 0;font-size:.8rem}
.math.result{border-left-color:#58a6ff;background:#1a2332}
.math.warn-row{border-left-color:#f85149;background:#1a1a22}
.math.diff-row{border-left-color:#d29922;background:#1a1a11}
.bug{display:inline-block;background:#f851491a;color:#f85149;border:1px solid #f85149;border-radius:3px;padding:1px 5px;font-size:.65rem;font-weight:bold;margin-left:4px}
.fix{display:inline-block;background:#23863620;color:#7ee787;border:1px solid #238636;border-radius:3px;padding:1px 5px;font-size:.65rem;font-weight:bold;margin-left:4px}
hr.sep{border:none;border-top:1px solid #21262d;margin:6px 0}
.delta{background:#f8514920;color:#f85149;font-weight:bold;padding:2px 6px;border-radius:3px;font-size:.8rem}
.same{color:#8b949e;font-size:.75rem}
</style>
</head>
<body>
<div class="ctr">
<h1>Lane Commander — Side-by-Side Diagnostic</h1>
<p class="sub">OLD (board.php) vs NEW (scott_board.php) — same data, two calculation paths</p>

<form method="POST" enctype="multipart/form-data">
    <h2>Minimums</h2>
    <div class="mins-grid">
        <div><label>HRS/RO Min</label><input type="text" name="HRSRO_MIN" value="<?= htmlspecialchars($_POST['HRSRO_MIN'] ?? '1.2') ?>"></div>
        <div><label>ELR Min</label><input type="text" name="ELR_MIN" value="<?= htmlspecialchars($_POST['ELR_MIN'] ?? '110') ?>"></div>
        <div><label>Align Min</label><input type="text" name="ALIGN_MIN" value="<?= htmlspecialchars($_POST['ALIGN_MIN'] ?? '5') ?>"></div>
        <div><label>Tires Min</label><input type="text" name="TIRES_MIN" value="<?= htmlspecialchars($_POST['TIRES_MIN'] ?? '15') ?>"></div>
        <div><label>ZAK Min %</label><input type="text" name="ZAK_MIN" value="<?= htmlspecialchars($_POST['ZAK_MIN'] ?? '30') ?>"></div>
    </div>

    <h2>Holidays (NEW script only)</h2>
    <div class="hol-grid">
        <?php $hols = ['new_years'=>"New Year's",'mlk'=>'MLK Day','presidents_day'=>"Presidents' Day",'memorial_day'=>'Memorial Day','juneteenth'=>'Juneteenth','fourth_july'=>'July 4th','labor_day'=>'Labor Day','thanksgiving'=>'Thanksgiving','christmas'=>'Christmas'];
        $selH = $_POST['holidays'] ?? [];
        foreach ($hols as $k => $v): ?>
        <label><input type="checkbox" name="holidays[]" value="<?= $k ?>" <?= in_array($k, $selH) ? 'checked' : '' ?>> <?= $v ?></label>
        <?php endforeach; ?>
    </div>

    <h2>Data Fields</h2>
    <div class="form-grid">
        <div class="form-full"><label>RAP Report</label><textarea name="RAP" class="tall"><?= htmlspecialchars($_POST['RAP'] ?? '') ?></textarea></div>
        <div><label>NUM — Advisor Sales Summary</label><textarea name="NUM"><?= htmlspecialchars($_POST['NUM'] ?? '') ?></textarea></div>
        <div><label>ALIGNTIRES</label><textarea name="ALIGNTIRES"><?= htmlspecialchars($_POST['ALIGNTIRES'] ?? '') ?></textarea></div>
        <div><label>ZAK</label><textarea name="ZAK"><?= htmlspecialchars($_POST['ZAK'] ?? '') ?></textarea></div>
        <div><label>WTNUM</label><textarea name="WTNUM"><?= htmlspecialchars($_POST['WTNUM'] ?? '') ?></textarea></div>
        <div><label>CXI File (CSV)</label><input type="file" name="CXI" accept=".csv"></div>
        <div><label>MPI File (CSV)</label><input type="file" name="MPI" accept=".csv"></div>
        <div><label>Exclude Names</label><input type="text" name="NAMES" value="<?= htmlspecialchars($_POST['NAMES'] ?? '') ?>" placeholder="GONZALEZ,SCHULZE"></div>
    </div>
    <button type="submit">Run Both Calculations</button>
</form>

<?php if ($processed): ?>

<!-- WORKING DAYS COMPARISON -->
<div class="days-bar">
    <table>
        <tr><th></th><th>OLD (board.php)</th><th>NEW (scott_board.php)</th><th>Difference</th></tr>
        <tr><td>Days Worked</td><td><?= $oldDW ?></td><td><?= $newDW ?></td><td class="<?= $oldDW != $newDW ? 'diff' : '' ?>"><?= $oldDW != $newDW ? 'DIFF: ' . ($newDW - $oldDW) : 'same' ?></td></tr>
        <tr><td>Days Left</td><td><?= $oldDL ?></td><td><?= $newDL ?></td><td class="<?= $oldDL != $newDL ? 'diff' : '' ?>"><?= $oldDL != $newDL ? 'DIFF: ' . ($newDL - $oldDL) : 'same' ?></td></tr>
        <tr><td>Total Days</td><td><?= $oldDT ?></td><td><?= $newDT ?></td><td class="<?= $oldDT != $newDT ? 'diff' : '' ?>"><?= $oldDT != $newDT ? 'DIFF: ' . ($newDT - $oldDT) : 'same' ?></td></tr>
        <tr><td>Holidays</td><td>Hardcoded: Jan 1, Jul 4, Dec 25</td><td>Selected: <?= !empty($holidays) ? implode(', ', $holidays) : 'none' ?></td><td></td></tr>
    </table>
</div>

<!-- PER-ADVISOR -->
<?php
// Merge keys
$allKeys = array_unique(array_merge(array_keys(array_filter($advisors, fn($a) => isset($a['old']))), array_keys(array_filter($advisors, fn($a) => isset($a['new'])))));

foreach ($allKeys as $key):
    $o = $advisors[$key]['old'] ?? null;
    $n = $advisors[$key]['new'] ?? null;
    if (!$o && !$n) continue;
    $name = $advisors[$key]['name'] ?? $key;

    $commDiff = abs(($o['new_commission'] ?? 0) - ($n['new_commission'] ?? 0));
    $multiDiff = ($o['multiplier'] ?? 0) != ($n['multiplier'] ?? 0);
    $hasDiff = $commDiff > 0.01 || $multiDiff;
?>
<div class="ab" style="<?= $hasDiff ? 'border-color:#d29922' : '' ?>">
    <div class="ah" onclick="this.nextElementSibling.classList.toggle('open')">
        <span><?= htmlspecialchars($name) ?> (<?= $key ?>)
            <?php if ($hasDiff): ?><span class="delta">DIFFERS</span><?php endif; ?>
        </span>
        <span class="com">
            OLD: <?= money_fmt($o['new_commission'] ?? 0) ?> (M:<?= $o['multiplier'] ?? '?' ?>)
            &nbsp;|&nbsp;
            NEW: <?= money_fmt($n['new_commission'] ?? 0) ?> (M:<?= $n['multiplier'] ?? '?' ?>)
            <?php if ($commDiff > 0.01): ?> &nbsp;| Δ <?= money_fmt($commDiff) ?><?php endif; ?>
        </span>
    </div>
    <div class="abody <?= $hasDiff ? 'open' : '' ?>">
        <div class="cols">

            <!-- OLD COLUMN -->
            <div class="col">
                <div class="col-title old">OLD — board.php <span class="bug">has if($Type='C') bug</span></div>
                <?php if ($o): ?>
                <div class="math">CP Sales: <strong><?= money_fmt($o['cp_sales']) ?></strong></div>
                <div class="math">Warranty: <strong><?= money_fmt($o['wt_sales']) ?></strong></div>
                <div class="math">Days: <?= $o['days_worked'] ?> worked / <?= $o['days_total'] ?> total</div>
                <hr class="sep">
                <div class="math"><strong>Multiplier:</strong></div>
                <table>
                    <tr><th>Step</th><th>Chg</th><th>Val</th></tr>
                    <?php foreach ($o['steps'] as $s): ?>
                    <tr><td><?= $s[0] ?></td><td class="mono"><?= $s[1] ?></td><td class="mono"><strong><?= $s[2] ?></strong></td></tr>
                    <?php endforeach; ?>
                </table>
                <div class="math result">Multiplier: <strong><?= $o['multiplier'] ?></strong> → <?= $o['multiplier'] ?>/100 = <?= $o['multiplier']/100 ?></div>
                <hr class="sep">
                <div class="math">Warr Portion: 3% × <?= money_fmt($o['wt_sales']) ?> = <strong><?= money_fmt($o['warr_portion']) ?></strong></div>
                <div class="math">CP Portion: <?= $o['multiplier'] ?>/100 × <?= money_fmt($o['cp_sales']) ?> = <strong><?= money_fmt($o['cp_portion']) ?></strong></div>
                <div class="math result"><strong>COMMISSION = <?= money_fmt($o['new_commission']) ?></strong></div>
                <div class="math">Possible: <?= money_fmt($o['possible']) ?></div>
                <hr class="sep">
                <div class="math warn-row"><strong>PAYSHEET</strong> (Multi: <?= $o['pay_multi'] ?>, NO /100): <span class="warn"><?= money_fmt($o['pay_commission']) ?></span> <span class="bug">~100x too high</span></div>
                <?php endif; ?>
            </div>

            <!-- NEW COLUMN -->
            <div class="col">
                <div class="col-title new">NEW — scott_board.php <span class="fix">if($Type=='C') fixed</span></div>
                <?php if ($n): ?>
                <div class="math">CP Sales: <strong><?= money_fmt($n['cp_sales']) ?></strong></div>
                <div class="math">Warranty: <strong><?= money_fmt($n['wt_sales']) ?></strong></div>
                <div class="math">Days: <?= $n['days_worked'] ?> worked / <?= $n['days_total'] ?> total</div>
                <hr class="sep">
                <div class="math"><strong>Multiplier:</strong></div>
                <table>
                    <tr><th>Step</th><th>Chg</th><th>Val</th></tr>
                    <?php foreach ($n['steps'] as $s):
                        // Highlight rows that differ from old
                        $oldStep = null;
                        foreach ($o['steps'] ?? [] as $os) { if ($os[0] === $s[0]) { $oldStep = $os; break; } }
                        $rowDiff = $oldStep && $oldStep[1] !== $s[1];
                    ?>
                    <tr style="<?= $rowDiff ? 'background:#1a1a11' : '' ?>">
                        <td><?= $s[0] ?><?php if ($rowDiff): ?> <span class="delta" style="font-size:.65rem">DIFF</span><?php endif; ?></td>
                        <td class="mono"><?= $s[1] ?></td>
                        <td class="mono"><strong><?= $s[2] ?></strong></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <div class="math result">Multiplier: <strong><?= $n['multiplier'] ?></strong> → <?= $n['multiplier'] ?>/100 = <?= $n['multiplier']/100 ?></div>
                <hr class="sep">
                <div class="math">Warr Portion: 3% × <?= money_fmt($n['wt_sales']) ?> = <strong><?= money_fmt($n['warr_portion']) ?></strong></div>
                <div class="math">CP Portion: <?= $n['multiplier'] ?>/100 × <?= money_fmt($n['cp_sales']) ?> = <strong><?= money_fmt($n['cp_portion']) ?></strong></div>
                <div class="math result"><strong>COMMISSION = <?= money_fmt($n['new_commission']) ?></strong></div>
                <div class="math">Possible: <?= money_fmt($n['possible']) ?></div>
                <hr class="sep">
                <div class="math warn-row"><strong>PAYSHEET</strong> (Multi: <?= $n['pay_multi'] ?>, NO /100): <span class="warn"><?= money_fmt($n['pay_commission']) ?></span> <span class="bug">still broken</span></div>
                <div class="math result"><strong>PAYSHEET CORRECTED</strong> (Multi: <?= $n['pay_multi_fix'] ?>, /100): <span class="good"><?= money_fmt($n['pay_commission_fix']) ?></span></div>
                <?php endif; ?>
            </div>
        </div>

        <!-- DIFF SUMMARY -->
        <?php if ($o && $n): ?>
        <div style="margin-top:10px;padding:10px;background:#0d1117;border-radius:6px;border:1px solid #30363d;">
            <div class="col-title" style="color:#d29922">Difference Summary</div>
            <?php
            $diffs = [];
            if ($o['multiplier'] != $n['multiplier']) $diffs[] = "Multiplier: OLD={$o['multiplier']} vs NEW={$n['multiplier']}";
            if (abs($o['new_commission'] - $n['new_commission']) > 0.01) $diffs[] = "Board Commission: OLD=" . money_fmt($o['new_commission']) . " vs NEW=" . money_fmt($n['new_commission']) . " (Δ " . money_fmt(abs($o['new_commission'] - $n['new_commission'])) . ")";
            if ($o['days_worked'] != $n['days_worked']) $diffs[] = "Days worked: OLD={$o['days_worked']} vs NEW={$n['days_worked']} (affects all tracks)";
            if (abs($o['labor_adj'] - $n['labor_adj']) > 0.01) $diffs[] = "Adjusted Labor: OLD=" . money_fmt($o['labor_adj']) . " vs NEW=" . money_fmt($n['labor_adj']);
            if (abs($o['elrb'] - $n['elrb']) > 0.01) $diffs[] = "ELRB: OLD=" . number_format($o['elrb'],2) . " vs NEW=" . number_format($n['elrb'],2);

            // Check each multiplier step
            foreach ($o['steps'] as $oi => $os) {
                if (isset($n['steps'][$oi]) && $os[1] !== $n['steps'][$oi][1]) {
                    $diffs[] = "Step '{$os[0]}': OLD={$os[1]} vs NEW={$n['steps'][$oi][1]}";
                }
            }

            if (empty($diffs)): ?>
                <div class="same">No differences — both methods produce the same result for this advisor.</div>
            <?php else: foreach ($diffs as $d): ?>
                <div class="math diff-row"><?= $d ?></div>
            <?php endforeach; endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>

<!-- BUG COMPARISON TABLE -->
<div class="ab">
    <div class="ah" onclick="this.nextElementSibling.classList.toggle('open')" style="color:#f85149">Bug Comparison: OLD vs NEW</div>
    <div class="abody open">
        <table>
            <tr><th style="width:30%">Issue</th><th style="width:35%">OLD (board.php)</th><th style="width:35%">NEW (scott_board.php)</th></tr>
            <tr><td>if($Type) condition</td><td class="warn"><code>if($Type = 'C')</code> — assignment, always true. Runs align/tire/ZAK for ALL line types.</td><td class="good"><code>if($Type == 'C' || ...)</code> — FIXED. Proper comparison.</td></tr>
            <tr><td>$MPI1/$MPI2 reset</td><td class="warn">Never explicitly set to false, but less impactful due to the Type bug above</td><td class="warn">NEVER RESET between advisors — once any advisor passes MPI, ALL subsequent advisors get +1 multiplier</td></tr>
            <tr><td>$BoardTotals[SUBLET]</td><td class="warn">Undefined constant, evaluates to 0</td><td class="good">Initialized: <code>$BoardTotals['SUBLET'] = 0;</code> — same effect but intentional</td></tr>
            <tr><td>PAYSHEET /100</td><td class="warn">Missing — multiplier applied as raw number (4-10 instead of 0.04-0.10). Commission ~100x too high.</td><td class="warn">STILL MISSING — exact same bug. Commission still ~100x too high.</td></tr>
            <tr><td>PAYSHEET MPI check</td><td class="warn">Checks <code>$Advisor['MPI']</code> — key doesn't exist, always fails</td><td class="warn">Same broken check — MPI never contributes to PAYSHEET multiplier</td></tr>
            <tr><td>PAYSHEET Tires check</td><td class="warn">Compares HTML string to ≥ 40 — always fails</td><td class="warn">Same broken check</td></tr>
            <tr><td>PAYSHEET ALIGN check</td><td class="warn">Checks <code>$Advisor['ALIGN']</code> for 'green' — ALIGN contains "X left", never has 'green'</td><td class="warn">Same broken check — should use ALIGNPERC</td></tr>
            <tr><td>PAYSHEET missing checks</td><td class="warn">No ELR+HRS/RO, no Commodity, no Labor &gt;30k. Max multi = 8 vs board's 10.</td><td class="warn">Same — still missing 3 checks</td></tr>
            <tr><td>Working days</td><td style="color:#8b949e">3 hardcoded holidays (Jan 1, Jul 4, Dec 25)</td><td class="good">Configurable named holidays from DB — more accurate</td></tr>
            <tr><td>CXI column detection</td><td class="warn">Hardcoded column indices [23] and [82]</td><td class="good">Dynamic header detection by column name — more resilient</td></tr>
            <tr><td>DB query in loop</td><td class="warn">Scott_NAMES query runs inside every foreach iteration</td><td class="warn">Still runs inside the loop</td></tr>
            <tr><td>CXI re-wrapping</td><td class="warn">CXIScore gets re-wrapped in font tags on every C/W/I line</td><td class="warn">Same bug — nested font tags</td></tr>
            <tr><td>WTNUM delimiter</td><td style="color:#8b949e"><code>explode("\n")</code></td><td class="warn"><code>explode(",")</code> — may break if data is newline-separated</td></tr>
        </table>
    </div>
</div>

<?php endif; ?>
</div>
</body>
</html>
