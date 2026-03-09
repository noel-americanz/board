<?php
declare(strict_types=1);

/**
 * Reads and writes the per-dealer pay structure.
 * Returns an array of floats/bools used by CommissionCalculator.
 */
final class PayStructureRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function get(int $dealerId): array
    {
        $row = $this->db->fetchOne(
            'SELECT * FROM `PayStructure` WHERE `dealer_id` = ?',
            [$dealerId]
        );

        if (!$row) {
            return $this->defaults();
        }

        return [
            'base_rate'         => (float)$row['base_rate'],
            'warranty_rate'     => (float)$row['warranty_rate'],
            'potential_cp_rate' => (float)$row['potential_cp_rate'],
            'old_rate'          => (float)$row['old_rate'],
            'elr_threshold'     => (float)$row['elr_threshold'],
            'labor_threshold'   => (float)$row['labor_threshold'],
            'mpi_enabled'       => (bool)$row['mpi_enabled'],
            'mpi_amount'        => (float)$row['mpi_amount'],
            'cxi_enabled'       => (bool)$row['cxi_enabled'],
            'cxi_bonus'         => (float)$row['cxi_bonus'],
            'cxi_penalty'       => (float)$row['cxi_penalty'],
            'zak_enabled'       => (bool)$row['zak_enabled'],
            'zak_amount'        => (float)$row['zak_amount'],
            'tires_enabled'     => (bool)$row['tires_enabled'],
            'tires_amount'      => (float)$row['tires_amount'],
            'align_enabled'     => (bool)$row['align_enabled'],
            'align_amount'      => (float)$row['align_amount'],
            'hrselr_enabled'    => (bool)$row['hrselr_enabled'],
            'hrselr_amount'     => (float)$row['hrselr_amount'],
            'labor_enabled'                 => (bool)$row['labor_enabled'],
            'labor_amount'                  => (float)$row['labor_amount'],
            'commodities_enabled'           => (bool)($row['commodities_enabled'] ?? false),
            'commodities_pay_mode'          => $row['commodities_pay_mode'] ?? 'individual',
            'commodities_all_green_enabled' => (bool)($row['commodities_all_green_enabled'] ?? true),
            'commodities_all_green_amount'  => (float)($row['commodities_all_green_amount'] ?? 1.0),
        ];
    }

    public function save(int $dealerId, array $post): void
    {
        $d = $this->sanitize($post);

        $existing = $this->db->fetchOne(
            'SELECT id FROM `PayStructure` WHERE `dealer_id` = ?',
            [$dealerId]
        );

        if ($existing) {
            $this->db->execute(
                'UPDATE `PayStructure` SET
                    `base_rate`         = ?, `warranty_rate`     = ?,
                    `potential_cp_rate` = ?, `old_rate`          = ?,
                    `elr_threshold`     = ?, `labor_threshold`   = ?,
                    `mpi_enabled`       = ?, `mpi_amount`        = ?,
                    `cxi_enabled`       = ?, `cxi_bonus`         = ?, `cxi_penalty` = ?,
                    `zak_enabled`       = ?, `zak_amount`        = ?,
                    `tires_enabled`     = ?, `tires_amount`      = ?,
                    `align_enabled`     = ?, `align_amount`      = ?,
                    `hrselr_enabled`    = ?, `hrselr_amount`     = ?,
                    `labor_enabled`     = ?, `labor_amount`      = ?,
                    `commodities_enabled` = ?, `commodities_pay_mode` = ?,
                    `commodities_all_green_enabled` = ?, `commodities_all_green_amount` = ?
                 WHERE `dealer_id` = ?',
                [...array_values($d), $dealerId]
            );
        } else {
            $this->db->execute(
                'INSERT INTO `PayStructure`
                    (`dealer_id`, `base_rate`, `warranty_rate`, `potential_cp_rate`, `old_rate`,
                     `elr_threshold`, `labor_threshold`,
                     `mpi_enabled`, `mpi_amount`,
                     `cxi_enabled`, `cxi_bonus`, `cxi_penalty`,
                     `zak_enabled`, `zak_amount`,
                     `tires_enabled`, `tires_amount`,
                     `align_enabled`, `align_amount`,
                     `hrselr_enabled`, `hrselr_amount`,
                     `labor_enabled`, `labor_amount`,
                     `commodities_enabled`, `commodities_pay_mode`,
                     `commodities_all_green_enabled`, `commodities_all_green_amount`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$dealerId, ...array_values($d)]
            );
        }
    }

    private function sanitize(array $p): array
    {
        return [
            'base_rate'         => (float)($p['base_rate']         ?? 4),
            'warranty_rate'     => (float)($p['warranty_rate']     ?? 3),
            'potential_cp_rate' => (float)($p['potential_cp_rate'] ?? 10),
            'old_rate'          => (float)($p['old_rate']          ?? 6.5),
            'elr_threshold'     => (float)($p['elr_threshold']     ?? 110),
            'labor_threshold'   => (float)($p['labor_threshold']   ?? 30000),
            'mpi_enabled'       => isset($p['mpi_enabled'])    ? 1 : 0,
            'mpi_amount'        => (float)($p['mpi_amount']        ?? 1),
            'cxi_enabled'       => isset($p['cxi_enabled'])    ? 1 : 0,
            'cxi_bonus'         => (float)($p['cxi_bonus']         ?? 0.5),
            'cxi_penalty'       => (float)($p['cxi_penalty']       ?? 0.5),
            'zak_enabled'       => isset($p['zak_enabled'])    ? 1 : 0,
            'zak_amount'        => (float)($p['zak_amount']        ?? 1),
            'tires_enabled'     => isset($p['tires_enabled'])  ? 1 : 0,
            'tires_amount'      => (float)($p['tires_amount']      ?? 0.5),
            'align_enabled'     => isset($p['align_enabled'])  ? 1 : 0,
            'align_amount'      => (float)($p['align_amount']      ?? 1),
            'hrselr_enabled'    => isset($p['hrselr_enabled']) ? 1 : 0,
            'hrselr_amount'     => (float)($p['hrselr_amount']     ?? 1),
            'labor_enabled'     => isset($p['labor_enabled'])  ? 1 : 0,
            'labor_amount'      => (float)($p['labor_amount']      ?? 1),
            'commodities_enabled'        => isset($p['commodities_enabled']) ? 1 : 0,
            'commodities_pay_mode'       => in_array($p['commodities_pay_mode'] ?? '', ['individual','tiered']) ? $p['commodities_pay_mode'] : 'individual',
            'commodities_all_green_enabled' => isset($p['commodities_all_green_enabled']) ? 1 : 0,
            'commodities_all_green_amount'  => max(0.0, (float)($p['commodities_all_green_amount'] ?? 1)),
        ];
    }


    /**
     * Save only the commodity-related columns.
     * Used by the Commodity Tracking card in settings — does not touch pay rates.
     */
    public function saveCommoditySettings(int $dealerId, array $post): void
    {
        $enabled   = isset($post['commodities_enabled']) ? 1 : 0;
        $mode      = in_array($post['commodities_pay_mode'] ?? '', ['individual','tiered'])
                     ? $post['commodities_pay_mode'] : 'individual';
        $agEnabled = isset($post['commodities_all_green_enabled']) ? 1 : 0;
        $agAmount  = max(0.0, (float)($post['commodities_all_green_amount'] ?? 1));

        $existing = $this->db->fetchOne(
            'SELECT id FROM `PayStructure` WHERE `dealer_id` = ?',
            [$dealerId]
        );

        if ($existing) {
            $this->db->execute(
                'UPDATE `PayStructure` SET
                    `commodities_enabled`           = ?,
                    `commodities_pay_mode`          = ?,
                    `commodities_all_green_enabled` = ?,
                    `commodities_all_green_amount`  = ?
                 WHERE `dealer_id` = ?',
                [$enabled, $mode, $agEnabled, $agAmount, $dealerId]
            );
        } else {
            // No PayStructure row yet — seed with defaults then apply commodity values
            $this->save($dealerId, []);
            $this->saveCommoditySettings($dealerId, $post);
        }
    }

    public function defaults(): array
    {
        return [
            'base_rate'         => 4.0,
            'warranty_rate'     => 3.0,
            'potential_cp_rate' => 10.0,
            'old_rate'          => 6.5,
            'elr_threshold'     => 110.0,
            'labor_threshold'   => 30000.0,
            'mpi_enabled'       => true,
            'mpi_amount'        => 1.0,
            'cxi_enabled'       => true,
            'cxi_bonus'         => 0.5,
            'cxi_penalty'       => 0.5,
            'zak_enabled'       => true,
            'zak_amount'        => 1.0,
            'tires_enabled'     => true,
            'tires_amount'      => 0.5,
            'align_enabled'     => true,
            'align_amount'      => 1.0,
            'hrselr_enabled'    => true,
            'hrselr_amount'     => 1.0,
            'labor_enabled'     => true,
            'labor_amount'      => 1.0,
        ];
    }
}
