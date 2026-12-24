<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/PRTGHelper.php';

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
 * PRTGSensor Klasse für ein Sensor von PRTG.
 * Erweitert PRTGObject.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2025 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       2.80
 *
 * @example <b>Ohne</b>
 *
 * @property int $Interval Intervall des Sensors in PRTG in Sekunden
 * @property array $Channels Kanalübersicht für das Formular und die Kachel (Laufzeitdaten)
 * @property int $PrimaryChannel Kanal-ID des Primärkanals in PRTG, UnknownChannel solange nicht abgefragt
 * @property int $LastUpdate Zeitpunkt der letzten erfolgreichen Abfrage (Unix)
 * @property array $History2h Zwischenspeicher der Verlaufsdaten (2 Stunden)
 * @property array $History2d Zwischenspeicher der Verlaufsdaten (2 Tage)
 * @property array $History30d Zwischenspeicher der Verlaufsdaten (30 Tage)
 * @property array $History365d Zwischenspeicher der Verlaufsdaten (365 Tage)
 */
class PRTGSensor extends \prtg\PRTGObject
{
    use \prtg\Tile;

    /** Wert von PrimaryChannel, solange der Primärkanal nicht abgefragt wurde. */
    private const UnknownChannel = -9999;

    /** Präfix der Buffer mit den Verlaufsdaten je Zeitraum. */
    private const HistoryBuffer = 'History';

    /** Kanäle mit einer ID unter diesem Wert (z.B. Ausfallzeit, -4) werden nicht als Variable angelegt. */
    private const FirstChannelId = -3;

    /** Negative Kanal-IDs erhalten diesen Versatz, damit der Ident gültig ist. */
    private const NegativeChannelOffset = 255;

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
        $this->RegisterObject();
        $this->RegisterPropertyBoolean(\prtg\Property::ShowAckButton, true);
        $this->RegisterPropertyBoolean(\prtg\Property::AutoRenameChannels, false);
        $this->RegisterPropertyBoolean(\prtg\Property::UseInterval, false);
        // Kanäle mit gesetztem „Ignoriere Einheit und Typ“ (objid-Liste als JSON).
        $this->RegisterAttributeString(\prtg\Attribute::IgnoredChannels, '[]');
        $this->RegisterAttributeString(\prtg\Attribute::ChartChannels, '');
        $this->Interval = 0;
        $this->Channels = [];
        $this->ResetTileBuffers();
    }

    /**
     * ApplyChanges
     *
     * Wendet die Konfiguration an: Ereignisfilter, Migration der Ignorieren-Einstellung, Statusvariablen, Status und Timer.
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        foreach (['Action', 'Ack', 'Sensor', 'ms', 'Intensity', 'No', 'MByte', 'Sec', 'MBitSec', 'kBitSec', 'IpS', 'IpM', 'Items'] as $Profile) {
            $this->UnregisterProfile('PRTG.' . $Profile);
        }
        parent::ApplyChanges();
        $this->SetObjectFilter();
        // Erst nach der Migration leeren, sie liest die Ignorieren-Einstellung noch aus dem alten Buffer.
        $this->MigrateIgnoredChannels();
        $this->Interval = 0;
        $this->Channels = [];
        $this->ResetTileBuffers();
        $this->RegisterTile();
        $this->MaintainStateVariables();
        if ($this->ReadPropertyBoolean(\prtg\Property::ShowAckButton)) {
            $this->MaintainVariable(
                \prtg\Variables::AckButton,
                $this->Translate('Alarm control'),
                VARIABLETYPE_INTEGER,
                \prtg\Presentations::AlarmControl(fn (string $Text): string => $this->Translate($Text)),
                -3,
                true
            );
            $this->EnableAction(\prtg\Variables::AckButton);
        } else {
            $this->UnregisterVariable(\prtg\Variables::AckButton);
        }
        $this->ApplyConnection();
    }

    /**
     * GetConfigurationForm
     *
     * Ergänzt das Formular um das Intervall des Sensors aus PRTG und die Kanalübersicht.
     *
     * @return string Formular als JSON
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        if ($this->GetStatus() == IS_CREATING) {
            return json_encode($Form);
        }
        $this->SetFormField($Form, \prtg\Property::UseInterval, 'caption', sprintf($this->Translate('Use not sensor Interval of %d seconds'), $this->Interval));
        $this->SetFormField($Form, \prtg\Property::UseInterval, 'onChange', 'IPS_RequestAction(' . $this->InstanceID . ', \'' . \prtg\Action::ShowInterval . '\' ,$UseInterval);');
        $this->SetFormField($Form, \prtg\Property::Interval, 'visible', $this->ReadPropertyBoolean(\prtg\Property::UseInterval));
        $this->SetFormField($Form, \prtg\FormField::Channels, 'values', $this->GetChannelOverview());
        return json_encode($Form);
    }

    /**
     * AcknowledgeAlarm
     *
     * Bestätigt einen Alarm in PRTG.
     *
     * @return bool True bei Erfolg, False im Fehlerfall
     */
    public function AcknowledgeAlarm(): bool
    {
        return $this->AcknowledgeAlarmEx('');
    }

    /**
     * AcknowledgeAlarmEx
     *
     * Bestätigt einen Alarm in PRTG mit der in $Message übergebenen Nachricht.
     *
     * @param string $Message Nachricht für PRTG.
     *
     * @return bool True bei Erfolg, False im Fehlerfall
     */
    public function AcknowledgeAlarmEx(string $Message): bool
    {
        $QueryData = [
            'action' => 0,
            'id'     => $this->ReadPropertyInteger(\prtg\Property::ObjectId)
        ];

        if ($Message != '') {
            $QueryData['ackmsg'] = $Message;
        }

        $Result = $this->SendData('api/acknowledgealarm.htm', $QueryData);
        if (!array_key_exists('Payload', $Result)) {
            return $this->ReportRequestError();
        }
        if (in_array($this->GetValue(\prtg\Variables::State), [\prtg\State::Down, \prtg\State::DownPartial], true)) {
            $this->EmulateState(\prtg\State::DownAcknowledged);
        }
        return true;
    }

    /**
     * HandleAction
     *
     * Bedienung der Alarmsteuerung und Aktionen des Formulars.
     *
     * @param string $Ident Ident der Statusvariable bzw. interne Aktion
     * @param mixed $Value Neuer Wert bzw. Parameter der Aktion
     * @return bool true, wenn die Aktion bekannt ist
     */
    protected function HandleAction(string $Ident, mixed $Value): bool
    {
        switch ($Ident) {
            case \prtg\Variables::AckButton:
                $this->AcknowledgeAlarm();
                return true;
            case \prtg\Action::ShowInterval:
                $this->UpdateFormField(\prtg\Property::Interval, 'visible', $Value);
                return true;
            case \prtg\Action::SetIgnoreMismatch:
                $Data = json_decode($Value, true);
                $this->SetChannelOverwrite($Data['objid'], $Data['Ignore']);
                if (array_key_exists('Chart', $Data)) {
                    $this->SetChartChannel((int) $Data['objid'], (bool) $Data['Chart']);
                }
                return true;
            case \prtg\Action::TileReload:
                $this->RequestPrimaryChannel();
                $this->PushTile();
                return true;
            case \prtg\Action::TileHistory:
                $this->PushHistory((string) $Value);
                return true;
        }
        return false;
    }

    /**
     * Intervall der Abfrage: das eigene, sonst das des Sensors in PRTG (solange unbekannt ebenfalls das eigene).
     *
     * @return int Sekunden
     */
    protected function GetIntervalSeconds(): int
    {
        if ($this->ReadPropertyBoolean(\prtg\Property::UseInterval) || ($this->Interval == 0)) {
            return $this->ReadPropertyInteger(\prtg\Property::Interval);
        }
        return $this->Interval;
    }

    /**
     * UpdateState
     *
     * Fragt Sensor und Kanäle ab, ohne den Fehler auszugeben (Ausgabe übernimmt der Aufrufer).
     *
     * @return bool True bei Erfolg, False im Fehlerfall (Grund in LastRequestError)
     */
    protected function UpdateState(): bool
    {
        if ($this->ReadPropertyInteger(\prtg\Property::ObjectId) == 0) {
            $this->LastRequestError = 'No PRTG object ID configured';
            return false;
        }
        if ($this->RequestSensorState() && $this->RequestChannelState()) {
            $this->LastUpdate = time();
            $this->PushTile();
            return true;
        }
        return false;
    }
    /**
     * GetTileData
     *
     * Daten der Kachel: Zustand, Bedienung und Kanäle mit aktuellem Wert.
     *
     * @return array Daten
     */
    protected function GetTileData(): array
    {
        $State = (int) $this->GetValue(\prtg\Variables::State);
        $StateId = $this->FindIDForIdent(\prtg\Variables::State);
        $Chart = $this->GetChartChannels();
        $Channels = [];
        foreach ($this->Channels as $Channel) {
            if (!isset($Channel['objid'], $Channel['Name']) || ($Channel['objid'] < self::FirstChannelId)) {
                continue;
            }
            $Id = (int) $Channel['objid'];
            $VariableId = $this->FindIDForIdent((string) (($Id < 0) ? $Id + self::NegativeChannelOffset : $Id));
            $Channels[] = [
                'id'      => $Id,
                'name'    => ($VariableId > 0) ? IPS_GetName($VariableId) : (string) $Channel['Name'],
                'text'    => ($VariableId > 0) ? $this->GetFormattedValue($VariableId) : (string) ($Channel['Data'] ?? ''),
                'suffix'  => (string) ($Channel['Suffix'] ?? ''),
                'kind'    => (string) ($Channel['Kind'] ?? ''),
                'chart'   => (float) ($Channel['Factor'] ?? 0.0) != 0.0,
                'on'      => in_array($Id, $Chart, true),
                'primary' => $Id === $this->PrimaryChannel
            ];
        }
        usort($Channels, fn (array $A, array $B): int => $A['id'] <=> $B['id']);
        $Ranges = [];
        foreach (array_keys(\prtg\History::Ranges) as $Range) {
            $Ranges[] = ['key' => $Range, 'refresh' => \prtg\History::GetCacheSeconds($Range, $this->GetIntervalSeconds())];
        }
        return [
            'state'      => [
                'value' => $State,
                'text'  => ($StateId > 0) ? $this->GetFormattedValue($StateId) : '',
                'color' => \prtg\Presentations::States[$State][2] ?? -1,
                'alarm' => in_array($State, [\prtg\State::Down, \prtg\State::DownPartial], true)
            ],
            'monitoring' => $this->GetTileSwitch(\prtg\Variables::ActionButton),
            'ack'        => $this->GetTileSwitch(\prtg\Variables::AckButton),
            'updated'    => $this->LastUpdate,
            'channels'   => $Channels,
            'ranges'     => $Ranges
        ];
    }

    /**
     * GetTileTextKeys
     *
     * Englische Texte des Kachel-Skripts.
     *
     * @return string[] Texte
     */
    protected function GetTileTextKeys(): array
    {
        return ['Monitoring', 'Acknowledge alarm', 'Channels', 'Chart', 'No data', 'No channel selected', 'Loading', 'Updated', '2 hours', '2 days', '30 days', '365 days'];
    }

    /**
     * GetTileScriptFile
     *
     * @return string Skript der Kachel
     */
    protected function GetTileScriptFile(): string
    {
        return __DIR__ . '/tile.js';
    }

    /**
     * MigrateIgnoredChannels
     *
     * Bis 2.60 lag „Ignoriere Einheit und Typ“ nur im Buffer. Einmalig in das Attribut übernehmen.
     *
     * @return void
     */
    private function MigrateIgnoredChannels(): void
    {
        if ($this->ReadAttributeString(\prtg\Attribute::IgnoredChannels) != '[]') {
            return;
        }
        $Ignored = array_keys(array_filter(array_column($this->Channels, 'Ignore', 'objid')));
        if (count($Ignored) > 0) {
            $this->WriteAttributeString(\prtg\Attribute::IgnoredChannels, json_encode(array_map('intval', $Ignored)));
        }
    }

    /**
     * RequestSensorState
     *
     * Fragt den Zustand des Sensors aus PRTG ab.
     *
     * @return bool True bei Erfolg, False im Fehlerfall
     */
    private function RequestSensorState(): bool
    {
        $Result = $this->SendData('api/table.json', [
            'content'      => 'sensors',
            'columns'      => 'objid,lastvalue,device,status,name,interval,active',
            'filter_objid' => $this->ReadPropertyInteger(\prtg\Property::ObjectId)
        ]);
        if (!array_key_exists('sensors', $Result)) {
            return false;
        }
        $Data = $this->GetSingleObject($Result['sensors']);
        if (($Data === null) || ($Data['name'] == '')) {
            return false;
        }
        $this->UpdateObjectState($Data, $Data['device']);
        if ($this->Interval != (int) $Data['interval_raw']) {
            $this->Interval = (int) $Data['interval_raw'];
            $this->SetTimer(true);
        }
        return true;
    }

    /**
     * RequestChannelState
     *
     * Fragt den Zustand aller Kanäle dieses Sensors aus PRTG ab.
     *
     * @return bool True bei Erfolg, False im Fehlerfall
     */
    private function RequestChannelState(): bool
    {
        $Result = $this->SendData('api/table.json', [
            'content' => 'channels',
            'columns' => 'objid,lastvalue,name',
            'id'      => $this->ReadPropertyInteger(\prtg\Property::ObjectId)
        ]);
        if (!array_key_exists('channels', $Result)) {
            return false;
        }
        $this->DecodeChannelData($Result['channels']);
        return true;
    }

    /**
     * DecodeChannelData
     *
     * Dekodiert die Daten der Kanäle und schreibt diese in Statusvariablen.
     *
     * @param array $Channels Kanäle aus table.json (content=channels)
     * @return void
     */
    private function DecodeChannelData(array $Channels): void
    {
        foreach ($Channels as $Channel) {
            if ($Channel['objid'] < self::FirstChannelId) {
                continue;
            }
            if ($Channel['objid'] < 0) {
                $Ident = (string) ($Channel['objid'] + self::NegativeChannelOffset);
            } else {
                $Ident = (string) $Channel['objid'];
            }
            $Channel['Ignore'] = $this->GetChannelOverwrite((int) $Channel['objid']);
            $Data = $this->GetVariableData($Channel);
            if ($Data === false) {
                continue;
            }
            if (array_key_exists('name_raw', $Channel)) {
                $Channel['name'] = $Channel['name_raw'];
            }
            $vid = $this->FindIDForIdent($Ident);
            if ($vid) {
                if ($this->ReadPropertyBoolean(\prtg\Property::AutoRenameChannels) && (IPS_GetName($vid)) != $Channel['name']) {
                    IPS_SetName($vid, $Channel['name']);
                }
                $VarType = IPS_GetVariable($vid)['VariableType'];
                if ($VarType != $Data['VarType']) {
                    $IpsVarTyp = $this->GetVariableTypeName($VarType);
                    $ChannelVarTyp = $this->GetVariableTypeName($Data['VarType']);
                    $this->AddChannelVarTypes($Channel, $ChannelVarTyp, $IpsVarTyp);
                    if (!$Channel['Ignore']) {
                        $this->LogMessage(sprintf($this->Translate("Variable type mismatch for channel \"%s (%s)\"\r\nExpected %s but got %s"), $Channel['name'], IPS_GetLocation($this->InstanceID), $IpsVarTyp, $ChannelVarTyp), KL_ERROR);
                        continue;
                    }
                    // „Ignoriere Einheit und Typ“: Die vorhandene Variable bleibt erhalten (kein MaintainVariable,
                    // das sie mit dem neuen Typ ersetzen würde). Der Wert wird in ihren Typ umgewandelt.
                    $Value = $this->ConvertToVariableType($Data, $VarType);
                    if ($Value === null) {
                        $this->SendDebug('Type ignored', sprintf('Channel %s: value "%s" not convertible to %s', $Ident, $Data['Text'], $IpsVarTyp), 0);
                        continue;
                    }
                    $this->SetValue($Ident, $Value);
                    continue;
                }
            }
            $this->MaintainVariable($Ident, $Channel['name'], $Data['VarType'], $Data['Presentation'], $Channel['objid'], true);
            $this->SetValue($Ident, $Data['Data']);
        }
    }

    /**
     * GetVariableData
     *
     * Ermittelt aus den Kanaldaten von PRTG den Wert, den Variablentyp und die Darstellung.
     *
     * @param  array $Value Kanal aus table.json (lastvalue, lastvalue_raw, name, objid) und 'Ignore'
     * @return array|bool Array mit 'Data', 'Presentation', 'VarType' und 'Text' (Anzeigewert), false ohne Daten
     */
    private function GetVariableData(array $Value): array|bool
    {
        if (!array_key_exists('lastvalue_raw', $Value)) {
            $this->LogMessage(sprintf($this->Translate('Channel "%s (%s)", lastvalue_raw not found!'), $Value['name'], IPS_GetLocation($this->InstanceID)), KL_ERROR);
            return false;
        }
        $Parsed = \prtg\ChannelValue::Parse((string) $Value['lastvalue'], $Value['lastvalue_raw']);
        if ($Parsed === null) {
            return false;
        }
        if (!$Parsed['HasUnit'] && preg_match('/[0-9]/', (string) $Value['lastvalue']) && !$Value['Ignore']) {
            $this->LogMessage(sprintf($this->Translate("Value without suffix in channel \"%s (%s)\" detected.\r\nPlease check the PRTG channel configuration."), $Value['name'], IPS_GetLocation($this->InstanceID)), KL_ERROR);
        }
        $Result = \prtg\Presentations::Channel($Parsed['Kind'], (string) $Parsed['Unit'], fn (string $Text): string => $this->Translate($Text));
        $Result['Data'] = $Parsed['Value'];
        $Result['Text'] = (string) $Value['lastvalue'];
        // Faktor vom Rohwert zur Zahl in der angezeigten Einheit (z.B. MByte): Die Verlaufsdaten von PRTG haben
        // dieselbe Skalierung wie lastvalue_raw, die Graphen zeigen die Einheit des Kanals.
        // Bei Rohwert 0 ist er nicht bestimmbar, dann bleibt der bisherige.
        $Tile = ['Kind' => $Parsed['Kind'], 'Suffix' => (string) $Parsed['Unit']];
        if (!is_numeric($Parsed['Value']) || !is_numeric($Value['lastvalue_raw'])) {
            $Tile['Factor'] = 0.0;
        } elseif ((float) $Value['lastvalue_raw'] != 0.0) {
            $Tile['Factor'] = (float) $Parsed['Value'] / (float) $Value['lastvalue_raw'] / \prtg\ChannelValue::GetDisplayFactor((string) $Parsed['Unit']);
        }
        $this->AddChannelSuffix($Value, $Parsed['Unit'], $this->GetVariableTypeName($Result['VarType']), $Tile);
        return $Result;
    }

    /**
     * ConvertToVariableType
     *
     * Wandelt den Wert eines Kanals in den Typ einer vorhandenen Variable um
     * (für Kanäle mit gesetztem „Ignoriere Einheit und Typ“).
     *
     * @param  array $Data Ergebnis von GetVariableData ('Data', 'Text')
     * @param  int $VarType Typ der vorhandenen Variable
     * @return bool|int|float|string|null Umgewandelter Wert, null wenn ein Text nicht als Zahl lesbar ist
     */
    private function ConvertToVariableType(array $Data, int $VarType): bool|int|float|string|null
    {
        if ($VarType == VARIABLETYPE_STRING) {
            // Anzeigewert von PRTG, wie ihn auch eine neu angelegte String-Variable bekommt
            return (string) $Data['Text'];
        }
        $Value = $Data['Data'];
        if (!is_numeric($Value) && !is_bool($Value)) {
            return null;
        }
        return match ($VarType) {
            VARIABLETYPE_BOOLEAN => (bool) $Value,
            VARIABLETYPE_INTEGER => (int) round((float) $Value),
            default              => (float) $Value,
        };
    }

    /**
     * GetVariableTypeName
     *
     * Liefert den Namen eines Variablentyps für die Kanalübersicht und Log-Meldungen.
     *
     * @param int $VarType Variablentyp (VARIABLETYPE_*)
     * @return string Boolean, Integer, Float, String oder Unknown
     */
    private function GetVariableTypeName(int $VarType): string
    {
        return match ($VarType) {
            VARIABLETYPE_BOOLEAN => 'Boolean',
            VARIABLETYPE_INTEGER => 'Integer',
            VARIABLETYPE_FLOAT   => 'Float',
            VARIABLETYPE_STRING  => 'String',
            default              => 'Unknown',
        };
    }

    /**
     * AddChannelSuffix
     *
     * Trägt Name, letzten Wert und erkannte Einheit eines Kanals in die Kanalübersicht ein.
     *
     * @param array $ChannelData Kanal aus table.json
     * @param string $Unit Erkannte Einheit (leer = keine erkannt)
     * @param string $ChannelVarTyp Zur Einheit passender Variablentyp
     * @param array $Tile Angaben für die Kachel (Kind, Suffix, Factor)
     * @return void
     */
    private function AddChannelSuffix(array $ChannelData, string $Unit = '', string $ChannelVarTyp = '', array $Tile = []): void
    {
        $Channels = $this->Channels;
        if (!array_key_exists($ChannelData['objid'], $Channels)) {
            $Channels[$ChannelData['objid']]['objid'] = $ChannelData['objid'];
            $Channels[$ChannelData['objid']]['ChannelVarTyp'] = $ChannelVarTyp;
            $Channels[$ChannelData['objid']]['IpsVarTyp'] = $ChannelVarTyp;
            $Channels[$ChannelData['objid']]['Ignore'] = false;
        }
        $Channels[$ChannelData['objid']]['Name'] = $ChannelData['name'];
        $Channels[$ChannelData['objid']]['Data'] = $ChannelData['lastvalue'];
        $Channels[$ChannelData['objid']]['Unit'] = ($Unit !== '') ? $Unit : $this->Translate('no Unit detected');
        $Channels[$ChannelData['objid']] = array_merge(['Factor' => 1.0], $Channels[$ChannelData['objid']], $Tile);
        $this->Channels = $Channels;
    }

    /**
     * AddChannelVarTypes
     *
     * Trägt den passenden und den vorhandenen Variablentyp eines Kanals in die Kanalübersicht ein.
     *
     * @param array $ChannelData Kanal aus table.json
     * @param string $ChannelVarTyp Zur Einheit passender Variablentyp
     * @param string $IpsVarTyp Typ der vorhandenen Variable
     * @return void
     */
    private function AddChannelVarTypes(array $ChannelData, string $ChannelVarTyp, string $IpsVarTyp): void
    {
        $Channels = $this->Channels;
        if (!array_key_exists($ChannelData['objid'], $Channels)) {
            $Channels[$ChannelData['objid']]['objid'] = $ChannelData['objid'];
            $Channels[$ChannelData['objid']]['Ignore'] = false;
            $Channels[$ChannelData['objid']]['Unit'] = 'unknown';
        }
        $Channels[$ChannelData['objid']]['Name'] = $ChannelData['name'];
        $Channels[$ChannelData['objid']]['Data'] = $ChannelData['lastvalue'];
        $Channels[$ChannelData['objid']]['ChannelVarTyp'] = $ChannelVarTyp;
        $Channels[$ChannelData['objid']]['IpsVarTyp'] = $IpsVarTyp;
        $this->Channels = $Channels;
    }

    /**
     * GetChannelOverview
     *
     * Liefert die Zeilen der Kanalübersicht mit der gespeicherten Ignorieren-Einstellung.
     *
     * @return array Zeilen der Kanalübersicht
     */
    private function GetChannelOverview(): array
    {
        $Channels = array_values($this->Channels);
        $Chart = $this->GetChartChannels();
        foreach ($Channels as &$Channel) {
            $Channel['Ignore'] = $this->GetChannelOverwrite((int) $Channel['objid']);
            $Channel['Chart'] = in_array((int) $Channel['objid'], $Chart, true);
        }
        unset($Channel);
        return $Channels;
    }

    /**
     * GetChannelOverwrite
     *
     * Prüft, ob für einen Kanal `Ignoriere Einheit und Typ` gesetzt ist.
     *
     * @param int $objid Kanal-ID in PRTG
     * @return bool true, wenn der Kanal ignoriert wird
     */
    private function GetChannelOverwrite(int $objid): bool
    {
        $Ignored = json_decode($this->ReadAttributeString(\prtg\Attribute::IgnoredChannels), true);
        return is_array($Ignored) && in_array($objid, $Ignored, true);
    }

    /**
     * SetChannelOverwrite
     *
     * Speichert `Ignoriere Einheit und Typ` für einen Kanal dauerhaft im Attribut und aktualisiert die Kanalübersicht.
     *
     * @param int $objid Kanal-ID in PRTG
     * @param bool $Ignore true = Einheit und Typ ignorieren
     * @return void
     */
    private function SetChannelOverwrite(int $objid, bool $Ignore): void
    {
        // Dauerhaft im Attribut, die Kanalübersicht im Buffer zeigt den Stand nur an.
        $Ignored = json_decode($this->ReadAttributeString(\prtg\Attribute::IgnoredChannels), true);
        $Ignored = array_values(array_diff(is_array($Ignored) ? $Ignored : [], [$objid]));
        if ($Ignore) {
            $Ignored[] = $objid;
        }
        $this->WriteAttributeString(\prtg\Attribute::IgnoredChannels, json_encode($Ignored));
        $Channels = $this->Channels;
        if (array_key_exists($objid, $Channels)) {
            $Channels[$objid]['Ignore'] = $Ignore;
        }
        $this->Channels = $Channels;
    }

    /**
     * GetFormattedValue
     *
     * Formatierter Wert einer Statusvariable. Kann Symcon ihn nicht formatieren, gilt der Wert selbst.
     *
     * @param int $VariableId ID der Variable
     * @return string Anzeigetext
     */
    private function GetFormattedValue(int $VariableId): string
    {
        try {
            return GetValueFormatted($VariableId);
        } catch (\Throwable $Exception) {
            return (string) GetValue($VariableId);
        }
    }

    /**
     * GetTileSwitch
     *
     * Beschreibt eine bedienbare Statusvariable für die Kachel.
     *
     * @param string $Ident Ident der Statusvariable
     * @return array|null null, wenn es die Variable nicht gibt (in der Konfiguration abgewählt)
     */
    private function GetTileSwitch(string $Ident): ?array
    {
        $VariableId = $this->FindIDForIdent($Ident);
        if ($VariableId == 0) {
            return null;
        }
        return [
            'ident'  => $Ident,
            'name'   => IPS_GetName($VariableId),
            'value'  => $this->GetValue($Ident),
            'action' => HasAction($VariableId)
        ];
    }

    /**
     * ResetTileBuffers
     *
     * Initialisiert die Buffer der Kachel.
     *
     * @return void
     */
    private function ResetTileBuffers(): void
    {
        $this->PrimaryChannel = self::UnknownChannel;
        $this->LastUpdate = 0;
        foreach (array_keys(\prtg\History::Ranges) as $Range) {
            $this->{self::HistoryBuffer . $Range} = [];
        }
    }

    /**
     * RequestPrimaryChannel
     *
     * Fragt einmalig den Primärkanal des Sensors aus PRTG ab (Vorauswahl für den Graphen).
     * Optionale Zusatzabfrage: Fehler erscheinen nur im Debug.
     *
     * @return void
     */
    private function RequestPrimaryChannel(): void
    {
        if (($this->PrimaryChannel != self::UnknownChannel) || !$this->HasActiveParent()) {
            return;
        }
        $Result = $this->SendData('api/getobjectproperty.htm', [
            'id'   => $this->ReadPropertyInteger(\prtg\Property::ObjectId),
            'name' => 'primarychannel'
        ], '', true);
        $Channel = \prtg\History::ParsePrimaryChannel((string) ($Result['Payload'] ?? ''));
        if ($Channel === null) {
            $this->SendDebug('Primary channel', 'not available', 0);
            return;
        }
        $this->PrimaryChannel = $Channel;
    }

    /**
     * GetChartChannels
     *
     * Kanäle, die die Kachel ab Werk im Graphen zeigt: die Auswahl aus der Kanalübersicht,
     * ohne Auswahl der Primärkanal von PRTG.
     *
     * @return int[] Kanal-IDs
     */
    private function GetChartChannels(): array
    {
        $Selected = json_decode($this->ReadAttributeString(\prtg\Attribute::ChartChannels), true);
        if (is_array($Selected)) {
            return array_map('intval', $Selected);
        }
        return ($this->PrimaryChannel != self::UnknownChannel) ? [$this->PrimaryChannel] : [];
    }

    /**
     * SetChartChannel
     *
     * Speichert die Auswahl eines Kanals für den Graphen der Kachel.
     *
     * @param int  $objid Kanal-ID in PRTG
     * @param bool $Chart true = im Graphen zeigen
     * @return void
     */
    private function SetChartChannel(int $objid, bool $Chart): void
    {
        $Selected = array_values(array_diff($this->GetChartChannels(), [$objid]));
        if ($Chart) {
            $Selected[] = $objid;
        }
        $this->WriteAttributeString(\prtg\Attribute::ChartChannels, json_encode($Selected));
        $this->PushTile();
    }

    /**
     * PushHistory
     *
     * Sendet die Verlaufsdaten eines Zeitraums an die Kachel. PRTG wird nur gefragt, wenn der Zwischenspeicher
     * abgelaufen ist; Fehler erscheinen als Hinweis in der Kachel.
     *
     * @param string $Range Schlüssel des Zeitraums
     * @return void
     */
    private function PushHistory(string $Range): void
    {
        if (!array_key_exists($Range, \prtg\History::Ranges)) {
            $this->PushTileNotice($this->Translate('Invalid Ident'));
            return;
        }
        $Buffer = self::HistoryBuffer . $Range;
        $History = $this->{$Buffer};
        $Now = time();
        if (!isset($History['Stamp']) || (($Now - $History['Stamp']) >= \prtg\History::GetCacheSeconds($Range, $this->GetIntervalSeconds()))) {
            $Channels = [];
            foreach ($this->Channels as $Channel) {
                if (isset($Channel['objid'], $Channel['Name']) && ((float) ($Channel['Factor'] ?? 0.0) != 0.0) && !isset($Channels[$Channel['Name']])) {
                    $Channels[(string) $Channel['Name']] = ['Id' => (int) $Channel['objid'], 'Factor' => (float) $Channel['Factor']];
                }
            }
            $Result = $this->SendData('api/historicdata.json', \prtg\History::GetQuery($this->ReadPropertyInteger(\prtg\Property::ObjectId), $Range, $Now));
            if (!array_key_exists('histdata', $Result)) {
                $this->PushTileNotice($this->Translate(($this->LastRequestError != '') ? $this->LastRequestError : 'PRTG not reachable'));
                return;
            }
            $History = \prtg\History::Decode($Result, $Channels, $Now - \prtg\History::Ranges[$Range]['Seconds'], $Now) + ['Stamp' => $Now];
            $this->{$Buffer} = $History;
        }
        $this->PushTileMessage('history', [
            'range'  => $Range,
            'stamp'  => $History['Stamp'],
            'from'   => $History['Stamp'] - \prtg\History::Ranges[$Range]['Seconds'],
            'time'   => $History['Time'],
            'values' => (object) $History['Values']
        ]);
    }
}

/* @} */