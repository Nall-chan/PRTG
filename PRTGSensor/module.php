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
 * @version       2.73
 *
 * @example <b>Ohne</b>
 *
 * @property int $Interval Intervall des Sensors in PRTG in Sekunden
 * @property array $Channels Kanalübersicht für das Formular (Laufzeitdaten)
 */
class PRTGSensor extends \prtg\PRTGObject
{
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
        $this->Interval = 0;
        $this->Channels = [];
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
        if ($this->RequestSensorState()) {
            return $this->RequestChannelState();
        }
        return false;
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
        $this->AddChannelSuffix($Value, $Parsed['Unit'], $this->GetVariableTypeName($Result['VarType']));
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
     * @return void
     */
    private function AddChannelSuffix(array $ChannelData, string $Unit = '', string $ChannelVarTyp = ''): void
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
        foreach ($Channels as &$Channel) {
            $Channel['Ignore'] = $this->GetChannelOverwrite((int) $Channel['objid']);
        }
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
}

/* @} */
