<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/../libs/PRTGHistory.php';

use PHPUnit\Framework\TestCase;
use prtg\History;

/**
 * Tests der Sensor-Kachel: Auswertung der Verlaufsdaten von PRTG, Daten der Kachel und Regeln für HTML-Kacheln.
 * Die Verlaufsdaten entsprechen api/historicdata.json von PRTG 26.4.126 (USV, 24.12.2026).
 */
class PRTGTileTest extends TestCase
{
    private const SensorID = '{A37FD212-2E5B-4B65-83F2-956CB5BBB2FA}';

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/CoreStubs/library.json');
        parent::setUp();
    }

    public function testQueryLimitsRows(): void
    {
        $Now = mktime(12, 0, 0, 12, 24, 2026);
        $Query = History::GetQuery(3977, '2d', $Now);
        $this->assertSame(['id' => 3977, 'avg' => 300, 'sdate' => '2026-12-22-12-00-00', 'edate' => '2026-12-24-12-00-00', 'usecaption' => 1], $Query);
        foreach (History::Ranges as $Key => $Range) {
            if ($Range['Average'] > 0) {
                // Mit Mittelung bleibt die Antwort unter der Obergrenze, Rohdaten gibt es nur für den kürzesten Zeitraum.
                $this->assertLessThanOrEqual(History::MaxRows, $Range['Seconds'] / $Range['Average'], $Key);
            } else {
                $this->assertSame(History::DefaultRange, $Key);
            }
        }
    }

    public function testCacheSeconds(): void
    {
        $this->assertSame(60, History::GetCacheSeconds('2h', 60));
        $this->assertSame(30, History::GetCacheSeconds('2h', 10));
        $this->assertSame(600, History::GetCacheSeconds('2d', 600));
        $this->assertSame(300, History::GetCacheSeconds('2d', 60));
        $this->assertSame(3600, History::GetCacheSeconds('30d', 60));
        $this->assertSame(3600, History::GetCacheSeconds('365d', 60));
    }

    public function testParseTime(): void
    {
        $Expected = mktime(10, 13, 6, 12, 24, 2026);
        $this->assertSame($Expected, History::ParseTime('24.12.2026 10:13:06'));
        $this->assertSame($Expected, History::ParseTime('12/24/2026 10:13:06 AM'));
        $this->assertSame($Expected, History::ParseTime('2026-12-24 10:13:06'));
        // Gemittelte Daten: Zeitspanne, es gilt der Beginn.
        $this->assertSame(mktime(10, 0, 0, 12, 24, 2026), History::ParseTime('24.12.2026 10:00:00 - 11:00:00'));
        $this->assertNull(History::ParseTime('Summen'));
        $this->assertNull(History::ParseTime(''));
    }

    public function testDecode(): void
    {
        $Result = ['histdata' => [
            ['datetime' => '24.12.2026 10:12:06', 'Battery Temperature' => 238.0, 'Output Load' => 208, 'Downtime' => '', 'coverage' => '100 %'],
            ['datetime' => '24.12.2026 10:13:06', 'Battery Temperature' => '', 'Output Load' => 210, 'Downtime' => '', 'coverage' => '0 %'],
            ['datetime' => 'unbekannt', 'Battery Temperature' => 240, 'Output Load' => 0, 'Downtime' => '', 'coverage' => '100 %'],
        ]];
        $Channels = [
            'Battery Temperature' => ['Id' => 2, 'Factor' => 0.1],
            'Output Load'         => ['Id' => 6, 'Factor' => 0.1],
            'Downtime'            => ['Id' => -4, 'Factor' => 1.0],
            'Fehlt'               => ['Id' => 9, 'Factor' => 1.0],
        ];
        $Start = mktime(9, 0, 0, 12, 24, 2026);
        $End = mktime(11, 0, 0, 12, 24, 2026);
        $History = History::Decode($Result, $Channels, $Start, $End);
        $this->assertSame([mktime(10, 12, 6, 12, 24, 2026), mktime(10, 13, 6, 12, 24, 2026), $End], $History['Time']);
        // Skalierte Kanäle wie beim Live-Wert (A16), Lücken bleiben null, Kanäle ohne Werte entfallen.
        $this->assertSame([2 => [23.8, null, 24.0], 6 => [20.8, 21.0, 0.0]], $History['Values']);
        $this->assertSame(['Time' => [], 'Values' => []], History::Decode([], $Channels, $Start, $End));
    }

    public function testDecodeLimitsRows(): void
    {
        $Rows = [];
        for ($i = 0; $i < 2000; $i++) {
            $Rows[] = ['datetime' => '', 'A' => $i];
        }
        $History = History::Decode(['histdata' => $Rows], ['A' => ['Id' => 0, 'Factor' => 1.0]], 0, 2000);
        $this->assertCount(History::MaxRows, $History['Time']);
        $this->assertCount(History::MaxRows, $History['Values'][0]);
        $this->assertSame(1999.0, end($History['Values'][0]));
    }

    public function testParsePrimaryChannel(): void
    {
        $this->assertSame(2, History::ParsePrimaryChannel('<?xml version="1.0" encoding="UTF-8"?><prtg><version>26.4.126.1836+</version><result>2</result></prtg>'));
        $this->assertSame(-1, History::ParsePrimaryChannel('<prtg><result>-1</result></prtg>'));
        $this->assertNull(History::ParsePrimaryChannel('<prtg><result>(Property not found)</result></prtg>'));
        $this->assertNull(History::ParsePrimaryChannel(''));
    }

    /**
     * Die Kachel erhält Zustand, Bedienung und Kanäle; Graphen gibt es nur für Kanäle mit Zahlenwert.
     */
    public function testTileData(): void
    {
        $Sensor = $this->createSensor();
        $Data = (new ReflectionMethod($Sensor, 'GetTileData'))->invoke($Sensor);
        $this->assertSame(1, $Data['state']['value']);
        $this->assertFalse($Data['state']['alarm']);
        $this->assertSame('ActionButton', $Data['monitoring']['ident']);
        $this->assertSame(['2h', '2d', '30d', '365d'], array_column($Data['ranges'], 'key'));
        $Channels = array_column($Data['channels'], null, 'id');
        $this->assertSame([2, 3, 5], array_keys($Channels));
        $this->assertTrue($Channels[2]['chart']);
        $this->assertSame('°C', $Channels[2]['suffix']);
        $this->assertTrue($Channels[3]['chart']);
        $this->assertFalse($Channels[5]['chart']);
        // Ohne Auswahl und ohne bekannten Primärkanal ist nichts vorgewählt (die Kachel nimmt dann den ersten Kanal).
        $this->assertSame([false, false, false], array_column($Data['channels'], 'on'));
        $Sensor->PrimaryChannel = 3;
        $Data = (new ReflectionMethod($Sensor, 'GetTileData'))->invoke($Sensor);
        $this->assertSame([false, true, false], array_column($Data['channels'], 'on'));
        $this->assertSame([false, true, false], array_column($Data['channels'], 'primary'));
        // Auswahl in der Kanalübersicht hat Vorrang vor dem Primärkanal.
        $Sensor->RequestAction('SetIgnoreMismatch', json_encode(['objid' => 2, 'Ignore' => false, 'Chart' => true]));
        $Data = (new ReflectionMethod($Sensor, 'GetTileData'))->invoke($Sensor);
        $this->assertSame([true, true, false], array_column($Data['channels'], 'on'));
        $Sensor->RequestAction('SetIgnoreMismatch', json_encode(['objid' => 3, 'Ignore' => false, 'Chart' => false]));
        $Data = (new ReflectionMethod($Sensor, 'GetTileData'))->invoke($Sensor);
        $this->assertSame([true, false, false], array_column($Data['channels'], 'on'));
        $Overview = (new ReflectionMethod($Sensor, 'GetChannelOverview'))->invoke($Sensor);
        $this->assertSame([true, false, false], array_column($Overview, 'Chart'));
    }

    /**
     * Der Faktor der Verlaufsdaten führt vom Rohwert zur Zahl in der angezeigten Einheit.
     */
    public function testHistoryFactor(): void
    {
        $Sensor = $this->createSensor();
        $Channels = $Sensor->Channels;
        $this->assertEqualsWithDelta(0.1, $Channels[2]['Factor'], 0.0001);
        // 6,522 MByte bei Rohwert in Byte
        $this->assertEqualsWithDelta(1 / 1048576, $Channels[3]['Factor'], 0.0000001);
        $this->assertSame(0.0, $Channels[5]['Factor']);
        // Rohwert 0: Der bisherige Faktor bleibt.
        (new ReflectionMethod($Sensor, 'DecodeChannelData'))->invoke($Sensor, [
            ['objid' => 2, 'name' => 'Battery Temperature', 'lastvalue' => '0 °C', 'lastvalue_raw' => 0],
        ]);
        $this->assertEqualsWithDelta(0.1, $Sensor->Channels[2]['Factor'], 0.0001);
    }

    /**
     * Die Kachel wird ausgeliefert, ohne Platzhalter und mit eingebetteten Daten.
     */
    public function testTileHtml(): void
    {
        $Sensor = $this->createSensor();
        $Html = $Sensor->GetVisualizationTile();
        $this->assertStringNotContainsString('/*CONFIG*/', $Html);
        $this->assertStringNotContainsString('/*MODULE*/', $Html);
        $this->assertStringContainsString('window.PRTG_CONFIG = {"instance":', $Html);
        $this->assertStringContainsString('Battery Temperature', $Html);
        $this->assertStringContainsString('PT.render', $Html);
    }

    /**
     * Ein unbekannter Zeitraum und ein fehlender IO ergeben einen Hinweis in der Kachel, keine Fehlermeldung der Visu.
     */
    public function testHistoryErrorsAreNotices(): void
    {
        $Sensor = $this->createSensor();
        $this->expectOutputString('');
        $Sensor->RequestAction('TileHistory', 'gibtsnicht');
        $Sensor->RequestAction('TileHistory', '2h');
        $Sensor->RequestAction('TileReload', true);
    }

    public function testAllTileTextsAreTranslated(): void
    {
        $Translations = json_decode(file_get_contents(__DIR__ . '/../PRTGSensor/locale.json'), true)['translations']['de'];
        $Keys = [];
        foreach ([__DIR__ . '/../libs/tile/tile.js', __DIR__ . '/../PRTGSensor/tile.js'] as $Script) {
            preg_match_all('/\bT\(\'([^\']+)\'\)/', file_get_contents($Script), $Match);
            $Keys = array_merge($Keys, $Match[1]);
        }
        preg_match('/const RANGE_TEXT = \{(.*?)\}/s', file_get_contents(__DIR__ . '/../PRTGSensor/tile.js'), $Match);
        preg_match_all('/: \'([^\']+)\'/', $Match[1], $Ranges);
        $this->assertCount(count(History::Ranges), $Ranges[1]);
        $Sensor = $this->createSensor();
        $Declared = (new ReflectionMethod($Sensor, 'GetTileTextKeys'))->invoke($Sensor);
        $Core = (new ReflectionClassConstant($Sensor, 'TileCoreTexts'))->getValue();
        $Keys = array_unique(array_merge($Keys, $Ranges[1], $Declared, $Core));
        $this->assertSame([], array_values(array_diff($Keys, array_keys($Translations))), 'Fehlende Übersetzungen');
        // Jeder Text des Skripts ist auch als Rückfall ohne Visu hinterlegt.
        $this->assertSame([], array_values(array_diff($Keys, $Declared, $Core)), 'Text fehlt in GetTileTextKeys');
    }

    public function testNoFixedColorsInTileCss(): void
    {
        // Farben nur aus den CSS-Variablen der Visu; feste Werte nur im :root (Rückfall und Zustandsfarben).
        $Css = file_get_contents(__DIR__ . '/../libs/tile/tile.css');
        $Css = preg_replace('/:root\s*\{.*?\n\}/s', '', $Css, 1);
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,8}\b|rgba?\(/i', preg_replace('/box-shadow:[^;]+;/', '', $Css));
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,8}\b|rgba?\(/i', file_get_contents(__DIR__ . '/../PRTGSensor/tile.js'));
    }

    /**
     * Regeln aus kachel-html-sdk.md: kein color-scheme an der Seite, Kernel-Konstanten nur per defined(), Zurück-Workaround.
     */
    public function testTileRules(): void
    {
        $Css = file_get_contents(__DIR__ . '/../libs/tile/tile.css');
        preg_match_all('/([^{}]+)\{[^}]*color-scheme[^}]*\}/', $Css, $Match);
        foreach ($Match[1] as $Selector) {
            $this->assertDoesNotMatchRegularExpression('/(^|[\s,])(html|body|:root)\b/', trim($Selector));
        }
        $Js = file_get_contents(__DIR__ . '/../libs/tile/tile.js');
        $this->assertStringNotContainsString('colorScheme', $Js);
        $this->assertStringContainsString("nav.type === 'back_forward'", $Js);
        foreach (['libs/PRTGTile.php', 'PRTGSensor/module.php'] as $File) {
            $Code = file_get_contents(__DIR__ . '/../' . $File);
            $this->assertDoesNotMatchRegularExpression('/(?<![\'"])\bINSTANCE_VISUALIZATION_TYPE_\w+(?![\'"\w])/', $Code, $File);
            $this->assertStringNotContainsString('define(', str_replace('defined(', '', $Code), $File);
        }
    }

    /**
     * Die Spalte für den Graphen wird wie „Ignoriere Einheit und Typ“ über die Aktion gespeichert.
     */
    public function testFormHasChartColumn(): void
    {
        $Form = file_get_contents(__DIR__ . '/../PRTGSensor/form.json');
        $this->assertStringContainsString('"name": "Chart"', $Form);
        $this->assertStringContainsString("'Chart' => (bool)\$Channels['Chart']", $Form);
        $Translations = json_decode(file_get_contents(__DIR__ . '/../PRTGSensor/locale.json'), true)['translations']['de'];
        $this->assertArrayHasKey('Chart in tile', $Translations);
    }

    private function createSensor(): object
    {
        $Iid = IPS_CreateInstance(self::SensorID);
        IPS_ApplyChanges($Iid);
        $Sensor = IPS\InstanceManager::getInstanceInterface($Iid);
        (new ReflectionMethod($Sensor, 'DecodeChannelData'))->invoke($Sensor, [
            ['objid' => 2, 'name' => 'Battery Temperature', 'lastvalue' => '24,3 °C', 'lastvalue_raw' => 243],
            ['objid' => 3, 'name' => 'Speicher', 'lastvalue' => '6,522 MByte', 'lastvalue_raw' => 6838813.0],
            ['objid' => 5, 'name' => 'Last Battery Test Status', 'lastvalue' => 'OK', 'lastvalue_raw' => 1],
        ]);
        return $Sensor;
    }
}
