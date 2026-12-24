<?php

declare(strict_types=1);

namespace prtg;

/*
 * @addtogroup prtg
 * @{
 *
 * @package       PRTG
 * @file          PRTGChannelValue.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       2.71
 *
 */

/**
 * Erkennt Einheit und Wert eines Kanals aus der PRTG-API (table.json, content=channels).
 * Ohne Abhängigkeit zu Symcon, damit die Erkennung per Unit-Test geprüft werden kann.
 *
 * Belege (siehe STATUS.md, „Belege zu Einheiten und Rohwerten“):
 * - Bandbreite: lastvalue_raw in Byte/s, Volumen in Byte (1024-basiert).
 * - Ältere PRTG-Versionen liefern lastvalue_raw teilweise im internen Format
 *   „ganzzahliger Teil × 10 + Nachkommaanteil“ (93.4 % → 930.4), aktuelle Versionen den echten Wert.
 * - Kanäle mit Skalierung (z.B. SNMP-Sensoren einer USV) liefern lastvalue_raw ganzzahlig und unskaliert
 *   (24,3 °C → 243; Dauer in 1/100 s: 1 Std. 18 Min. → 468000).
 *   Welches Format vorliegt, wird über den Vergleich mit dem Anzeigewert entschieden.
 */
class ChannelValue
{
    public const KindDuration = 'Duration';
    public const KindMilliseconds = 'Milliseconds';
    public const KindCount = 'Count';
    public const KindBytes = 'Bytes';
    public const KindPercent = 'Percent';
    public const KindBandwidth = 'Bandwidth';
    public const KindCountPerSecond = 'CountPerSecond';
    public const KindCountPerMinute = 'CountPerMinute';
    public const KindItems = 'Items';
    public const KindNumeric = 'Numeric';
    public const KindText = 'Text';

    /** @var array<string, string> Einheit im Anzeigewert => Art des Wertes (deutsch und englisch) */
    private const Units = [
        'Tg.'       => self::KindDuration,
        'Std.'      => self::KindDuration,
        'Min.'      => self::KindDuration,
        'Sek.'      => self::KindDuration,
        'ms'        => self::KindMilliseconds,
        'msec'      => self::KindMilliseconds,
        '#'         => self::KindCount,
        'kByte'     => self::KindBytes,
        'KByte'     => self::KindBytes,
        'MByte'     => self::KindBytes,
        'GByte'     => self::KindBytes,
        'kb'        => self::KindBytes,
        'KB'        => self::KindBytes,
        'MB'        => self::KindBytes,
        'GB'        => self::KindBytes,
        '%'         => self::KindPercent,
        'kbit/Sek.' => self::KindBandwidth,
        'Mbit/Sek.' => self::KindBandwidth,
        'kbit/s'    => self::KindBandwidth,
        'Mbit/s'    => self::KindBandwidth,
        '#/Sek.'    => self::KindCountPerSecond,
        'Msg/s'     => self::KindCountPerSecond,
        'Nachr./s'  => self::KindCountPerSecond,
        '#/Min.'    => self::KindCountPerMinute,
        'Items'     => self::KindItems
    ];

    /**
     * @var array<string, int> Faktor von der Zahl im Anzeigewert zum Rohwert, wenn er nicht 1 ist.
     * Volumen: Rohwert in Byte (1024-basiert). Bandbreite: Rohwert in Byte/s (1 kbit/s = 125 Byte/s).
     */
    private const DisplayFactors = [
        'kByte'     => 1024,
        'KByte'     => 1024,
        'kb'        => 1024,
        'KB'        => 1024,
        'MByte'     => 1048576,
        'MB'        => 1048576,
        'GByte'     => 1073741824,
        'GB'        => 1073741824,
        'kbit/Sek.' => 125,
        'kbit/s'    => 125,
        'Mbit/Sek.' => 125000,
        'Mbit/s'    => 125000
    ];

    /** @var array<string, int> Sekunden je Einheit einer Dauer */
    private const DurationSeconds = [
        'Tg.'  => 86400,
        'Std.' => 3600,
        'Min.' => 60,
        'Sek.' => 1
    ];

    /** @var int[] Mögliche Skalierungen eines ganzzahligen Rohwertes */
    private const RawDivisors = [10, 100];

    /** @var int Skalierung einer Dauer in 1/100 s (SNMP TimeTicks) */
    private const TimeTicksDivisor = 100;

    /** @var string Zahl im Anzeigewert, unabhängig von der Schreibweise */
    private const NumberPattern = '/^-?[0-9][0-9.,]*$/';

    /** @var string[] Anzeigewerte ohne Daten */
    private const NoData = ['Keine Daten', 'No data'];

    /**
     * Wertet einen Kanal aus.
     *
     * @param string           $LastValue Anzeigewert (lastvalue), z.B. "9.22 kbit/s"
     * @param string|int|float $Raw       Rohwert (lastvalue_raw)
     *
     * @return array{Kind: string, Unit: string, Value: string|int|float, HasUnit: bool}|null null, wenn der Kanal keine Daten liefert
     */
    public static function Parse(string $LastValue, string|int|float $Raw): ?array
    {
        $LastValue = trim($LastValue);
        if (in_array($LastValue, self::NoData, true) || in_array($Raw, self::NoData, true)) {
            return null;
        }
        if (($LastValue === '') && ($Raw === '')) {
            return null;
        }
        $Tokens = preg_split('/\s+/', $LastValue);
        if (in_array($Tokens[0], ['<', '>'], true)) {
            array_shift($Tokens);
        }
        if ((count($Tokens) > 1) && (end($Tokens) === 'Delay')) {
            array_pop($Tokens);
        }
        $HasUnit = count($Tokens) > 1;
        $Unit = $HasUnit ? (string) end($Tokens) : '';
        $Kind = self::Units[$Unit] ?? null;
        if ($Kind === null) {
            // Unbekannte Einheit: Zahlenwert mit Einheit als Suffix, sonst Text.
            $Kind = ($HasUnit && is_numeric($Raw) && (preg_match(self::NumberPattern, $Tokens[0]) === 1)) ? self::KindNumeric : self::KindText;
        }
        if (($Kind !== self::KindText) && !is_numeric($Raw)) {
            $Kind = self::KindText;
        }
        if ($Kind === self::KindText) {
            // Das letzte Wort eines Textes (z.B. „Good (2048)“) ist keine Einheit.
            return ['Kind' => $Kind, 'Unit' => '', 'Value' => $LastValue, 'HasUnit' => $HasUnit];
        }
        $Value = (float) $Raw;
        if ($Kind === self::KindDuration) {
            $Value = self::SelectRawDuration($Value, $Tokens);
        } else {
            $Value = self::SelectRawValue($Value, $Tokens[0], self::DisplayFactors[$Unit] ?? 1);
        }
        $Value = match ($Kind) {
            self::KindDuration, self::KindCount, self::KindCountPerSecond, self::KindCountPerMinute, self::KindItems => (int) round($Value),
            default                                                                                                  => $Value
        };
        return ['Kind' => $Kind, 'Unit' => $Unit, 'Value' => $Value, 'HasUnit' => $HasUnit];
    }

    /**
     * Faktor von der Zahl im Anzeigewert zum Wert in der Grundeinheit (z.B. 1048576 bei MByte).
     *
     * @param string $Unit Einheit aus dem Anzeigewert
     *
     * @return int Faktor, 1 ohne Umrechnung
     */
    public static function GetDisplayFactor(string $Unit): int
    {
        return self::DisplayFactors[$Unit] ?? 1;
    }

    /**
     * Wandelt einen Rohwert im internen PRTG-Format („ganzzahliger Teil × 10 + Nachkommaanteil“) um.
     *
     * @param float $Raw Rohwert im internen Format, z.B. 930.4
     *
     * @return float Wert, z.B. 93.4
     */
    public static function DecodeInternal(float $Raw): float
    {
        $Whole = floor($Raw);
        return floor($Whole / 10) + ($Raw - $Whole);
    }

    /**
     * Wählt aus dem Rohwert und seinen möglichen Umrechnungen den Wert, der zur Zahl im Anzeigewert passt.
     *
     * Rohwerte mit Nachkommaanteil können im internen Format vorliegen, ganzzahlige können skaliert sein.
     * Ein skalierter Wert gilt nur, wenn er im Rahmen der angezeigten Stellen zur Anzeige passt.
     *
     * @param float  $Raw     Rohwert
     * @param string $Display Zahl aus dem Anzeigewert, z.B. "6,522" oder "93.4"
     * @param int    $Factor  Faktor von der Zahl im Anzeigewert zum Rohwert (z.B. 1048576 bei MByte)
     *
     * @return float Passender Wert; bei Gleichstand oder ohne lesbare Zahl der Rohwert
     */
    private static function SelectRawValue(float $Raw, string $Display, int $Factor): float
    {
        $Numbers = self::ParseDisplayNumbers($Display);
        // Ohne Zahl oder bei einem auf 0 gerundeten Anzeigewert ist kein Vergleich möglich.
        if (($Numbers === []) || (max(array_map(fn (array $Number): float => abs($Number['Value']), $Numbers)) == 0)) {
            return $Raw;
        }
        $IsScaled = floor($Raw) == $Raw;
        $Candidates = $IsScaled
            ? array_map(fn (int $Divisor): float => $Raw / $Divisor, self::RawDivisors)
            : [self::DecodeInternal($Raw)];
        $Result = $Raw;
        $BestDiff = min(array_map(fn (array $Number): float => abs($Number['Value'] * $Factor - $Raw), $Numbers));
        foreach ($Candidates as $Candidate) {
            foreach ($Numbers as $Number) {
                $Diff = abs($Number['Value'] * $Factor - $Candidate);
                if ($IsScaled && ($Diff > $Number['Step'] * $Factor)) {
                    continue;
                }
                if ($Diff < $BestDiff) {
                    $BestDiff = $Diff;
                    $Result = $Candidate;
                }
            }
        }
        return $Result;
    }

    /**
     * Wählt bei einer Dauer zwischen Rohwert in Sekunden und Rohwert in 1/100 s den, der zur Anzeige passt.
     *
     * @param float    $Raw    Rohwert
     * @param string[] $Tokens Anzeigewert, abwechselnd Zahl und Einheit, z.B. ['1', 'Std.', '18', 'Min.']
     *
     * @return float Dauer in Sekunden; ist die Anzeige nicht lesbar, der Rohwert
     */
    private static function SelectRawDuration(float $Raw, array $Tokens): float
    {
        if (count($Tokens) % 2 !== 0) {
            return $Raw;
        }
        $Seconds = 0;
        $Step = 0;
        foreach (array_chunk($Tokens, 2) as [$Number, $Unit]) {
            if (!ctype_digit($Number) || !array_key_exists($Unit, self::DurationSeconds)) {
                return $Raw;
            }
            $Step = self::DurationSeconds[$Unit];
            $Seconds += (int) $Number * $Step;
        }
        $Scaled = $Raw / self::TimeTicksDivisor;
        $DiffScaled = abs($Seconds - $Scaled);
        // Die Anzeige ist auf die kleinste angezeigte Einheit gekürzt.
        return (($DiffScaled <= $Step) && ($DiffScaled < abs($Seconds - $Raw))) ? $Scaled : $Raw;
    }

    /**
     * Liest die Zahl eines Anzeigewertes in beiden Schreibweisen (englisch und deutsch),
     * da das Tausender- und Dezimaltrennzeichen von der Sprache in PRTG abhängt.
     * Ein Tausendertrennzeichen gilt nur vor Gruppen aus genau drei Ziffern („24,3“ ist nicht 243).
     *
     * @param string $Display Zahl aus dem Anzeigewert
     *
     * @return array<int, array{Value: float, Step: float}> Mögliche Werte mit dem Wert der letzten angezeigten Stelle (leer, wenn keine Zahl)
     */
    private static function ParseDisplayNumbers(string $Display): array
    {
        $Numbers = [];
        foreach ([[',', '.'], ['.', ',']] as [$Thousands, $Decimal]) {
            $Pattern = sprintf('/^-?(?:[0-9]+|[1-9][0-9]{0,2}(?:\%s[0-9]{3})+)(?:\%s([0-9]+))?$/', $Thousands, $Decimal);
            if (preg_match($Pattern, $Display, $Matches)) {
                $Numbers[] = [
                    'Value' => (float) str_replace([$Thousands, $Decimal], ['', '.'], $Display),
                    'Step'  => 10 ** -strlen($Matches[1] ?? '')
                ];
            }
        }
        return $Numbers;
    }
}

/* @} */
