<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Prüft Darstellungen gegen die Parameter der SDK-Doku (presentations.json): nur bekannte Parameter,
 * passende Typen, Listen (OPTIONS, INTERVALS) vollständig und ohne weitere Felder (Vorgabe: SDK-Doku).
 */
final class PresentationSchema
{
    /**
     * Schema laut Doku.
     */
    public static function Known(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/presentations.json'), true);
    }

    /**
     * Felder einer Liste (OPTIONS, INTERVALS) für Darstellung und Variablentyp.
     */
    public static function ListFields(string $Guid, int $VariableType, string $List): array
    {
        return self::Known()[$Guid]['types'][(string) $VariableType][$List];
    }

    /**
     * Prüft eine Darstellung; Listen dürfen als Array oder als JSON-Text vorliegen.
     */
    public static function Check(TestCase $Test, string $Ident, int $VariableType, array $Presentation): void
    {
        $Known = self::Known();
        $Guid = $Presentation['PRESENTATION'];
        $Test->assertArrayHasKey($Guid, $Known, $Ident . ': unknown presentation');
        $Test->assertArrayHasKey((string) $VariableType, $Known[$Guid]['types'], $Ident . ': variable type not supported');
        $Parameters = $Known[$Guid]['common'] + $Known[$Guid]['types'][(string) $VariableType];
        foreach ($Presentation as $Parameter => $Value) {
            if ($Parameter === 'PRESENTATION') {
                continue;
            }
            $Test->assertArrayHasKey($Parameter, $Parameters, $Ident . ': unknown parameter ' . $Parameter);
            $Spec = $Parameters[$Parameter];
            if (!is_array($Spec)) {
                $Test->assertTrue(self::TypeMatches($Value, $Spec, $VariableType), $Ident . ': ' . $Parameter . ' must be ' . $Spec);
                continue;
            }
            $Entries = is_string($Value) ? json_decode($Value, true) : $Value;
            $Test->assertIsArray($Entries, $Ident . ': ' . $Parameter . ' is no list');
            foreach ($Entries as $Index => $Entry) {
                $Test->assertEqualsCanonicalizing(array_keys($Spec), array_keys($Entry), $Ident . ': fields of ' . $Parameter . '[' . $Index . ']');
                foreach ($Entry as $Field => $FieldValue) {
                    $Test->assertTrue(self::TypeMatches($FieldValue, $Spec[$Field] ?? '', $VariableType), $Ident . ': ' . $Parameter . '[' . $Index . '].' . $Field . ' must be ' . ($Spec[$Field] ?? '?'));
                }
            }
        }
    }

    /**
     * Typ eines Werts laut Schema; `value` richtet sich nach dem Variablentyp.
     */
    private static function TypeMatches(mixed $Value, string $Type, int $VariableType): bool
    {
        if ($Type === 'value') {
            $Type = ['bool', 'int', 'number', 'string'][$VariableType];
        }
        return match ($Type) {
            'string' => is_string($Value),
            'int'    => is_int($Value),
            'bool'   => is_bool($Value),
            'number' => is_int($Value) || is_float($Value),
            default  => false
        };
    }
}
