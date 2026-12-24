<?php

declare(strict_types=1);

namespace prtg;

/*
 * @addtogroup prtg
 * @{
 *
 * @package       PRTG
 * @file          PRTGPresentations.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       2.73
 *
 */
require_once __DIR__ . '/PRTGConstants.php';
require_once __DIR__ . '/PRTGChannelValue.php';

/**
 * Darstellungen aller Statusvariablen.
 *
 * Maßgeblich sind die Parameter der SDK-Doku (Darstellungen); jeder Eintrag in OPTIONS und INTERVALS
 * enthält alle Felder. Der Unit-Test prüft jede Definition gegen tests/presentations.json.
 * Texte übersetzt der Aufrufer über die übergebene Funktion (Translate der Instanz).
 */
final class Presentations
{
    public const ColorGray = 0x555555;
    public const ColorGreen = 0x00ff00;
    public const ColorYellow = 0x808000;
    public const ColorRed = 0xff0000;
    public const ColorBlue = 0x000090;

    /**
     * Zähler der Sensoren eines Gerätes: Ident => [Name, Farbe, Symbol, Position].
     */
    public const SensorCounters = [
        Variables::UpSens          => ['Sensors Up', self::ColorGreen, 'check', 1],
        Variables::WarnSens        => ['Sensors Warn', self::ColorYellow, 'Warning', 2],
        Variables::UnusualSens     => ['Sensors Unusual', self::ColorYellow, 'Warning', 3],
        Variables::UndefinedSens   => ['Sensors Undefined', self::ColorGray, 'question', 4],
        Variables::PartialDownSens => ['Sensors PartialDown', self::ColorRed, 'Warning', 5],
        Variables::DownSens        => ['Sensors Down', self::ColorRed, 'Warning', 6],
        Variables::DownAckSens     => ['Sensors Down Acknowledged', self::ColorRed, 'check', 7],
        Variables::PausedSens      => ['Sensors Paused', self::ColorBlue, 'Sleep', 8],
    ];

    /**
     * Zustände von PRTG: Wert => [Text, Symbol, Farbe].
     */
    private const States = [
        State::Unknown            => ['Unknown', 'question', self::ColorGray],
        State::Scanning           => ['Scanning', 'Information', self::ColorGray],
        State::Up                 => ['Up', 'check', self::ColorGreen],
        State::Warning            => ['Warning', 'Warning', self::ColorYellow],
        State::Down               => ['Down', 'Warning', self::ColorRed],
        State::NoProbe            => ['No Probe', 'Information', self::ColorGray],
        State::Paused             => ['Paused', 'Sleep', self::ColorBlue],
        State::PausedByDependency => ['Paused by Dependency', 'Sleep', self::ColorBlue],
        State::PausedBySchedule   => ['Paused by Schedule', 'Sleep', self::ColorBlue],
        State::Unusual            => ['Unusual', 'Warning', self::ColorYellow],
        State::NotLicensed        => ['Not Licensed', 'Sleep', self::ColorBlue],
        State::PausedUntil        => ['Paused Until', 'Sleep', self::ColorBlue],
        State::DownAcknowledged   => ['Down Acknowledged', 'check', self::ColorRed],
        State::DownPartial        => ['Down Partial', 'Warning', self::ColorRed],
    ];

    /**
     * Status (Integer): je Zustand ein Intervall mit Text, Symbol und Farbe.
     *
     * @param callable $Translate Übersetzungsfunktion
     * @return array Darstellung
     */
    public static function State(callable $Translate): array
    {
        $Intervals = [];
        foreach (self::States as $Value => [$Caption, $Icon, $Color]) {
            $Intervals[] = [
                'IntervalMinValue' => $Value,
                'IntervalMaxValue' => $Value,
                'ConstantActive'   => true,
                'ConstantValue'    => $Translate($Caption),
                'ConversionFactor' => 1,
                'PrefixActive'     => false,
                'PrefixValue'      => '',
                'SuffixActive'     => false,
                'SuffixValue'      => '',
                'DigitsActive'     => false,
                'DigitsValue'      => 0,
                'IconActive'       => true,
                'IconValue'        => $Icon,
                'ColorActive'      => true,
                'ColorValue'       => $Color
            ];
        }
        return [
            'ICON'             => '',
            'PRESENTATION'     => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'INTERVALS_ACTIVE' => true,
            'USAGE_TYPE'       => 0,
            'PERCENTAGE'       => false,
            'MIN'              => State::Unknown,
            'MAX'              => State::DownPartial,
            'INTERVALS'        => json_encode($Intervals)
        ];
    }

    /**
     * Lesbarer Status (String).
     *
     * @return array Darstellung
     */
    public static function ReadableState(): array
    {
        return self::Counter(-1, 'Information');
    }

    /**
     * Überwachung (Boolean, mit Aktion): Pause / Aktiv.
     *
     * @param callable $Translate Übersetzungsfunktion
     * @return array Darstellung
     */
    public static function Monitoring(callable $Translate): array
    {
        return [
            'ICON'         => '',
            'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
            'OPTIONS'      => json_encode([
                self::Option(false, $Translate('Pause'), 'pause', self::ColorBlue),
                self::Option(true, $Translate('Active'), 'play', self::ColorGreen)
            ])
        ];
    }

    /**
     * Alarmsteuerung (Integer, mit Aktion): Alarm bestätigen.
     *
     * @param callable $Translate Übersetzungsfunktion
     * @return array Darstellung
     */
    public static function AlarmControl(callable $Translate): array
    {
        return [
            'ICON'         => 'Gear',
            'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
            'OPTIONS'      => json_encode([
                self::Option(0, $Translate('Acknowledge alarm'), '', self::ColorGray)
            ])
        ];
    }

    /**
     * Einfache Wertanzeige mit Farbe und Symbol (Zähler der Sensoren, lesbarer Status).
     *
     * @param int    $Color Farbe, -1 = keine
     * @param string $Icon  Symbol
     * @return array Darstellung
     */
    public static function Counter(int $Color, string $Icon): array
    {
        return [
            'COLOR'        => $Color,
            'ICON'         => $Icon,
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION
        ];
    }

    /**
     * Darstellung und Variablentyp für den Wert eines Kanals.
     *
     * @param string   $Kind      Art des Wertes (ChannelValue::Kind*)
     * @param string   $Unit      Erkannte Einheit (nur für ChannelValue::KindNumeric)
     * @param callable $Translate Übersetzungsfunktion
     * @return array 'Presentation' (leer = Standard von Symcon) und 'VarType'
     */
    public static function Channel(string $Kind, string $Unit, callable $Translate): array
    {
        return match ($Kind) {
            ChannelValue::KindDuration => [
                'Presentation' => [
                    'COUNTDOWN_TYPE' => 0,
                    'FORMAT'         => 2,
                    'PRESENTATION'   => VARIABLE_PRESENTATION_DURATION,
                ],
                'VarType'      => VARIABLETYPE_INTEGER
            ],
            ChannelValue::KindMilliseconds => self::Value(VARIABLETYPE_FLOAT, 'binary', ' ms', 2),
            ChannelValue::KindCount        => self::Value(VARIABLETYPE_INTEGER, 'sigma', ' #', 0),
            ChannelValue::KindBytes        => self::Value(VARIABLETYPE_FLOAT, '', ' MB', 2, [
                'INTERVALS_ACTIVE' => true,
                'INTERVALS'        => json_encode([
                    self::Interval(0, 1024, 1, ' Byte', 0),
                    self::Interval(1024, 1024 * 1024, 1024, ' KB', 2),
                    self::Interval(1024 * 1024, 1024 * 1024 * 1024, 1024 * 1024, ' MB', 2),
                    self::Interval(1024 * 1024 * 1024, PHP_FLOAT_MAX, 1024 * 1024 * 1024, ' GB', 2),
                ])
            ]),
            ChannelValue::KindPercent => self::Value(VARIABLETYPE_FLOAT, 'Intensity', ' %', 2, [
                'PERCENTAGE'       => true,
                'MIN'              => 0,
                'MAX'              => 100,
                'INTERVALS_ACTIVE' => false
            ]),
            // Rohwert in Byte/s: 125 Byte/s = 1 kbit/s, 125000 Byte/s = 1 Mbit/s
            ChannelValue::KindBandwidth => self::Value(VARIABLETYPE_FLOAT, '', ' kbit/Sek.', 2, [
                'INTERVALS_ACTIVE' => true,
                'INTERVALS'        => json_encode([
                    self::Interval(0, 125000, 125, ' kbit/Sek.', 0),
                    self::Interval(125000, PHP_FLOAT_MAX, 125000, ' Mbit/Sek.', 2),
                ])
            ]),
            ChannelValue::KindCountPerSecond => self::Value(VARIABLETYPE_INTEGER, 'sigma', $Translate(' Items/sec'), 0),
            ChannelValue::KindCountPerMinute => self::Value(VARIABLETYPE_INTEGER, 'sigma', $Translate(' Items/min'), 0),
            ChannelValue::KindItems          => self::Value(VARIABLETYPE_INTEGER, 'sigma', $Translate(' Items'), 0),
            ChannelValue::KindNumeric        => self::Value(VARIABLETYPE_FLOAT, '', ' ' . $Unit, 2),
            default                          => [
                'Presentation' => [],
                'VarType'      => VARIABLETYPE_STRING
            ]
        };
    }

    /**
     * Alle festen Darstellungen und die aller Kanalarten für den Unit-Test.
     *
     * @param callable $Translate Übersetzungsfunktion
     * @return array Liste aus [Bezeichnung, Variablentyp, Darstellung]
     */
    public static function All(callable $Translate): array
    {
        $All = [
            [Variables::State, VARIABLETYPE_INTEGER, self::State($Translate)],
            [Variables::ReadableState, VARIABLETYPE_STRING, self::ReadableState()],
            [Variables::ActionButton, VARIABLETYPE_BOOLEAN, self::Monitoring($Translate)],
            [Variables::AckButton, VARIABLETYPE_INTEGER, self::AlarmControl($Translate)],
            [Variables::TotalSens, VARIABLETYPE_INTEGER, self::Counter(-1, 'sigma')],
        ];
        foreach (self::SensorCounters as $Ident => [, $Color, $Icon]) {
            $All[] = [$Ident, VARIABLETYPE_INTEGER, self::Counter($Color, $Icon)];
        }
        foreach ((new \ReflectionClass(ChannelValue::class))->getConstants() as $Name => $Kind) {
            if (str_starts_with($Name, 'Kind')) {
                $Channel = self::Channel($Kind, 'V', $Translate);
                $All[] = ['Channel ' . $Kind, $Channel['VarType'], $Channel['Presentation']];
            }
        }
        return $All;
    }

    /**
     * Wertanzeige eines Kanals.
     *
     * @param int    $VarType Variablentyp
     * @param string $Icon    Symbol
     * @param string $Suffix  Suffix
     * @param int    $Digits  Nachkommastellen
     * @param array  $Extra   Weitere bzw. abweichende Parameter
     * @return array 'Presentation' und 'VarType'
     */
    private static function Value(int $VarType, string $Icon, string $Suffix, int $Digits, array $Extra = []): array
    {
        return [
            'Presentation' => $Extra + [
                'COLOR'        => -1,
                'ICON'         => $Icon,
                'SUFFIX'       => $Suffix,
                'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                'USAGE_TYPE'   => 0,
                'PERCENTAGE'   => false,
                'DIGITS'       => $Digits,
            ],
            'VarType'      => $VarType
        ];
    }

    /**
     * Eine Option der Aufzählung.
     *
     * @param bool|int $Value   Wert
     * @param string   $Caption Beschriftung
     * @param string   $Icon    Symbol, leer = keines
     * @param int      $Color   Farbe
     * @return array Option
     */
    private static function Option(bool|int $Value, string $Caption, string $Icon, int $Color): array
    {
        return [
            'Value'      => $Value,
            'Caption'    => $Caption,
            'IconActive' => $Icon != '',
            'IconValue'  => $Icon,
            'Color'      => $Color
        ];
    }

    /**
     * Ein Intervall der Wertanzeige mit Umrechnungsfaktor, Suffix und Nachkommastellen.
     *
     * @param int|float $Min    Untere Grenze
     * @param int|float $Max    Obere Grenze
     * @param int|float $Factor Umrechnungsfaktor (der Wert wird durch ihn geteilt)
     * @param string    $Suffix Suffix
     * @param int       $Digits Nachkommastellen
     * @return array Intervall
     */
    private static function Interval(int|float $Min, int|float $Max, int|float $Factor, string $Suffix, int $Digits): array
    {
        return [
            'IntervalMinValue' => $Min,
            'IntervalMaxValue' => $Max,
            'ConstantActive'   => false,
            'ConstantValue'    => '',
            'ConversionFactor' => $Factor,
            'PrefixActive'     => false,
            'PrefixValue'      => '',
            'SuffixActive'     => true,
            'SuffixValue'      => $Suffix,
            'DigitsActive'     => true,
            'DigitsValue'      => $Digits,
            'IconActive'       => false,
            'IconValue'        => '',
            'ColorActive'      => false,
            'ColorValue'       => -1
        ];
    }
}

/* @} */
