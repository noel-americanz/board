<?php
declare(strict_types=1);

/**
 * Reads and writes per-dealer alignment and tire op-codes.
 */
final class OpCodesRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function get(int $dealerId): array
    {
        $row = $this->db->fetchOne(
            'SELECT * FROM `OpCodes` WHERE `dealer_id` = ?',
            [$dealerId]
        );

        if (!$row) {
            return $this->defaults();
        }

        $tireOpcodes = json_decode($row['tire_opcodes'] ?? '{}', true) ?: $this->defaults()['tire_opcodes'];

        return [
            'align_opcode' => strtoupper(trim($row['align_opcode'] ?? '4WA')),
            'tire_opcodes' => $tireOpcodes,
        ];
    }

    public function save(int $dealerId, string $alignOpcode, array $tireOpcodes): void
    {
        // Sanitize: uppercase opcode keys, positive int values, remove empty entries
        $cleanTires = [];
        foreach ($tireOpcodes as $code => $qty) {
            $code = strtoupper(trim((string)$code));
            $qty  = (int)$qty;
            if ($code !== '' && $qty > 0) {
                $cleanTires[$code] = $qty;
            }
        }

        $alignOpcode = strtoupper(trim($alignOpcode)) ?: '4WA';
        $tiresJson   = json_encode($cleanTires);

        $existing = $this->db->fetchOne(
            'SELECT id FROM `OpCodes` WHERE `dealer_id` = ?',
            [$dealerId]
        );

        if ($existing) {
            $this->db->execute(
                'UPDATE `OpCodes` SET `align_opcode` = ?, `tire_opcodes` = ? WHERE `dealer_id` = ?',
                [$alignOpcode, $tiresJson, $dealerId]
            );
        } else {
            $this->db->execute(
                'INSERT INTO `OpCodes` (`dealer_id`, `align_opcode`, `tire_opcodes`) VALUES (?, ?, ?)',
                [$dealerId, $alignOpcode, $tiresJson]
            );
        }
    }

    public function defaults(): array
    {
        return [
            'align_opcode' => '4WA',
            'tire_opcodes' => [
                'MB1' => 1,
                'MB2' => 2,
                'MB3' => 3,
                'MB4' => 4,
            ],
        ];
    }
}
