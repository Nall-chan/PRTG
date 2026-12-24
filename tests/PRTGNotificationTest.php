<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/../libs/PRTGNotification.php';

use PHPUnit\Framework\TestCase;
use prtg\Notification;

/**
 * Tests der Prüfung „Benachrichtigung in PRTG“.
 * Die HTML-Ausschnitte entsprechen dem Formular controls/editnotification.htm von PRTG 26.4.126 (Testvorlage, 24.12.2026).
 */
class PRTGNotificationTest extends TestCase
{
    private const IOID = '{67470842-FB5E-485B-92A2-4401E371E6FC}';
    private const HookUrl = 'http://192.168.201.10:3777/hook/PRTG58086';

    public function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/CoreStubs/library.json');
        parent::setUp();
    }

    public function testParseTemplate(): void
    {
        $Template = Notification::ParseTemplate(self::templateForm('Symcon Anlegen Test', self::HookUrl));
        $this->assertSame([
            'Name'       => 'Symcon Anlegen Test',
            'Active'     => true,
            'HttpActive' => true,
            'Url'        => self::HookUrl,
            'Method'     => 1,
            'Payload'    => "%deviceid\r\n%sensorid",
        ], $Template);
        $this->assertSame([], Notification::GetProblems($Template, self::HookUrl));
        $this->assertNull(Notification::ParseTemplate('<html><body>Login</body></html>'));
    }

    public function testParseTemplateDecodesHtml(): void
    {
        $Template = Notification::ParseTemplate(self::templateForm('A &amp; B', 'http://host/hook/PRTG1?a=1&amp;b=2'));
        $this->assertSame('A & B', $Template['Name']);
        $this->assertSame('http://host/hook/PRTG1?a=1&b=2', $Template['Url']);
    }

    public function testProblems(): void
    {
        $Template = Notification::ParseTemplate(self::templateForm('X', self::HookUrl, Active: false, HttpActive: false, Method: 0, Payload: 'Hallo'));
        $this->assertSame([
            Notification::ProblemPaused,
            Notification::ProblemNoHttp,
            Notification::ProblemMethod,
            Notification::ProblemPayload,
        ], Notification::GetProblems($Template, self::HookUrl));
    }

    public function testCredentials(): void
    {
        $Protected = 'http://us%40er:p%3Aw@192.168.201.10:3777/hook/PRTG58086';
        $Without = Notification::ParseTemplate(self::templateForm('X', self::HookUrl));
        $Wrong = Notification::ParseTemplate(self::templateForm('X', 'http://us%40er:other@192.168.201.10:3777/hook/PRTG58086'));
        $Right = Notification::ParseTemplate(self::templateForm('X', $Protected));
        $this->assertSame([Notification::ProblemCredentials], Notification::GetProblems($Without, $Protected));
        $this->assertSame([Notification::ProblemCredentials], Notification::GetProblems($Wrong, $Protected));
        $this->assertSame([], Notification::GetProblems($Right, $Protected));
        // Ohne Schutz stören Zugangsdaten in der Vorlage nicht.
        $this->assertSame([], Notification::GetProblems($Right, self::HookUrl));
    }

    public function testSameTarget(): void
    {
        $this->assertTrue(Notification::IsSameTarget('http://user:pw@192.168.201.10:3777/hook/PRTG58086', self::HookUrl));
        $this->assertTrue(Notification::IsSameTarget('HTTP://Symcon.local/hook/PRTG1/', 'http://symcon.local:80/hook/PRTG1'));
        $this->assertFalse(Notification::IsSameTarget('http://192.168.201.253:3777/hook/PRTG44571', self::HookUrl));
        $this->assertFalse(Notification::IsSameTarget('https://192.168.201.10:3777/hook/PRTG58086', self::HookUrl));
        $this->assertFalse(Notification::IsSameTarget('', ''));
    }

    public function testCountTriggers(): void
    {
        $Table = json_decode(self::triggerTable(), true);
        $this->assertSame(2, Notification::CountTriggers($Table, 2754));
        $this->assertSame(1, Notification::CountTriggers($Table, 300));
        $this->assertSame(0, Notification::CountTriggers($Table, 27));
        $this->assertSame(0, Notification::CountTriggers([], 2754));
    }

    public function testMaskUrl(): void
    {
        $this->assertSame('http://user:***@host:3777/hook/PRTG1', Notification::MaskUrl('http://user:geheim@host:3777/hook/PRTG1'));
        $this->assertSame(self::HookUrl, Notification::MaskUrl(self::HookUrl));
    }

    /**
     * Jeder Befund ist übersetzt.
     */
    public function testProblemsAreTranslated(): void
    {
        $Locale = json_decode(file_get_contents(__DIR__ . '/../PRTGIO/locale.json'), true)['translations']['de'];
        foreach ((new ReflectionClass(Notification::class))->getConstants() as $Name => $Value) {
            if (str_starts_with($Name, 'Problem')) {
                $this->assertArrayHasKey($Value, $Locale, $Name);
            }
        }
    }

    public function testCheckReportsErrorWhenInactive(): void
    {
        $Iid = IPS_CreateInstance(self::IOID);
        IPS_ApplyChanges($Iid);
        $IO = IPS\InstanceManager::getInstanceInterface($Iid);
        $this->expectOutputString($IO->Translate('PRTG not reachable') . PHP_EOL);
        $this->assertSame('', $IO->CheckNotification());
    }

    /**
     * Ablauf gegen einen lokalen Testserver: Vorlage 2754 passt, 300 zeigt woanders hin, 302 ist nicht lesbar.
     */
    public function testCheckNotification(): void
    {
        $Iid = IPS_CreateInstance(self::IOID);
        IPS_ApplyChanges($Iid);
        $IO = IPS\InstanceManager::getInstanceInterface($Iid);
        (new ReflectionMethod($IO, 'WriteAttributeString'))->invoke($IO, 'ConsumerAddress', self::HookUrl);
        $Answers = [
            'content=notifications' => '{"notifications":[{"objid":300,"name":"Mail"},{"objid":302,"name":"Ticket"},{"objid":2754,"name":"IPS"}]}',
            'content=triggers'      => self::triggerTable(),
            'id=300'                => self::templateForm('Mail', 'http://example.invalid/', HttpActive: false),
            'id=302'                => '<html></html>',
            'id=2754'               => self::templateForm('IPS', self::HookUrl, Method: 0),
        ];
        $Code = '$a = json_decode(base64_decode("' . base64_encode(json_encode($Answers)) . '"), true);'
            . '$s = stream_socket_server("tcp://127.0.0.1:0"); echo stream_socket_get_name($s, false), "\n";'
            . 'for ($i = 0; $i < 5; $i++) { $c = stream_socket_accept($s, 5); $r = fread($c, 9999); $b = "";'
            . 'foreach ($a as $k => $v) { if (preg_match("/[?&]" . preg_quote($k, "/") . "(&|\\s)/", $r)) { $b = $v; } }'
            . 'fwrite($c, "HTTP/1.1 200 OK\r\nConnection: close\r\nContent-Length: " . strlen($b) . "\r\n\r\n" . $b); fclose($c); }';
        $Process = proc_open([PHP_BINARY, '-r', $Code], [1 => ['pipe', 'w']], $Pipes);
        $IO->Url = 'http://' . trim((string) fgets($Pipes[1])) . '/';
        $IO->State = IS_ACTIVE;
        $Result = $IO->CheckNotification();
        fclose($Pipes[1]);
        proc_close($Process);
        $Lines = explode(PHP_EOL, $Result);
        $this->assertSame(sprintf($IO->Translate('Event hook: %s'), self::HookUrl), $Lines[0]);
        $this->assertContains(sprintf($IO->Translate('Notification template "%s" (ID %d): %s'), 'IPS', 2754, $IO->Translate('Faulty')), $Lines);
        $this->assertContains('- ' . $IO->Translate(Notification::ProblemMethod), $Lines);
        $this->assertContains(sprintf($IO->Translate('Triggers of the root group using this template: %d'), 2), $Lines);
        $this->assertContains(sprintf($IO->Translate('Notification templates which could not be read (missing rights of the PRTG user?): %d'), 1), $Lines);
        $this->assertStringNotContainsString('Mail', $Result);
    }

    public function testCreateData(): void
    {
        $Data = Notification::GetCreateData('Symcon (ID 1)', self::HookUrl);
        $this->assertSame('new', $Data['id']);
        $this->assertSame('notification', $Data['objecttype']);
        $this->assertSame(9, $Data['active_9']);
        $this->assertSame(1, $Data['httpmethod_9']);
        $this->assertSame(self::HookUrl, $Data['url_9']);
        // Die angelegte Vorlage besteht die eigene Prüfung.
        $Template = Notification::ParseTemplate(self::templateForm($Data['name_'], $Data['url_9'], Method: $Data['httpmethod_9'], Payload: $Data['payload_9']));
        $this->assertSame([], Notification::GetProblems($Template, self::HookUrl));
    }

    /**
     * Anlegen gegen einen lokalen Testserver: Erst nach dem POST an editsettings enthält die Liste die neue Vorlage.
     */
    public function testCreateNotification(): void
    {
        $Iid = IPS_CreateInstance(self::IOID);
        IPS_ApplyChanges($Iid);
        $IO = IPS\InstanceManager::getInstanceInterface($Iid);
        (new ReflectionMethod($IO, 'WriteAttributeString'))->invoke($IO, 'ConsumerAddress', self::HookUrl);
        $Name = 'Symcon (ID ' . $Iid . ')';
        $Before = [
            'content=notifications' => '{"notifications":[{"objid":300,"name":"Mail"}]}',
            'id=300'                => self::templateForm('Mail', 'http://example.invalid/', HttpActive: false),
        ];
        $After = [
            'content=notifications' => '{"notifications":[{"objid":300,"name":"Mail"},{"objid":4002,"name":"Neu"}]}',
            'id=300'                => $Before['id=300'],
            'id=4002'               => self::templateForm($Name, self::HookUrl),
        ];
        // 2 Abfragen vorher, POST, 3 Abfragen danach; ein zweiter Aufruf liest 3 und legt nichts an.
        $IO->Url = $this->startServer($Before, $After, 9, $Process, $Pipes);
        $IO->State = IS_ACTIVE;
        // Meldungen (echo) mitlesen: Sie nennen den Grund, wenn das Anlegen scheitert.
        ob_start();
        $Result = $IO->CreateNotification();
        $Second = $IO->CreateNotification();
        $Output = ob_get_clean();
        $Log = $this->stopServer($Process, $Pipes);
        $this->assertSame('', $Output, $Log);
        $Lines = explode(PHP_EOL, $Result);
        $this->assertSame(sprintf($IO->Translate('Notification template "%s" (ID %d) created in PRTG.'), $Name, 4002), $Lines[0]);
        $this->assertCount(2, $Lines);
        $this->assertSame(sprintf($IO->Translate('Nothing created: The notification template "%s" (ID %d) already uses this URL.'), $Name, 4002), $Second);
    }

    /**
     * Nimmt PRTG das Anlegen nicht an, meldet die Funktion einen Fehler.
     */
    public function testCreateNotificationFails(): void
    {
        $Iid = IPS_CreateInstance(self::IOID);
        IPS_ApplyChanges($Iid);
        $IO = IPS\InstanceManager::getInstanceInterface($Iid);
        (new ReflectionMethod($IO, 'WriteAttributeString'))->invoke($IO, 'ConsumerAddress', self::HookUrl);
        $Answers = ['content=notifications' => '{"notifications":[]}'];
        $IO->Url = $this->startServer($Answers, $Answers, 3, $Process, $Pipes);
        $IO->State = IS_ACTIVE;
        ob_start();
        $Result = $IO->CreateNotification();
        $Output = ob_get_clean();
        $this->stopServer($Process, $Pipes);
        $this->assertSame('', $Result);
        $this->assertStringStartsWith($IO->Translate('The notification template could not be created in PRTG (missing rights of the PRTG user?).'), $Output);
    }

    /**
     * Startet einen lokalen Testserver, der nach einem POST an editsettings (mit url_9) auf die zweiten Antworten wechselt.
     */
    /**
     * Startet den eingebauten Webserver von PHP mit einem Router, der die Antworten liefert.
     * Nach dem POST an editsettings gelten die Antworten aus $After (Merker in einer Datei, je Anfrage ein neuer Lauf des Routers).
     */
    private function startServer(array $Before, array $After, int $Requests, mixed &$Process, mixed &$Pipes): string
    {
        $Base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'prtgtest_' . getmypid() . '_' . bin2hex(random_bytes(4));
        file_put_contents($Base . '.json', json_encode([$Before, $After]));
        @unlink($Base . '.flag');
        $Router = '<?php $a = json_decode(file_get_contents(' . var_export($Base . '.json', true) . '), true); $f = ' . var_export($Base . '.flag', true) . ';'
            . '$u = $_SERVER["REQUEST_URI"] . " "; $p = (string) file_get_contents("php://input");'
            . 'if (($_SERVER["REQUEST_METHOD"] == "POST") && str_starts_with($u, "/editsettings?") && str_contains($p, "url_9=") && str_contains($p, "id=new")) { file_put_contents($f, "1"); }'
            . '$b = ""; foreach ($a[is_file($f) ? 1 : 0] as $k => $v) { if (preg_match("/[?&]" . preg_quote($k, "/") . "(&|\\s)/", $u)) { $b = $v; } }'
            . 'file_put_contents(' . var_export($Base . '.req', true) . ', $_SERVER["REQUEST_METHOD"] . " " . $u . strlen($p) . " " . substr($p, 0, 60) . " -> " . (is_file($f) ? 1 : 0) . "/" . strlen($b) . "\n", FILE_APPEND);'
            . 'header("Content-Type: text/html"); echo $b;';
        file_put_contents($Base . '.php', $Router);
        // Freien Port ermitteln
        $Socket = stream_socket_server('tcp://127.0.0.1:0');
        $Address = stream_socket_get_name($Socket, false);
        fclose($Socket);
        $Process = proc_open([PHP_BINARY, '-S', $Address, $Base . '.php'], [1 => ['file', $Base . '.log', 'a'], 2 => ['file', $Base . '.log', 'a']], $Pipes);
        $Pipes = [$Base];
        // Warten, bis der Server Verbindungen annimmt
        $Until = microtime(true) + 5;
        do {
            $Test = @stream_socket_client('tcp://' . $Address, $ErrorCode, $ErrorText, 0.2);
            if ($Test !== false) {
                fclose($Test);
                break;
            }
            usleep(50000);
        } while (microtime(true) < $Until);
        return 'http://' . $Address . '/';
    }

    private function stopServer(mixed $Process, mixed $Pipes): string
    {
        proc_terminate($Process);
        proc_close($Process);
        $Log = (string) @file_get_contents($Pipes[0] . '.req');
        foreach (['.json', '.flag', '.php', '.log', '.req'] as $Extension) {
            @unlink($Pipes[0] . $Extension);
        }
        return $Log;
    }

    private static function templateForm(string $Name, string $Url, bool $Active = true, bool $HttpActive = true, int $Method = 1, string $Payload = "%deviceid\r\n%sensorid"): string
    {
        $Radio = fn (string $Field, int $Value, bool $Checked): string => '<input type="radio" class="hidden radio " name="' . $Field . '" value="' . $Value . '" ' . ($Checked ? 'checked ' : '') . ' id="' . rtrim($Field, '_9') . $Value . '" >';
        return '<form id="objectdataform"><input type="hidden" name="id" value="4002">'
            . '<input class="text"  data-rule-required="true" type="text" name="name_" id="name_" autocomplete="off" value="' . $Name . '" >'
            . $Radio('active_', 1, $Active) . $Radio('active_', 0, !$Active)
            . $Radio('postpone_', 0, true) . $Radio('summode_', 0, true)
            . '<input class="toggleFieldset GroupShowHide checkbox" type="checkbox" name="active_1" id="active_1" value="1" style="display: none; ">'
            . '<input class="toggleFieldset GroupShowHide checkbox" type="checkbox" name="active_9" id="active_9" value="9" ' . ($HttpActive ? 'checked="checked" ' : '') . 'style="display: none; ">'
            . '<input class="text"  data-rule-required="true" type="text" name="url_9" id="url_9" autocomplete="off" value="' . $Url . '" >'
            . $Radio('httpmethod_9', 0, $Method == 0) . $Radio('httpmethod_9', 1, $Method == 1) . $Radio('httpmethod_9', 2, $Method == 2)
            . '<textarea class="textarea"  id="payload_9" name="payload_9" rows="2" >' . $Payload . '</textarea></form>';
    }

    private static function triggerTable(): string
    {
        return '{"prtg-version":"26.4.126.1836","treesize":3,"triggers":['
            . '{"content":{"type":"state","offnotificationid":"2754|IPS|http:HTTP","escnotificationid":"-1|Keine|","nodest":"Fehler","onnotificationid":"2754|IPS|http:HTTP"},"content_raw":"","objid":1,"objid_raw":1},'
            . '{"content":{"type":"state","offnotificationid":"-1|Keine|","escnotificationid":"2754|IPS|http:HTTP","nodest":"Warnung","onnotificationid":"300|Mail|email:Mail"},"content_raw":"","objid":2,"objid_raw":2},'
            . '{"content":"","content_raw":"","objid":3,"objid_raw":3}]}';
    }
}
