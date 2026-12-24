<?php

declare(strict_types=1);

namespace prtg;

/**
 * Notification wertet Benachrichtigungsvorlagen und Trigger von PRTG aus.
 *
 * PRTG liefert die Einstellungen einer Vorlage nur über das Formular der Weboberfläche
 * (controls/editnotification.htm), nicht über die API. Belegt mit PRTG 26.4.126.
 * Ohne Abhängigkeit zu Symcon, damit die Auswertung mit Mitschnitten testbar ist.
 */
final class Notification
{
    /** Nummer der HTTP-Aktion in den Feldnamen des Formulars (url_9, httpmethod_9 …). */
    public const HttpAction = 9;
    /** Wert des Feldes httpmethod_9 für POST. */
    public const MethodPost = 1;
    /** Nutzlast der HTTP-Aktion: Der WebHook erwartet je Zeile eine Objekt-ID. */
    public const Payload = "%deviceid\r\n%sensorid";

    // Befunde der Prüfung (zugleich die englischen Texte für die Übersetzung).
    public const ProblemPaused = 'The notification template is paused.';
    public const ProblemNoHttp = 'The HTTP action of the notification template is not enabled.';
    public const ProblemMethod = 'The HTTP method is not POST.';
    public const ProblemPayload = 'The payload contains neither %sensorid nor %deviceid.';
    public const ProblemCredentials = 'The URL does not contain the username and password for the WebHook.';

    /**
     * Liest die Einstellungen einer Vorlage aus dem HTML des Formulars.
     *
     * @param string $Html Antwort von controls/editnotification.htm
     * @return array|null Name, Active, HttpActive, Url, Method, Payload; null, wenn das Formular nicht erkannt wurde
     */
    public static function ParseTemplate(string $Html): ?array
    {
        $Fields = [];
        $Checked = [];
        if (preg_match_all('/<input\b[^>]*>/i', $Html, $Inputs)) {
            foreach ($Inputs[0] as $Input) {
                $Name = self::Attribute($Input, 'name');
                if ($Name === null) {
                    continue;
                }
                $Value = self::Attribute($Input, 'value') ?? '';
                $Type = strtolower(self::Attribute($Input, 'type') ?? 'text');
                if (in_array($Type, ['radio', 'checkbox'])) {
                    if (preg_match('/\schecked\b/i', $Input)) {
                        $Checked[$Name] = $Value;
                    }
                    continue;
                }
                $Fields[$Name] = $Value;
            }
        }
        if (!isset($Fields['name_'])) {
            return null;
        }
        $Action = '_' . self::HttpAction;
        $Payload = '';
        if (preg_match('/<textarea\b[^>]*\bname="payload' . $Action . '"[^>]*>(.*?)<\/textarea>/is', $Html, $Match)) {
            $Payload = html_entity_decode($Match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return [
            'Name'       => $Fields['name_'],
            'Active'     => ($Checked['active_'] ?? '1') === '1',
            'HttpActive' => isset($Checked['active' . $Action]),
            'Url'        => $Fields['url' . $Action] ?? '',
            'Method'     => (int) ($Checked['httpmethod' . $Action] ?? -1),
            'Payload'    => $Payload,
        ];
    }

    /**
     * Prüft, ob zwei URLs dasselbe Ziel haben (Protokoll, Host, Port und Pfad; Zugangsdaten bleiben außen vor).
     *
     * @param string $Url   URL aus der Vorlage
     * @param string $Other URL des Ereignis-WebHooks
     * @return bool true, wenn das Ziel übereinstimmt
     */
    public static function IsSameTarget(string $Url, string $Other): bool
    {
        $A = self::Target($Url);
        return ($A !== null) && ($A === self::Target($Other));
    }

    /**
     * Liefert die Befunde einer Vorlage, deren URL auf den Ereignis-WebHook zeigt.
     *
     * @param array  $Template Ergebnis von ParseTemplate
     * @param string $EventUrl URL des Ereignis-WebHooks, mit Zugangsdaten, wenn die Ereignisse geschützt sind
     * @return string[] Liste der Befunde (Konstanten Problem…), leer = in Ordnung
     */
    public static function GetProblems(array $Template, string $EventUrl): array
    {
        $Problems = [];
        if (!$Template['Active']) {
            $Problems[] = self::ProblemPaused;
        }
        if (!$Template['HttpActive']) {
            $Problems[] = self::ProblemNoHttp;
        }
        if ($Template['Method'] != self::MethodPost) {
            $Problems[] = self::ProblemMethod;
        }
        if ((stripos($Template['Payload'], '%sensorid') === false) && (stripos($Template['Payload'], '%deviceid') === false)) {
            $Problems[] = self::ProblemPayload;
        }
        $Expected = self::Credentials($EventUrl);
        if (($Expected !== '') && ($Expected !== self::Credentials($Template['Url']))) {
            $Problems[] = self::ProblemCredentials;
        }
        return $Problems;
    }

    /**
     * Liefert die Formularfelder zum Anlegen einer Vorlage mit HTTP-Aktion (POST /editsettings).
     *
     * @param string $Name Name der Vorlage
     * @param string $Url  URL des Ereignis-WebHooks, mit Zugangsdaten, wenn die Ereignisse geschützt sind
     * @return array Formularfelder
     */
    public static function GetCreateData(string $Name, string $Url): array
    {
        $Action = '_' . self::HttpAction;
        return [
            'id'                     => 'new',
            'objecttype'             => 'notification',
            'name_'                  => $Name,
            'active_'                => 1,
            'postpone_'              => 0,
            'summode_'               => 0,
            'summinutes_'            => 1,
            'active' . $Action       => self::HttpAction,
            'url' . $Action          => $Url,
            'urlsniselect' . $Action => 0,
            'httpmethod' . $Action   => self::MethodPost,
            'payload' . $Action      => self::Payload,
        ];
    }

    /**
     * Zählt die Trigger, die eine Vorlage verwenden.
     *
     * @param array $Table      Antwort von api/table.json?content=triggers
     * @param int   $TemplateId Objekt-ID der Vorlage
     * @return int Anzahl der Trigger
     */
    public static function CountTriggers(array $Table, int $TemplateId): int
    {
        $Count = 0;
        foreach ($Table['triggers'] ?? [] as $Trigger) {
            if (!is_array($Trigger['content'] ?? null)) {
                continue;
            }
            foreach ($Trigger['content'] as $Key => $Value) {
                // onnotificationid, offnotificationid, escnotificationid: "ID|Name|Aktionen"
                if (str_ends_with((string) $Key, 'notificationid') && ((int) explode('|', (string) $Value)[0] === $TemplateId)) {
                    $Count++;
                    break;
                }
            }
        }
        return $Count;
    }

    /**
     * Ersetzt das Passwort in einer URL durch Sterne.
     *
     * @param string $Url URL, optional mit Zugangsdaten
     * @return string URL ohne lesbares Passwort
     */
    public static function MaskUrl(string $Url): string
    {
        return (string) preg_replace('#^([a-z]+://[^:/@]*):[^@/]*@#i', '$1:***@', $Url);
    }

    /**
     * Liefert Benutzername und Passwort aus einer URL.
     *
     * @param string $Url URL
     * @return string "Benutzer:Passwort" (dekodiert), leer ohne Zugangsdaten
     */
    private static function Credentials(string $Url): string
    {
        $Parts = parse_url($Url);
        if (!is_array($Parts) || !isset($Parts['user'])) {
            return '';
        }
        return rawurldecode($Parts['user']) . ':' . rawurldecode($Parts['pass'] ?? '');
    }

    /**
     * Liefert das Ziel einer URL in vergleichbarer Form.
     *
     * @param string $Url URL
     * @return string|null Ziel oder null bei ungültiger URL
     */
    private static function Target(string $Url): ?string
    {
        $Parts = parse_url(trim($Url));
        if (!is_array($Parts) || !isset($Parts['scheme'], $Parts['host'])) {
            return null;
        }
        $Scheme = strtolower($Parts['scheme']);
        $Port = $Parts['port'] ?? (($Scheme == 'https') ? 443 : 80);
        return $Scheme . '://' . strtolower($Parts['host']) . ':' . $Port . rtrim($Parts['path'] ?? '', '/');
    }

    /**
     * Liest ein Attribut aus einem HTML-Tag.
     *
     * @param string $Tag  HTML-Tag
     * @param string $Name Name des Attributs
     * @return string|null Wert (HTML-dekodiert) oder null
     */
    private static function Attribute(string $Tag, string $Name): ?string
    {
        if (!preg_match('/\s' . $Name . '\s*=\s*"([^"]*)"/i', $Tag, $Match)) {
            return null;
        }
        return html_entity_decode($Match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
