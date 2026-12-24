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
 * /**
 * PRTGDevice Klasse für ein Gerät von PRTG.
 * Erweitert PRTGObject.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2025 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       2.73
 *
 * @example <b>Ohne</b>
 */
class PRTGDevice extends \prtg\PRTGObject
{
    /**
     * Create
     *
     * Registriert Eigenschaften und Timer.
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterObject();
        $this->RegisterPropertyBoolean(\prtg\Property::DisplaySensorState, true);
        $this->RegisterPropertyBoolean(\prtg\Property::DisplayTotalSensors, true);
    }

    /**
     * ApplyChanges
     *
     * Wendet die Konfiguration an: Ereignisfilter, Statusvariablen, Status und Timer.
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        $this->UnregisterProfile('PRTG.Action');
        $this->UnregisterProfile('PRTG.Sensor');
        parent::ApplyChanges();
        $this->SetObjectFilter();
        $this->MaintainStateVariables();

        if ($this->ReadPropertyBoolean(\prtg\Property::DisplayTotalSensors)) {
            $this->MaintainVariable(\prtg\Variables::TotalSens, $this->Translate('Sensors Total'), VARIABLETYPE_INTEGER, \prtg\Presentations::Counter(-1, 'sigma'), 0, true);
        } else {
            $this->UnregisterVariable(\prtg\Variables::TotalSens);
        }
        $ShowCounters = $this->ReadPropertyBoolean(\prtg\Property::DisplaySensorState);
        foreach (\prtg\Presentations::SensorCounters as $Ident => [$Name, $Color, $Icon, $Position]) {
            if ($ShowCounters) {
                $this->MaintainVariable($Ident, $this->Translate($Name), VARIABLETYPE_INTEGER, \prtg\Presentations::Counter($Color, $Icon), $Position, true);
            } else {
                $this->UnregisterVariable($Ident);
            }
        }
        $this->ApplyConnection();
    }

    /**
     * UpdateState
     *
     * Liest den aktuellen Status des Gerätes von PRTG, ohne den Fehler auszugeben (Ausgabe übernimmt der Aufrufer).
     *
     * @return bool True bei Erfolg, False im Fehlerfall (Grund in LastRequestError)
     */
    protected function UpdateState(): bool
    {
        if ($this->ReadPropertyInteger(\prtg\Property::ObjectId) == 0) {
            $this->LastRequestError = 'No PRTG object ID configured';
            return false;
        }
        $ShowCounters = $this->ReadPropertyBoolean(\prtg\Property::DisplaySensorState);
        // Die Spalten der Zähler heißen in PRTG wie die Idents der Variablen in Kleinbuchstaben.
        $Counters = array_map('strtolower', array_keys(\prtg\Presentations::SensorCounters));
        $Result = $this->SendData('api/table.json', [
            'content'      => 'devices',
            'columns'      => 'group,name,status,totalsens,active' . ($ShowCounters ? ',' . implode(',', $Counters) : ''),
            'filter_objid' => $this->ReadPropertyInteger(\prtg\Property::ObjectId)
        ]);
        if (!array_key_exists('devices', $Result)) {
            return false;
        }
        $Data = $this->GetSingleObject($Result['devices']);
        if ($Data === null) {
            return false;
        }
        $this->UpdateObjectState($Data, $Data['group']);
        if ($this->ReadPropertyBoolean(\prtg\Property::DisplayTotalSensors)) {
            $this->SetValue(\prtg\Variables::TotalSens, $Data['totalsens_raw']);
        }
        if ($ShowCounters) {
            foreach (array_keys(\prtg\Presentations::SensorCounters) as $Ident) {
                $this->SetValue($Ident, $Data[strtolower($Ident) . '_raw']);
            }
        }
        return true;
    }
}

/* @} */
