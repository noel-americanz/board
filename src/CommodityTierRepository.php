<?php
declare(strict_types=1);

/**
 * CRUD for per-dealer commodity tier bonuses.
 * Each tier: "if >= min_green categories are green, add bonus_amount %"
 */
final class CommodityTierRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /** All tiers for a dealer, sorted ascending by min_green. */
    public function getAll(int $dealerId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM `CommodityTiers`
             WHERE `dealer_id` = ?
             ORDER BY `min_green` ASC, `sort_order` ASC',
            [$dealerId]
        );
    }

    /**
     * Replace all tiers for a dealer in one call.
     * $tiers = [ ['min_green' => 4, 'bonus_amount' => 1.0], ... ]
     */
    public function saveAll(int $dealerId, array $tiers): void
    {
        $this->db->execute(
            'DELETE FROM `CommodityTiers` WHERE `dealer_id` = ?',
            [$dealerId]
        );

        $sort = 10;
        foreach ($tiers as $tier) {
            $minGreen = max(1, (int)($tier['min_green'] ?? 0));
            $bonus    = max(0.0, (float)($tier['bonus_amount'] ?? 0));
            if ($minGreen === 0) continue;

            $this->db->execute(
                'INSERT INTO `CommodityTiers` (`dealer_id`, `min_green`, `bonus_amount`, `sort_order`)
                 VALUES (?, ?, ?, ?)',
                [$dealerId, $minGreen, $bonus, $sort]
            );
            $sort += 10;
        }
    }

    /**
     * Given a count of green items, return the highest matching tier bonus.
     * Tiers are evaluated highest-first so the best applicable tier wins.
     */
    public function calculateBonus(array $tiers, int $greenCount): float
    {
        // Sort descending so we return the highest qualifying tier
        usort($tiers, fn($a, $b) => $b['min_green'] <=> $a['min_green']);

        foreach ($tiers as $tier) {
            if ($greenCount >= (int)$tier['min_green']) {
                return (float)$tier['bonus_amount'];
            }
        }

        return 0.0;
    }
}
