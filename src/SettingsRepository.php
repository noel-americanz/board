<?php
declare(strict_types=1);

final class SettingsRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    // ── Board minimums ────────────────────────────────────────────

    public function getBoardSettings(int $dealerId): array
    {
        $row = $this->db->fetchOne(
            'SELECT * FROM `Board` WHERE `dealer_id` = ?',
            [$dealerId]
        );

        if (!$row) {
            return $this->defaultSettings();
        }

        return [
            'roTrackMin' => (float)($row['RO_TRACK'] ?? 0),
            'elrMin'     => (float)($row['ELR']      ?? 0),
            'alignMin'   => (int)  ($row['ALIGN']    ?? 0),
            'hrsRoMin'   => (float)($row['HRSRO']    ?? 0),
            'zakMin'     => (float)($row['ZAK']       ?? 0),
            'cxiMin'     => (float)($row['CXI']       ?? 0),
            'tiresMin'   => (int)  ($row['TIRES']     ?? 0),
            'holidays'   => $this->parseHolidaysCsv($row['HOLIDAYS'] ?? ''),
        ];
    }

    public function saveBoardSettings(int $dealerId, array $post): void
    {
        $holidayCsv = implode(',', (array)($post['holidays'] ?? []));

        $existing = $this->db->fetchOne(
            'SELECT id FROM `Board` WHERE `dealer_id` = ?',
            [$dealerId]
        );

        if ($existing) {
            $this->db->execute(
                'UPDATE `Board` SET
                    `RO_TRACK` = ?, `TIRES` = ?, `CXI`  = ?, `HRSRO`  = ?,
                    `ZAK`      = ?, `ELR`   = ?, `ALIGN`= ?, `HOLIDAYS`= ?
                 WHERE `dealer_id` = ?',
                [
                    $post['RO_TRACK'] ?? 0, $post['TIRES']   ?? 0,
                    $post['CXIMIN']   ?? 0, $post['HRSRO']   ?? 0,
                    $post['ZAK_MIN']  ?? 0, $post['ELR']     ?? 0,
                    $post['ALIGN']    ?? 0, $holidayCsv,
                    $dealerId,
                ]
            );
        } else {
            $this->db->execute(
                'INSERT INTO `Board` (`dealer_id`, `RO_TRACK`, `TIRES`, `CXI`, `HRSRO`, `ZAK`, `ELR`, `ALIGN`, `HOLIDAYS`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $dealerId,
                    $post['RO_TRACK'] ?? 0, $post['TIRES']  ?? 0,
                    $post['CXIMIN']   ?? 0, $post['HRSRO']  ?? 0,
                    $post['ZAK_MIN']  ?? 0, $post['ELR']    ?? 0,
                    $post['ALIGN']    ?? 0, $holidayCsv,
                ]
            );
        }
    }

    // ── Email list ────────────────────────────────────────────────

    public function getEmailList(int $dealerId): string
    {
        $row = $this->db->fetchOne(
            'SELECT `EMAILS` FROM `Emails` WHERE `dealer_id` = ?',
            [$dealerId]
        );
        return $row['EMAILS'] ?? '';
    }

    public function saveEmailList(int $dealerId, string $emails): void
    {
        $existing = $this->db->fetchOne(
            'SELECT id FROM `Emails` WHERE `dealer_id` = ?',
            [$dealerId]
        );
        if ($existing) {
            $this->db->execute(
                'UPDATE `Emails` SET `EMAILS` = ? WHERE `dealer_id` = ?',
                [$emails, $dealerId]
            );
        } else {
            $this->db->execute(
                'INSERT INTO `Emails` (`dealer_id`, `EMAILS`) VALUES (?, ?)',
                [$dealerId, $emails]
            );
        }
    }

    // ── HTML cache ────────────────────────────────────────────────

    public function getHtmlCache(int $dealerId): array
    {
        $row = $this->db->fetchOne(
            'SELECT * FROM `HTML` WHERE `dealer_id` = ?',
            [$dealerId]
        );
        if (!$row) {
            return ['table' => '', 'header' => '', 'display_token' => ''];
        }
        return [
            'table'         => base64_decode($row['TABLE_HTML']  ?? ''),
            'header'        => base64_decode($row['HEADER_HTML'] ?? ''),
            'display_token' => $row['display_token'] ?? '',
        ];
    }

    public function getHtmlCacheByToken(string $token): array
    {
        $row = $this->db->fetchOne(
            'SELECT * FROM `HTML` WHERE `display_token` = ?',
            [$token]
        );
        if (!$row) {
            return ['table' => '', 'header' => ''];
        }
        return [
            'table'  => base64_decode($row['TABLE_HTML']  ?? ''),
            'header' => base64_decode($row['HEADER_HTML'] ?? ''),
        ];
    }

    public function saveHtmlCache(int $dealerId, string $tableHtml, string $headerHtml, string $fontColor): void
    {
        $existing = $this->db->fetchOne(
            'SELECT id FROM `HTML` WHERE `dealer_id` = ?',
            [$dealerId]
        );
        if ($existing) {
            $this->db->execute(
                'UPDATE `HTML` SET
                    `TABLE_HTML`  = ?,
                    `HEADER_HTML` = ?,
                    `FONTCOLOR`   = ?,
                    `updated_at`  = NOW()
                 WHERE `dealer_id` = ?',
                [base64_encode($tableHtml), base64_encode($headerHtml), $fontColor, $dealerId]
            );
        } else {
            $token = Auth::generateToken(16);
            $this->db->execute(
                'INSERT INTO `HTML` (`dealer_id`, `display_token`, `TABLE_HTML`, `HEADER_HTML`, `FONTCOLOR`, `updated_at`)
                 VALUES (?, ?, ?, ?, ?, NOW())',
                [$dealerId, $token, base64_encode($tableHtml), base64_encode($headerHtml), $fontColor]
            );
        }
    }

    // ── Private helpers ───────────────────────────────────────────

    private function parseHolidaysCsv(string $csv): array
    {
        $named = [
            'new_years','fourth_july','labor_day','thanksgiving','christmas',
            'mlk','mlk_day','presidents','presidents_day','memorial_day',
            'juneteenth','columbus_day','veterans_day',
        ];

        $holidays = [];
        foreach (array_filter(array_map('trim', explode(',', strtolower($csv)))) as $p) {
            if (in_array($p, $named, true)) {
                $holidays[] = $p;
            } elseif (str_contains($p, '-01-01'))    $holidays[] = 'new_years';
            elseif (str_contains($p, '-07-04'))      $holidays[] = 'fourth_july';
            elseif (str_contains($p, '-12-25'))      $holidays[] = 'christmas';
            elseif (str_contains($p, '-11-'))        $holidays[] = 'thanksgiving';
            elseif (str_contains($p, '-09-'))        $holidays[] = 'labor_day';
        }

        return array_unique($holidays);
    }

    private function defaultSettings(): array
    {
        return [
            'roTrackMin' => 0, 'elrMin'   => 0, 'alignMin' => 0,
            'hrsRoMin'   => 0, 'zakMin'   => 0, 'cxiMin'   => 0,
            'tiresMin'   => 0, 'holidays' => [],
        ];
    }
}
