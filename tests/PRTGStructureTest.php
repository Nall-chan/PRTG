<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/PresentationSchema.php';
require_once __DIR__ . '/../libs/PRTGPresentations.php';

use PHPUnit\Framework\TestCase;

/**
 * Tests zum Aufbau der Library: Darstellungen laut SDK-Doku, Übersetzungen, Konstanten und Formulare.
 */
class PRTGStructureTest extends TestCase
{
    private const Modules = ['PRTGIO', 'PRTGConfigurator', 'PRTGDevice', 'PRTGSensor'];

    /**
     * C5: Jede Darstellung nutzt nur Parameter der SDK-Doku mit passendem Typ; Listen sind vollständig.
     */
    public function testPresentationsMatchDocumentation(): void
    {
        $Checked = 0;
        foreach (\prtg\Presentations::All(fn (string $Text): string => $Text) as [$Ident, $VarType, $Presentation]) {
            if ($Presentation === []) {
                // Text-Kanäle nutzen die Standard-Darstellung von Symcon.
                $this->assertSame(VARIABLETYPE_STRING, $VarType, $Ident);
                continue;
            }
            PresentationSchema::Check($this, $Ident, $VarType, $Presentation);
            $Checked++;
        }
        // 13 feste Variablen und 10 Kanalarten mit eigener Darstellung
        $this->assertSame(23, $Checked);
    }

    /**
     * Die Module definieren keine Darstellung an den Presentations vorbei (sonst prüft sie der Test oben nicht).
     */
    public function testModulesUseSharedPresentations(): void
    {
        foreach (array_merge(array_map(fn (string $Module): string => $Module . '/module.php', self::Modules), ['libs/PRTGHelper.php', 'libs/PRTGObject.php']) as $File) {
            $Source = file_get_contents(dirname(__DIR__) . '/' . $File);
            $this->assertStringNotContainsString('VARIABLE_PRESENTATION_', $Source, $File);
            $this->assertStringNotContainsString("'PRESENTATION'", $Source, $File);
        }
    }

    /**
     * Die Darstellung enthält keine PHP-Referenzen (Symcon 9.1 löst sie beim Registrieren nicht auf).
     */
    public function testPresentationsHaveNoReferences(): void
    {
        foreach (\prtg\Presentations::All(fn (string $Text): string => $Text) as [$Ident, , $Presentation]) {
            ob_start();
            debug_zval_dump($Presentation);
            $this->assertStringNotContainsString('reference', (string) ob_get_clean(), $Ident);
        }
    }

    /**
     * C5: Alle Texte der Darstellungen und die Namen der Variablen sind übersetzt.
     */
    public function testPresentationTextsAreTranslated(): void
    {
        $Texts = [];
        $Collect = function (string $Text) use (&$Texts): string
        {
            $Texts[] = $Text;
            return $Text;
        };
        // Gerät und Sensor: Status und Überwachung
        \prtg\Presentations::State($Collect);
        \prtg\Presentations::Monitoring($Collect);
        $Common = array_merge($Texts, ['State', 'Readable state', 'Monitoring']);
        $this->assertCount(19, $Common);
        $Device = array_merge($Common, ['Sensors Total'], array_column(\prtg\Presentations::SensorCounters, 0));
        // Sensor: zusätzlich Alarmsteuerung und die Suffixe der Kanäle
        $Texts = [];
        \prtg\Presentations::AlarmControl($Collect);
        foreach ((new ReflectionClass(\prtg\ChannelValue::class))->getConstants() as $Name => $Kind) {
            if (str_starts_with($Name, 'Kind')) {
                \prtg\Presentations::Channel($Kind, 'V', $Collect);
            }
        }
        $Sensor = array_merge($Common, $Texts, ['Alarm control']);
        foreach (['PRTGDevice' => $Device, 'PRTGSensor' => $Sensor] as $Module => $Needed) {
            $Locale = json_decode(file_get_contents(dirname(__DIR__) . '/' . $Module . '/locale.json'), true)['translations']['de'];
            foreach ($Needed as $Text) {
                $this->assertArrayHasKey($Text, $Locale, $Module . ': ' . $Text);
            }
        }
    }

    /**
     * B10: Eigenschaften, Attribute, Timer, Variablen und GUIDs stehen nicht als Text im Modulcode.
     */
    public function testNoLiteralIdentifiers(): void
    {
        $Patterns = [
            'Eigenschaft' => '/(Register|Read)Property(Boolean|Integer|Float|String)\(\s*[\'"]/',
            'Attribut'    => '/(Register|Read|Write)Attribute(Boolean|Integer|Float|String|Array)\(\s*[\'"]/',
            'Timer'       => '/(RegisterTimer|RegisterOnceTimer|SetTimerInterval)\(\s*[\'"]/',
            'Variable'    => '/(SetValue|GetValue|MaintainVariable|UnregisterVariable|EnableAction|DisableAction|FindIDForIdent|GetIDForIdent)\(\s*[\'"]/',
            'Formular'    => '/UpdateFormField\(\s*[\'"]/',
            'GUID'        => '/[\'"]\{[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}\}[\'"]/'
        ];
        $Files = array_map(fn (string $Module): string => $Module . '/module.php', self::Modules);
        foreach (array_merge($Files, ['libs/PRTGHelper.php', 'libs/PRTGObject.php', 'libs/PRTGRequest.php']) as $File) {
            $Source = file_get_contents(dirname(__DIR__) . '/' . $File);
            foreach ($Patterns as $Kind => $Pattern) {
                $this->assertSame(0, preg_match($Pattern, $Source, $Match), $File . ': ' . $Kind . ' ' . ($Match[0] ?? ''));
            }
        }
    }

    /**
     * B12: Formulare werden nicht über feste Positionen geändert, und jedes per Name geänderte Element existiert.
     */
    public function testFormsAreEditedByName(): void
    {
        foreach (self::Modules as $Module) {
            $Source = file_get_contents(dirname(__DIR__) . '/' . $Module . '/module.php');
            $this->assertSame(0, preg_match('/\[\'(elements|actions)\'\]\[\d+\]/', $Source), $Module);
        }
        $Fields = [
            'PRTGIO'           => [\prtg\FormField::EventHook, \prtg\FormField::ErrorPopup, \prtg\FormField::ErrorTitle, \prtg\FormField::ErrorText, \prtg\Property::Drives],
            'PRTGSensor'       => [\prtg\FormField::Channels, \prtg\Property::UseInterval, \prtg\Property::Interval],
            'PRTGConfigurator' => [\prtg\FormField::Configuration]
        ];
        foreach ($Fields as $Module => $Names) {
            $Form = json_decode(file_get_contents(dirname(__DIR__) . '/' . $Module . '/form.json'), true);
            $Found = [];
            array_walk_recursive($Form, function ($Value, $Key) use (&$Found): void
            {
                if ($Key === 'name') {
                    $Found[] = $Value;
                }
            });
            foreach ($Names as $Name) {
                $this->assertCount(1, array_keys($Found, $Name, true), $Module . ': ' . $Name);
            }
        }
    }

    /**
     * Jede im Formular gespeicherte Eigenschaft ist registriert und umgekehrt.
     */
    public function testFormPropertiesAreRegistered(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/CoreStubs/library.json');
        foreach (['PRTGIO', 'PRTGDevice', 'PRTGSensor'] as $Module) {
            $Dir = dirname(__DIR__) . '/' . $Module;
            $Iid = IPS_CreateInstance(json_decode(file_get_contents($Dir . '/module.json'), true)['id']);
            $Registered = array_keys(json_decode(IPS_GetConfiguration($Iid), true));
            $Form = json_decode(file_get_contents($Dir . '/form.json'), true);
            $Names = [];
            array_walk_recursive($Form['elements'], function ($Value, $Key) use (&$Names): void
            {
                if ($Key === 'name') {
                    $Names[] = $Value;
                }
            });
            // Namen ohne Eigenschaft: Panels und Spalten von Listen
            $Names = array_intersect($Names, $Registered);
            $this->assertEqualsCanonicalizing($Registered, array_values($Names), $Module);
        }
    }

    /**
     * FormEdit findet Elemente auch verschachtelt und meldet unbekannte Namen.
     */
    public function testSetFormField(): void
    {
        $Helper = new class() {
            use \prtg\FormEdit;

            public function Set(array &$Form, string $Name, string $Key, mixed $Value): bool
            {
                return $this->SetFormField($Form, $Name, $Key, $Value);
            }
        };
        $Form = ['elements' => [['name' => 'A'], ['type' => 'Panel', 'items' => [['name' => 'B', 'popup' => ['items' => [['name' => 'C']]]]]]]];
        $this->assertTrue($Helper->Set($Form, 'C', 'caption', 'x'));
        $this->assertSame('x', $Form['elements'][1]['items'][0]['popup']['items'][0]['caption']);
        $this->assertTrue($Helper->Set($Form, 'A', 'visible', false));
        $this->assertFalse($Form['elements'][0]['visible']);
        $this->assertFalse($Helper->Set($Form, 'D', 'caption', 'x'));
    }
}
