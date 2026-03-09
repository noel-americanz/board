<?php
declare(strict_types=1);

final class UserRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function getAll(): array
    {
        return $this->db->fetchAll(
            'SELECT u.*, d.name AS dealer_name
             FROM `Users` u
             LEFT JOIN `Dealers` d ON d.id = u.dealer_id
             ORDER BY d.name ASC, u.name ASC'
        );
    }

    public function getByDealer(int $dealerId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM `Users` WHERE `dealer_id` = ? ORDER BY `name` ASC',
            [$dealerId]
        );
    }

    public function getById(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM `Users` WHERE `id` = ?',
            [$id]
        );
    }

    public function getByEmail(string $email): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM `Users` WHERE `email` = ?',
            [strtolower(trim($email))]
        );
    }

    public function create(int $dealerId, string $role, string $name, string $email, string $password): int
    {
        $this->db->execute(
            'INSERT INTO `Users` (`dealer_id`, `role`, `name`, `email`, `password_hash`, `active`, `created_at`)
             VALUES (?, ?, ?, ?, ?, 1, NOW())',
            [$dealerId, $role, $name, strtolower(trim($email)), Auth::hashPassword($password)]
        );
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, string $name, string $email): void
    {
        $this->db->execute(
            'UPDATE `Users` SET `name` = ?, `email` = ? WHERE `id` = ?',
            [$name, strtolower(trim($email)), $id]
        );
    }

    public function updatePassword(int $id, string $password): void
    {
        $this->db->execute(
            'UPDATE `Users` SET `password_hash` = ? WHERE `id` = ?',
            [Auth::hashPassword($password), $id]
        );
    }

    public function setActive(int $id, int $active): void
    {
        $this->db->execute(
            'UPDATE `Users` SET `active` = ? WHERE `id` = ?',
            [$active, $id]
        );
    }

    public function emailExists(string $email, int $excludeId = 0): bool
    {
        $row = $this->db->fetchOne(
            'SELECT id FROM `Users` WHERE `email` = ? AND `id` != ?',
            [strtolower(trim($email)), $excludeId]
        );
        return $row !== null;
    }

    /** All active manager emails for a dealer (non-empty only). */
    public function getManagerEmails(int $dealerId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT `email` FROM `Users`
             WHERE `dealer_id` = ? AND `active` = 1 AND `email` != ""',
            [$dealerId]
        );
        return array_column($rows, 'email');
    }
}
