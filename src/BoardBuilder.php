<?php

declare(strict_types=1);

/**
 * BoardBuilder orchestrates all data sources and produces:
 *   - $this->tableHtml   → the <tr> rows (injected into the display table)
 *   - $this->headerHtml  → the header block above the table
 *   - $this->emailHtml   → full HTML for the daily email
 *   - $this->boardTotals → raw array (for XML export, pay sheets, etc.)
 */
final class BoardBuilder
{
    // ── Injected data ─────────────────────────────────────────────
    private array   $settings;      // from SettingsRepository::getBoardSettings()
    private array   $post;          // $_POST
    private array   $cxiData;       // from CxiProcessor::process()
    private array   $mpiData;       // from MpiProcessor::colorize()
    private array   $advisorDb;     // from SettingsRepository::getAdvisorSettings()
    private array   $excludedNames; // from SettingsRepository::getExcludedNames()

    // ── Working-day values ────────────────────────────────────────
    private int $daysWorked;
    private int $daysLeft;
    private int $totalDays;

    // ── Computed state ────────────────────────────────────────────
    private array  $boardTotals   = [];
    private array  $rankings      = [];
    private float  $storeElr      = 0.0;
    private string $tableHtml     = '';
    private string $headerHtml    = '';
    private string $emailHtml     = '';
    private string $payTableHtml  = '';
    private float  $totalCommission = 0.0;

    // ── Store-level accumulators ──────────────────────────────────
    private float $storeTotalSales      = 0.0;
    private float $storeTotalSalesTrack = 0.0;
    private float $storeTotalCP         = 0.0;
    private float $storeTotalCPTrack    = 0.0;
    private float $storeTotalWTSales    = 0.0;
    private float $storeTotalWTTrack    = 0.0;
    private float $storeTotalCPLabor    = 0.0;
    private float $storeTotalCPLaborTrack = 0.0;
    private int   $totalCpRos           = 1; // start at 1 to avoid div/0
    private int   $storeCpRoCount       = 0;
    private float $storeAlignTotal      = 0.0;
    private float $storeAlignTrack      = 0.0;
    private float $storeZakPen          = 0.0;
    private int   $storeTotalTires      = 0;
    private float $storeDiscounts       = 0.0;
    private int   $advisorCount         = 0;
    private float $storeHrsRo           = 0.0;
    private float $storeELRAccum        = 0.0;
    private float $storeCxiScore        = 0.0;
    private string $storeProjectedGross = '$0.00';
    private array  $hoursPerRoArr       = [];
    private float  $storeELRCalculated  = 0.0;
    private int    $storeCsiNeeded      = 0;
    private string $emailHeaderText     = '';
    private array  $pay               = [];
    private array  $opCodes           = [];
    private array  $commodityItems    = [];
    private array  $knownEmpNumbers   = [];
    private int    $dealerId          = 0;
    private array  $commodityResults  = [];
    private array  $commodityStoreTotals = [];

    public function __construct(
        array $settings,
        array $post,
        array $cxiData,
        array $mpiData,
        array $advisorDb,
        array $excludedNames,
        array $pay = [],
        array $opCodes = [],
        array $commodityItems = [],
        array $knownEmpNumbers = [],
        array $commodityTiers = [],
        int   $dealerId = 0
    ) {
        $this->settings      = $settings;
        $this->post          = $post;
        $this->cxiData       = $cxiData;
        $this->mpiData       = $mpiData;
        $this->advisorDb     = $advisorDb;
        $this->excludedNames = $excludedNames;
        $this->pay           = $pay ?: (new PayStructureRepository(Database::getInstance()))->defaults();
        $ocDefaults          = (new OpCodesRepository(Database::getInstance()))->defaults();
        $this->opCodes        = $opCodes ?: $ocDefaults;
        $this->commodityItems   = $commodityItems;
        // Normalise emp numbers (strip leading zeros) for reliable matching
        $this->knownEmpNumbers = [];
        foreach ($knownEmpNumbers as $num => $_) {
            $this->knownEmpNumbers[ltrim((string)$num, '0') ?: '0'] = true;
        }
        $this->dealerId         = $dealerId;
        // Inject tiers into pay so CommissionCalculator can access them
        $this->pay['commodity_tiers'] = $commodityTiers;
    }

    // ── Public API ────────────────────────────────────────────────

    public function build(): void
    {
        $this->computeWorkingDays();
        $this->computeStoreElr();
        $this->computeStoreCxiScore();
        $this->processRapData();
        $this->processCommodities();
        $this->buildRankings();
        $this->buildTableRows();
        $this->appendStoreTotalsRow();
        $this->buildHeader();
        $this->buildEmailHtml();
    }

    public function getTableHtml(): string   { return $this->tableHtml; }
    public function getHeaderHtml(): string  { return $this->headerHtml; }
    public function getEmailHtml(): string   { return $this->emailHtml; }
    public function getPayTableHtml(): string { return $this->payTableHtml; }
    public function getTotalCommission(): float { return $this->totalCommission; }
    public function getBoardTotals(): array  { return $this->boardTotals; }
    public function getStoreFontColor(): string { return ''; }

    // ── Private build steps ───────────────────────────────────────

    private function computeWorkingDays(): void
    {
        $holidays  = $this->settings['holidays'];
        $firstDay  = (new DateTime('first day of this month'))->format('Y-m-d');
        $lastDay   = (new DateTime('last day of this month'))->format('Y-m-d');
        $today     = (new DateTime('today'))->format('Y-m-d');

        $worked   = WorkingDays::count($firstDay, $today, $holidays) - 1;
        $left     = WorkingDays::count($today, $lastDay, $holidays);
        $total    = WorkingDays::count($firstDay, $lastDay, $holidays);

        $this->daysWorked = max($worked, 0);
        $this->daysLeft   = $left;
        $this->totalDays  = $total;
    }

    private function computeStoreElr(): void
    {
        $numText = $this->post['NUM'] ?? '';
        if ($numText === '') {
            return;
        }
        $elrData = ElrCalculator::calculateStore($numText);
        $this->storeELRCalculated = $elrData['elr'];
        $this->storeTotalCPLabor  = $elrData['laborSales'];
    }

    private function computeStoreCxiScore(): void
    {
        $this->storeCxiScore = $this->cxiData['storeCxiScore'] ?? 0.0;
    }

    private function processRapData(): void
    {
        $min = $this->settings;
        $numText      = $this->post['NUM'] ?? '';
        $alignTires   = $this->post['ALIGNTIRES'] ?? '';
        $zakText      = $this->post['ZAK'] ?? '';
        $wtNumText    = $this->post['WTNUM'] ?? '';

        $rapParser = new RapParser();
        $rapParser->parse($this->post['RAP'] ?? '');

        // Store-level CP labor totals from RECAP lines
        $this->storeTotalCPLabor      = $rapParser->getStoreCpLaborSales();
        if ($this->daysWorked > 0) {
            $this->storeTotalCPLaborTrack = Helpers::projectTotal(
                $this->storeTotalCPLabor, $this->daysWorked, $this->totalDays
            );
        }

        $advisorRows  = $rapParser->getAdvisorRows();
        $excludedFlip = array_flip($this->excludedNames);

        // Build RO map for ZAK parsing (name => ro count)
        $roMap = [];
        foreach ($advisorRows as $empNum => $data) {
            $name = $data['name'] ?? '';
            $ro   = (int)($data['C']['ro'] ?? 0);
            if ($name !== '') {
                $roMap[$name] = $ro;
            }
        }

        // Parse ZAK once for all advisors
        $zakAll = ZakParser::parse($zakText, $roMap);

        foreach ($advisorRows as $empNum => $data) {
            $name = $data['name'] ?? '';

            // Skip excluded advisors
            if (isset($excludedFlip[$name]) || isset($excludedFlip[$empNum])) {
                continue;
            }

            // Skip advisors not in the Advisors table (whitelist filter)
            $normEmpNum = ltrim((string)$empNum, '0') ?: '0';
            if (!empty($this->knownEmpNumbers) && !isset($this->knownEmpNumbers[$normEmpNum])) {
                continue;
            }

            $this->boardTotals[$empNum] = array_merge(
                $this->boardTotals[$empNum] ?? [],
                ['Name' => $name, 'empNum' => $empNum]
            );

            // ── CP type data ──────────────────────────────────────
            if (isset($data['C'])) {
                $cp = $data['C'];

                $hrsRO   = (float)$cp['hrsRO'];
                $hrsRoColored = Helpers::colorize($hrsRO, $hrsRO >= $min['hrsRoMin']);
                $this->hoursPerRoArr[] = $hrsRO;

                $cpSales   = $cp['totSales'];
                $laborSale = $cp['laborSale'];
                $ro        = (int)$cp['ro'];

                // Recalculate labor/ELR from NUM field
                $numData = ElrCalculator::getAdvisorData(
                    $numText, $name, $cp['hrsSold'], $laborSale, $min['elrMin']
                );

                $laborSaleAdjusted = $numData['laborSaleAdjusted'] ?? $laborSale;
                $elrColored        = $numData['elrColored'] ?? Helpers::colorize('0.00', false);
                $elrB              = $numData['elr'] ?? 0.0;
                $discountPct       = $numData['discountPct'] ?? '0%';
                $firstName         = $numData['firstName'] ?? '';

                // Tracking projections
                $cpTrack    = $this->project($cpSales);
                $laborTrack = $this->project($laborSaleAdjusted);
                $roTrack    = (int)round($this->project($ro));

                $laborTrackColored = Helpers::colorize(
                    Helpers::formatMoney($laborTrack),
                    $laborTrack >= Config::LABOR_TRACK_TARGET
                );

                $roTrackColored = Helpers::colorize(
                    $roTrack,
                    $roTrack >= $min['roTrackMin']
                );

                // Dollars/RO
                $dollarsPerRO = $cp['dollarsPerRO'];

                $this->boardTotals[$empNum]['C'] = [
                    'RO'          => $ro,
                    'HRSRO'       => $hrsRoColored,
                    'HRSSOLD'     => $cp['hrsSold'],
                    'LABORSALE'   => $laborSaleAdjusted,
                    'LBRRO'       => $cp['lbrRO'],
                    'PTSSALE'     => $cp['ptsSale'],
                    'TOTALCPSALES'=> $cpSales,
                    'CPTRACK'     => Helpers::formatMoney($cpTrack),
                    'LABORTRACK'  => $laborTrackColored,
                    'ROTRACK'     => $roTrackColored,
                    'ELR'         => $elrColored,
                    'ELRB'        => $elrB,
                    'DOLLARSPERRO'=> $dollarsPerRO,
                ];

                $this->boardTotals[$empNum]['DISCOUNTS']  = $discountPct;
                $this->boardTotals[$empNum]['FIRSTNAME']  = $firstName;

                // Total sales (for sort key and tracking)
                $salesData = ElrCalculator::getTotalSales($numText, $name);
                $totalSales = $salesData['totalSales'];
                $salesTrack = $this->project($totalSales);

                // Compare track vs forecast from DB
                $forecast = (float)($this->advisorDb[$empNum]['TOTALFORECAST'] ?? 0);
                $salesTrackColored = Helpers::colorize(
                    Helpers::formatMoney($salesTrack),
                    $salesTrack >= $forecast
                );

                $this->boardTotals[$empNum]['TOTALSALES']      = $totalSales;
                $this->boardTotals[$empNum]['TOTALSALESSORT']  = $totalSales;
                $this->boardTotals[$empNum]['SALESTRACK']      = $salesTrackColored;

                // Accumulate store CP
                $this->storeTotalCP      += $cpSales;
                $this->storeTotalCPTrack += $laborTrack;
                $this->storeHrsRo        += $hrsRO;
                $this->storeELRAccum     += $elrB;
                $this->storeDiscounts    += (float)$discountPct;
                $this->storeTotalSales   += $totalSales;
                $this->storeTotalSalesTrack += $salesTrack;
                $this->totalCpRos        += $ro;
            }

            // ── Warranty type data ────────────────────────────────
            if (isset($data['W'])) {
                $wt = $data['W'];
                $wtSales = $wt['totSales'];
                $wtTrack = $this->project($wtSales);

                $this->boardTotals[$empNum]['W'] = [
                    'WTSALES'  => $wtSales,
                    'WTTRACK'  => Helpers::formatMoney($wtTrack),
                    'RO'       => (int)$wt['ro'],
                ];

                $this->storeTotalWTSales += $wtSales;
                $this->storeTotalWTTrack  += $wtTrack;
            }

            // ── CXI score ─────────────────────────────────────────
            $cxiScore = (float)($this->cxiData['advisors'][$normEmpNum]['cxiScore'] ?? 0);
            $cxiColored = Helpers::colorize(
                $cxiScore > 0 ? number_format($cxiScore, 2) : '0.00',
                $cxiScore >= Config::CXI_GREEN_THRESHOLD
            );
            $this->boardTotals[$empNum]['CXIScore']  = $cxiColored;
            $this->boardTotals[$empNum]['CXINUMBER'] = $cxiScore;

            // ── Alignments ────────────────────────────────────────
            $ro = (int)($this->boardTotals[$empNum]['C']['RO'] ?? 0);
            $alignCount = AlignTireParser::getAlignments($alignTires, $empNum, $this->opCodes['align_opcode']);

            $alignPerc   = ($ro > 0) ? round($alignCount / $ro * 100) : 0;
            $alignLeft   = max(0, $min['alignMin'] - $alignCount);
            $alignLabel  = $alignLeft === 0 ? '0 left' : "{$alignLeft} left";
            $alignColored = Helpers::colorize($alignPerc . '%', $alignCount >= $min['alignMin']);

            $alignTrack = (int)round($this->project($alignCount));

            $this->boardTotals[$empNum]['ALIGNPERC']  = $alignColored;
            $this->boardTotals[$empNum]['ALIGN']      = $alignLabel;
            $this->boardTotals[$empNum]['ALIGNTRACK'] = $alignTrack;
            $this->storeAlignTotal += $alignCount;
            $this->storeAlignTrack += $alignTrack;

            // ── Tires ─────────────────────────────────────────────
            $tires      = AlignTireParser::getTires($alignTires, $empNum, $this->opCodes['tire_opcodes']);
            $tiresLeft  = $min['tiresMin'] - $tires;
            $tiresLabel = ($tiresLeft <= 0)
                ? Helpers::colorize('0 left', true)
                : Helpers::colorize("{$tiresLeft} left", false);

            $tiresPerc = ($ro > 0) ? round($tires / $ro * 100) : 0;
            $tiresPercMin = (int)round($min['tiresMin'] / max($ro, 1) * 100);
            $tiresPercColored = Helpers::colorize($tiresPerc . '%', $tiresPerc >= $tiresPercMin);

            $this->boardTotals[$empNum]['TIRES']    = $tiresLabel;
            $this->boardTotals[$empNum]['TIREPERC'] = $tiresPercColored;
            $this->storeTotalTires += $tires;

            // ── ZAK ───────────────────────────────────────────────
            $zakInfo = $zakAll[$name] ?? null;
            if ($zakInfo) {
                $zakResult = ZakParser::colorize($zakInfo['penetrationRaw'], $zakInfo['total'], $min['zakMin']);
                $this->boardTotals[$empNum]['ZAK']     = $zakResult['colored'];
                $this->boardTotals[$empNum]['ZAKTOTAL'] = $zakResult['total'];
                $this->storeZakPen += $zakInfo['total'];
            }

            // ── MPI ───────────────────────────────────────────────
            $nameLc = ucfirst(strtolower($name));
            $this->boardTotals[$empNum]['MPI'] = $this->mpiData[$nameLc] ?? [
                'Given' => Helpers::colorize('0%', false),
                'Usage' => Helpers::colorize('0%', false),
                'GivenRaw' => 0,
                'UsageRaw' => 0,
            ];

            // ── CSI (store-level) ─────────────────────────────────
            $storecsi   = (float)($this->post['STORECSI'] ?? 0);
            $storeCount = (int)($this->post['STORECOUNT'] ?? 0);
            $scoreGoal  = (float)($this->post['GST'] ?? 0);
            if ((100 - $scoreGoal) != 0) {
                $this->storeCsiNeeded = (int)(($scoreGoal * $storeCount - $storeCount * $storecsi) / (100 - $scoreGoal));
            }

            $this->advisorCount++;
        } // end foreach advisorRows
    }


    private function processCommodities(): void
    {
        if (empty($this->commodityItems)) {
            return;
        }

        // Build empNum => cpRoCount map
        $advisorRos = [];
        foreach ($this->boardTotals as $empNum => $data) {
            $advisorRos[$empNum] = (int)($data['C']['RO'] ?? 0);
        }

        $text = $this->post['COMMODITIES'] ?? '';
        if ($text === '') {
            return;
        }

        $this->commodityResults    = CommodityParser::parse($text, $this->commodityItems, $advisorRos);
        $this->commodityStoreTotals = CommodityParser::storeTotals($this->commodityResults, $this->commodityItems);

        // Inject into boardTotals so CommissionCalculator can use them
        foreach ($this->commodityResults as $empNum => $items) {
            $this->boardTotals[$empNum]['COMMODITIES'] = $items;
        }
    }

    private function buildRankings(): void
    {
        foreach ($this->boardTotals as $empNum => $data) {
            $cpSales = (float)($data['C']['TOTALCPSALES'] ?? 0);
            $wtSales = (float)($data['W']['WTSALES'] ?? 0);

            if (!isset($data['C']) && !isset($data['W']) && !isset($data['I'])) {
                continue;
            }

            $this->rankings[$empNum] = $cpSales + $wtSales;

            // Build tracking values
            $this->boardTotals[$empNum]['CPSALESTRACK'] = number_format(
                $this->project($cpSales), 2
            );
            $this->boardTotals[$empNum]['WTSALESTRACK'] = number_format(
                $this->project($wtSales), 2
            );
        }

        arsort($this->rankings);
    }

    private function buildTableRows(): void
    {
        $noColor = ($this->post['NOCOLOR'] ?? '') === '1';
        $ar      = new AdvisorRepository(Database::getInstance());
        $rank    = 1;

        foreach ($this->rankings as $empNum => $totalSales) {
            $advisor = $this->boardTotals[$empNum] ?? [];

            if (($advisor['Name'] ?? '') === '') {
                continue;
            }

            $this->storeCpRoCount += (int)($advisor['C']['RO'] ?? 0);

            // ── Commission ────────────────────────────────────────
            $comm = CommissionCalculator::calculate($advisor, $this->pay);

            // ── Rank color ────────────────────────────────────────
            $rankMarker = '';
            $fontColor  = '';

            $advRow  = $this->advisorDb[$empNum] ?? [];
            if (!$noColor) {
                $oldRank = (int)($advRow['rank'] ?? 0);

                if ($oldRank < $rank) {
                    $fontColor  = 'Tomato';
                } elseif ($oldRank === $rank) {
                    $fontColor  = 'DodgerBlue';
                } else {
                    $fontColor  = 'MediumSeaGreen';
                }
                $rankMarker = "style=\"background-color:{$fontColor};\"";
            } else {
                $fontColor  = $advRow['font_color'] ?? '';
                $rankMarker = "style=\"background-color:{$fontColor};\"";
            }

            // Clean up display name (underscores → spaces)
            $displayName = str_replace('_', ' ', $advisor['Name']);
            $firstName   = $advisor['FIRSTNAME'] ?? '';

            $cxiScore = $advisor['CXIScore'] ?? '';

            // LPC (Labor Per Copy)
            $lpc = Helpers::formatMoney(
                Helpers::safeDivide(
                    (float)($advisor['C']['LABORSALE'] ?? 0),
                    (float)($advisor['C']['RO'] ?? 0)
                )
            );

            $row = "<tr>
<td {$rankMarker}>{$firstName} {$displayName}<br>" . number_format($comm['earned'], 2) . "</td>
<td>" . number_format($comm['potential'], 2) . "</td>
<td>{$lpc}</td>
<td>" . ($advisor['C']['HRSRO'] ?? '') . "</td>
<td>\$" . ($advisor['C']['DOLLARSPERRO'] ?? '') . "</td>
<td>" . number_format((float)($advisor['C']['TOTALCPSALES'] ?? 0), 2, '.', ',') . "</td>
<td>" . ($advisor['CPSALESTRACK'] ?? '') . "</td>
<td>" . number_format((float)($advisor['C']['LABORSALE'] ?? 0), 2, '.', ',') . "</td>
<td>" . ($advisor['LABORTRACK'] ?? ($advisor['C']['LABORTRACK'] ?? '')) . "</td>
<td>" . number_format((float)($advisor['W']['WTSALES'] ?? 0), 2, '.', ',') . "</td>
<td>" . ($advisor['WTSALESTRACK'] ?? '') . "</td>
<td>" . ($advisor['C']['RO'] ?? '') . "</td>
<td>" . ($advisor['C']['ROTRACK'] ?? '') . "</td>
<td>" . ($advisor['C']['ELR'] ?? '') . "</td>
<td>" . ($advisor['ALIGNPERC'] ?? '') . "<br>(" . ($advisor['ALIGN'] ?? '') . ") " . ($advisor['ALIGNTRACK'] ?? '') . "</td>
<td>" . ($advisor['ZAK'] ?? '') . " (" . ($advisor['ZAKTOTAL'] ?? '') . ")</td>
<td>{$cxiScore}</td>
<td>" . ($advisor['DISCOUNTS'] ?? '') . "</td>
<td>" . ($advisor['TIREPERC'] ?? '') . "<br>(" . ($advisor['TIRES'] ?? '') . ")</td>
" . $this->buildCommodityCells($advisor) . "
</tr>";

            $this->tableHtml .= $row;

            // ── Paysheet row ──────────────────────────────────────
            if (($this->post['PAYSHEET'] ?? '') === '1') {
                $payCalc = CommissionCalculator::calculatePaysheet($advisor, $this->pay);
                $fixedName = str_replace('OTERO-GON', 'OTERO-GONALEZ', $displayName);
                $this->payTableHtml .= "<tr>
<td>{$fixedName}</td>
<td>" . Helpers::formatMoney($payCalc['totalSales']) . "</td>
<td>" . Helpers::formatMoney((float)($advisor['C']['TOTALCPSALES'] ?? 0)) . "</td>
<td>" . Helpers::formatMoney((float)($advisor['W']['WTSALES'] ?? 0)) . "</td>
<td>" . Helpers::formatMoney($payCalc['old']) . "</td>
<td>" . Helpers::formatMoney($payCalc['earned']) . "</td>
</tr>";
                $this->totalCommission += $payCalc['earned'];
            }

            // ── Persist rank ──────────────────────────────────────
            if (!$noColor) {
                $ar->updateRank($this->dealerId, (string)$empNum, $rank, $fontColor);
            }

            $rank++;
        } // end foreach rankings
    }

    private function appendStoreTotalsRow(): void
    {
        // Average HRS/RO (strip color tags first)
        $cleanHrs = Helpers::arrayStrReplace(
            ["<font color='green'>", "<font color='red'>", '</font>'],
            ['', '', ''],
            $this->hoursPerRoArr
        );
        $validHrs = array_filter((array)$cleanHrs, fn($x) => $x !== '');
        $storeHrsRo = count($validHrs) > 0
            ? number_format(array_sum($validHrs) / count($validHrs), 2)
            : '0.00';

        $advisorCount = max($this->advisorCount, 1);

        $storeDiscounts  = $advisorCount > 0
            ? number_format($this->storeDiscounts / $advisorCount, 0) . '%'
            : 'N/A';

        $storeElrAvg = $advisorCount > 0
            ? number_format($this->storeELRAccum / $advisorCount, 2)
            : '0.00';

        $storeELRFinal = number_format($this->storeELRCalculated, 2);

        $storeRoTrack = ($this->daysWorked > 0)
            ? number_format(($this->totalCpRos / $this->daysWorked) * $this->totalDays, 0)
            : '0';

        $storeAlignTrack = ($this->daysWorked > 0)
            ? number_format(($this->storeAlignTotal / $this->daysWorked) * $this->totalDays, 0)
            : '0';

        $storeAlignPct = $this->totalCpRos > 0
            ? number_format($this->storeAlignTotal / $this->totalCpRos * 100, 0) . '%'
            : '0%';

        // ZAK store %
        $storeZakRaw = $this->storeCpRoCount > 0
            ? (int)round($this->storeZakPen / $this->storeCpRoCount * 100)
            : 0;
        $storeZakColored = Helpers::colorize(
            $storeZakRaw . '%',
            $storeZakRaw >= $this->settings['zakMin']
        );

        $dollarsPerRO = $this->totalCpRos > 0
            ? number_format(($this->storeTotalWTSales + $this->storeTotalSales) / $this->totalCpRos, 2)
            : 'N/A';

        $storeLPC = $this->totalCpRos > 0
            ? Helpers::formatMoney($this->storeTotalCPLabor / $this->totalCpRos)
            : '$0.00';

        $projGross = $this->storeProjectedGross;

        $storeCxiRounded = round($this->storeCxiScore, 1);

        $this->tableHtml .= " <tr>
<td>Proj. Gross {$projGross}</td>
<td></td>
<td>{$storeLPC}</td>
<td>{$storeHrsRo}</td>
<td>{$dollarsPerRO}</td>
<td>" . Helpers::formatMoney($this->storeTotalSales) . "</td>
<td>" . Helpers::formatMoney($this->storeTotalSalesTrack) . "</td>
<td>" . Helpers::formatMoney($this->storeTotalCPLabor) . " CP Labor<br><hr>{$storeLPC} Per Copy</td>
<td>" . Helpers::formatMoney($this->storeTotalCPLaborTrack) . "</td>
<td>" . Helpers::formatMoney($this->storeTotalWTSales) . "</td>
<td>" . Helpers::formatMoney($this->storeTotalWTTrack) . "</td>
<td>{$this->totalCpRos}</td>
<td>{$storeRoTrack}</td>
<td>{$storeELRFinal}</td>
<td>{$this->storeAlignTotal} / {$storeAlignPct}</td>
<td>{$storeZakColored}</td>
<td>{$storeCxiRounded}</td>
<td>{$storeDiscounts}</td>
<td>{$this->storeTotalTires}</td>
" . $this->buildCommodityStoreCells() . "
</tr>";

        // Store the text for email header block
        $this->emailHeaderText = "
<strong>Store Totals:</strong><br><br>
Projected Gross = {$projGross}<br>
Hrs/RO = {$storeHrsRo}<br>
$/RO = {$dollarsPerRO}<br>
CP LPC = {$storeLPC}<br>
CP ROs = {$this->totalCpRos}<br>
ELR = {$storeELRFinal}<br>
Total Alignments = {$this->storeAlignTotal}<br>
Alignment Penetration = {$storeAlignPct}<br>
Total Tires = {$this->storeTotalTires}<br>
Total Discount % = {$storeDiscounts}<br><hr>
";
    }

    private function buildHeader(): void
    {
        $storeProjectedGross = (float)($this->post['STOREPROJECTEDGROSS'] ?? 0);
        if ($this->daysWorked > 0) {
            $projGross = Helpers::formatMoney(
                ($storeProjectedGross / $this->daysWorked) * $this->totalDays
            );
        } else {
            $projGross = '$0.00';
        }
        $this->storeProjectedGross = $projGross;

        $this->headerHtml = "Days worked = {$this->daysWorked}&nbsp;&nbsp;&nbsp;"
                          . "Days left = {$this->daysLeft}&nbsp;&nbsp;&nbsp;"
                          . "Total Working days = {$this->totalDays}<br><br><br>";
    }

    private function buildEmailHtml(): void
    {
        $quote = htmlspecialchars($this->post['QUOTE'] ?? '', ENT_QUOTES);
        $emailHeaderBlock = $this->emailHeaderText ?? '';

        $this->emailHtml = "<center><strong>{$quote}</strong></center><br><br><br>";
        $this->emailHtml .= $emailHeaderBlock;
        $this->emailHtml .= "<table cellpadding='10' style='width:100%' border='1'>
<tr>
<td>Name</td><td>Potential Commission</td><td>LPC</td><td>Hrs/RO</td><td>\$/RO</td>
<td>CP Sales</td><td>CP Track</td><td>CP Labor</td><td>CP Labor Track</td>
<td>Warr Sales</td><td>Warr Track</td><td>CP Tickets</td><td>Ticket Track</td>
<td>ELR</td><td>Alignments</td><td>Zak</td><td>CXi</td><td>Disc.</td><td>Tires</td>
" . $this->buildCommodityHeaderCells() . "
</tr>";
        $this->emailHtml .= $this->tableHtml;
        $this->emailHtml .= '</table>';
    }

    // ── Small helpers ─────────────────────────────────────────────


    private function buildCommodityHeaderCells(): string
    {
        $html = '';
        foreach ($this->commodityItems as $item) {
            $html .= '<td>' . htmlspecialchars($item['name']) . '</td>';
        }
        return $html;
    }

    private function buildCommodityCells(array $advisor): string
    {
        if (empty($this->commodityItems)) return '';
        $html = '';
        foreach ($this->commodityItems as $item) {
            $data = ($advisor['COMMODITIES'] ?? [])[$item['id']] ?? null;
            if ($data) {
                $html .= '<td>' . $data['colored'] . '<br>(' . $data['label'] . ')</td>';
            } else {
                $html .= '<td>—</td>';
            }
        }
        return $html;
    }

    private function buildCommodityStoreCells(): string
    {
        if (empty($this->commodityStoreTotals)) return '';
        $html = '';
        foreach ($this->commodityItems as $item) {
            $total = $this->commodityStoreTotals[$item['id']]['total'] ?? 0;
            $html .= "<td>{$total}</td>";
        }
        return $html;
    }

    /** Project a value to month-end based on days worked/total. */
    private function project(float $value): float
    {
        return Helpers::projectTotal($value, $this->daysWorked, $this->totalDays);
    }
}
