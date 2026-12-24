<?php

declare(strict_types=1);

eval('declare(strict_types=1);namespace PRTGIO {?>' . file_get_contents(__DIR__ . '/../libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace PRTGIO {?>' . file_get_contents(__DIR__ . '/../libs/helper/DebugHelper.php') . '}');
require_once __DIR__ . '/../libs/PRTGServerAddress.php';
require_once __DIR__ . '/../libs/PRTGConstants.php';
require_once __DIR__ . '/../libs/PRTGNotification.php';

/*
 * @addtogroup prtg
 * @{
 *
 * @package       PRTG
 * @file          module.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2025 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       2.60
 *
 */

/**
 * PRTGIO Klasse für die Kommunikation mit PRTG.
 * Erweitert IPSModule.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2025 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       2.60
 *
 * @example <b>Ohne</b>
 *
 * @property string $Url
 * @property string $Hash
 * @property int $State
 * @property array $SensorCounters Zählerstände der letzten Abfrage des Symcon-Sensors
 * @method bool RegisterHook(string $WebHook)
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 */
class PRTGIO extends IPSModuleStrict
{
    use \PRTGIO\BufferHelper;
    use \PRTGIO\DebugHelper;
    use \prtg\ServerAddress;
    use \prtg\FormEdit;

    public const isConnected = IS_ACTIVE;
    public const isInActive = IS_INACTIVE;
    public const isDisconnected = IS_EBASE + 1;
    public const isUnauthorized = IS_EBASE + 2;
    public const isURLnotValid = IS_EBASE + 3;

    public const GraphPNG = 1;
    public const GraphSVG = 2;

    /** Höchstzahl der Kanäle je Sensor in PRTG. */
    private const SensorMaxChannels = 50;

    /** @var int Zeichen einer unerwarteten Antwort, die in der Fehlermeldung stehen */
    private const AnswerExcerptLength = 100;

    /** Content-Type der Anfragen an die API bzw. an Formulare der Weboberfläche von PRTG. */
    private const ContentJson = 'application/json; charset=UTF-8';
    private const ContentForm = 'application/x-www-form-urlencoded';

    /** Wert des Attributs ConsumerAddress, solange die Adresse des Ereignis-WebHooks nicht ermittelt werden konnte. */
    private const InvalidAddress = 'Invalid';

    /** Zeitlimit einer Anfrage an PRTG in Sekunden: Standardwert und Grenzen des Formulars. */
    private const DefaultTimeout = 5;
    private const MinTimeout = 1;
    private const MaxTimeout = 60;

    /**
     * Technischer Grund der letzten Anfrage: HTTP-Code, Dauer und ggf. cURL-Fehler (nur innerhalb eines Aufrufs gültig).
     *
     * @var string
     */
    private string $RequestDetail = '';

    /** @var array $http_error */
    private static $http_error =
        [
            418 => ['Could not connect to host, maybe i am a teapot?', self::isDisconnected],
            404 => ['Service not Found', self::isDisconnected],
            401 => ['Unauthorized', self::isUnauthorized],
            500 => ['Server error', self::isDisconnected],
            501 => ['Webhook invalid', self::isDisconnected]
        ];

    /** @var array $SSLError */
    private static $SSLError = [
        0  => 'no connect',
        1  => 'unspecified error',
        2  => 'unable to get issuer certificate',
        3  => 'unable to get certificate CRL',
        4  => "unable to decrypt certificate's signature",
        5  => "unable to decrypt CRL's signature",
        6  => 'unable to decode issuer public key',
        7  => 'certificate signature failure',
        8  => 'CRL signature failure',
        9  => 'certificate is not yet valid',
        10 => 'certificate has expired',
        11 => 'CRL is not yet valid',
        12 => 'CRL has expired',
        13 => "format error in certificate's notBefore field",
        14 => "format error in certificate's notAfter field",
        15 => "format error in CRL's lastUpdate field",
        16 => "format error in CRL's nextUpdate field",
        17 => 'out of memory',
        18 => 'self signed certificate',
        19 => 'self signed certificate in certificate chain',
        20 => 'unable to get local issuer certificate',
        21 => 'unable to verify the first certificate',
        22 => 'certificate chain too long',
        23 => 'certificate revoked',
        24 => 'invalid CA certificate',
        25 => 'path length constraint exceeded',
        26 => 'unsupported certificate purpose',
        27 => 'certificate not trusted',
        28 => 'certificate rejected',
        29 => 'subject issuer mismatch',
        30 => 'authority and subject key identifier mismatch',
        31 => 'authority and issuer serial number mismatch',
        32 => 'key usage does not include certificate signing',
        50 => 'application verification failure'
    ];

    /**
     * Create
     *
     * Registriert Eigenschaften, Attribute und Timer und initialisiert die Buffer.
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyBoolean(\prtg\Property::Open, false);
        $this->RegisterPropertyString(\prtg\Property::Host, 'http://');
        $this->RegisterPropertyString(\prtg\Property::Username, '');
        $this->RegisterPropertyString(\prtg\Property::Password, '');
        $this->RegisterPropertyBoolean(\prtg\Property::NoCertCheck, false);
        $this->RegisterPropertyBoolean(\prtg\Property::NoPeerVerify, false);
        $this->RegisterPropertyBoolean(\prtg\Property::NoHostVerify, false);
        $this->RegisterPropertyString(\prtg\Property::ReturnIP, '');
        $this->RegisterPropertyInteger(\prtg\Property::ReturnPort, 3777);
        $this->RegisterPropertyBoolean(\prtg\Property::ReturnProtocol, false);
        // Basic-Auth für Abrufe über den WebHook (Symcon-Sensor, Graphen); leer = ohne Anmeldung.
        $this->RegisterPropertyString(\prtg\Property::HookUsername, '');
        $this->RegisterPropertyString(\prtg\Property::HookPassword, '');
        // Auch Ereignisse von PRTG (POST) erfordern die Anmeldung; die Ereignis-URL enthält dann die Zugangsdaten.
        $this->RegisterPropertyBoolean(\prtg\Property::HookProtectEvents, false);
        // Laufwerke des Symcon-Sensors; leere Liste = Werkseinstellung (nur das Systemlaufwerk).
        $this->RegisterPropertyString(\prtg\Property::Drives, '[]');
        // Zeitlimit einer Anfrage an PRTG in Sekunden.
        $this->RegisterPropertyInteger(\prtg\Property::Timeout, self::DefaultTimeout);
        $this->RegisterAttributeString(\prtg\Attribute::ConsumerAddress, self::InvalidAddress);
        $this->Url = '';
        $this->Hash = '';
        $this->State = self::isInActive;
        $this->SensorCounters = [];
        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
        }
    }

    /**
     * ApplyChanges
     *
     * Wendet die Konfiguration an: WebHook registrieren, URL prüfen, Adresse des Ereignis-WebHooks ermitteln und bei PRTG anmelden (Passwort-Hash).
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        $this->Url = '';
        $this->Hash = '';
        $this->SensorCounters = [];
        $this->RegisterHook('PRTG' . $this->InstanceID);

        parent::ApplyChanges();
        // Unabhängig vom Zustand der Verbindung, auch wenn die Instanz inaktiv ist.
        $this->SetSummary($this->GetServerAddress($this->ReadPropertyString(\prtg\Property::Host)));
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        if ($this->CheckHost()) {
            if (!$this->GetConsumerAddress()) {
                $this->SetStatus(self::$http_error[501][1]);
                return;
            }
            if (!$this->GetPasswordHash()) {
                return;
            }
        } else {
            return;
        }
    }

    /**
     * MessageSink
     *
     * Verarbeitet den Start von Symcon.
     *
     * @param int $TimeStamp Zeitpunkt der Nachricht
     * @param int $SenderID Objekt-ID des Absenders
     * @param int $Message Nachrichtentyp (z.B. IM_CHANGESTATUS)
     * @param array $Data Daten der Nachricht
     * @return void
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        switch ($Message) {
            case IPS_KERNELSTARTED:
                IPS_RequestAction($this->InstanceID, \prtg\Action::KernelReady, true);
                break;
        }
    }

    /**
     * RequestAction
     *
     * Interne Aktionen (Start von Symcon).
     *
     * @param string $Ident Ident der Aktion
     * @param mixed $Value Parameter der Aktion
     * @return void
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident == \prtg\Action::KernelReady) {
            $this->KernelReady();
            return;
        }
    }

    /**
     * CheckNotification
     *
     * IPS Instanz-Funktion PRTG_CheckNotification
     * Prüft, ob in PRTG eine Benachrichtigungsvorlage mit der URL des Ereignis-WebHooks existiert,
     * ob sie richtig eingestellt ist und ob Trigger der obersten Gruppe sie verwenden.
     * Im Fehlerfall wird eine Fehlermeldung ausgegeben (der Aufrufer erhält false).
     *
     * @return string Ergebnis der Prüfung als Text
     */
    public function CheckNotification(): string
    {
        if ($this->State != self::isConnected) {
            echo $this->Translate('PRTG not reachable') . PHP_EOL;
            return '';
        }
        $ConsumerAddress = $this->ReadAttributeString(\prtg\Attribute::ConsumerAddress);
        if ($ConsumerAddress == self::InvalidAddress) {
            echo $this->Translate('Couldn\'t determine webhook') . PHP_EOL;
            return '';
        }
        $EventUrl = $this->GetEventUrl($ConsumerAddress);
        $List = json_decode($this->RequestRaw('api/table.json', ['content' => 'notifications', 'columns' => 'objid,name']), true);
        if (!is_array($List) || !isset($List['notifications'])) {
            echo $this->Translate('The notification templates could not be read from PRTG.') . ' (' . $this->RequestDetail . ')' . PHP_EOL;
            return '';
        }
        $Triggers = json_decode($this->RequestRaw('api/table.json', ['content' => 'triggers', 'id' => 0, 'columns' => 'content,objid']), true);
        $Lines = [sprintf($this->Translate('Event hook: %s'), \prtg\Notification::MaskUrl($EventUrl))];
        $Unreadable = 0;
        $Templates = $this->FindNotificationTemplates($List, $EventUrl, $Unreadable);
        foreach ($Templates as $TemplateId => $Template) {
            $Problems = \prtg\Notification::GetProblems($Template, $EventUrl);
            $Lines[] = '';
            $Lines[] = sprintf($this->Translate('Notification template "%s" (ID %d): %s'), $Template['Name'], $TemplateId, $this->Translate(count($Problems) ? 'Faulty' : 'OK'));
            foreach ($Problems as $Problem) {
                $Lines[] = '- ' . $this->Translate($Problem);
            }
            if (!is_array($Triggers)) {
                $Lines[] = '- ' . $this->Translate('The triggers could not be read from PRTG.');
                continue;
            }
            $Count = \prtg\Notification::CountTriggers($Triggers, $TemplateId);
            if ($Count > 0) {
                $Lines[] = sprintf($this->Translate('Triggers of the root group using this template: %d'), $Count);
            } else {
                $Lines[] = '- ' . $this->Translate('No trigger of the root group uses this template. Triggers of groups, devices and sensors are not checked.');
            }
        }
        if (count($Templates) == 0) {
            $Lines[] = '';
            $Lines[] = $this->Translate('No notification template with this URL found in PRTG.');
        }
        if ($Unreadable > 0) {
            $Lines[] = '';
            $Lines[] = sprintf($this->Translate('Notification templates which could not be read (missing rights of the PRTG user?): %d'), $Unreadable);
        }
        return implode(PHP_EOL, $Lines);
    }

    /**
     * CreateNotification
     *
     * IPS Instanz-Funktion PRTG_CreateNotification
     * Legt in PRTG eine Benachrichtigungsvorlage mit der URL des Ereignis-WebHooks an (HTTP-Aktion, POST).
     * Gibt es schon eine Vorlage mit dieser URL, wird nichts angelegt. Trigger werden nicht angelegt.
     * Im Fehlerfall wird eine Fehlermeldung ausgegeben (der Aufrufer erhält false).
     *
     * @return string Ergebnis als Text
     */
    public function CreateNotification(): string
    {
        if ($this->State != self::isConnected) {
            echo $this->Translate('PRTG not reachable') . PHP_EOL;
            return '';
        }
        $ConsumerAddress = $this->ReadAttributeString(\prtg\Attribute::ConsumerAddress);
        if ($ConsumerAddress == self::InvalidAddress) {
            echo $this->Translate('Couldn\'t determine webhook') . PHP_EOL;
            return '';
        }
        $EventUrl = $this->GetEventUrl($ConsumerAddress);
        $Query = ['content' => 'notifications', 'columns' => 'objid,name'];
        $List = json_decode($this->RequestRaw('api/table.json', $Query), true);
        if (!is_array($List) || !isset($List['notifications'])) {
            echo $this->Translate('The notification templates could not be read from PRTG.') . ' (' . $this->RequestDetail . ')' . PHP_EOL;
            return '';
        }
        $Unreadable = 0;
        $Templates = $this->FindNotificationTemplates($List, $EventUrl, $Unreadable);
        if ($Unreadable > 0) {
            // Ohne Leserecht lässt sich nicht ausschließen, dass es die Vorlage schon gibt.
            echo sprintf($this->Translate('Notification templates which could not be read (missing rights of the PRTG user?): %d'), $Unreadable) . PHP_EOL;
            return '';
        }
        if (count($Templates) > 0) {
            return sprintf($this->Translate('Nothing created: The notification template "%s" (ID %d) already uses this URL.'), current($Templates)['Name'], key($Templates));
        }
        $Name = 'Symcon (ID ' . $this->InstanceID . ')';
        $HttpCode = 0;
        $this->SendRequest($this->CreateQueryURL('editsettings', []), $HttpCode, http_build_query(\prtg\Notification::GetCreateData($Name, $EventUrl)), false, self::ContentForm);
        // PRTG meldet einen Erfolg nicht eindeutig, deshalb die Vorlage erneut suchen und prüfen.
        $List = json_decode($this->RequestRaw('api/table.json', $Query), true);
        $Templates = is_array($List) ? $this->FindNotificationTemplates($List, $EventUrl, $Unreadable) : [];
        if (count($Templates) == 0) {
            echo $this->Translate('The notification template could not be created in PRTG (missing rights of the PRTG user?).') . ' (' . $this->RequestDetail . ')' . PHP_EOL;
            return '';
        }
        $Lines = [sprintf($this->Translate('Notification template "%s" (ID %d) created in PRTG.'), current($Templates)['Name'], key($Templates))];
        foreach (\prtg\Notification::GetProblems(current($Templates), $EventUrl) as $Problem) {
            $Lines[] = '- ' . $this->Translate($Problem);
        }
        $Lines[] = $this->Translate('Triggers are not created: Add this template to the triggers in PRTG.');
        return implode(PHP_EOL, $Lines);
    }

    /**
     * GetGraph
     *
     * IPS Instanz-Funktion PRTG_GetGraph
     * Liefert einen Graphen aus PRTG. Im Fehlerfall wird eine Fehlermeldung ausgegeben (der Aufrufer erhält false).
     *
     * @param int  $Type         Typ des Graphen
     *                           enum[1=PNG, 2=SVG]
     * @param int  $SensorId     Objekt-ID des Sensors
     * @param int  $GraphId      Zeitbereich des Graphen
     *                           enum[0=live, 1=last 48 hours, 2=30 days, 3=365 days]
     * @param int  $Width        Breite des Graphen in Pixel.
     * @param int  $Height       Höhe des Graphen in Pixel.
     * @param int  $Theme        Darstellung
     *                           enum[0,1,2,3]
     * @param int  $BaseFontSize Schriftgröße, 10 ist Standard
     * @param bool $ShowLegend   Legende Anzeigen
     *
     * @return string Bilddaten des Graphen
     */
    public function GetGraph(int $Type, int $SensorId, int $GraphId, int $Width, int $Height, int $Theme, int $BaseFontSize, bool $ShowLegend): string
    {
        $Error = '';
        $Graph = $this->FetchGraph($Type, $SensorId, $GraphId, $Width, $Height, $Theme, $BaseFontSize, $ShowLegend, $Error);
        if ($Graph === false) {
            echo $this->Translate($Error) . PHP_EOL;
            return '';
        }
        return $Graph;
    }

    /**
     * ForwardData
     *
     * Führt eine Anfrage eines Kindes an PRTG aus.
     *
     * @param string $JSONString Anfrage als JSON mit Uri, QueryData und PostData
     * @return string Serialisiertes Ergebnis; Fehler im Feld Error (HTTP-Code oder Status des IO)
     */
    public function ForwardData(string $JSONString): string
    {
        $Json = json_decode($JSONString, true);
        // Fehler (HTTP-Code oder Status des IO) gehen im Feld 'Error' an das Kind zurück.
        // Das Kind meldet sie bei Aufrufen durch den Nutzer an den Aufrufer, bei Timern und Ereignissen nur im Debug.
        $Result = $this->SendData($Json['Uri'], $Json['QueryData'], $Json['PostData']);
        return serialize($Result);
    }

    /**
     * GetConfigurationForm
     *
     * Ergänzt das Formular um die Adresse des Ereignis-WebHooks und die Laufwerke des Symcon-Sensors.
     *
     * @return string Formular als JSON
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        if ($this->GetStatus() == IS_CREATING) {
            return json_encode($Form);
        }
        $this->SetFormField($Form, \prtg\Property::Drives, 'values', $this->GetDriveFormValues(Sys_GetHardDiskInfo(), $this->GetDriveSelection()));
        $ConsumerAddress = $this->ReadAttributeString(\prtg\Attribute::ConsumerAddress);
        $Error = '';
        if (IPS_GetOption('NATSupport') && (IPS_GetOption('NATPublicIP') == '') && ($this->ReadPropertyString(\prtg\Property::ReturnIP) == '')) {
            $Error = 'NAT support is active, but no public address is set.';
        } elseif (($ConsumerAddress == self::InvalidAddress) && $this->ReadPropertyBoolean(\prtg\Property::Open)) {
            $Error = 'Couldn\'t determine webhook';
        }
        if ($Error != '') {
            $this->SetFormField($Form, \prtg\FormField::ErrorPopup, 'visible', true);
            $this->SetFormField($Form, \prtg\FormField::ErrorTitle, 'caption', $this->Translate('Error'));
            $this->SetFormField($Form, \prtg\FormField::ErrorText, 'caption', $this->Translate($Error));
        }
        $this->SetFormField($Form, \prtg\FormField::EventHook, 'caption', ($ConsumerAddress == self::InvalidAddress) ? $this->Translate($ConsumerAddress) : $this->GetEventUrl($ConsumerAddress));
        return json_encode($Form);
    }

    /**
     * ProcessHookdata
     *
     * Verarbeitet Anfragen an den WebHook: Ereignisse von PRTG (POST), Graphen und Daten für den Symcon-Sensor (GET, optional mit Basic-Authentifizierung).
     *
     * @return void
     */
    protected function ProcessHookdata(): void
    {
        header('X-Powered-By: Symcon ' . IPS_GetKernelVersion());
        if (!($this->State == self::isConnected)) {
            header('HTTP/1.0 404 Not Found');
            header('Content-type: text/plain');
            echo 'Not Found!' . PHP_EOL;
            echo 'Webhook available.';
            return;
        }
        if (!$this->IsHookRequestAllowed((string) $_SERVER['REQUEST_METHOD'])) {
            // PRTG sendet die Zugangsdaten aus der URL der HTTP-Aktion erst nach dieser Aufforderung.
            header('WWW-Authenticate: Basic realm="Symcon PRTG"');
            header('HTTP/1.0 401 Unauthorized');
            header('Content-type: text/plain');
            echo 'Unauthorized';
            return;
        }
        switch ($_SERVER['REQUEST_METHOD']) {
            case 'GET':
                if (isset($_GET['graph'])) {
                    $Type = match ($_GET['graph']) {
                        'png'   => self::GraphPNG,
                        'svg'   => self::GraphSVG,
                        default => 0
                    };
                    $Error = '';
                    $Graph = $this->FetchGraph(
                        $Type,
                        (int) ($_GET['id'] ?? 0),
                        (int) ($_GET['graphid'] ?? 0),
                        (int) ($_GET['width'] ?? 800),
                        (int) ($_GET['height'] ?? 400),
                        (int) ($_GET['theme'] ?? 0),
                        (int) ($_GET['basefontsize'] ?? 10),
                        (bool) ($_GET['showlegend'] ?? true),
                        $Error
                    );
                    if ($Graph === false) {
                        header('HTTP/1.0 400 Bad Request');
                        header('Content-type: text/plain');
                        echo $Error;
                        return;
                    }
                    header(($Type == self::GraphPNG) ? 'Content-Type: image/png' : 'Content-Type: image/svg+xml');
                    echo $Graph;
                    return;
                }
                if (isset($_SERVER['HTTP_SENSORID'])) {
                    header('Content-Type: application/json');
                    echo $this->FetchIPSSensorData();
                    return;
                }
                header('HTTP/1.0 404 Not Found');
                header('Content-type: text/plain');
                echo 'Not Found!' . PHP_EOL;
                echo 'Webhook available.';
                return;
            case 'POST':
                $Data = explode("\r\n", rawurldecode(file_get_contents('php://input')));
                $this->SendDebug('PRTG EVENT', $Data, 0);
                foreach ($Data as $ObjId) {
                    $Sensor = ['objid' => (int) $ObjId, 'DataID' => \prtg\DataID::ToChildren];
                    $this->SendDataToChildren(json_encode($Sensor));
                }
                break;
        }
    }

    /**
     * SetStatus
     *
     * Setzt den Instanzstatus und merkt ihn im Buffer State.
     *
     * @param int $InstanceStatus Neuer Status
     * @return bool Ergebnis von IPSModuleStrict::SetStatus
     */
    protected function SetStatus(int $InstanceStatus): bool
    {
        $this->State = $InstanceStatus;
        return parent::SetStatus($InstanceStatus);
    }

    /**
     * KernelReady
     *
     * Wird nach dem Start von Symcon ausgeführt und wendet die Konfiguration an.
     *
     * @return void
     */
    private function KernelReady(): void
    {
        $this->UnregisterMessage(0, IPS_KERNELSTARTED);
        $this->ApplyChanges();
    }

    /**
     * GetConsumerAddress
     *
     * Ermittelt die Adresse des Ereignis-WebHooks (beachtet NAT und die Experteneinstellungen) und zeigt sie im Formular an.
     *
     * @return bool true, wenn eine gültige Adresse ermittelt wurde
     */
    private function GetConsumerAddress(): bool
    {
        $Port = $this->ReadPropertyInteger(\prtg\Property::ReturnPort);
        $Protocol = $this->ReadPropertyBoolean(\prtg\Property::ReturnProtocol) ? 'https' : 'http';
        if (IPS_GetOption('NATSupport')) {
            $ip = $this->ReadPropertyString(\prtg\Property::ReturnIP);
            if ($ip == '') {
                $ip = IPS_GetOption('NATPublicIP');
                if ($ip == '') {
                    $this->SendDebug('NAT enabled ConsumerAddress', 'Invalid', 0);
                    $this->UpdateFormField(\prtg\FormField::EventHook, 'caption', $this->Translate('NATPublicIP is missing in special switches!'));
                    $this->WriteAttributeString(\prtg\Attribute::ConsumerAddress, self::InvalidAddress);
                    $this->ShowLastError('Error', $this->Translate('NAT support is active, but no public address is set.'));
                    return false;
                }
            }
            $Debug = 'NAT enabled ConsumerAddress';
        } else {
            $ip = $this->ReadPropertyString(\prtg\Property::ReturnIP);
            if ($ip == '') {
                $sock = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
                socket_bind($sock, '0.0.0.0', 0);
                $Host = parse_url($this->Url);
                @socket_connect($sock, $Host['host'], $Host['port']);
                $ip = '';
                socket_getsockname($sock, $ip);
                @socket_close($sock);
                if ($ip == '0.0.0.0') {
                    $this->SendDebug('ConsumerAddress', 'Invalid', 0);
                    $this->UpdateFormField(\prtg\FormField::EventHook, 'caption', $this->Translate('Invalid'));
                    $this->WriteAttributeString(\prtg\Attribute::ConsumerAddress, self::InvalidAddress);
                    return false;
                }
            }
            $Debug = 'ConsumerAddress';
        }
        $Url = $Protocol . '://' . $ip . ':' . $Port . '/hook/PRTG' . $this->InstanceID;
        $this->SendDebug($Debug, $Url, 0);
        $this->UpdateFormField(\prtg\FormField::EventHook, 'caption', $this->GetEventUrl($Url));
        $this->WriteAttributeString(\prtg\Attribute::ConsumerAddress, $Url);
        return true;
    }

    /**
     * ShowLastError
     *
     * Zeigt eine Fehlermeldung als Popup im Formular an.
     *
     * @param string $ErrorMessage Text der Meldung (wird übersetzt)
     * @param string $ErrorTitle Titel des Popups (wird übersetzt)
     * @return void
     */
    private function ShowLastError(string $ErrorMessage, string $ErrorTitle = 'Error'): void
    {
        usleep(500000);
        $this->UpdateFormField(\prtg\FormField::ErrorTitle, 'caption', $this->Translate($ErrorTitle));
        $this->UpdateFormField(\prtg\FormField::ErrorText, 'caption', $this->Translate($ErrorMessage));
        $this->UpdateFormField(\prtg\FormField::ErrorPopup, 'visible', true);
    }

    /**
     * FetchIPSSensorData
     *
     * Liefert JSON-Daten für eine HTTP-Abfrage von PRTG an den IPS-Webhook.
     *
     * @return string JSON-String für PRTG HTTP-Daten-Sensor
     */
    private function FetchIPSSensorData(): string
    {
        $Channels = [];
        $ThreadList = IPS_GetScriptThreadList();
        $ThreadCount = max(count($ThreadList), 1);
        $Busy = 0;
        $ExecutionAvg = 0;
        $PeakMemoryUsage = 0;
        foreach ($ThreadList as $ThreadId) {
            $Thread = IPS_GetScriptThread($ThreadId);
            $ExecutionAvg += $Thread['ExecutionAvg'];
            $PeakMemoryUsage += $Thread['PeakMemoryUsage'];
            if ($Thread['Sender']) {
                $Busy++;
            }
        }
        $Channels[] = ['channel' => 'PHP Threads', 'value' => $Busy, 'unit' => 'Count', 'limitmaxwarning' => (int) ($ThreadCount / 100 * 50), 'limitmaxerror' => (int) ($ThreadCount / 100 * 90), 'limitmode' => 1];
        $Channels[] = ['channel' => 'PHP Threads duration (avg)', 'value' => (int) ($ExecutionAvg / $ThreadCount), 'customunit' => 'ms', 'limitmaxwarning' => ($ThreadCount * 9), 'limitmaxerror' => ($ThreadCount * 10), 'limitmode' => 1];
        $MemLimit = ini_parse_quantity(ini_get('memory_limit'));
        $Channels[] = ['channel' => 'PHP Threads memory usage (avg)', 'value' => (int) ($PeakMemoryUsage / $ThreadCount), 'unit' => 'BytesMemory', 'limitmaxwarning' => (int) ($MemLimit / 100 * 75), 'limitmaxerror' => (int) ($MemLimit / 100 * 90), 'limitmode' => 1];
        $Channels[] = ['channel' => 'IPS Objects', 'value' => count(IPS_GetObjectList()), 'unit' => 'Count', 'limitmaxwarning' => 45000, 'limitmaxerror' => 50000, 'limitmode' => 1];
        $Channels[] = ['channel' => 'Kernel Uptime', 'value' => time() - IPS_GetKernelStartTime(), 'unit' => 'TimeSeconds'];
        // Ohne Grenzwert: Instanzen dauerhaft nicht erreichbarer Geräte würden den Sensor sonst ständig auf Warnung setzen.
        $Channels[] = ['channel' => 'Instances with error', 'value' => $this->CountInstancesWithError(), 'unit' => 'Count'];

        $UtilsId = IPS_GetInstanceListByModuleID(\prtg\ModuleID::UtilControl)[0];
        $VarId = @IPS_GetObjectIDByIdent('LicenseSubscription', $UtilsId);
        if ($VarId > 0) {
            $Channels[] = ['channel' => 'License Subscription', 'value' => GetValueInteger($VarId) - time(), 'unit' => 'TimeSeconds', 'limitminwarning' => 30 * 24 * 60 * 60, 'limitminerror' => 0, 'limitmode' => 1];
        }

        // Meldungen je Minute seit der letzten Abfrage. Die Statistik zählt seit dem letzten Zurücksetzen,
        // daher die Differenz zur letzten Abfrage. Ohne Vorwert (erste Abfrage, Zurücksetzen) gilt der Mittelwert seit dem Zurücksetzen.
        $LogMessages = UC_GetLogMessageStatistics($UtilsId);
        $KernelMessages = UC_GetKernelStatistics($UtilsId);
        $Counters = [];
        foreach ($LogMessages as $Key => $Value) {
            // Nur die Zähler je Meldungstyp (MessageErrorCount …), nicht MessageTimeStamp/ResetTimeStamp.
            if (str_ends_with($Key, 'Count')) {
                $Counters[$Key] = (int) $Value;
            }
        }
        $Counters['MessageSlowCounter'] = (int) $KernelMessages['MessageSlowCounter'];
        $Rates = $this->GetRatesPerMinute($Counters);
        $LogMinutes = max((time() - $LogMessages['ResetTimeStamp']) / 60, 1);
        $KernelMinutes = max((time() - IPS_GetKernelStartTime()) / 60, 1);
        foreach ($Counters as $Key => $Value) {
            if ($Key == 'MessageSlowCounter') {
                continue;
            }
            $MessageChannel = match ($Key) {
                'MessageWarningCount' => ['limitmaxwarning' => 10, 'limitmaxerror' => 20, 'limitmode' => 1],
                'MessageErrorCount'   => ['limitmaxwarning' => 5, 'limitmaxerror' => 10, 'limitmode' => 1],
                default               => []
            };
            // MessageErrorCount → „Message Error“ (Kanalnamen wie bisher, sonst legt PRTG neue Kanäle an).
            $Name = 'Message ' . substr($Key, 7, -5);
            $Rate = $Rates[$Key] ?? ($Value / $LogMinutes);
            $Channels[] = array_merge($MessageChannel, ['channel' => $Name, 'value' => (int) round($Rate), 'unit' => 'Custom', 'customunit' => '#/Min.']);
        }
        $Channels[] = [
            'channel'         => 'Message Slow',
            'value'           => $Rates['MessageSlowCounter'] ?? ($Counters['MessageSlowCounter'] / $KernelMinutes),
            'float'           => 1,
            'unit'            => 'Custom',
            'customunit'      => '#/Min.',
            'limitmaxwarning' => 0.1,
            'limitmaxerror'   => 1,
            'limitmode'       => 1
        ];
        $Channels[] = ['channel' => 'Message Slow Counter', 'value' => $Counters['MessageSlowCounter'], 'unit' => 'Count'];
        $Channels[] = ['channel' => 'Message Queue Size', 'value' => (int) $KernelMessages['MessageQueueSize'], 'unit' => 'Count', 'limitmaxwarning' => 1, 'limitmaxerror' => 5, 'limitmode' => 1];
        // Verbindungen: interne Befehle, nicht in jeder Version vorhanden.
        if (function_exists('IPS_GetActiveWebServerConnections')) {
            $Channels[] = ['channel' => 'WebServer Connections', 'value' => @IPS_GetActiveWebServerConnections(), 'unit' => 'Count'];
        }
        if (function_exists('IPS_GetActiveWebSocketConnections')) {
            $Channels[] = ['channel' => 'WebSocket Connections', 'value' => @IPS_GetActiveWebSocketConnections(), 'unit' => 'Count'];
        }

        $ProcessInfo = Sys_GetProcessInfo();
        $Channels[] = ['channel' => 'Process Handles', 'value' => $ProcessInfo['IPS_HANDLECOUNT'], 'unit' => 'Count'];
        $Channels[] = ['channel' => 'Process Threads', 'value' => $ProcessInfo['IPS_NUMTHREADS'], 'unit' => 'Count'];
        $Channels[] = ['channel' => 'Process Virtualsize', 'value' => $ProcessInfo['IPS_VIRTUALSIZE'], 'unit' => 'BytesMemory'];
        $Channels[] = ['channel' => 'Process Workingsetsize', 'value' => $ProcessInfo['IPS_WORKINGSETSIZE'], 'unit' => 'BytesMemory'];
        $Channels[] = ['channel' => 'Process Pagefile', 'value' => $ProcessInfo['IPS_PAGEFILE'], 'unit' => 'BytesMemory'];
        $Channels[] = ['channel' => 'Process Count', 'value' => $ProcessInfo['PROCESSCOUNT'], 'unit' => 'Count'];
        $MemoryInfo = Sys_GetMemoryInfo();
        $Channels[] = ['channel' => 'System RAM Physical Free', 'value' => $MemoryInfo['AVAILPHYSICAL'] / $MemoryInfo['TOTALPHYSICAL'] * 100, 'float' => 1, 'unit' => 'Percent', 'limitminwarning' => 20, 'limitminerror' => 5, 'limitmode' => 1];
        if ($MemoryInfo['TOTALPAGEFILE'] == 0) {
            $MemoryInfo['AVAILPAGEFILE'] = 1;
            $MemoryInfo['TOTALPAGEFILE'] = 1;
        }
        $Channels[] = ['channel' => 'System RAM Pagefile Free', 'value' => $MemoryInfo['AVAILPAGEFILE'] / $MemoryInfo['TOTALPAGEFILE'] * 100, 'float' => 1, 'unit' => 'Percent', 'limitminwarning' => 20, 'limitminerror' => 5, 'limitmode' => 1];
        $Channels[] = ['channel' => 'System RAM Virtual Free', 'value' => $MemoryInfo['AVAILVIRTUAL'] / $MemoryInfo['TOTALVIRTUAL'] * 100, 'float' => 1, 'unit' => 'Percent', 'limitminwarning' => 20, 'limitminerror' => 5, 'limitmode' => 1];
        $Drives = $this->FilterDrives(Sys_GetHardDiskInfo());
        $ActiveDrives = $this->GetActiveDrives($Drives, $this->GetDriveSelection(), IPS_GetKernelPlatform());
        foreach ($Drives as $Value) {
            if (!in_array($Value['LETTER'], $ActiveDrives, true)) {
                continue;
            }
            if ($Value['LABEL'] == '') {
                $Name = $Value['LETTER'];
            } else {
                $Name = $Value['LABEL'] . '(' . $Value['LETTER'] . ')';
            }
            $Channels[] = ['channel' => 'Disk ' . $Name, 'value' => $Value['FREE'] / $Value['TOTAL'] * 100, 'float' => 1, 'unit' => 'Percent', 'limitminwarning' => 20, 'limitminerror' => 5, 'limitmode' => 1];
            $Channels[] = ['channel' => 'Disk ' . $Name . ' Free', 'value' => (int) $Value['FREE'], 'unit' => 'BytesDisk'];
        }
        // CPU: Mittelwert immer, einzelne Kerne nur solange PRTG nicht mehr als 50 Kanäle je Sensor bekommt.
        $Cores = [];
        foreach (Sys_GetCPUInfo() as $Key => $Value) {
            $Name = explode('_', $Key);
            $Channel = ['channel' => 'System CPU ' . $Name[1], 'value' => $Value, 'float' => 1, 'unit' => 'CPU', 'limitmaxwarning' => 70, 'limitmaxerror' => 90, 'limitmode' => 1];
            if ($Name[1] == 'AVG') {
                $Channels[] = $Channel;
            } else {
                $Cores[] = $Channel;
            }
        }
        if (count($Channels) + count($Cores) <= self::SensorMaxChannels) {
            $Channels = array_merge($Channels, $Cores);
        }
        $Result = ['prtg' => ['error' => 0, 'result' => array_slice($Channels, 0, self::SensorMaxChannels)]];
        return json_encode($Result);
    }

    /**
     * Liefert die gespeicherte Auswahl der Laufwerke.
     *
     * @return array Zeilen mit Letter und Active, leer = Werkseinstellung
     */
    private function GetDriveSelection(): array
    {
        $Selection = json_decode($this->ReadPropertyString(\prtg\Property::Drives), true);
        return is_array($Selection) ? $Selection : [];
    }

    /**
     * Entfernt Einträge ohne Größe (z.B. leere Wechsellaufwerke) und die Anzahl (NUMDRIVES).
     *
     * @param array $Drives Ergebnis von Sys_GetHardDiskInfo
     *
     * @return array Laufwerke mit LETTER, LABEL, TOTAL und FREE
     */
    private function FilterDrives(array $Drives): array
    {
        return array_values(array_filter($Drives, fn (mixed $Drive): bool => is_array($Drive) && ($Drive['TOTAL'] > 0)));
    }

    /**
     * Liefert die Laufwerke, die an PRTG gemeldet werden.
     * Ist noch keine Auswahl gespeichert, ist das nur das Systemlaufwerk.
     *
     * @param array $Drives Laufwerke aus FilterDrives
     * @param array $Selection Gespeicherte Auswahl
     * @param string $Platform Ergebnis von IPS_GetKernelPlatform
     *
     * @return string[] LETTER der Laufwerke
     */
    private function GetActiveDrives(array $Drives, array $Selection, string $Platform): array
    {
        if (count($Selection)) {
            return array_column(array_filter($Selection, fn (array $Row): bool => $Row['Active']), 'Letter');
        }
        $Letters = array_column($Drives, 'LETTER');
        if ($Platform == 'Windows') {
            $SystemDrive = strtolower(getenv('SystemDrive') ?: 'C:');
            $Active = array_filter($Letters, fn (string $Letter): bool => rtrim(strtolower($Letter), '\\/') == $SystemDrive);
        } else {
            // Unter Linux steht der Einhängepunkt in LETTER und das Gerät bzw. Dateisystem in LABEL.
            $Active = array_filter($Letters, fn (string $Letter): bool => $Letter == '/');
        }
        // Systemlaufwerk nicht erkannt: alle melden, damit keine Überwachung unbemerkt ausfällt.
        return count($Active) ? array_values($Active) : $Letters;
    }

    /**
     * Liefert die Zeilen der Laufwerksliste im Formular: alle vorhandenen Laufwerke und
     * gespeicherte, die gerade fehlen (sonst ginge deren Auswahl beim Speichern verloren).
     *
     * @param array $Drives Ergebnis von Sys_GetHardDiskInfo
     * @param array $Selection Gespeicherte Auswahl
     *
     * @return array Zeilen der Liste
     */
    private function GetDriveFormValues(array $Drives, array $Selection): array
    {
        $Drives = $this->FilterDrives($Drives);
        $ActiveDrives = $this->GetActiveDrives($Drives, $Selection, IPS_GetKernelPlatform());
        $Values = [];
        foreach ($Drives as $Drive) {
            $Values[] = [
                'Active' => in_array($Drive['LETTER'], $ActiveDrives, true),
                'Letter' => $Drive['LETTER'],
                'Label'  => $Drive['LABEL'],
                'Size'   => $Drive['TOTAL'] < 1024 ** 3 ? round($Drive['TOTAL'] / 1024 ** 2) . ' MB' : round($Drive['TOTAL'] / 1024 ** 3) . ' GB'
            ];
        }
        foreach ($Selection as $Row) {
            if (!in_array($Row['Letter'], array_column($Drives, 'LETTER'), true)) {
                $Values[] = ['Active' => $Row['Active'], 'Letter' => $Row['Letter'], 'Label' => $this->Translate('Not available'), 'Size' => ''];
            }
        }
        return $Values;
    }

    /**
     * Zählt die Instanzen mit Fehlerstatus (ab 200).
     *
     * @return int Anzahl
     */
    private function CountInstancesWithError(): int
    {
        $Count = 0;
        foreach (IPS_GetInstanceList() as $InstanceID) {
            if (IPS_GetInstance($InstanceID)['InstanceStatus'] >= IS_EBASE) {
                $Count++;
            }
        }
        return $Count;
    }

    /**
     * Liefert je Zähler die Änderung pro Minute seit der letzten Abfrage.
     *
     * @param int[] $Counters Aktuelle Zählerstände
     *
     * @return array Rate je Zähler, null ohne gültigen Vorwert (erste Abfrage oder Zähler zurückgesetzt)
     */
    private function GetRatesPerMinute(array $Counters): array
    {
        $Now = time();
        $Last = $this->SensorCounters;
        $this->SensorCounters = ['Time' => $Now, 'Values' => $Counters];
        $Minutes = isset($Last['Time']) ? ($Now - $Last['Time']) / 60 : 0;
        $Rates = [];
        foreach ($Counters as $Key => $Value) {
            $Previous = $Last['Values'][$Key] ?? null;
            $Rates[$Key] = (($Minutes > 0) && ($Previous !== null) && ($Value >= $Previous)) ? ($Value - $Previous) / $Minutes : null;
        }
        return $Rates;
    }

    /**
     * Prüft die Basic-Auth-Anmeldung für Abrufe über den WebHook.
     *
     * @return bool True, wenn kein Benutzer eingestellt ist oder die Anmeldung passt.
     */
    private function IsHookRequestAllowed(string $Method): bool
    {
        // Ereignisse von PRTG (POST) bleiben ohne Anmeldung, solange der Nutzer sie nicht ausdrücklich schützt:
        // Die Zugangsdaten müssen dafür in der URL der HTTP-Aktion in PRTG stehen.
        if (($Method == 'POST') && !$this->ReadPropertyBoolean(\prtg\Property::HookProtectEvents)) {
            return true;
        }
        return $this->CheckHookAuth();
    }

    /**
     * GetEventUrl
     *
     * Liefert die URL des Ereignis-WebHooks für PRTG. Sind auch die Ereignisse geschützt,
     * enthält sie Benutzername und Passwort (PRTG kennt für die HTTP-Aktion keine eigenen Felder dafür).
     *
     * @param string $Url Adresse des WebHooks ohne Zugangsdaten
     * @return string URL für die HTTP-Aktion in PRTG
     */
    private function GetEventUrl(string $Url): string
    {
        $User = $this->ReadPropertyString(\prtg\Property::HookUsername);
        if (($User == '') || !$this->ReadPropertyBoolean(\prtg\Property::HookProtectEvents)) {
            return $Url;
        }
        $Credentials = rawurlencode($User) . ':' . rawurlencode($this->ReadPropertyString(\prtg\Property::HookPassword)) . '@';
        return preg_replace('#^(https?://)#', '$1' . str_replace(['\\', '$'], ['\\\\', '\\$'], $Credentials), $Url, 1);
    }

    /**
     * CheckHookAuth
     *
     * Prüft die Basic-Authentifizierung einer Anfrage an den WebHook.
     *
     * @return bool true, wenn kein Benutzername hinterlegt ist oder die Zugangsdaten stimmen
     */
    private function CheckHookAuth(): bool
    {
        $User = $this->ReadPropertyString(\prtg\Property::HookUsername);
        if ($User == '') {
            return true;
        }
        $AuthUser = $_SERVER['PHP_AUTH_USER'] ?? '';
        $AuthPassword = $_SERVER['PHP_AUTH_PW'] ?? '';
        $Header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (($AuthUser == '') && (stripos($Header, 'Basic ') === 0)) {
            $Parts = explode(':', (string) base64_decode(substr($Header, 6)), 2);
            $AuthUser = $Parts[0];
            $AuthPassword = $Parts[1] ?? '';
        }
        return hash_equals($User, $AuthUser) && hash_equals($this->ReadPropertyString(\prtg\Property::HookPassword), $AuthPassword);
    }

    /**
     * FetchGraph
     *
     * Lädt einen Graphen aus PRTG. Gibt selbst keine Fehler aus, damit auch der WebHook sie nutzen kann.
     *
     * @param int    $Type         Typ des Graphen (self::GraphPNG oder self::GraphSVG)
     * @param int    $SensorId     Objekt-ID des Sensors
     * @param int    $GraphId      Zeitbereich des Graphen (0=live, 1=48 Stunden, 2=30 Tage, 3=365 Tage)
     * @param int    $Width        Breite des Graphen in Pixel
     * @param int    $Height       Höhe des Graphen in Pixel
     * @param int    $Theme        Darstellung
     * @param int    $BaseFontSize Schriftgröße, 10 ist Standard
     * @param bool   $ShowLegend   Legende anzeigen
     * @param string $Error        Enthält im Fehlerfall den (unübersetzten) Fehlertext
     *
     * @return string|false Bilddaten oder false im Fehlerfall
     */
    private function FetchGraph(int $Type, int $SensorId, int $GraphId, int $Width, int $Height, int $Theme, int $BaseFontSize, bool $ShowLegend, string &$Error): string|false
    {
        if ($this->State != self::isConnected) {
            $Error = 'PRTG not reachable';
            return false;
        }
        $File = match ($Type) {
            self::GraphPNG => 'chart.png',
            self::GraphSVG => 'chart.svg',
            default        => ''
        };
        if ($File === '') {
            $Error = 'Invalid graph type';
            return false;
        }
        if ($SensorId < 1) {
            $Error = 'Invalid sensor ID';
            return false;
        }
        if (($GraphId < 0) || ($GraphId > 3)) {
            $Error = 'Invalid graph time span';
            return false;
        }
        if (($Width < 1) || ($Height < 1)) {
            $Error = 'Invalid graph size';
            return false;
        }
        $QueryData = [
            'type'         => 'graph',
            'graphid'      => $GraphId,
            'width'        => $Width,
            'height'       => $Height,
            'theme'        => $Theme,
            'refreshable'  => 'true',
            'graphstyling' => "showLegend='" . (int) $ShowLegend . "' baseFontSize='" . $BaseFontSize . "'",
            'id'           => $SensorId
        ];
        $HttpCode = 0;
        // SendRequest statt Sys_GetURLContentEx, damit die SSL-Einstellungen der Instanz gelten.
        $Result = $this->SendRequest($this->CreateQueryURL($File, $QueryData), $HttpCode, '', false);
        if (($HttpCode != 200) || !$this->IsGraphImage($Type, $Result)) {
            // PRTG meldet Fehler (z.B. unbekannte Sensor-ID) als Text mit HTTP 200.
            $this->SendDebug('Graph error', $HttpCode . ' ' . substr($Result, 0, 200), 0);
            $Error = 'Graph could not be loaded';
            return false;
        }
        return $Result;
    }

    /**
     * IsGraphImage
     *
     * Prüft, ob die Antwort von PRTG ein Bild des angeforderten Typs ist.
     *
     * @param  int    $Type   GraphPNG oder GraphSVG
     * @param  string $Result Antwort von PRTG
     * @return bool True, wenn die Antwort ein PNG bzw. SVG ist
     */
    private function IsGraphImage(int $Type, string $Result): bool
    {
        if ($Type == self::GraphPNG) {
            return str_starts_with($Result, "\x89PNG");
        }
        return str_contains(substr($Result, 0, 1024), '<svg');
    }

    /**
     * MaskUrl
     *
     * Maskiert Zugangsdaten in einer URL für die Debug-Ausgabe.
     *
     * @param string $Url URL mit Zugangsdaten
     *
     * @return string URL ohne Zugangsdaten
     */
    private function MaskUrl(string $Url): string
    {
        $Url = preg_replace('#//[^/@]+@#', '//***@', $Url);
        return preg_replace('/(password|passhash)=[^&]*/i', '$1=***', $Url);
    }

    /**
     * SendData
     *
     * Sendet Eine Anfrage an PRTG und liefert die Antwort.
     *
     * @param string $Uri       URI der Abfrage
     * @param array  $QueryData Alle mit Allen GET-Parametern
     * @param string $PostData  String mit POST Daten
     *
     * @return array Antwort ale Array
     */
    private function SendData(string $Uri, array $QueryData = [], string $PostData = ''): array
    {
        if ($this->State != self::isConnected) {
            return ['Error' => $this->State];
        }
        $url = $this->CreateQueryURL($Uri, $QueryData);
        $HttpCode = 0;
        $ResultString = $this->SendRequest($url, $HttpCode, $PostData);
        if ($HttpCode == 0) {
            return ['Error' => 404, 'Detail' => $this->RequestDetail];
        }
        if ($HttpCode >= 400) {
            return ['Error' => $HttpCode, 'Detail' => $this->RequestDetail];
        }
        if (substr($Uri, -4) == '.htm') {
            $this->SendDebug('Request HTML-Result', $ResultString, 0);
            return ['Payload' => $ResultString, 'Error' => $HttpCode];
        }
        $Result = json_decode($ResultString, true);
        if (!is_array($Result)) {
            $this->SendDebug('Invalid JSON', $ResultString, 0);
            return ['Error' => 405, 'Detail' => $this->RequestDetail . ', ' . $this->GetAnswerExcerpt($ResultString)];
        }
        array_walk_recursive($Result, [$this, 'ResultEncode']);
        $Result['Error'] = 200;
        return $Result;
    }

    /**
     * FindNotificationTemplates
     *
     * Liest die Benachrichtigungsvorlagen aus PRTG und liefert die, deren HTTP-Aktion auf den Ereignis-WebHook zeigt.
     *
     * @param array  $List       Antwort von api/table.json?content=notifications
     * @param string $EventUrl   URL des Ereignis-WebHooks
     * @param int    $Unreadable Enthält die Anzahl der Vorlagen, deren Formular nicht gelesen werden konnte
     *
     * @return array Einstellungen der passenden Vorlagen, Schlüssel ist die Objekt-ID
     */
    private function FindNotificationTemplates(array $List, string $EventUrl, int &$Unreadable): array
    {
        $Unreadable = 0;
        $Templates = [];
        foreach ($List['notifications'] ?? [] as $Entry) {
            $TemplateId = (int) ($Entry['objid'] ?? 0);
            $Template = \prtg\Notification::ParseTemplate($this->RequestRaw('controls/editnotification.htm', ['id' => $TemplateId]));
            if ($Template === null) {
                $Unreadable++;
            } elseif (\prtg\Notification::IsSameTarget($Template['Url'], $EventUrl)) {
                $Templates[$TemplateId] = $Template;
            }
        }
        return $Templates;
    }

    /**
     * RequestRaw
     *
     * Sendet eine Anfrage an PRTG und liefert die Antwort unverändert.
     * Die Antwort erscheint nicht im Debug: Formulare der Vorlagen können fremde Zugangsdaten enthalten.
     *
     * @param string $Uri       URI der Abfrage
     * @param array  $QueryData Array mit allen GET-Parametern
     *
     * @return string Antwort, leer bei einem Fehler
     */
    private function RequestRaw(string $Uri, array $QueryData): string
    {
        $HttpCode = 0;
        $Result = $this->SendRequest($this->CreateQueryURL($Uri, $QueryData), $HttpCode, '', false);
        return ($HttpCode == 200) ? $Result : '';
    }

    /**
     * GetAnswerExcerpt
     *
     * Liefert den Anfang einer unerwarteten Antwort für die Fehlermeldung, ohne HTML und Zugangsdaten.
     *
     * @param string $Answer Antwort von PRTG
     *
     * @return string Länge und Anfang der Antwort
     */
    private function GetAnswerExcerpt(string $Answer): string
    {
        $Text = mb_scrub($Answer, 'UTF-8');
        foreach ([$this->Hash, $this->ReadPropertyString(\prtg\Property::Password)] as $Secret) {
            if ($Secret != '') {
                $Text = str_replace([$Secret, rawurlencode($Secret), urlencode($Secret), htmlspecialchars($Secret)], '***', $Text);
            }
        }
        $Text = preg_replace('/(password|passhash)=[^&\s"\']*/i', '$1=***', $Text);
        $Text = trim(preg_replace('/[\s\x00-\x1F]+/', ' ', strip_tags($Text)));
        return strlen($Answer) . ' Bytes' . ($Text != '' ? ': ' . mb_substr($Text, 0, self::AnswerExcerptLength) : '');
    }

    /**
     * ResultEncode
     *
     * Callback für array_walk_recursive. Dekodiert HTML-Kodierte Strings.
     *
     * @param mixed $item Wert des Arrays (per Referenz)
     * @return void
     */
    private function ResultEncode(mixed &$item): void
    {
        if (is_string($item)) {
            $item = html_entity_decode($item);
        }
    }

    /**
     * CheckHost
     *
     * Prüft die Konfiguration der URL für PRTG und schreibt die bereinigte URL in einen InstanceBuffer.
     *
     * @return bool True wenn Host ok, sonst false.
     */
    private function CheckHost(): bool
    {
        if (!$this->ReadPropertyBoolean(\prtg\Property::Open)) {
            $this->SetStatus(self::isInActive);
            return false;
        }
        $URL = $this->ReadPropertyString(\prtg\Property::Host);
        if ($URL == 'http://') {
            $this->SetStatus(self::isInActive);
            return false;
        }
        $Scheme = parse_url($URL, PHP_URL_SCHEME);
        if ($Scheme == null) {
            $Scheme = 'http';
        }
        $Host = parse_url($URL, PHP_URL_HOST);
        if ($Host == null) {
            $this->SetStatus(self::isURLnotValid);
            return false;
        }
        $Port = parse_url($URL, PHP_URL_PORT);
        if ($Port == null) {
            $Port = ($Scheme == 'https') ? 443 : 80;
        }
        $Path = parse_url($URL, PHP_URL_PATH);
        if (is_null($Path)) {
            $Path = '';
        } else {
            if ((strlen($Path) > 0) && (substr($Path, -1) == '/')) {
                $Path = substr($Path, 0, -1);
            }
        }
        $this->Url = $Scheme . '://' . $Host . ':' . $Port . $Path . '/';
        return true;
    }

    /**
     * GetPasswordHash
     *
     * Holt einen PasswordHash von PRTG.
     *
     * @return bool True bei Erfolg, sonst false
     */
    private function GetPasswordHash(): bool
    {
        $User = $this->ReadPropertyString(\prtg\Property::Username);
        $Password = $this->ReadPropertyString(\prtg\Property::Password);
        $QueryData = [
            'username' => $User,
            'password' => $Password
        ];
        $QueryURL = $this->CreateQueryURL('api/getpasshash.htm', $QueryData);
        $HttpCode = 0;
        $Result = $this->SendRequest($QueryURL, $HttpCode, '', false);
        if ($Result === '') {
            if (($HttpCode == 0) || ($HttpCode == 404)) {
                $this->SetStatus(self::isDisconnected);
            } else {
                $this->SetStatus(self::isUnauthorized);
            }
            $this->Hash = '';
            return false;
        }
        $this->Hash = $Result;
        $this->SetStatus(self::isConnected);
        return true;
    }

    /**
     * CreateQueryURL
     *
     * Erstellt eine komplette URL für die Anfrage an den PRTG-Server.
     *
     * @param string $Uri       URI für die URL
     * @param array  $QueryData Array mit allen GET-Parametern
     *
     * @return string Die fertige URL
     */
    private function CreateQueryURL(string $Uri, array $QueryData): string
    {
        $Hash = $this->Hash;
        if ($Hash != '') {
            $QueryData['username'] = $this->ReadPropertyString(\prtg\Property::Username);
            $QueryData['passhash'] = $Hash;
        }
        return $this->Url . $Uri . '?' . http_build_query($QueryData);
    }

    /**
     * SendRequest
     *
     * Sendet Eine Anfrage an PRTG.
     *
     * @param string $Url      URL der Abfrage
     * @param int    $HttpCode Enthält den HTTP-Code der Antwort
     * @param string $PostData String mit POST Daten
     * @param bool   $DebugResult Antwort im Debug ausgeben (false für Passwort-Hash und Binärdaten)
     *
     * @return string Antwort als String
     */
    private function SendRequest(string $Url, int &$HttpCode, string $PostData = '', bool $DebugResult = true, string $ContentType = self::ContentJson): string
    {
        $this->SendDebug('Request:', $this->MaskUrl($Url), 0);
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $Url);
        if ($PostData != '') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $PostData);
        }
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        if ($this->ReadPropertyBoolean(\prtg\Property::NoCertCheck)) {
            // Zertifikat gar nicht prüfen: weder Gegenstelle noch Hostname.
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        }
        if ($this->ReadPropertyBoolean(\prtg\Property::NoHostVerify)) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        }
        if ($this->ReadPropertyBoolean(\prtg\Property::NoPeerVerify)) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        }
        $headers = [
            'Connection: Keep-Alive',
            'User-Agent: Symcon PRTG-Lib by Nall-chan',
            'Content-Type: ' . $ContentType,
        ];
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        // Ältere Instanzen und ungültige Werte (< 1 s) fallen auf die Grenzen des Formulars zurück.
        $Timeout = max(self::MinTimeout, min(self::MaxTimeout, $this->ReadPropertyInteger(\prtg\Property::Timeout)));
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(2, $Timeout));
        curl_setopt($ch, CURLOPT_TIMEOUT_MS, $Timeout * 1000);
        $Result = curl_exec($ch);
        $HttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $SSLResult = curl_getinfo($ch, CURLINFO_SSL_VERIFYRESULT);
        $this->RequestDetail = sprintf('HTTP %d, %.1f s', $HttpCode, curl_getinfo($ch, CURLINFO_TOTAL_TIME));
        if (is_bool($Result)) {
            $Result = '';
            if (curl_errno($ch) != 0) {
                // Auch nach den HTTP-Headern (Code 200) kann die Übertragung abbrechen, z.B. durch den Timeout.
                $this->RequestDetail = sprintf('cURL %d: %s, %s', curl_errno($ch), curl_error($ch), $this->RequestDetail);
                $HttpCode = 0;
            }
        }
        if ($HttpCode == 0) {
            if ($SSLResult !== false) {
                $this->SendDebug('SSL connect', self::$SSLError[$SSLResult] ?? ('SSL error ' . $SSLResult), 0);
            }
            $this->SendDebug('Not connected', $this->RequestDetail, 0);
        } elseif ($HttpCode == 400) {
            $this->SendDebug('Bad Request', $HttpCode, 0);
        } elseif ($HttpCode == 401) {
            $this->SendDebug('Unauthorized Error', $HttpCode, 0);
            return '';
        } elseif ($HttpCode == 404) {
            $this->SendDebug('Not Found Error', $HttpCode, 0);
            return '';
        } elseif ($DebugResult) {
            $this->SendDebug('Result:' . $HttpCode, $Result, 0);
        } else {
            $this->SendDebug('Result:' . $HttpCode, strlen($Result) . ' Bytes', 0);
        }
        return $Result;
    }
}

/* @} */
