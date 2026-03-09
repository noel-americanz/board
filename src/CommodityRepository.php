<?php
declare(strict_types=1);

/**
 * CRUD for per-dealer commodity tracking items.
 */
final class CommodityRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /** All active items for a dealer, ordered by sort_order. */
    public function getAll(int $dealerId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM `CommodityItems`
             WHERE `dealer_id` = ? AND `active` = 1
             ORDER BY `sort_order`, `id`',
            [$dealerId]
        );
    }

    /** Single item by id (ownership check included). */
    public function getById(int $id, int $dealerId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM `CommodityItems` WHERE `id` = ? AND `dealer_id` = ?',
            [$id, $dealerId]
        ) ?: null;
    }

    public function create(int $dealerId, array $post): void
    {
        $d = $this->sanitize($post);
        $this->db->execute(
            'INSERT INTO `CommodityItems`
             (`dealer_id`,`name`,`part_prefixes`,`bonus_mode`,`monthly_target`,
              `min_percent`,`bonus_eligible`,`bonus_amount`,`active`,`sort_order`)
             VALUES (?,?,?,?,?,?,?,?,1,
               (SELECT COALESCE(MAX(sort_order),0)+10 FROM `CommodityItems` ci2 WHERE ci2.dealer_id = ?)
             )',
            [
                $dealerId, $d['name'], $d['part_prefixes'], $d['bonus_mode'],
                $d['monthly_target'], $d['min_percent'],
                $d['bonus_eligible'], $d['bonus_amount'],
                $dealerId,
            ]
        );
    }

    public function update(int $id, int $dealerId, array $post): void
    {
        $d = $this->sanitize($post);
        $this->db->execute(
            'UPDATE `CommodityItems`
             SET `name`=?,`part_prefixes`=?,`bonus_mode`=?,`monthly_target`=?,
                 `min_percent`=?,`bonus_eligible`=?,`bonus_amount`=?
             WHERE `id`=? AND `dealer_id`=?',
            [
                $d['name'], $d['part_prefixes'], $d['bonus_mode'],
                $d['monthly_target'], $d['min_percent'],
                $d['bonus_eligible'], $d['bonus_amount'],
                $id, $dealerId,
            ]
        );
    }

    /** Soft-delete */
    public function delete(int $id, int $dealerId): void
    {
        $this->db->execute(
            'UPDATE `CommodityItems` SET `active` = 0 WHERE `id` = ? AND `dealer_id` = ?',
            [$id, $dealerId]
        );
    }

    private function sanitize(array $p): array
    {
        $mode = in_array($p['bonus_mode'] ?? '', ['count', 'percent'])
            ? $p['bonus_mode']
            : 'count';

        // Clean up prefixes: uppercase, strip spaces, deduplicate
        $raw = array_filter(array_map(
            fn($s) => strtoupper(trim($s)),
            explode(',', $p['part_prefixes'] ?? '')
        ));
        $prefixes = implode(',', array_unique(array_values($raw)));

        return [
            'name'           => substr(trim($p['name'] ?? ''), 0, 100),
            'part_prefixes'  => $prefixes,
            'bonus_mode'     => $mode,
            'monthly_target' => max(0, (int)($p['monthly_target'] ?? 0)),
            'min_percent'    => max(0.0, (float)($p['min_percent'] ?? 0)),
            'bonus_eligible' => isset($p['bonus_eligible']) ? 1 : 0,
            'bonus_amount'   => max(0.0, (float)($p['bonus_amount'] ?? 0)),
        ];
    }
}
