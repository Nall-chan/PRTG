<?php

declare(strict_types=1);

namespace prtg;

/*
 * @addtogroup prtg
 * @{
 *
 * @package       PRTG
 * @file          PRTGConstants.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       2.73
 *
 */

/**
 * Namen der Eigenschaften aller Module.
 */
final class Property
{
    // IO
    public const Open = 'Open';
    public const Host = 'Host';
    public const Username = 'Username';
    public const Password = 'Password';
    public const NoCertCheck = 'NoCertCheck';
    public const NoPeerVerify = 'NoPeerVerify';
    public const NoHostVerify = 'NoHostVerify';
    public const ReturnIP = 'ReturnIP';
    public const ReturnPort = 'ReturnPort';
    public const ReturnProtocol = 'ReturnProtocol';
    public const HookUsername = 'HookUsername';
    public const HookPassword = 'HookPassword';
    public const HookProtectEvents = 'HookProtectEvents';
    public const Drives = 'Drives';
    public const Timeout = 'Timeout';
    // Gerät und Sensor
    public const ObjectId = 'id';
    public const AutoRename = 'AutoRename';
    public const ShowActionButton = 'ShowActionButton';
    public const ReadableState = 'ReadableState';
    public const Interval = 'Interval';
    // Gerät
    public const DisplaySensorState = 'DisplaySensorState';
    public const DisplayTotalSensors = 'DisplayTotalSensors';
    // Sensor
    public const ShowAckButton = 'ShowAckButton';
    public const AutoRenameChannels = 'AutoRenameChannels';
    public const UseInterval = 'UseInterval';
}

/**
 * Idents der festen Statusvariablen (Kanäle eines Sensors tragen ihre Kanal-ID als Ident).
 */
final class Variables
{
    public const State = 'State';
    public const ReadableState = 'ReadableState';
    public const ActionButton = 'ActionButton';
    public const AckButton = 'AckButton';
    public const TotalSens = 'TotalSens';
    public const UpSens = 'UpSens';
    public const WarnSens = 'WarnSens';
    public const UnusualSens = 'UnusualSens';
    public const UndefinedSens = 'UndefinedSens';
    public const PartialDownSens = 'PartialDownSens';
    public const DownSens = 'DownSens';
    public const DownAckSens = 'DownAckSens';
    public const PausedSens = 'PausedSens';
}

/**
 * Namen der Timer.
 */
final class Timer
{
    public const RequestState = 'RequestState';
    public const EventRequest = 'EventRequest';
}

/**
 * Namen der Attribute.
 */
final class Attribute
{
    public const ConsumerAddress = 'ConsumerAddress';
    public const IgnoredChannels = 'IgnoredChannels';
    /** Kanäle im Graphen der Kachel (Liste der Kanal-IDs als JSON, leer = Primärkanal von PRTG). */
    public const ChartChannels = 'ChartChannels';
}

/**
 * Interne Aktionen für RequestAction (Timer, Formulare, Start von Symcon).
 */
final class Action
{
    public const RequestState = 'RequestState';
    public const KernelReady = 'KernelReady';
    public const ShowInterval = 'ShowIntervall';
    public const SetIgnoreMismatch = 'SetIgnoreMismatch';
    /** Kachel: Daten neu senden. */
    public const TileReload = 'TileReload';
    /** Kachel: Verlaufsdaten eines Zeitraums anfordern. */
    public const TileHistory = 'TileHistory';
}

/**
 * GUIDs des Datenflusses zwischen IO und Kindern.
 */
final class DataID
{
    /** Anfrage eines Kindes an den IO. */
    public const ToIO = '{963B49EF-64E6-4C70-8DA4-6699EF9B8CC5}';
    /** Ereignis von PRTG vom IO an die Kinder. */
    public const ToChildren = '{45829008-026B-401E-829F-8384DD27619A}';
}

/**
 * GUIDs der Module.
 */
final class ModuleID
{
    public const Device = '{95C47F84-8DF2-4370-90BD-3ED34C65ED7B}';
    public const Sensor = '{A37FD212-2E5B-4B65-83F2-956CB5BBB2FA}';
    /** Util Control von Symcon (Lizenzdaten für den Symcon-Sensor). */
    public const UtilControl = '{B69010EA-96D5-46DF-B885-24821B8C8DBD}';
}

/**
 * Werte der Variable Status (PRTG status_raw).
 */
final class State
{
    public const Unknown = 1;
    public const Scanning = 2;
    public const Up = 3;
    public const Warning = 4;
    public const Down = 5;
    public const NoProbe = 6;
    public const Paused = 7;
    public const PausedByDependency = 8;
    public const PausedBySchedule = 9;
    public const Unusual = 10;
    public const NotLicensed = 11;
    public const PausedUntil = 12;
    public const DownAcknowledged = 13;
    public const DownPartial = 14;
}

/**
 * Namen der Formularelemente, die die Module zur Laufzeit ändern.
 */
final class FormField
{
    // IO
    public const EventHook = 'EventHook';
    public const ErrorPopup = 'ErrorPopup';
    public const ErrorTitle = 'ErrorTitle';
    public const ErrorText = 'ErrorText';
    // Sensor
    public const Channels = 'Channels';
    // Konfigurator
    public const Configuration = 'Configuration';
}

/**
 * Ändert Formularelemente über ihren Namen, unabhängig von ihrer Position im Formular.
 */
trait FormEdit
{
    /**
     * Setzt einen Parameter des Formularelements mit dem angegebenen Namen (auch in verschachtelten Elementen).
     *
     * @param array  $Form  Formular bzw. Teil davon
     * @param string $Name  Name des Elements
     * @param string $Key   Parameter (z.B. caption, visible, values)
     * @param mixed  $Value Neuer Wert
     * @return bool true, wenn das Element gefunden wurde
     */
    protected function SetFormField(array &$Form, string $Name, string $Key, mixed $Value): bool
    {
        foreach (array_keys($Form) as $Index) {
            if (!is_array($Form[$Index])) {
                continue;
            }
            if (($Form[$Index]['name'] ?? null) === $Name) {
                $Form[$Index][$Key] = $Value;
                return true;
            }
            if ($this->SetFormField($Form[$Index], $Name, $Key, $Value)) {
                return true;
            }
        }
        return false;
    }
}

/* @} */
