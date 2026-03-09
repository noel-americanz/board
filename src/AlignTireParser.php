<?php
declare(strict_types=1);

/**
 * Parses the ALIGNTIRES text field to count alignments and tires per advisor.
 * Op-codes are passed in per-dealer rather than read from Config.
 */
final class AlignTireParser
{
    /**
     * Extract alignment count for a given employee number.
     *
     * @param string $text      Raw ALIGNTIRES paste
     * @param int|string $empNum  Advisor employee number
     * @param string $opCode    Alignment op-code (e.g. '4WA')
     */
    public static function getAlignments(string $text, int|string $empNum, string $opCode = '4WA'): int
    {
        $empNum  = (string)$empNum;
        $opCode  = preg_quote(strtoupper(trim($opCode)), '/');
        preg_match_all("/({$opCode}) [\d]+ [\d]+ [\w]+ {$empNum} [\w]+ ([\w]+)/", $text, $matches);
        return count($matches[0] ?? []);
    }

    /**
     * Extract tire count for a given employee number.
     * Counts each op-code match weighted by its tire quantity.
     *
     * @param string $text       Raw ALIGNTIRES paste
     * @param int|string $empNum  Advisor employee number
     * @param array $opCodes     ['MB1' => 1, 'MB2' => 2, ...] from OpCodesRepository
     */
    public static function getTires(string $text, int|string $empNum, array $opCodes = []): int
    {
        $empNum  = (string)$empNum;
        $total   = 0;

        // Fall back to Config defaults if nothing passed
        if (empty($opCodes)) {
            $opCodes = Config::TIRE_OPCODES;
        }

        foreach ($opCodes as $code => $multiplier) {
            $code = preg_quote(strtoupper(trim((string)$code)), '/');
            preg_match_all("/{$code} .*{$empNum} /", $text, $matches);
            $total += count($matches[0] ?? []) * (int)$multiplier;
        }

        return $total;
    }

    /**
     * Get both alignments and tires for an advisor in one call.
     *
     * @param string     $text        Raw ALIGNTIRES paste
     * @param int|string $empNum      Advisor employee number
     * @param string     $alignOpCode Alignment op-code
     * @param array      $tireOpcodes Tire op-codes map
     * @return array{alignments: int, tires: int}
     */
    public static function getBoth(
        string $text,
        int|string $empNum,
        string $alignOpCode = '4WA',
        array $tireOpcodes = []
    ): array {
        return [
            'alignments' => self::getAlignments($text, $empNum, $alignOpCode),
            'tires'      => self::getTires($text, $empNum, $tireOpcodes),
        ];
    }
}
