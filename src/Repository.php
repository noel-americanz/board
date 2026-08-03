<?php
declare(strict_types=1);

/**
 * Base class for per-dealer data repositories.
 *
 * Holds the shared PDO wrapper and small query helpers that were previously
 * copy-pasted into every repository (constructor boilerplate and the
 * "does a row exist for this dealer?" check used by upsert methods).
 */
abstract class Repository
{
    protected Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * True if the given table already has a row for this dealer.
     * Used by save() methods to decide between UPDATE and INSERT.
     *
     * $table is an internal, non-user constant, so it is inlined into the SQL.
     */
    protected function existsForDealer(string $table, int $dealerId): bool
    {
        $row = $this->db->fetchOne(
            "SELECT id FROM `{$table}` WHERE `dealer_id` = ?",
            [$dealerId]
        );
        return $row !== null;
    }
}
