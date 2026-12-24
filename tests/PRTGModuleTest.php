<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';

use PHPUnit\Framework\TestCase;

/**
 * Tests der Module mit den Symcon-Stubs (ohne Netzwerkzugriff).
 */
class PRTGModuleTest extends TestCase
{
    private const IOID = '{67470842-FB5E-485B-92A2-4401E371E6FC}';
    private const ConfiguratorID = '{32B8B831-91B2-44B5-9B66-9F1685647216}';
    private const DeviceID = '{95C47F84-8DF2-4370-90BD-3ED34C65ED7B}';
    private const SensorID = '{A37FD212-2E5B-4B65-83F2-956CB5BBB2FA}';

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/CoreStubs/library.json');
        parent::setUp();
    }

    /**
     * A1: Die Status-Variable startet mit 1 (Unbekannt) und wird bei erneutem ApplyChanges nicht überschrieben.
     */
    public function testStateIsNotResetOnApplyChanges(): void
    {
        foreach ([self::DeviceID, self::SensorID] as $ModuleID) {
            $Iid = IPS_CreateInstance($ModuleID);
            IPS_ApplyChanges($Iid);
            $Vid = IPS_GetObjectIDByIdent('State', $Iid);
            $this->assertSame(1, GetValue($Vid), 'Initialwert ' . $ModuleID);
            // Statusvariablen sind schreibgeschützt: Wert über die Instanz setzen, wie bei einer Abfrage.
            $Intf = IPS\InstanceManager::getInstanceInterface($Iid);
            (new ReflectionMethod($Intf, 'SetValue'))->invoke($Intf, 'State', 3);
            IPS_ApplyChanges($Iid);
            $this->assertSame(3, GetValue($Vid), 'Wert nach ApplyChanges ' . $ModuleID);
        }
    }

    /**
     * B3: Neue Instanzen benennen nicht automatisch um.
     */
    public function testAutoRenameDefaultsToFalse(): void
    {
        $Device = IPS_CreateInstance(self::DeviceID);
        $this->assertFalse(IPS_GetProperty($Device, 'AutoRename'));
        $Sensor = IPS_CreateInstance(self::SensorID);
        $this->assertFalse(IPS_GetProperty($Sensor, 'AutoRename'));
        $this->assertFalse(IPS_GetProperty($Sensor, 'AutoRenameChannels'));
    }

    /**
     * Der IO zeigt den PRTG-Server auch im inaktiven Zustand an, ohne Pfad und Zugangsdaten.
     */
    public function testIOSummaryShowsHostWhenInactive(): void
    {
        $IO = IPS_CreateInstance(self::IOID);
        IPS_ApplyChanges($IO);
        $this->assertSame('', IPS_GetObject($IO)['ObjectSummary']);
        IPS_SetProperty($IO, 'Host', 'https://user:secret@prtg.example:8443/prtg/');
        IPS_ApplyChanges($IO);
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($IO)['InstanceStatus']);
        $this->assertSame('https://prtg.example:8443', IPS_GetObject($IO)['ObjectSummary']);
    }

    /**
     * B8: Der Konfigurator zeigt den PRTG-Server des IO ohne Pfad und Zugangsdaten an.
     */
    public function testConfiguratorSummaryShowsHostOfIO(): void
    {
        $IO = IPS_CreateInstance(self::IOID);
        // Open bleibt false: kein Verbindungsaufbau im Test.
        IPS_SetProperty($IO, 'Host', 'https://user:secret@prtg.example:8443/prtg/');
        IPS_ApplyChanges($IO);
        $Configurator = IPS_CreateInstance(self::ConfiguratorID);
        IPS_ConnectInstance($Configurator, $IO);
        IPS_ApplyChanges($Configurator);
        $this->assertSame('https://prtg.example:8443', IPS_GetObject($Configurator)['ObjectSummary']);
    }

    /**
     * B1: Zugangsdaten erscheinen nicht im Debug.
     */
    public function testMaskUrl(): void
    {
        $IO = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::IOID));
        $Method = new ReflectionMethod($IO, 'MaskUrl');
        $Masked = $Method->invoke($IO, 'https://user:secret@prtg:443/api/getpasshash.htm?username=admin&password=geheim&passhash=12345');
        $this->assertStringNotContainsString('secret', $Masked);
        $this->assertStringNotContainsString('geheim', $Masked);
        $this->assertStringNotContainsString('12345', $Masked);
        $this->assertStringContainsString('username=admin', $Masked);
    }

    /**
     * A5: GetGraph meldet Fehler beim Aufrufer statt still einen leeren String zu liefern.
     */
    public function testGetGraphReportsErrorWhenInactive(): void
    {
        $Iid = IPS_CreateInstance(self::IOID);
        IPS_ApplyChanges($Iid);
        $IO = IPS\InstanceManager::getInstanceInterface($Iid);
        $this->expectOutputString($IO->Translate('PRTG not reachable') . PHP_EOL);
        $this->assertSame('', $IO->GetGraph(1, 1001, 0, 800, 400, 0, 10, true));
    }

    /**
     * A14: Neue Kanäle mit Zahl und unbekannter Einheit werden Float.
     * Eine vorhandene String-Variable gilt als Typfehler: Sie bleibt unverändert und wird nicht beschrieben.
     */
    public function testChannelTypeForNewAndExistingVariables(): void
    {
        $Iid = IPS_CreateInstance(self::SensorID);
        IPS_ApplyChanges($Iid);
        $Sensor = IPS\InstanceManager::getInstanceInterface($Iid);
        // Vorhandene Variable aus einer älteren Version: Kanal 6 als String.
        $Old = IPS_CreateVariable(VARIABLETYPE_STRING);
        IPS_SetParent($Old, $Iid);
        IPS_SetIdent($Old, '6');
        $Decode = new ReflectionMethod($Sensor, 'DecodeChannelData');
        $Decode->invoke($Sensor, [
            ['objid' => 5, 'name' => 'Temperatur', 'lastvalue' => '31 °C', 'lastvalue_raw' => 31.0],
            ['objid' => 6, 'name' => 'Spannung', 'lastvalue' => '3.29 V', 'lastvalue_raw' => 3.29],
        ]);
        $New = IPS_GetObjectIDByIdent('5', $Iid);
        $this->assertSame(VARIABLETYPE_FLOAT, IPS_GetVariable($New)['VariableType']);
        $this->assertEqualsWithDelta(31.0, GetValue($New), 0.001);
        $this->assertSame(VARIABLETYPE_STRING, IPS_GetVariable($Old)['VariableType']);
        $this->assertSame('', GetValue($Old));

        // „Ignoriere Einheit und Typ“: Variable bleibt erhalten (gleiche ID, Typ String) und bekommt den Anzeigewert.
        $Overwrite = new ReflectionMethod($Sensor, 'SetChannelOverwrite');
        $Overwrite->invoke($Sensor, 6, true);
        $Decode->invoke($Sensor, [
            ['objid' => 6, 'name' => 'Spannung', 'lastvalue' => '3.29 V', 'lastvalue_raw' => 3.29],
        ]);
        $this->assertSame($Old, IPS_GetObjectIDByIdent('6', $Iid));
        $this->assertSame(VARIABLETYPE_STRING, IPS_GetVariable($Old)['VariableType']);
        $this->assertSame('3.29 V', GetValue($Old));
    }

    /**
     * Ignorierter Typ bei Zahl-Variablen: Wert wird in den Typ der vorhandenen Variable umgewandelt.
     */
    public function testIgnoredTypeConvertsValue(): void
    {
        $Sensor = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::SensorID));
        $Convert = new ReflectionMethod($Sensor, 'ConvertToVariableType');
        $this->assertSame(3, $Convert->invoke($Sensor, ['Data' => 3.29, 'Text' => '3.29 V'], VARIABLETYPE_INTEGER));
        $this->assertSame(26.0, $Convert->invoke($Sensor, ['Data' => 26, 'Text' => '26 #'], VARIABLETYPE_FLOAT));
        $this->assertSame('3.29 V', $Convert->invoke($Sensor, ['Data' => 3.29, 'Text' => '3.29 V'], VARIABLETYPE_STRING));
        $this->assertNull($Convert->invoke($Sensor, ['Data' => 'Normal', 'Text' => 'Normal'], VARIABLETYPE_FLOAT));
    }

    /**
     * A2: Bandbreite ab 1 Mbit/s wird in Mbit/Sek. angezeigt (nicht in KB).
     */
    public function testBandwidthIntervalSuffix(): void
    {
        $Sensor = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::SensorID));
        $Method = new ReflectionMethod($Sensor, 'GetVariableData');
        $Result = $Method->invoke($Sensor, [
            'objid'         => 1,
            'name'          => 'Datenverkehr ausgehend',
            'lastvalue'     => '15.607 Mbit/Sek.',
            'lastvalue_raw' => 1950844.224,
            'Ignore'        => false
        ]);
        $this->assertSame(VARIABLETYPE_FLOAT, $Result['VarType']);
        $Intervals = json_decode($Result['Presentation']['INTERVALS'], true);
        $this->assertSame(' kbit/Sek.', $Intervals[0]['SuffixValue']);
        $this->assertSame(' Mbit/Sek.', $Intervals[1]['SuffixValue']);
        $this->assertSame(125000, $Intervals[1]['ConversionFactor']);
    }

    /**
     * A12: „Ignoriere Einheit und Typ“ liegt im Attribut und übersteht damit einen Neustart (Buffer leer).
     */
    public function testIgnoredChannelsArePersistent(): void
    {
        $Iid = IPS_CreateInstance(self::SensorID);
        IPS_ApplyChanges($Iid);
        $Sensor = IPS\InstanceManager::getInstanceInterface($Iid);
        $Set = new ReflectionMethod($Sensor, 'SetChannelOverwrite');
        $Get = new ReflectionMethod($Sensor, 'GetChannelOverwrite');
        $Set->invoke($Sensor, 6, true);
        $Set->invoke($Sensor, 7, true);
        $Set->invoke($Sensor, 6, false);
        // Neustart simulieren: Kanalübersicht im Buffer leeren.
        $Sensor->Channels = [];
        $this->assertFalse($Get->invoke($Sensor, 6));
        $this->assertTrue($Get->invoke($Sensor, 7));
        $this->assertSame('[7]', (new ReflectionMethod($Sensor, 'ReadAttributeString'))->invoke($Sensor, 'IgnoredChannels'));
    }

    /**
     * A12: Einstellung aus dem Buffer einer älteren Version wird einmalig in das Attribut übernommen.
     */
    public function testIgnoredChannelsMigrateFromBuffer(): void
    {
        $Iid = IPS_CreateInstance(self::SensorID);
        $Sensor = IPS\InstanceManager::getInstanceInterface($Iid);
        $Sensor->Channels = [
            5 => ['objid' => 5, 'Ignore' => false],
            8 => ['objid' => 8, 'Ignore' => true],
        ];
        IPS_ApplyChanges($Iid);
        $this->assertTrue((new ReflectionMethod($Sensor, 'GetChannelOverwrite'))->invoke($Sensor, 8));
        $this->assertFalse((new ReflectionMethod($Sensor, 'GetChannelOverwrite'))->invoke($Sensor, 5));
    }

    /**
     * A16: Fehlercodes des IO werden zu Meldungen für den Aufrufer.
     */
    public function testRequestErrorText(): void
    {
        $Device = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::DeviceID));
        $Text = new ReflectionMethod($Device, 'GetRequestErrorText');
        $this->assertSame('PRTG: Login failed', $Text->invoke($Device, 401));
        $this->assertSame('PRTG: Login failed', $Text->invoke($Device, IS_EBASE + 2));
        $this->assertSame('PRTG: Invalid request', $Text->invoke($Device, 400));
        $this->assertSame('PRTG: Server error', $Text->invoke($Device, 500));
        $this->assertSame('PRTG: Invalid answer', $Text->invoke($Device, 405));
        $this->assertSame('PRTG not reachable', $Text->invoke($Device, IS_INACTIVE));
        $this->assertSame('PRTG not reachable', $Text->invoke($Device, 0));
    }

    /**
     * A16: Pausieren ohne IO liefert false mit Fehlertext statt nur false.
     */
    public function testPauseWithoutIOReportsError(): void
    {
        $Iid = IPS_CreateInstance(self::SensorID);
        IPS_SetProperty($Iid, 'id', 1234);
        IPS_ApplyChanges($Iid);
        $Sensor = IPS\InstanceManager::getInstanceInterface($Iid);
        $this->expectOutputString('PRTG not reachable' . PHP_EOL);
        $this->assertFalse($Sensor->SetPauseDuration(5));
    }

    /**
     * Symcon-Sensor: Meldungsrate je Minute seit der letzten Abfrage, ohne Vorwert bzw. nach Zurücksetzen null.
     */
    public function testSensorRatesPerMinute(): void
    {
        $IO = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::IOID));
        $Rates = new ReflectionMethod($IO, 'GetRatesPerMinute');
        $this->assertNull($Rates->invoke($IO, ['MessageErrorCount' => 10])['MessageErrorCount']);
        $IO->SensorCounters = ['Time' => time() - 120, 'Values' => ['MessageErrorCount' => 10]];
        $this->assertEqualsWithDelta(5.0, $Rates->invoke($IO, ['MessageErrorCount' => 20])['MessageErrorCount'], 0.1);
        // Zähler zurückgesetzt: kleiner als der Vorwert.
        $IO->SensorCounters = ['Time' => time() - 60, 'Values' => ['MessageErrorCount' => 20]];
        $this->assertNull($Rates->invoke($IO, ['MessageErrorCount' => 3])['MessageErrorCount']);
    }

    /**
     * WebHook: Basic-Auth nur, wenn ein Benutzer eingestellt ist.
     */
    public function testHookBasicAuth(): void
    {
        $Iid = IPS_CreateInstance(self::IOID);
        $IO = IPS\InstanceManager::getInstanceInterface($Iid);
        $Check = new ReflectionMethod($IO, 'CheckHookAuth');
        unset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'], $_SERVER['HTTP_AUTHORIZATION']);
        $this->assertTrue($Check->invoke($IO));
        IPS_SetProperty($Iid, 'HookUsername', 'prtg');
        IPS_SetProperty($Iid, 'HookPassword', 'geheim');
        IPS_ApplyChanges($Iid);
        $this->assertFalse($Check->invoke($IO));
        $_SERVER['HTTP_AUTHORIZATION'] = 'Basic ' . base64_encode('prtg:falsch');
        $this->assertFalse($Check->invoke($IO));
        $_SERVER['HTTP_AUTHORIZATION'] = 'Basic ' . base64_encode('prtg:geheim');
        $this->assertTrue($Check->invoke($IO));
        unset($_SERVER['HTTP_AUTHORIZATION']);
    }

    /**
     * B2: Ereignisse (POST) erfordern die Anmeldung nur mit HookProtectEvents; die Ereignis-URL enthält dann die Zugangsdaten.
     */
    public function testHookProtectEvents(): void
    {
        $Iid = IPS_CreateInstance(self::IOID);
        $IO = IPS\InstanceManager::getInstanceInterface($Iid);
        $Allowed = new ReflectionMethod($IO, 'IsHookRequestAllowed');
        $Url = new ReflectionMethod($IO, 'GetEventUrl');
        unset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'], $_SERVER['HTTP_AUTHORIZATION']);
        $this->assertFalse(IPS_GetProperty($Iid, 'HookProtectEvents'));
        IPS_SetProperty($Iid, 'HookUsername', 'prtg');
        IPS_SetProperty($Iid, 'HookPassword', 'ge:h@im/$1');
        IPS_ApplyChanges($Iid);
        // Ab Werk: Abrufe geschützt, Ereignisse frei, URL ohne Zugangsdaten.
        $this->assertFalse($Allowed->invoke($IO, 'GET'));
        $this->assertTrue($Allowed->invoke($IO, 'POST'));
        $this->assertSame('http://1.2.3.4:3777/hook/PRTG1', $Url->invoke($IO, 'http://1.2.3.4:3777/hook/PRTG1'));
        IPS_SetProperty($Iid, 'HookProtectEvents', true);
        IPS_ApplyChanges($Iid);
        $this->assertFalse($Allowed->invoke($IO, 'POST'));
        $_SERVER['HTTP_AUTHORIZATION'] = 'Basic ' . base64_encode('prtg:ge:h@im/$1');
        $this->assertTrue($Allowed->invoke($IO, 'POST'));
        unset($_SERVER['HTTP_AUTHORIZATION']);
        $Expected = 'https://prtg:ge%3Ah%40im%2F%241@host:3777/hook/PRTG1';
        $this->assertSame($Expected, $Url->invoke($IO, 'https://host:3777/hook/PRTG1'));
        $this->assertSame('ge:h@im/$1', rawurldecode((string) parse_url($Expected, PHP_URL_PASS)));
        // Ohne Benutzername gibt es nichts zu schützen.
        IPS_SetProperty($Iid, 'HookUsername', '');
        IPS_ApplyChanges($Iid);
        $this->assertTrue($Allowed->invoke($IO, 'POST'));
        $this->assertSame('http://host/hook/PRTG1', $Url->invoke($IO, 'http://host/hook/PRTG1'));
    }

    /**
     * A10: Ungültige Adresse setzt Status 203, der interne Zustand folgt dem Status.
     */
    public function testInvalidHostSetsMatchingState(): void
    {
        $Iid = IPS_CreateInstance(self::IOID);
        IPS_SetProperty($Iid, 'Open', true);
        IPS_SetProperty($Iid, 'Host', 'nohost');
        IPS_ApplyChanges($Iid);
        $IO = IPS\InstanceManager::getInstanceInterface($Iid);
        $this->assertSame(IS_EBASE + 3, IPS_GetInstance($Iid)['InstanceStatus']);
        $this->assertSame(IS_EBASE + 3, $IO->State);
    }

    /**
     * D9: PRTG meldet Fehler beim Graphen als Text mit HTTP 200; nur echte Bilder gelten als Graph.
     */
    public function testGraphImageCheck(): void
    {
        $IO = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::IOID));
        $Check = new ReflectionMethod($IO, 'IsGraphImage');
        $this->assertTrue($Check->invoke($IO, 1, "\x89PNG\r\n\x1a\n...."));
        $this->assertFalse($Check->invoke($IO, 1, 'Fehler beim Generieren des Graphen.'));
        $this->assertTrue($Check->invoke($IO, 2, "<?xml version='1.0'?><!DOCTYPE svg><svg width='800'></svg>"));
        $this->assertFalse($Check->invoke($IO, 2, 'Fehler beim Generieren des Graphen.'));
    }

    /**
     * B4: Unbekannter Ident wird als übersetzte Fehlermeldung ausgegeben.
     */
    public function testInvalidIdentReportsError(): void
    {
        foreach ([self::DeviceID, self::SensorID] as $ModuleID) {
            $Instance = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance($ModuleID));
            ob_start();
            $Instance->RequestAction('Unknown', 0);
            $this->assertSame($Instance->Translate('Invalid Ident') . PHP_EOL, ob_get_clean());
        }
    }

    /**
     * Punkt 1: Der Filter für Ereignisse schließt die ID ab (12 passt nicht auf 1234).
     */
    public function testReceiveDataFilterMatchesExactId(): void
    {
        $Filter = '.*"objid":12[,}].*';
        $this->assertSame(1, preg_match('/' . $Filter . '/', json_encode(['objid' => 12, 'DataID' => '{45829008-026B-401E-829F-8384DD27619A}'])));
        $this->assertSame(0, preg_match('/' . $Filter . '/', json_encode(['objid' => 1234, 'DataID' => '{45829008-026B-401E-829F-8384DD27619A}'])));
    }

    /**
     * Symcon-Sensor: Ab Werk nur das Systemlaufwerk, danach genau die gespeicherte Auswahl.
     */
    public function testActiveDrives(): void
    {
        $IO = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::IOID));
        $Get = new ReflectionMethod($IO, 'GetActiveDrives');
        $Drive = fn (string $Letter, string $Label = ''): array => ['LETTER' => $Letter, 'LABEL' => $Label, 'TOTAL' => 10, 'FREE' => 5];
        $System = getenv('SystemDrive') ?: 'C:';
        $Windows = [$Drive('q:\\'), $Drive(strtolower($System) . '\\', 'System')];
        $this->assertSame([strtolower($System) . '\\'], $Get->invoke($IO, $Windows, [], 'Windows'));
        $this->assertSame(['/'], $Get->invoke($IO, [$Drive('/boot'), $Drive('/')], [], 'Raspberry Pi'));
        // Ausgabe von Symcon 10.0 unter Docker (gekürzt)
        $Docker = [$Drive('/', 'overlay'), $Drive('/dev', 'tmpfs'), $Drive('/dev/shm', 'shm'), $Drive('/var/lib/symcon', '/dev/mapper/ubuntu--vg-ubuntu--lv')];
        $this->assertSame(['/'], $Get->invoke($IO, $Docker, [], 'Ubuntu (Docker)'));
        // Nicht erkannt: alle.
        $this->assertSame(['/data', '/boot'], $Get->invoke($IO, [$Drive('/data'), $Drive('/boot')], [], 'Ubuntu (Docker)'));
        // Gespeicherte Auswahl, auch wenn alles abgewählt ist.
        $this->assertSame(['q:\\'], $Get->invoke($IO, $Windows, [['Active' => true, 'Letter' => 'q:\\'], ['Active' => false, 'Letter' => 'c:\\']], 'Windows'));
        $this->assertSame([], $Get->invoke($IO, $Windows, [['Active' => false, 'Letter' => 'c:\\']], 'Windows'));
    }

    /**
     * Symcon-Sensor: Laufwerksliste im Formular, NUMDRIVES und leere Laufwerke fehlen, gespeicherte bleiben erhalten.
     */
    public function testDriveListInForm(): void
    {
        $IO = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::IOID));
        $Values = new ReflectionMethod($IO, 'GetDriveFormValues');
        $Info = [
            ['LETTER' => 'c:\\', 'LABEL' => 'System', 'TOTAL' => 100 * 1024 ** 3, 'FREE' => 5],
            ['LETTER' => 'e:\\', 'LABEL' => '', 'TOTAL' => 0, 'FREE' => 0],
            ['LETTER' => '/dev', 'LABEL' => 'tmpfs', 'TOTAL' => 67108864, 'FREE' => 67108864],
            'NUMDRIVES' => 2
        ];
        $Rows = $Values->invoke($IO, $Info, [['Active' => false, 'Letter' => 'c:\\'], ['Active' => true, 'Letter' => 'x:\\']]);
        $this->assertSame(['Active' => false, 'Letter' => 'c:\\', 'Label' => 'System', 'Size' => '100 GB'], $Rows[0]);
        $this->assertSame('64 MB', $Rows[1]['Size']);
        $this->assertSame(['x:\\', true], [$Rows[2]['Letter'], $Rows[2]['Active']]);
        $this->assertCount(3, $Rows);

        $Form = json_decode(file_get_contents(dirname(__DIR__) . '/PRTGIO/form.json'), true);
        $Panel = array_values(array_filter($Form['elements'], fn (array $Element): bool => ($Element['name'] ?? '') == 'SensorPanel'));
        $List = $Panel[0]['items'][0];
        $this->assertSame('Drives', $List['name']);
        // Ohne "save" ginge das Laufwerk beim Speichern in der Konsole verloren.
        foreach ($List['columns'] as $Column) {
            if (in_array($Column['name'], ['Active', 'Letter'])) {
                $this->assertTrue(isset($Column['edit']) || ($Column['save'] ?? false));
            }
        }
    }

    /**
     * Bricht die Übertragung nach den HTTP-Headern ab, ist PRTG nicht erreichbar (trotz HTTP-Code 200).
     * Eine vollständige, aber ungültige Antwort wird mit ihrem Anfang gemeldet, ohne Zugangsdaten.
     */
    public function testRequestErrorsContainReason(): void
    {
        $Iid = IPS_CreateInstance(self::IOID);
        IPS_SetProperty($Iid, 'Password', 'geheim');
        IPS_ApplyChanges($Iid);
        $IO = IPS\InstanceManager::getInstanceInterface($Iid);
        $IO->Hash = '987654';

        $Result = $this->requestAnswer($IO, "HTTP/1.1 200 OK\r\nContent-Length: 100\r\n\r\n{\"a\":");
        $this->assertSame(404, $Result['Error']);
        $this->assertStringContainsString('cURL 18', $Result['Detail']);
        $this->assertStringContainsString('HTTP 200', $Result['Detail']);

        $Body = "<html><b>Überlast</b>\r\ngeheim passhash=987654</html>";
        $Result = $this->requestAnswer($IO, "HTTP/1.1 200 OK\r\nContent-Length: " . strlen($Body) . "\r\n\r\n" . $Body);
        $this->assertSame(405, $Result['Error']);
        $this->assertStringContainsString('HTTP 200', $Result['Detail']);
        $this->assertStringContainsString('Überlast', $Result['Detail']);
        $this->assertStringNotContainsString('geheim', $Result['Detail']);
        $this->assertStringNotContainsString('987654', $Result['Detail']);

        $Result = $this->requestAnswer($IO, "HTTP/1.1 503 Busy\r\nContent-Length: 0\r\n\r\n");
        $this->assertSame(503, $Result['Error']);
        $this->assertStringContainsString('HTTP 503', $Result['Detail']);

        $Result = $this->requestAnswer($IO, "HTTP/1.1 200 OK\r\nContent-Length: 12\r\n\r\n{\"sensors\":1}");
        $this->assertSame(405, $Result['Error'], 'abgeschnittenes JSON');
        $Result = $this->requestAnswer($IO, "HTTP/1.1 200 OK\r\nContent-Length: 13\r\n\r\n{\"sensors\":1}");
        $this->assertSame(['sensors' => 1, 'Error' => 200], $Result);
    }

    /**
     * Das Zeitlimit der Anfragen ist einstellbar (Standard 5 s) und bricht eine zu langsame Antwort ab.
     */
    public function testRequestTimeoutIsConfigurable(): void
    {
        $Iid = IPS_CreateInstance(self::IOID);
        $this->assertSame(5, IPS_GetProperty($Iid, 'Timeout'));
        IPS_SetProperty($Iid, 'Timeout', 1);
        IPS_ApplyChanges($Iid);
        $IO = IPS\InstanceManager::getInstanceInterface($Iid);
        $IO->Hash = '987654';

        // Der Testserver sendet nur die Header und schließt erst nach 3 s: Mit 1 s Zeitlimit bricht cURL vorher ab (28 statt 18).
        $Result = $this->requestAnswer($IO, "HTTP/1.1 200 OK\r\nContent-Length: 100\r\n\r\n", 3);
        $this->assertSame(404, $Result['Error']);
        $this->assertStringContainsString('cURL 28', $Result['Detail']);

        $Form = json_decode(file_get_contents(dirname(__DIR__) . '/PRTGIO/form.json'), true);
        $Found = [];
        array_walk_recursive($Form['elements'], function ($Value, $Key) use (&$Found): void
        {
            if ($Key === 'name' && $Value === 'Timeout') {
                $Found[] = $Value;
            }
        });
        $this->assertCount(1, $Found);
    }

    /**
     * Der technische Grund steht in Klammern hinter der Fehlermeldung.
     */
    public function testReportRequestErrorShowsDetail(): void
    {
        $Sensor = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(self::SensorID));
        (new ReflectionProperty($Sensor, 'LastRequestError'))->setValue($Sensor, 'PRTG not reachable');
        (new ReflectionProperty($Sensor, 'LastRequestDetail'))->setValue($Sensor, 'cURL 28: Timeout, HTTP 0, 5.0 s');
        $this->expectOutputString('PRTG not reachable (cURL 28: Timeout, HTTP 0, 5.0 s)' . PHP_EOL);
        $this->assertFalse((new ReflectionMethod($Sensor, 'ReportRequestError'))->invoke($Sensor));
    }

    /**
     * Sendet über den IO eine Anfrage an einen lokalen Server, der genau eine vorgegebene Antwort liefert.
     *
     * @param object $IO     Instanz des IO
     * @param string $Answer Rohe HTTP-Antwort
     *
     * @return array Ergebnis von SendData
     */
    private function requestAnswer(object $IO, string $Answer, int $Hold = 0): array
    {
        $Code = '$s = stream_socket_server("tcp://127.0.0.1:0"); echo stream_socket_get_name($s, false), "\n";'
            . '$c = stream_socket_accept($s, 5); fread($c, 9999); fwrite($c, base64_decode("' . base64_encode($Answer) . '")); sleep(' . $Hold . '); fclose($c);';
        $Process = proc_open([PHP_BINARY, '-r', $Code], [1 => ['pipe', 'w']], $Pipes);
        $IO->Url = 'http://' . trim((string) fgets($Pipes[1])) . '/';
        $IO->State = IS_ACTIVE;
        $Result = (new ReflectionMethod($IO, 'SendData'))->invoke($IO, 'api/table.json');
        fclose($Pipes[1]);
        proc_close($Process);
        return $Result;
    }
}
