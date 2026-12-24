<?php

declare(strict_types=1);

namespace prtg;

/*
 * @addtogroup prtg
 * @{
 *
 * @package       PRTG
 * @file          PRTGHelper.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2025 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       2.60
 *
 */
eval('declare(strict_types=1);namespace prtg {?>' . file_get_contents(__DIR__ . '/../libs/helper/VariableHelper.php') . '}');
eval('declare(strict_types=1);namespace prtg {?>' . file_get_contents(__DIR__ . '/../libs/helper/VariableProfileHelper.php') . '}');
eval('declare(strict_types=1);namespace prtg {?>' . file_get_contents(__DIR__ . '/../libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace prtg {?>' . file_get_contents(__DIR__ . '/../libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace prtg {?>' . file_get_contents(__DIR__ . '/../libs/helper/ParentIOHelper.php') . '}');
require_once __DIR__ . '/PRTGConstants.php';
require_once __DIR__ . '/PRTGPresentations.php';
require_once __DIR__ . '/PRTGRequest.php';
require_once __DIR__ . '/PRTGHistory.php';
require_once __DIR__ . '/PRTGTile.php';

/**
 * ParentStatus Trait für PRTGSensors und PRTGDevices.
 *
 * Verteilt die Nachrichten des IO (Statuswechsel, Verbinden, Trennen) an IOChangeState.
 *
 * Symcon (C++) arbeitet die MessageSink aller Instanzen nacheinander ab. Der ParentIOHelper
 * startet deshalb je Instanz ein Skript, damit ein langer Statuswechsel die übrigen Nachrichten nicht aufhält.
 * Die Rust-Edition (ab Symcon 10.0; das Verhalten kann sich noch ändern)
 * stellt die Nachrichten gleichzeitig zu; die Skripte aller Instanzen starten dann auf
 * einmal und Symcon verwirft einen Teil davon („Zu viele gleichzeitige Skripte“). Dort wird IOChangeState
 * direkt in der MessageSink aufgerufen. Das ist möglich, weil IOChangeState nur Status und Timer setzt.
 *
 * Erfordert die Methoden IOMessageSink (Alias von InstanceStatus::MessageSink), RegisterParent,
 * HasActiveParent und IOChangeState sowie die Eigenschaft ParentID.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2025 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       2.70
 */
trait ParentStatus
{
    /**
     * ParentMessageSink
     *
     * Verarbeitet eine Nachricht des IO bzw. der eigenen Verbindung.
     *
     * @param int $TimeStamp Zeitpunkt der Nachricht
     * @param int $SenderID Objekt-ID des Absenders
     * @param int $Message Nachrichtentyp (z.B. IM_CHANGESTATUS)
     * @param array $Data Daten der Nachricht
     * @return void
     */
    protected function ParentMessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if (!$this->IsRustKernel()) {
            $this->IOMessageSink($TimeStamp, $SenderID, $Message, $Data);
            return;
        }
        switch ($Message) {
            case FM_CONNECT:
                $this->RegisterParent();
                $State = $this->HasActiveParent() ? IS_ACTIVE : IS_INACTIVE;
                break;
            case FM_DISCONNECT:
                $this->RegisterParent();
                $State = IS_INACTIVE;
                break;
            case IM_CHANGESTATUS:
                if ($SenderID != $this->ParentID) {
                    return;
                }
                $State = $Data[0];
                break;
            default:
                return;
        }
        $this->IOChangeState($State);
    }

    /**
     * Prüft, ob Symcon in der Rust-Edition läuft (ab Symcon 10.0).
     *
     * @return bool
     */
    protected function IsRustKernel(): bool
    {
        return version_compare(IPS_GetKernelVersion(), '10.0', '>=');
    }
}

/**
 * PRTGPause Trait für ein PRTGSensors und PRTGDevices.
 *
 * Erfordert die Traits PRTGRequest und die Methode UpdateState der Klasse.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2025 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       2.70
 *
 * @example <b>Ohne</b>
 */
trait PRTGPause
{
    /**
     * SetResume
     *
     * IPS Instanz-Funktion PRTG_SetResume
     * Setzt die Überwachung des Objektes in PRTG fort.
     *
     * @return bool True bei Erfolg, False im Fehlerfall
     */
    public function SetResume(): bool
    {
        $Result = $this->SendData('api/pause.htm', [
            'id'     => $this->ReadPropertyInteger(Property::ObjectId),
            'action' => 1
        ]);
        if (!array_key_exists('Payload', $Result)) {
            return $this->ReportRequestError();
        }
        // PRTG ändert den Status erst mit dem nächsten Scan des Objektes: Scan sofort auslösen (Fehler unkritisch).
        $this->SendData('api/scannow.htm', ['id' => $this->ReadPropertyInteger(Property::ObjectId)]);
        // Echter Zustand folgt mit der nächsten Abfrage.
        $this->EmulateState(State::Scanning, true);
        return true;
    }

    /**
     * SetPause
     *
     * IPS Instanz-Funktion PRTG_SetPause
     * Pausiert die Überwachung des Objektes in PRTG.
     *
     * @return bool True bei Erfolg, False im Fehlerfall
     */
    public function SetPause(): bool
    {
        return $this->SetPauseDurationEx(0, '');
    }

    /**
     * SetPauseEx
     *
     * IPS Instanz-Funktion PRTG_SetPauseEx
     * Pausiert die Überwachung des Objektes in PRTG mit einer in '$Message' übergeben Meldung.
     *
     * @param string $Message Meldung für PRTG
     *
     * @return bool True bei Erfolg, False im Fehlerfall
     */
    public function SetPauseEx(string $Message): bool
    {
        return $this->SetPauseDurationEx(0, $Message);
    }

    /**
     * SetPauseDuration
     *
     * IPS Instanz-Funktion PRTG_SetPauseDuration
     * Pausiert die Überwachung des Objektes in PRTG für die in '$Minutes' angegebene Zeit in Minuten.
     *
     * @param int $Minutes Pausenzeit in Minuten, 0 = ohne Begrenzung
     *
     * @return bool True bei Erfolg, False im Fehlerfall
     */
    public function SetPauseDuration(int $Minutes): bool
    {
        return $this->SetPauseDurationEx($Minutes, '');
    }

    /**
     * SetPauseDurationEx
     *
     * IPS Instanz-Funktion PRTG_SetPauseDurationEx
     * Pausiert die Überwachung des Objektes in PRTG mit einer in '$Message' übergeben Meldung für die in '$Minutes' angegebene Zeit in Minuten.
     *
     * @param int    $Minutes Pausenzeit in Minuten, 0 = ohne Begrenzung
     * @param string $Message Meldung für PRTG
     *
     * @return bool True bei Erfolg, False im Fehlerfall
     */
    public function SetPauseDurationEx(int $Minutes, string $Message): bool
    {
        if ($Minutes < 0) {
            echo $this->Translate('Minutes must not be negative.') . PHP_EOL;
            return false;
        }
        $QueryData = [
            'id' => $this->ReadPropertyInteger(Property::ObjectId)
        ];
        if ($Minutes > 0) {
            // API: /api/pauseobjectfor.htm?id=…&pausemsg=…&duration=…
            $Uri = 'api/pauseobjectfor.htm';
            $QueryData['duration'] = $Minutes;
        } else {
            // API: /api/pause.htm?id=…&pausemsg=…&action=0
            $Uri = 'api/pause.htm';
            $QueryData['action'] = 0;
        }
        if ($Message != '') {
            $QueryData['pausemsg'] = $Message;
        }
        $Result = $this->SendData($Uri, $QueryData);
        if (!array_key_exists('Payload', $Result)) {
            return $this->ReportRequestError();
        }
        $this->EmulateState($Minutes > 0 ? State::PausedUntil : State::Paused, false);
        return true;
    }

    /**
     * EmulateState
     *
     * Rückmeldung nach einem erfolgreichen Befehl: Statusvariablen sofort setzen.
     * PRTG übernimmt den Status erst verzögert (Pausieren nach Sekunden, Fortsetzen erst mit dem
     * nächsten Scan), ein Nachlesen käme für die Bedienung zu spät.
     *
     * @param int $State Neuer Wert der Variable Status
     * @param ?bool $Active Neuer Wert der Variable Überwachung, null = unverändert
     * @return void
     */
    protected function EmulateState(int $State, ?bool $Active = null): void
    {
        $this->SetValue(Variables::State, $State);
        if ($this->ReadPropertyBoolean(Property::ReadableState)) {
            // Text aus der Darstellung der eigenen Variable Status.
            $this->SetValue(Variables::ReadableState, GetValueFormatted($this->GetIDForIdent(Variables::State)));
        }
        if (($Active !== null) && $this->ReadPropertyBoolean(Property::ShowActionButton)) {
            $this->SetValue(Variables::ActionButton, $Active);
        }
    }
}

// Die Basisklasse nutzt die Traits dieser Datei und wird deshalb erst danach geladen.
require_once __DIR__ . '/PRTGObject.php';

/* @} */
