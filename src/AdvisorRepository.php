<?php
declare(strict_types=1);

final class AdvisorRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function getByDealer(int $dealerId, bool $activeOnly = true): array
    {
        $sql = 'SELECT * FROM `Advisors` WHERE `dealer_id` = ?';
        if ($activeOnly) {
            $sql .= ' AND `active` = 1';
        }
        $sql .= ' ORDER BY `last_name` ASC, `first_name` ASC';
        return $this->db->fetchAll($sql, [$dealerId]);
    }

    public function getById(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM `Advisors` WHERE `id` = ?',
            [$id]
        );
    }

    public function getByEmpNumber(int $dealerId, string $empNumber): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM `Advisors` WHERE `dealer_id` = ? AND `emp_number` = ?',
            [$dealerId, $empNumber]
        );
    }

    public function create(int $dealerId, string $empNumber, string $firstName, string $lastName, string $email = ''): int
    {
        $this->db->execute(
            'INSERT INTO `Advisors` (`dealer_id`, `emp_number`, `first_name`, `last_name`, `email`, `active`, `rank`, `font_color`, `cp_forecast`, `total_forecast`)
             VALUES (?, ?, ?, ?, ?, 1, 0, "", 0, 0)',
            [$dealerId, strtoupper(trim($empNumber)), trim($firstName), strtoupper(trim($lastName)), strtolower(trim($email))]
        );
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, string $empNumber, string $firstName, string $lastName, string $email): void
    {
        $this->db->execute(
            'UPDATE `Advisors` SET `emp_number` = ?, `first_name` = ?, `last_name` = ?, `email` = ? WHERE `id` = ?',
            [strtoupper(trim($empNumber)), trim($firstName), strtoupper(trim($lastName)), strtolower(trim($email)), $id]
        );
    }

    public function updateForecasts(int $id, float $cpForecast, float $totalForecast): void
    {
        $this->db->execute(
            'UPDATE `Advisors` SET `cp_forecast` = ?, `total_forecast` = ? WHERE `id` = ?',
            [$cpForecast, $totalForecast, $id]
        );
    }

    public function updateRank(int $dealerId, string $empNumber, int $rank, string $fontColor): void
    {
        $this->db->execute(
            'UPDATE `Advisors` SET `rank` = ?, `font_color` = ?
             WHERE `dealer_id` = ? AND `emp_number` = ?',
            [$rank, $fontColor, $dealerId, $empNumber]
        );
    }

    public function setActive(int $id, int $active): void
    {
        $this->db->execute(
            'UPDATE `Advisors` SET `active` = ? WHERE `id` = ?',
            [$active, $id]
        );
    }

    public function getExcludedNames(int $dealerId): array
    {
        $advisors = $this->db->fetchAll(
            'SELECT `last_name` FROM `Advisors` WHERE `dealer_id` = ? AND `active` = 0',
            [$dealerId]
        );
        return array_column($advisors, 'last_name');
    }

    /** Returns array keyed by emp_number for board processing */
    public function getAsMap(int $dealerId): array
    {
        $advisors = $this->getByDealer($dealerId);
        $map = [];
        foreach ($advisors as $a) {
            $map[$a['emp_number']] = $a;
        }
        return $map;
    }

    /**
     * Set of emp_numbers that are known/active for this dealer.
     * Used to silently skip unknown advisors during board generation.
     */
    public function getKnownEmpNumbers(int $dealerId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT `emp_number` FROM `Advisors` WHERE `dealer_id` = ? AND `active` = 1',
            [$dealerId]
        );
        $map = [];
        foreach ($rows as $row) {
            $num = ltrim((string)$row['emp_number'], '0') ?: '0';
            $map[$num] = true;
        }
        return $map;
    }

    /** All active advisor emails for a dealer (non-empty only). */
    public function getEmails(int $dealerId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT `email` FROM `Advisors`
             WHERE `dealer_id` = ? AND `active` = 1 AND `email` != ""',
            [$dealerId]
        );
        return array_column($rows, 'email');
    }
}
