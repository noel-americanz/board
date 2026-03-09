<?php
declare(strict_types=1);

/**
 * Calculates advisor commission using the dealer's configurable pay structure.
 *
 * Base multiplier + bonuses for meeting performance thresholds.
 * All rates/amounts/toggles come from the PayStructure table via $pay array.
 */
final class CommissionCalculator
{
    public static function calculate(array $advisor, array $pay): array
    {
        $cpSales     = (float)($advisor['C']['TOTALCPSALES'] ?? 0);
        $wtSales     = (float)($advisor['W']['WTSALES']      ?? 0);
        $cpLaborSale = (float)($advisor['C']['LABORSALE']    ?? 0);
        $cxiScore    = $advisor['CXIScore'] ?? '';
        $elrB        = (float)($advisor['C']['ELRB']  ?? 0);
        $hrsRO       = (string)($advisor['C']['HRSRO'] ?? '');
        $zakHtml     = (string)($advisor['ZAK']        ?? '');
        $tiresHtml   = (string)($advisor['TIRES']      ?? '');
        $alignHtml   = (string)($advisor['ALIGNPERC']  ?? '');
        $mpiGiven    = (string)($advisor['MPI']['Given'] ?? '');
        $mpiUsage    = (string)($advisor['MPI']['Usage'] ?? '');

        $multiplier = $pay['base_rate'];
        $parts      = [];

        if ($pay['mpi_enabled'] && Helpers::isGreen($mpiGiven) && Helpers::isGreen($mpiUsage)) {
            $multiplier += $pay['mpi_amount'];
            $parts[]     = 'mpi(+' . $pay['mpi_amount'] . ')';
        }

        if ($pay['cxi_enabled']) {
            if (Helpers::isGreen((string)$cxiScore)) {
                $multiplier += $pay['cxi_bonus'];
                $parts[]     = 'cxi(+' . $pay['cxi_bonus'] . ')';
            } else {
                $multiplier -= $pay['cxi_penalty'];
                $parts[]     = 'cxi(-' . $pay['cxi_penalty'] . ')';
            }
        }

        if ($pay['zak_enabled'] && Helpers::isGreen($zakHtml)) {
            $multiplier += $pay['zak_amount'];
            $parts[]     = 'zak(+' . $pay['zak_amount'] . ')';
        }

        if ($pay['tires_enabled'] && Helpers::isGreen($tiresHtml)) {
            $multiplier += $pay['tires_amount'];
            $parts[]     = 'tires(+' . $pay['tires_amount'] . ')';
        }

        if ($pay['align_enabled'] && Helpers::isGreen($alignHtml)) {
            $multiplier += $pay['align_amount'];
            $parts[]     = 'align(+' . $pay['align_amount'] . ')';
        }

        if ($pay['hrselr_enabled'] && $elrB > $pay['elr_threshold'] && Helpers::isGreen($hrsRO)) {
            $multiplier += $pay['hrselr_amount'];
            $parts[]     = 'hrs/elr(+' . $pay['hrselr_amount'] . ')';
        }

        if ($pay['labor_enabled'] && $cpLaborSale > $pay['labor_threshold']) {
            $multiplier += $pay['labor_amount'];
            $parts[]     = 'labor$(+' . $pay['labor_amount'] . ')';
        }


        // ── Commodity bonuses ─────────────────────────────────────────────────
        $commodities = $advisor['COMMODITIES'] ?? [];
        if (!empty($commodities) && !empty($pay['commodities_enabled'])) {
            $mode          = $pay['commodities_pay_mode'] ?? 'individual';
            $eligibleItems = array_filter($commodities, fn($c) => $c['bonus_eligible']);
            $greenCount    = count(array_filter($eligibleItems, fn($c) => $c['green']));

            if ($mode === 'individual') {
                // Each green eligible item adds its own bonus_amount
                foreach ($eligibleItems as $comm) {
                    if ($comm['green'] && $comm['bonus_amount'] > 0) {
                        $multiplier += $comm['bonus_amount'];
                        $parts[]     = $comm['name'] . '(+' . $comm['bonus_amount'] . ')';
                    }
                }
            } elseif ($mode === 'tiered') {
                // Find the highest qualifying tier
                $tiers = $pay['commodity_tiers'] ?? [];
                if (!empty($tiers)) {
                    $ctr   = new CommodityTierRepository(Database::getInstance());
                    $bonus = $ctr->calculateBonus($tiers, $greenCount);
                    if ($bonus > 0) {
                        $multiplier += $bonus;
                        $parts[]     = "commodities({$greenCount} green +{$bonus}%)";
                    }
                }
            }
        }

        $rate   = max($multiplier, 0) / 100;
        $wtRate = $pay['warranty_rate'] / 100;

        // ── Potential: base + every enabled bonus at max value ────────────────
        $potMultiplier = $pay['base_rate'];
        if ($pay['mpi_enabled'])    $potMultiplier += $pay['mpi_amount'];
        if ($pay['cxi_enabled'])    $potMultiplier += $pay['cxi_bonus'];   // best case = green
        if ($pay['zak_enabled'])    $potMultiplier += $pay['zak_amount'];
        if ($pay['tires_enabled'])  $potMultiplier += $pay['tires_amount'];
        if ($pay['align_enabled'])  $potMultiplier += $pay['align_amount'];
        if ($pay['hrselr_enabled']) $potMultiplier += $pay['hrselr_amount'];
        if ($pay['labor_enabled'])  $potMultiplier += $pay['labor_amount'];

        // Commodity potential
        if (!empty($pay['commodities_enabled'])) {
            $mode = $pay['commodities_pay_mode'] ?? 'individual';
            if ($mode === 'individual') {
                foreach ($advisor['COMMODITIES'] ?? [] as $comm) {
                    $potMultiplier += (float)($comm['bonus_amount'] ?? 0);
                }
            } elseif ($mode === 'tiered') {
                // Best possible tier = highest bonus_amount in tier list
                $tiers = $pay['commodity_tiers'] ?? [];
                if (!empty($tiers)) {
                    $potMultiplier += max(array_column($tiers, 'bonus_amount'));
                }
            }
        }

        $potRate = max($potMultiplier, 0) / 100;

        return [
            'earned'          => ($rate    * $cpSales) + ($wtRate * $wtSales),
            'potential'       => ($potRate * $cpSales) + ($wtRate * $wtSales),
            'multiplierParts' => implode(' ', $parts),
            'multiplier'      => $multiplier,
        ];
    }

    public static function calculatePaysheet(array $advisor, array $pay): array
    {
        $cpSales = (float)($advisor['C']['TOTALCPSALES'] ?? 0);
        $wtSales = (float)($advisor['W']['WTSALES']      ?? 0);
        $total   = $cpSales + $wtSales;
        $old     = ($pay['old_rate'] / 100) * $total;

        $multiplier = $pay['base_rate'];

        if ($pay['cxi_enabled']   && Helpers::isGreen((string)($advisor['CXIScore']        ?? ''))) $multiplier += $pay['cxi_bonus'];
        if ($pay['mpi_enabled']   && Helpers::isGreen((string)($advisor['MPI']['Given']    ?? ''))) $multiplier += $pay['mpi_amount'] / 2;
        if ($pay['zak_enabled']   && Helpers::isGreen((string)($advisor['ZAK']             ?? ''))) $multiplier += $pay['zak_amount'];
        if ($pay['tires_enabled'] && (int)Helpers::stripColor((string)($advisor['TIRES']   ?? '0')) >= 40) $multiplier += $pay['tires_amount'];
        if ($pay['align_enabled'] && Helpers::isGreen((string)($advisor['ALIGNPERC']       ?? ''))) $multiplier += $pay['align_amount'];

        $wtRate = $pay['warranty_rate'] / 100;
        $earned = ($wtRate * $wtSales) + ((max($multiplier, 0) / 100) * $cpSales);

        return ['totalSales' => $total, 'old' => $old, 'earned' => $earned];
    }
}
