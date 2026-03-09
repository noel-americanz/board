<?php
declare(strict_types=1);

final class DealerRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    // ── Dealers ───────────────────────────────────────────────────

    public function getAll(): array
    {
        return $this->db->fetchAll(
            'SELECT d.*,
                    COUNT(DISTINCT u.id) AS manager_count,
                    (SELECT COUNT(*) FROM `Advisors` a WHERE a.dealer_id = d.id AND a.active = 1) AS advisor_count
             FROM `Dealers` d
             LEFT JOIN `Users` u ON u.dealer_id = d.id AND u.role = "manager"
             GROUP BY d.id
             ORDER BY d.name ASC'
        );
    }

    public function getById(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM `Dealers` WHERE `id` = ?',
            [$id]
        );
    }

    public function getBySlug(string $slug): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM `Dealers` WHERE `slug` = ? AND `active` = 1',
            [$slug]
        );
    }

    public function create(string $name, string $slug): int
    {
        $this->db->execute(
            'INSERT INTO `Dealers` (`name`, `slug`, `active`, `created_at`)
             VALUES (?, ?, 1, NOW())',
            [$name, $this->makeSlug($slug ?: $name)]
        );
        $dealerId = (int)$this->db->lastInsertId();

        // Seed the Board settings row for this dealer
        $this->db->execute(
            'INSERT INTO `Board` (`dealer_id`, `RO_TRACK`, `TIRES`, `CXI`, `HRSRO`, `ZAK`, `HOLIDAYS`, `ELR`, `ALIGN`)
             VALUES (?, 0, 0, 0, 0, 0, "", 0, 0)',
            [$dealerId]
        );

        // Seed the HTML cache row with a unique display token
        $token = Auth::generateToken(16);
        $this->db->execute(
            'INSERT INTO `HTML` (`dealer_id`, `display_token`, `TABLE_HTML`, `HEADER_HTML`, `FONTCOLOR`, `updated_at`)
             VALUES (?, ?, "", "", "", NOW())',
            [$dealerId, $token]
        );

        return $dealerId;
    }

    public function update(int $id, string $name, string $slug, int $active): void
    {
        $this->db->execute(
            'UPDATE `Dealers` SET `name` = ?, `slug` = ?, `active` = ? WHERE `id` = ?',
            [$name, $this->makeSlug($slug), $active, $id]
        );
    }

    public function deactivate(int $id): void
    {
        $this->db->execute(
            'UPDATE `Dealers` SET `active` = 0 WHERE `id` = ?',
            [$id]
        );
    }

    public function activate(int $id): void
    {
        $this->db->execute(
            'UPDATE `Dealers` SET `active` = 1 WHERE `id` = ?',
            [$id]
        );
    }

    // ── General Managers ─────────────────────────────────────────

    public function getGeneralManagers(int $dealerId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM `GeneralManagers` WHERE `dealer_id` = ? ORDER BY `name` ASC',
            [$dealerId]
        );
    }

    public function addGeneralManager(int $dealerId, string $name, string $email): int
    {
        $this->db->execute(
            'INSERT INTO `GeneralManagers` (`dealer_id`, `name`, `email`, `created_at`)
             VALUES (?, ?, ?, NOW())',
            [$dealerId, $name, strtolower(trim($email))]
        );
        return (int)$this->db->lastInsertId();
    }

    public function updateGeneralManager(int $id, string $name, string $email): void
    {
        $this->db->execute(
            'UPDATE `GeneralManagers` SET `name` = ?, `email` = ? WHERE `id` = ?',
            [$name, strtolower(trim($email)), $id]
        );
    }

    public function deleteGeneralManager(int $id): void
    {
        $this->db->execute(
            'DELETE FROM `GeneralManagers` WHERE `id` = ?',
            [$id]
        );
    }

    /** All GM emails for a dealer (non-empty only). */
    public function getGmEmails(int $dealerId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT `email` FROM `GeneralManagers`
             WHERE `dealer_id` = ? AND `email` != ""',
            [$dealerId]
        );
        return array_column($rows, 'email');
    }

    // ── Display token ─────────────────────────────────────────────

    public function getDisplayToken(int $dealerId): string
    {
        $row = $this->db->fetchOne(
            'SELECT `display_token` FROM `HTML` WHERE `dealer_id` = ?',
            [$dealerId]
        );
        return $row['display_token'] ?? '';
    }

    public function regenerateDisplayToken(int $dealerId): string
    {
        $token = Auth::generateToken(16);
        $this->db->execute(
            'UPDATE `HTML` SET `display_token` = ? WHERE `dealer_id` = ?',
            [$token, $dealerId]
        );
        return $token;
    }

    // ── Helpers ───────────────────────────────────────────────────

    private function makeSlug(string $text): string
    {
        $slug = strtolower(trim($text));
        $slug = preg_replace('/[^a-z0-9\-]/', '-', $slug);
        $slug = preg_replace('/-+/', '-', $slug);
        return trim($slug, '-');
    }
}
