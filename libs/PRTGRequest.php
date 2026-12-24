<?php

declare(strict_types=1);

namespace prtg;

/*
 * @addtogroup prtg
 * @{
 *
 * @package       PRTG
 * @file          PRTGRequest.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       2.73
 *
 */
require_once __DIR__ . '/PRTGConstants.php';

/**
 * PRTGRequest Trait für PRTGSensor, PRTGDevice und PRTGConfigurator.
 *
 * Sendet Anfragen über den IO an PRTG und merkt sich den Grund eines Fehlers,
 * damit öffentliche Funktionen ihn an den Aufrufer melden können.
 *
 * Erfordert die Methoden HasActiveParent und SendDebug der Klasse.
 */
trait PRTGRequest
{
    /**
     * Unübersetzter Fehlertext der letzten Anfrage (nur innerhalb eines Aufrufs gültig).
     *
     * @var string
     */
    protected string $LastRequestError = '';

    /**
     * Technischer Grund zum Fehler der letzten Anfrage (nur innerhalb eines Aufrufs gültig).
     *
     * @var string
     */
    protected string $LastRequestDetail = '';

    /**
     * Sendet eine Anfrage an den IO und liefert die Antwort.
     *
     * @param string   $Uri       URI der Anfrage
     * @param string[] $QueryData Alle GET-Parameter
     * @param string   $PostData  String mit POST-Daten
     * @param bool     $Quiet     true = Warnungen des IO unterdrücken (Formular des Konfigurators)
     *
     * @return array Antwort als Array, leer im Fehlerfall (Grund in LastRequestError)
     */
    protected function SendData(string $Uri, array $QueryData = [], string $PostData = '', bool $Quiet = false): array
    {
        $this->LastRequestError = '';
        $this->LastRequestDetail = '';
        if (!$this->HasActiveParent()) {
            $this->LastRequestError = 'PRTG not reachable';
            return [];
        }
        $this->SendDebug('Request Uri:', $Uri, 0);
        $this->SendDebug('Request QueryData:', $QueryData, 0);
        $this->SendDebug('Request PostData:', $PostData, 0);
        $Data = json_encode([
            'DataID'    => DataID::ToIO,
            'Uri'       => $Uri,
            'QueryData' => $QueryData,
            'PostData'  => $PostData
        ]);
        $ResultString = $Quiet ? @$this->SendDataToParent($Data) : $this->SendDataToParent($Data);
        // Entsteht beim Aufruf eine Ausgabe (Warnung), verwirft Symcon den Rückgabewert und liefert false.
        $Result = is_string($ResultString) ? @unserialize($ResultString) : false;
        if (!is_array($Result) || !array_key_exists('Error', $Result)) {
            $this->LastRequestError = 'PRTG not reachable';
            return [];
        }
        if ($Result['Error'] != 200) {
            $this->SendDebug('Result Error', $Result, 0);
            $this->LastRequestError = $this->GetRequestErrorText((int) $Result['Error']);
            $this->LastRequestDetail = (string) ($Result['Detail'] ?? '');
            return [];
        }
        unset($Result['Error']);
        $this->SendDebug('Result', $Result, 0);
        return $Result;
    }

    /**
     * GetRequestErrorText
     *
     * Liefert den (unübersetzten) Fehlertext zu einem Fehlercode des IO.
     *
     * @param int $Error HTTP-Code oder Status des IO aus dem Feld Error
     * @return string Fehlertext (unübersetzt, Übersetzung beim Ausgeben)
     */
    protected function GetRequestErrorText(int $Error): string
    {
        return match ($Error) {
            401, IS_EBASE + 2 => 'PRTG: Login failed',
            400, IS_EBASE + 3 => 'PRTG: Invalid request',
            500, 502, 503     => 'PRTG: Server error',
            405               => 'PRTG: Invalid answer',
            default           => 'PRTG not reachable' // 0, 404, IS_INACTIVE, IS_EBASE + 1
        };
    }

    /**
     * Meldet den Fehler der letzten Anfrage an den Aufrufer, wenn bekannt mit dem technischen Grund in Klammern.
     *
     * @return bool Immer false
     */
    protected function ReportRequestError(): bool
    {
        echo $this->Translate($this->LastRequestError != '' ? $this->LastRequestError : 'PRTG not reachable') .
            ($this->LastRequestDetail != '' ? ' (' . $this->LastRequestDetail . ')' : '') . PHP_EOL;
        return false;
    }
}

/* @} */
