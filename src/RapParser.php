<?php

declare(strict_types=1);

/**
 * Parses the raw CDK RAP report text into structured advisor data.
 *
 * The RAP text contains two kinds of lines:
 *
 * 1. RECAP TOTAL lines  →  store-level CP/Warranty/Internal totals
 *    Pattern: RECAP TOTAL <type> <ROs> ... <hoursPerRO> <laborSales> ...
 *
 * 2. Per-advisor lines  →  individual advisor stats
 *    Pattern: <empNum> <name> [<type>] <ROs> ... <hrsSold> <hrsRO> <laborSale> ...
 *
 * Types: C = Customer Pay, W = Warranty, I = Internal
 */
final class RapParser
{
    /** @var array  Raw line-by-line data keyed by employee number */
    private array $advisorRows = [];

    /** @var array  Store-level recap totals keyed by type (C/W/I) */
    private array $storeTotals = [];

    /** @var string[]  All advisor names encountered */
    private array $advisorNames = [];

    public function parse(string $rapText): void
    {
        $this->advisorRows = [];
        $this->storeTotals = [];
        $this->advisorNames = [];

        // Apply known name fixups before splitting
        $rapText = $this->applyNameFixups($rapText);

        $lines = explode("\n", $rapText);

        // ── Pass 1: RECAP TOTAL lines (store totals) ──────────────
        $recapLines = preg_grep(
            '/(RECAP TOTAL) ([A-Z]) ([0-9]+) ([0-9]+) ([0-9]+.?[0-9]+?) ([0-9]+.?[0-9]+?) /',
            $lines
        );

        foreach ($recapLines as $line) {
            $parts = explode(' ', $line);
            $type  = $parts[2] ?? '';

            $this->storeTotals[$type] = [
                'hoursPerRO'  => (float)($parts[6] ?? 0),
                'laborSales'  => (float)($parts[7] ?? 0),
            ];
        }

        // ── Pass 2: Per-advisor lines ─────────────────────────────
        $advisorLines = preg_grep(
            '/([0-9][0-9][0-9][0-9]?) ([A-Z]+\s?\-?[A-Z]+?) ([A-Z]) ([0-9]+) ([0-9].*) /',
            $lines
        );

        foreach ($advisorLines as $line) {
            $parts = explode(' ', $line);

            // Detect whether the third token is a type code or part of a two-word name
            if (in_array($parts[2] ?? '', ['C', 'W', 'I', 'ITIRT'], true)) {
                // Standard layout: [empNum, name, type, ROs, ...]
                $empNum    = $parts[0];
                $name      = $parts[1];
                $type      = $parts[2];
                $ro        = (int)($parts[3] ?? 0);
                $hrsSold   = (float)($parts[5] ?? 0);
                $hrsRO     = (float)($parts[6] ?? 0);
                $laborSale = (float)($parts[7] ?? 0);
                $lbrRO     = (float)($parts[8] ?? 0);
                $ptsSale   = (float)($parts[9] ?? 0);
                $totSales  = (float)($parts[13] ?? 0);
                $dollarsPerRO = (float)($parts[14] ?? 0);
                $elr       = (float)($parts[15] ?? 0);
            } else {
                // Two-word name: type code shifted one position right
                $empNum    = $parts[0];
                $name      = $parts[1]; // first word only; second word was absorbed into name fixup
                unset($parts[2]); // remove the non-type token
                $parts     = array_values($parts);
                $type      = $parts[2] ?? '';
                $ro        = (int)($parts[3] ?? 0);
                $hrsSold   = (float)($parts[5] ?? 0);
                $hrsRO     = (float)($parts[6] ?? 0);
                $laborSale = (float)($parts[7] ?? 0);
                $lbrRO     = (float)($parts[8] ?? 0);
                $ptsSale   = (float)($parts[9] ?? 0);
                $totSales  = (float)($parts[13] ?? 0);
                $dollarsPerRO = (float)($parts[14] ?? 0);
                $elr       = (float)($parts[15] ?? 0);
            }

            if (!in_array($type, ['C', 'W', 'I', 'ITIRT'], true)) {
                continue; // skip malformed lines
            }

            $this->advisorNames[] = $name;

            if (!isset($this->advisorRows[$empNum])) {
                $this->advisorRows[$empNum] = ['empNum' => $empNum, 'name' => $name];
            }

            $this->advisorRows[$empNum][$type] = [
                'ro'          => $ro,
                'hrsSold'     => $hrsSold,
                'hrsRO'       => $hrsRO,
                'laborSale'   => $laborSale,
                'lbrRO'       => $lbrRO,
                'ptsSale'     => $ptsSale,
                'totSales'    => $totSales,
                'dollarsPerRO'=> $dollarsPerRO,
                'elr'         => $elr,
            ];
        }
    }

    public function getAdvisorRows(): array
    {
        return $this->advisorRows;
    }

    public function getStoreTotals(): array
    {
        return $this->storeTotals;
    }

    /** Get store-level CP labor sales (for ELR denominator). */
    public function getStoreCpLaborSales(): float
    {
        return $this->storeTotals['C']['laborSales'] ?? 0.0;
    }

    /** Get store-level CP hours per RO (for store HRS/RO). */
    public function getStoreCpHoursPerRO(): float
    {
        return $this->storeTotals['C']['hoursPerRO'] ?? 0.0;
    }

    // ── Private helpers ───────────────────────────────────────────

    private function applyNameFixups(string $text): string
    {
        foreach (Config::NAME_REPLACEMENTS as $search => $replace) {
            $text = str_replace($search, $replace, $text);
        }
        return $text;
    }
}
