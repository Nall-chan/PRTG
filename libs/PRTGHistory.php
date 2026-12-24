<?php

declare(strict_types=1);

namespace prtg;

/**
 * History wertet Verlaufsdaten von PRTG (api/historicdata.json) für die Graphen der Sensor-Kachel aus.
 *
 * Belegt mit PRTG 26.4.126 (24.12.2026): Jede Zeile enthält `datetime` als Text in der Schreibweise des
 * PRTG-Benutzers (bei gemittelten Daten als Zeitspanne „von - bis“) und je Kanal den Rohwert unter dem Kanalnamen.
 * Die Rohwerte haben dieselbe Skalierung wie `lastvalue_raw` der Kanäle.
 * Annahme: PRTG-Benutzer und Symcon verwenden dieselbe Zeitzone (PRTG liefert und erwartet Ortszeit ohne Zone).
 * Ohne Abhängigkeit zu Symcon, damit die Auswertung mit Mitschnitten testbar ist.
 */
final class History
{
    /** Kürzester Zeitraum, zugleich die Vorauswahl der Kachel. */
    public const DefaultRange = '2h';

    /**
     * Zeiträume der Kachel: Dauer und Mittelung in Sekunden (0 = Rohdaten).
     * Die Mittelung begrenzt die Antwort auf höchstens rund 700 Zeilen
     * (gemessen: 48 h Rohdaten eines Sensors mit 10 Kanälen und 60 s Intervall sind 950 KB).
     */
    public const Ranges = [
        '2h'   => ['Seconds' => 7200, 'Average' => 0],
        '2d'   => ['Seconds' => 172800, 'Average' => 300],
        '30d'  => ['Seconds' => 2592000, 'Average' => 3600],
        '365d' => ['Seconds' => 31536000, 'Average' => 86400],
    ];

    /** Obergrenze der Zeilen je Zeitraum (Schutz der Buffer bei sehr kurzen Sensor-Intervallen). */
    public const MaxRows = 750;

    /** Lange Zeiträume ändern sich langsam und werden eine Stunde zwischengespeichert. */
    private const LongCacheSeconds = 3600;

    /** Schreibweisen von `datetime`: deutsch, englisch (12 und 24 Stunden), ISO. */
    private const TimeFormats = ['d.m.Y H:i:s', 'n/j/Y g:i:s A', 'n/j/Y H:i:s', 'Y-m-d H:i:s', 'd/m/Y H:i:s'];

    /**
     * Liefert die Parameter der Abfrage für einen Zeitraum.
     *
     * @param int    $ObjectId Objekt-ID des Sensors
     * @param string $Range    Schlüssel aus Ranges
     * @param int    $Now      Aktuelle Zeit (Unix)
     * @return array Parameter für api/historicdata.json
     */
    public static function GetQuery(int $ObjectId, string $Range, int $Now): array
    {
        return [
            'id'         => $ObjectId,
            'avg'        => self::Ranges[$Range]['Average'],
            'sdate'      => date('Y-m-d-H-i-s', $Now - self::Ranges[$Range]['Seconds']),
            'edate'      => date('Y-m-d-H-i-s', $Now),
            'usecaption' => 1
        ];
    }

    /**
     * Gültigkeit des Zwischenspeichers eines Zeitraums.
     *
     * @param string $Range    Schlüssel aus Ranges
     * @param int    $Interval Abfrageintervall des Sensors in Sekunden
     * @return int Sekunden
     */
    public static function GetCacheSeconds(string $Range, int $Interval): int
    {
        if (self::Ranges[$Range]['Average'] >= self::LongCacheSeconds) {
            return self::LongCacheSeconds;
        }
        return max(30, $Interval, self::Ranges[$Range]['Average']);
    }

    /**
     * Wandelt die Antwort von PRTG in Zeitstempel und Werte je Kanal um.
     *
     * @param array $Result   Antwort von api/historicdata.json
     * @param array $Channels Kanalname => ['Id' => Kanal-ID, 'Factor' => Faktor vom Rohwert zum Wert der Statusvariable]
     * @param int   $Start    Beginn des Zeitraums (Unix), für Zeilen ohne lesbare Zeit
     * @param int   $End      Ende des Zeitraums (Unix)
     * @return array ['Time' => int[], 'Values' => [Kanal-ID => (float|null)[]]], null = keine Daten in dieser Zeile
     */
    public static function Decode(array $Result, array $Channels, int $Start, int $End): array
    {
        $Rows = array_values(array_filter($Result['histdata'] ?? [], 'is_array'));
        $Count = count($Rows);
        if ($Count > self::MaxRows) {
            // Gleichmäßig ausdünnen, die letzte Zeile bleibt erhalten.
            $Step = $Count / self::MaxRows;
            $Picked = [];
            for ($i = 0; $i < self::MaxRows; $i++) {
                $Picked[] = $Rows[min($Count - 1, (int) round(($i + 1) * $Step) - 1)];
            }
            $Rows = $Picked;
            $Count = count($Rows);
        }
        $Time = [];
        $Values = [];
        foreach ($Channels as $Channel) {
            $Values[$Channel['Id']] = [];
        }
        foreach ($Rows as $Index => $Row) {
            $Time[] = self::ParseTime((string) ($Row['datetime'] ?? '')) ?? (int) round($Start + ($End - $Start) * (($Count > 1) ? $Index / ($Count - 1) : 1));
            foreach ($Channels as $Name => $Channel) {
                $Raw = $Row[$Name] ?? '';
                $Values[$Channel['Id']][] = is_numeric($Raw) ? round((float) $Raw * $Channel['Factor'], 4) : null;
            }
        }
        // Kanäle ohne einen einzigen Wert (z.B. Ausfallzeit bei Rohdaten) entfallen.
        $Values = array_filter($Values, fn (array $List): bool => count(array_filter($List, 'is_float')) > 0);
        return ['Time' => $Time, 'Values' => $Values];
    }

    /**
     * Liest die Zeit einer Zeile. Bei einer Zeitspanne („von - bis“) gilt der Beginn.
     *
     * @param string $Text Inhalt von `datetime`
     * @return int|null Unix-Zeit oder null, wenn die Schreibweise unbekannt ist
     */
    public static function ParseTime(string $Text): ?int
    {
        $Text = trim(explode(' - ', $Text)[0]);
        foreach (self::TimeFormats as $Format) {
            $Date = \DateTime::createFromFormat('!' . $Format, $Text);
            $Errors = \DateTime::getLastErrors();
            if (($Date !== false) && (($Errors === false) || (($Errors['warning_count'] + $Errors['error_count']) == 0))) {
                return $Date->getTimestamp();
            }
        }
        return null;
    }

    /**
     * Liest die ID des Primärkanals aus der Antwort von api/getobjectproperty.htm?name=primarychannel.
     *
     * @param string $Answer Antwort von PRTG (XML)
     * @return int|null Kanal-ID oder null, wenn PRTG keine liefert
     */
    public static function ParsePrimaryChannel(string $Answer): ?int
    {
        if (preg_match('/<result>\s*(-?\d+)\s*<\/result>/i', $Answer, $Match)) {
            return (int) $Match[1];
        }
        return null;
    }
}
