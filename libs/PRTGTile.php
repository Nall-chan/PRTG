<?php

declare(strict_types=1);

namespace prtg;

/**
 * Instanz-Kachel für die Kachel-Visualisierung (HTML-SDK).
 *
 * Gemeinsamer Unterbau: `libs/tile/tile.html` (Gerüst), `tile.css` und `tile.js` (Bausteine, übernommen aus der
 * Library FritzBox desselben Autors) sowie das Skript des Moduls (`tile.js` im Modulordner).
 * Das Modul liefert seine Daten über `GetTileData()`; die Kachel erhält sie beim Aufbau eingebettet
 * und danach per `UpdateVisualizationValue` (`PushTile()`).
 */
trait Tile
{
    /** Kachel als HTML (Raster). */
    private const VisualizationTypeHTML = 1;
    /** Kachel als HTML, auch maximiert (ab Symcon 9.1). */
    private const VisualizationTypeHTMLFullscreen = 2;

    /** Flags für JSON, das in eine Script-Umgebung der Kachel eingebettet wird. */
    private const TileJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

    /** Texte der gemeinsamen Bausteine (tile.js). */
    private const TileCoreTexts = ['Entries', 'All', 'Cancel', 'OK', 'Link copied'];

    /**
     * Interne Funktion des SDK.
     * Liefert die Kachel mit den aktuellen Daten.
     *
     * @return string HTML der Kachel
     */
    public function GetVisualizationTile(): string
    {
        $Texts = [];
        foreach (array_merge(self::TileCoreTexts, $this->GetTileTextKeys()) as $Text) {
            $Texts[$Text] = $this->Translate($Text);
        }
        $Config = [
            'instance' => $this->InstanceID,
            'texts'    => $Texts,
            'data'     => $this->GetTileData()
        ];
        $Dir = __DIR__ . '/tile/';
        return strtr((string) file_get_contents($Dir . 'tile.html'), [
            '/*CONFIG*/null' => json_encode($Config, self::TileJsonFlags),
            '/*STYLE*/'      => (string) file_get_contents($Dir . 'tile.css'),
            '/*CORE*/'       => (string) file_get_contents($Dir . 'tile.js'),
            '/*MODULE*/'     => (string) file_get_contents($this->GetTileScriptFile())
        ]);
    }

    /**
     * Daten des Moduls für die Kachel.
     *
     * @return array Daten
     */
    abstract protected function GetTileData(): array;

    /**
     * Englische Texte des Modulskripts (Schlüssel für translate() der Kachel, Rückfall ohne Visu).
     *
     * @return string[] Texte
     */
    abstract protected function GetTileTextKeys(): array;

    /**
     * Pfad zum Skript des Moduls (tile.js im Ordner des Moduls).
     *
     * @return string Dateiname
     */
    abstract protected function GetTileScriptFile(): string;

    /**
     * Meldet die Instanz als Kachel an. Maximiert gibt es die HTML-Kachel erst ab Symcon 9.1;
     * die Kernel-Konstante dient nur zur Erkennung der Version.
     *
     * @return void
     */
    protected function RegisterTile(): void
    {
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') ? self::VisualizationTypeHTMLFullscreen : self::VisualizationTypeHTML);
    }

    /**
     * Sendet die aktuellen Daten an die Kachel.
     *
     * @return void
     */
    protected function PushTile(): void
    {
        $this->UpdateVisualizationValue((string) json_encode(['type' => 'state', 'data' => $this->GetTileData()], self::TileJsonFlags));
    }

    /**
     * Sendet eine eigene Nachricht an die Kachel (z.B. Verlaufsdaten).
     *
     * @param string $Type Art der Nachricht
     * @param array  $Data Inhalt
     * @return void
     */
    protected function PushTileMessage(string $Type, array $Data): void
    {
        $this->UpdateVisualizationValue((string) json_encode(['type' => $Type] + $Data, self::TileJsonFlags));
    }

    /**
     * Zeigt einen Hinweis in der Kachel. Eine Fehlermeldung der Visu läge über der Kachel und wäre dort nicht bedienbar.
     *
     * @param string $Text Übersetzter Text
     * @return void
     */
    protected function PushTileNotice(string $Text): void
    {
        $this->PushTileMessage('notice', ['text' => $Text]);
    }
}
