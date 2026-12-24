<?php

declare(strict_types=1);

namespace prtg;

/*
 * @addtogroup prtg
 * @{
 *
 * @package       PRTG
 * @file          PRTGObject.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       2.73
 *
 */

/**
 * Gemeinsame Basisklasse für PRTGDevice und PRTGSensor.
 *
 * Enthält alles, was für ein Objekt in PRTG gleich ist: Eigenschaften, Timer, die Variablen
 * Status, lesbarer Status und Überwachung, den Statuswechsel des IO und die Abfrage per Timer oder Ereignis.
 *
 * @method bool IORequestAction(string $Ident, mixed $Value)
 * @method void IOMessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data)
 * @method int FindIDForIdent(string $Ident)
 * @method void UnregisterProfile(string $Name)
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 * @property int $ParentID
 */
abstract class PRTGObject extends \IPSModuleStrict
{
    use VariableHelper;
    use VariableProfileHelper;
    use DebugHelper;
    use BufferHelper;
    use PRTGPause;
    use ParentStatus;
    use PRTGRequest;
    use FormEdit;
    use InstanceStatus {
        // MessageSink und RequestAction gibt es in der Klasse und im Trait InstanceStatus, daher ein Alias für die des Traits.
        InstanceStatus::MessageSink as IOMessageSink;
        InstanceStatus::RequestAction as IORequestAction;
    }

    /** Status: Das Objekt existiert in PRTG nicht (mehr). */
    protected const StatusNotFound = IS_EBASE + 1;

    /** Kleinstes Intervall der Abfrage in Sekunden, darunter bleibt der Timer aus. */
    protected const MinInterval = 5;

    /**
     * Destroy
     *
     * Stoppt den Timer beim Löschen der Instanz.
     *
     * @return void
     */
    public function Destroy(): void
    {
        $this->SetTimer(false);
        parent::Destroy();
    }

    /**
     * MessageSink
     *
     * Verarbeitet registrierte Nachrichten (Kernelstart, Statuswechsel und Verbindung des IO).
     *
     * @param int $TimeStamp Zeitpunkt der Nachricht
     * @param int $SenderID Objekt-ID des Absenders
     * @param int $Message Nachrichtentyp (z.B. IM_CHANGESTATUS)
     * @param array $Data Daten der Nachricht
     * @return void
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if (!IPS_InstanceExists($this->InstanceID)) {
            return;
        }
        if (IPS_InstanceExists($SenderID)) {
            $this->ParentMessageSink($TimeStamp, $SenderID, $Message, $Data);
        }
        if ($Message == IPS_KERNELSTARTED) {
            $this->UnregisterMessage(0, IPS_KERNELSTARTED);
            $this->ApplyChanges();
        }
    }

    /**
     * RequestState
     *
     * IPS Instanz-Funktion PRTG_RequestState.
     *
     * @return bool True bei Erfolg, False im Fehlerfall
     */
    public function RequestState(): bool
    {
        if (!$this->UpdateState()) {
            return $this->ReportRequestError();
        }
        return true;
    }

    /**
     * ReceiveData
     *
     * Empfängt ein Ereignis von PRTG über den IO (nur für die eigene Objekt-ID, siehe ReceiveDataFilter).
     * Die Abfrage läuft entkoppelt über einen einmaligen Timer, damit der Datenfluss nicht blockiert.
     *
     * @param string $JSONString Ereignis als JSON mit objid
     * @return string Immer ein leerer String
     */
    public function ReceiveData(string $JSONString): string
    {
        // Ereignis von PRTG: Abfrage entkoppelt vom Datenfluss. Symcon führt die Timer einer Instanz
        // nie gleichzeitig aus, mehrere Ereignisse kurz hintereinander laufen nacheinander.
        $this->RegisterOnceTimer(Timer::EventRequest, 'IPS_RequestAction($_IPS[\'TARGET\'], \'' . Action::RequestState . '\', 0);');
        return '';
    }

    /**
     * RequestAction
     *
     * Bedienung der Statusvariablen und interne Aktionen (Abfrage per Timer).
     *
     * @param string $Ident Ident der Statusvariable bzw. interne Aktion
     * @param mixed $Value Neuer Wert bzw. Parameter der Aktion
     * @return void
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($this->IORequestAction($Ident, $Value)) {
            return;
        }
        switch ($Ident) {
            case Action::RequestState:
                if (!IPS_InstanceExists($this->InstanceID) || !$this->HasActiveParent()) {
                    return;
                }
                // Timer und Ereignisse: Der Fehler geht über die Ausgabe in das Log.
                if (!$this->UpdateState()) {
                    $this->ReportRequestError();
                }
                return;
            case Variables::ActionButton:
                if ($Value) {
                    $this->SetResume();
                } else {
                    $this->SetPause();
                }
                return;
        }
        if (!$this->HandleAction($Ident, $Value)) {
            echo $this->Translate('Invalid Ident') . PHP_EOL;
        }
    }

    /**
     * Fragt das Objekt ab, ohne den Fehler auszugeben (Ausgabe übernimmt der Aufrufer).
     *
     * @return bool True bei Erfolg, False im Fehlerfall (Grund in LastRequestError)
     */
    abstract protected function UpdateState(): bool;

    /**
     * Weitere Aktionen der abgeleiteten Klasse.
     *
     * @param string $Ident Ident der Statusvariable bzw. interne Aktion
     * @param mixed $Value Neuer Wert bzw. Parameter der Aktion
     * @return bool true, wenn die Aktion bekannt ist
     */
    protected function HandleAction(string $Ident, mixed $Value): bool
    {
        return false;
    }

    /**
     * Registriert die gemeinsamen Eigenschaften und den Timer (Aufruf in Create).
     *
     * @return void
     */
    protected function RegisterObject(): void
    {
        $this->RegisterPropertyInteger(Property::ObjectId, 0);
        $this->RegisterPropertyBoolean(Property::AutoRename, false);
        $this->RegisterPropertyBoolean(Property::ShowActionButton, true);
        $this->RegisterPropertyBoolean(Property::ReadableState, true);
        $this->RegisterPropertyInteger(Property::Interval, 60);
        $this->RegisterTimer(Timer::RequestState, 0, 'IPS_RequestAction($_IPS[\'TARGET\'],\'' . Action::RequestState . '\', 0);');
    }

    /**
     * Setzt den Ereignisfilter auf die eigene Objekt-ID (Aufruf in ApplyChanges).
     *
     * @return void
     */
    protected function SetObjectFilter(): void
    {
        // Die ID endet mit , oder } (sonst passt z.B. ID 12 auch auf ein Ereignis für 1234).
        $this->SetReceiveDataFilter('.*"objid":' . $this->ReadPropertyInteger(Property::ObjectId) . '[,}].*');
    }

    /**
     * Pflegt die Variablen Status, lesbarer Status und Überwachung (Aufruf in ApplyChanges).
     *
     * @return void
     */
    protected function MaintainStateVariables(): void
    {
        $Translate = fn (string $Text): string => $this->Translate($Text);
        $StateIsNew = ($this->FindIDForIdent(Variables::State) == 0);
        $this->MaintainVariable(Variables::State, $this->Translate('State'), VARIABLETYPE_INTEGER, Presentations::State($Translate), -2, true);
        if ($StateIsNew) {
            // Neu angelegt: Bis zur ersten Abfrage ist der Zustand unbekannt.
            // Nicht auf den Rückgabewert von MaintainVariable verlassen, dieser war live auch bei vorhandener Variable true.
            $this->SetValue(Variables::State, State::Unknown);
        }
        if ($this->ReadPropertyBoolean(Property::ReadableState)) {
            $this->MaintainVariable(Variables::ReadableState, $this->Translate('Readable state'), VARIABLETYPE_STRING, Presentations::ReadableState(), -2, true);
        } else {
            $this->UnregisterVariable(Variables::ReadableState);
        }
        if ($this->ReadPropertyBoolean(Property::ShowActionButton)) {
            $this->MaintainVariable(Variables::ActionButton, $this->Translate('Monitoring'), VARIABLETYPE_BOOLEAN, Presentations::Monitoring($Translate), -4, true);
            $this->EnableAction(Variables::ActionButton);
        } else {
            $this->UnregisterVariable(Variables::ActionButton);
        }
    }

    /**
     * Setzt Status und Timer passend zum IO (Abschluss von ApplyChanges).
     *
     * @return void
     */
    protected function ApplyConnection(): void
    {
        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            return;
        }
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        $this->RegisterMessage($this->InstanceID, FM_DISCONNECT);
        if ($this->ReadPropertyInteger(Property::ObjectId) == 0) {
            $this->SetStatus(IS_INACTIVE);
            $this->SetTimer(false);
            return;
        }
        // Kein oder inaktiver IO (z.B. Start mit inaktivem IO): Status und Timer zurücksetzen.
        $this->IOChangeState(($this->RegisterParent() && $this->HasActiveParent()) ? IS_ACTIVE : IS_INACTIVE);
    }

    /**
     * IOChangeState
     *
     * Wird ausgeführt wenn sich der Status vom Parent ändert (auch aus ApplyChanges).
     * Fragt nicht selbst ab: Daten kommen nur über den Timer und über Ereignisse von PRTG,
     * sonst fragen beim Statuswechsel des IO alle Instanzen gleichzeitig an.
     *
     * @param int $State Neuer Status des IO (z.B. IS_ACTIVE)
     * @return void
     */
    protected function IOChangeState(int $State): void
    {
        if ($State == IS_ACTIVE) {
            if ($this->ReadPropertyInteger(Property::ObjectId) > 0) {
                $this->SetStatus(IS_ACTIVE);
                $this->SetTimer(true);
            }
        } else {
            @$this->SetStatus(IS_INACTIVE);
            $this->SetTimer(false);
        }
    }

    /**
     * Intervall der Abfrage in Sekunden.
     *
     * @return int Sekunden
     */
    protected function GetIntervalSeconds(): int
    {
        return $this->ReadPropertyInteger(Property::Interval);
    }

    /**
     * SetTimer
     *
     * Setzt den Intervall-Timer.
     *
     * @param bool $Active true = Timer mit dem Intervall starten, false = stoppen
     * @return void
     */
    protected function SetTimer(bool $Active): void
    {
        $Seconds = $Active ? $this->GetIntervalSeconds() : 0;
        @$this->SetTimerInterval(Timer::RequestState, ($Seconds < self::MinInterval) ? 0 : $Seconds * 1000);
    }

    /**
     * Wertet das Ergebnis einer Abfrage aus: Genau ein Objekt muss gefunden sein.
     *
     * @param array $Objects Zeilen aus table.json
     * @return ?array Daten des Objektes, null wenn es in PRTG nicht (mehr) existiert
     */
    protected function GetSingleObject(array $Objects): ?array
    {
        if (count($Objects) != 1) {
            $this->LastRequestError = 'Object not found in PRTG';
            if ($this->GetStatus() != self::StatusNotFound) {
                $this->SetStatus(self::StatusNotFound);
            }
            return null;
        }
        return $Objects[0];
    }

    /**
     * Übernimmt die gemeinsamen Daten einer Abfrage: Instanzstatus, Zusammenfassung, Status, Überwachung und Name.
     *
     * @param array  $Data    Daten des Objektes aus table.json (status, status_raw, active_raw, name)
     * @param string $Summary Zusammenfassung (Gruppe bzw. Gerät in PRTG)
     * @return void
     */
    protected function UpdateObjectState(array $Data, string $Summary): void
    {
        if ($this->GetStatus() != IS_ACTIVE) {
            $this->SetStatus(IS_ACTIVE);
        }
        // Die eigene Zusammenfassung wird nur gelesen, um sie bei Änderung neu zu schreiben.
        if (IPS_GetObject($this->InstanceID)['ObjectSummary'] != $Summary) {
            $this->SetSummary($Summary);
        }
        $this->SetValue(Variables::State, $Data['status_raw']);
        if ($this->ReadPropertyBoolean(Property::ReadableState)) {
            $this->SetValue(Variables::ReadableState, $Data['status']);
        }
        if ($this->ReadPropertyBoolean(Property::ShowActionButton)) {
            // PRTG meldet bei einer befristeten Pause active = -1 (aktiv), nur bei unbefristeter Pause 0 (live geprüft).
            $this->SetValue(Variables::ActionButton, ((bool) $Data['active_raw']) && ((int) $Data['status_raw'] != State::PausedUntil));
        }
        if ($this->ReadPropertyBoolean(Property::AutoRename) && (IPS_GetName($this->InstanceID)) != $Data['name']) {
            IPS_SetName($this->InstanceID, $Data['name']);
        }
    }
}

/* @} */
