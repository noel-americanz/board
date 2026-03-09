<?php

declare(strict_types=1);

/**
 * Exports the board totals array to an XML file.
 */
final class XmlExporter
{
    public static function export(array $boardTotals, string $outputPath): void
    {
        $xml = new SimpleXMLElement('<DealershipBoard/>');
        $xml->addChild('Date', date('Y-m-d'));
        $xml->addChild('Dealership', 'Joe Myers Toyota');

        foreach ($boardTotals as $advisorId => $stats) {
            if (!is_array($stats)) {
                continue;
            }

            $advisor = $xml->addChild('Advisor');
            $advisor->addAttribute('id', (string)$advisorId);

            foreach ($stats as $key => $value) {
                if (is_array($value)) {
                    continue; // skip nested arrays
                }
                $advisor->addChild(
                    preg_replace('/[^a-zA-Z0-9_]/', '_', (string)$key),
                    htmlspecialchars((string)$value)
                );
            }
        }

        $xml->asXML($outputPath);
    }
}
