[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FPRTG%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-prtg-prtg-in-ips-einbinden-und-ips-in-prtg-ueberwachen/47105)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FPRTG%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/PRTG/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/PRTG/actions)
[![Run Tests](https://github.com/Nall-chan/PRTG/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/PRTG/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# PRTG IO  <!-- omit in toc -->

I/O zur Kommunikation mit PRTG.  

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in Symcon](#4-einrichten-der-instanzen-in-symcon)
  - [Ereignisse von PRTG empfangen](#ereignisse-von-prtg-empfangen)
  - [Symcon in PRTG überwachen](#symcon-in-prtg-überwachen)
  - [Graphen über den WebHook abrufen](#graphen-über-den-webhook-abrufen)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Schnittstelle zwischen den Geräte- und Sensor-Instanzen und PRTG.  
- Empfangen von Ereignissen aus PRTG über einen WebHook.  
- Prüfen und Anlegen der dazu nötigen Benachrichtigungsvorlage in PRTG.  
- Bereitstellen von Systeminformationen aus Symcon für einen Sensor in PRTG.  
- Abrufen von Graphen aus PRTG.  

## 2. Voraussetzungen

- Symcon ab Version 9.0  
- PRTG mit erreichbarer Weboberfläche  
- Ein Benutzer in PRTG, der die Überwachung steuern und Alarme bestätigen darf (administrative Rechte)  

## 3. Software-Installation

Dieses Modul ist Bestandteil der [PRTG-Library](../README.md#3-software-installation).  

## 4. Einrichten der Instanzen in Symcon

Die Instanz wird automatisch erzeugt, sobald z.B. der [PRTG Konfigurator](../PRTGConfigurator/README.md) erstellt wird.  
Alternativ ist das Modul im Dialog `Instanz hinzufügen` unter dem Hersteller `PRTG` zu finden.  

![Instanz hinzufügen](../imgs/create.png)  

Die erweiterten SSL-Einstellungen sind ab Werk inaktiv. Für selbst signierte Zertifikate sind z.B. `Deaktiviere Prüfung des Hostnamen` und `Deaktiviere Prüfung der Gegenstelle` zu aktivieren.  
Die Zusammenfassung der Instanz zeigt den PRTG-Server (ohne Pfad und Zugangsdaten).  

Die Adresse des Ereignis-WebHooks für PRTG wird unterhalb der Konfiguration angezeigt.  
Dabei werden sowohl mehrere IP-Adressen als auch die globalen NAT-Einstellungen von Symcon beachtet.  
Ist es aus anderen Gründen nötig, die Adresse anzupassen, so kann dies im Bereich `Experteneinstellung Ereignis-Hook` erfolgen.  

![Konfiguration](imgs/config.png)  

**Konfigurationsseite:**  

| Eigenschaft                          | Name           |   Typ   | Standardwert | Beschreibung                                                                  |
| :----------------------------------- | :------------- | :-----: | :----------: | :---------------------------------------------------------------------------- |
| Öffnen                               | Open           |  bool   |    false     | Verbindung zu PRTG herstellen                                                 |
| URL                                  | Host           | string  |   http://    | URL der PRTG-Weboberfläche, z.B. `https://prtg.local:8443`                    |
| Benutzername                         | Username       | string  |              | Benutzername in PRTG                                                          |
| Passwort                             | Password       | string  |              | Passwort des Benutzers                                                        |
| Deaktiviere Prüfung des Hostnamen    | NoHostVerify   |  bool   |    false     | Hostname im Zertifikat nicht prüfen                                           |
| Deaktiviere Prüfung der Gegenstelle  | NoPeerVerify   |  bool   |    false     | Zertifikat der Gegenstelle nicht prüfen (z.B. selbst signiert)                |
| Deaktiviere Prüfung des Zertifikat   | NoCertCheck    |  bool   |    false     | Zertifikat gar nicht prüfen (schaltet beide vorigen Prüfungen mit ab)         |
| IP für Ereignis-Hook                 | ReturnIP       | string  |              | Abweichende IP-Adresse oder Hostname von Symcon für den Ereignis-WebHook      |
| Port für Ereignis-Hook               | ReturnPort     | integer |     3777     | Abweichender Port von Symcon für den Ereignis-WebHook                         |
| https benutzen                       | ReturnProtocol |  bool   |    false     | `true` = Ereignis-WebHook mit https, `false` = mit http                       |
| Zeitlimit für Anfragen an PRTG       | Timeout        | integer |      5       | Zeitlimit einer Anfrage an PRTG in Sekunden (1 bis 60)                        |
| Benutzername (WebHook)               | HookUsername   | string  |              | Benutzername für Abrufe über den WebHook (leer = ohne Anmeldung)              |
| Passwort (WebHook)                   | HookPassword   | string  |              | Passwort für Abrufe über den WebHook                                          |
| Auch Ereignisse von PRTG schützen    | HookProtectEvents |  bool |    false     | `true` = auch Ereignisse von PRTG erfordern die Anmeldung                     |
| An PRTG gemeldete Laufwerke          | Drives         | string  |      []      | Auswahl der Laufwerke als JSON, `[]` = nur das Systemlaufwerk                 |

Beispiel zum Setzen der Eigenschaften per Skript:  

```php
IPS_SetProperty(12345, 'Host', 'https://prtg.local:8443');
IPS_SetProperty(12345, 'Username', 'symcon');
IPS_SetProperty(12345, 'Password', 'geheim');
IPS_SetProperty(12345, 'Open', true);
IPS_ApplyChanges(12345);
```

Über den WebHook `/hook/PRTG<InstanzID>` empfängt die Instanz Ereignisse von PRTG und liefert Systeminformationen sowie Graphen.  

Unter `Zugriff auf den WebHook` können Benutzername und Passwort eingetragen werden. Abrufe (Symcon-Sensor, Graphen) erfordern dann eine Anmeldung per Basic-Authentifizierung. Ereignisse von PRTG funktionieren weiterhin ohne Anmeldung, solange `Auch Ereignisse von PRTG schützen` nicht aktiviert ist.  

Mit `Auch Ereignisse von PRTG schützen` erfordern auch die Ereignisse die Anmeldung. PRTG kennt für die HTTP-Aktion keine Felder für Zugangsdaten, sie stehen deshalb in der URL (`http://<Benutzer>:<Passwort>@<Symcon-IP>:<Symcon-Port>/hook/PRTG<InstanzID>`). Die Instanz zeigt die vollständige URL unterhalb der Konfiguration an; sie muss so in die Benachrichtigung in PRTG übernommen werden. Sonderzeichen in Benutzername und Passwort sind in der URL bereits kodiert.  

> [!WARNING]
> Nach dem Aktivieren oder nach einer Änderung von Benutzername oder Passwort muss die URL in der Benachrichtigung in PRTG angepasst werden, sonst kommen keine Ereignisse mehr an.

> [!IMPORTANT]
> Ohne Benutzername ist der WebHook ohne Anmeldung erreichbar. Er liefert Systeminformationen von Symcon und Graphen aus PRTG mit den in der Instanz hinterlegten Zugangsdaten. Den WebHook daher nicht ungeschützt aus dem Internet erreichbar machen.

### Ereignisse von PRTG empfangen

PRTG kann bei Statusänderungen eines Sensors eine Benachrichtigung an Symcon senden. Symcon stellt den Zustand dann zeitnah dar und nicht erst mit der nächsten Abfrage.  

![PRTG Benachrichtigung](imgs/prtg_event1.png)  

Hierzu muss zuerst in PRTG eine neue Benachrichtigung mit folgenden Parametern angelegt werden:  

- Name: beliebig, z.B. `Symcon`  
- Status: gestartet  
- Verschieben: Nachrichten während Pausenzustand verwerfen  
- Methode: Immer sofort benachrichtigen, nie zusammenfassen  
- HTTP-Aktion ausführen: URL des WebHooks nach folgendem Schema eintragen:  

```text
http://<Symcon-IP>:<Symcon-Port>/hook/PRTG<InstanzID>
```

z.B. `http://192.168.123.123:3777/hook/PRTG12345`  
Die URL wird in der Konfiguration der Instanz angezeigt.  

- Post-Daten:  

```text
%deviceid
%sensorid
```

![PRTG Benachrichtigung](imgs/prtg_event2.png)  

Anschließend müssen noch Trigger definiert werden, welche diese Benachrichtigung auslösen.  
PRTG vererbt Konfigurationen vom obersten Element nach unten. Somit können einzelne Objekte diese Benachrichtigung auslösen oder auch alle.  
Soll die Benachrichtigung für alle Sensoren erfolgen, so werden die Trigger im Objekt 0 (oberstes Element im Gerätebaum von PRTG) unter Benachrichtigungen angelegt.  

Hier sind vier Trigger für die Zustände `Fehler`, `Warnung`, `Ungewöhnlich` und `Fehler (teilweise)` anzulegen.  
Als Aktion wird immer die oben erzeugte Benachrichtigung ausgewählt, auch für den Fall, dass die Bedingung nicht mehr zutrifft.  
Empfängt Symcon eine Benachrichtigung, so wird dies im Reiter Debug der Instanz mit `PRTG EVENT` ausgegeben.  

![PRTG Benachrichtigung](imgs/prtg_event3.png)  

Ob die Benachrichtigung zur Instanz passt, prüft die Schaltfläche `Benachrichtigung in PRTG prüfen` unterhalb der Konfiguration (oder `PRTG_CheckNotification`). Sie sucht in PRTG eine Benachrichtigungsvorlage mit der URL des Ereignis-WebHooks, prüft deren Einstellungen (aktiv, HTTP-Aktion, Methode `POST`, Nutzlast, bei geschützten Ereignissen die Zugangsdaten in der URL) und zählt die Trigger der obersten Gruppe, die sie verwenden. Trigger an Gruppen, Geräten und Sensoren werden nicht geprüft.  
Der in der Instanz eingetragene PRTG-Benutzer muss die Benachrichtigungsvorlagen lesen dürfen.  

Mit `Benachrichtigung in PRTG anlegen` (oder `PRTG_CreateNotification`) legt die Instanz die Benachrichtigungsvorlage nach einer Rückfrage selbst in PRTG an (Name `Symcon (ID <InstanzID>)`, Methode `POST`, URL des Ereignis-WebHooks). Gibt es bereits eine Vorlage mit dieser URL, wird nichts angelegt. Der PRTG-Benutzer braucht dafür Schreibrechte. Die Trigger werden nicht angelegt, sie sind wie oben beschrieben in PRTG einzutragen. Vorhandene Vorlagen ändert oder löscht die Instanz nicht.  

### Symcon in PRTG überwachen

Die Instanz stellt Daten für einen HTTP-Sensor in PRTG bereit. Dieser wird wie folgt in PRTG eingebunden:  

- Unterhalb des gewünschten Gerätes einen neuen Sensor hinzufügen.  
- Im Suchfeld `HTTP Daten` eingeben und den Sensor `HTTP Daten (Erweitert)` auswählen.  
- Als URL wird wieder der WebHook eingetragen, z.B. `http://192.168.123.123:3777/hook/PRTG12345`.  
- Die Anfragemethode bleibt auf `GET`.  
- Sind in der Instanz Benutzername und Passwort für den WebHook eingetragen, diese im Sensor unter `Anmeldeinformationen` mit `Basic-Authentifizierung` eintragen.  

Nach dem Speichern der Sensoreinstellungen dauert es einen Augenblick, bis PRTG die ersten Werte darstellt.  

![PRTG Sensor](imgs/prtg_sensor1.png)  
![PRTG Sensor](imgs/prtg_sensor2.png)  
![PRTG Sensor](imgs/prtg_sensor3.png)  

Der Sensor liefert folgende Kanäle. Die Grenzwerte für Warnung und Fehler sind vorbelegt, PRTG übernimmt sie aber nur beim ersten Anlegen eines Kanals. Danach werden sie in PRTG in den Einstellungen des Kanals geändert.  

| Kanal                                                           | Inhalt                                                                         |
| :-------------------------------------------------------------- | :----------------------------------------------------------------------------- |
| PHP Threads                                                     | Anzahl der gerade belegten PHP-Threads                                         |
| PHP Threads duration (avg)                                      | Durchschnittliche Laufzeit der PHP-Threads in ms                               |
| PHP Threads memory usage (avg)                                  | Durchschnittlicher Speicherverbrauch der PHP-Threads                           |
| IPS Objects                                                     | Anzahl der Objekte im Objektbaum                                               |
| Kernel Uptime                                                   | Laufzeit von Symcon seit dem Start                                             |
| Instances with error                                            | Anzahl der Instanzen mit Fehlerstatus (ohne Grenzwert, in PRTG einstellbar)    |
| License Subscription                                            | Restlaufzeit des Subskriptionszeitraums (nur wenn vorhanden)                   |
| Message …                                                       | Log-Meldungen je Typ pro Minute seit der letzten Abfrage                       |
| Message Slow, Message Slow Counter                              | Langsame Nachrichten pro Minute seit der letzten Abfrage bzw. gesamt           |
| Message Queue Size                                              | Größe der Nachrichtenwarteschlange                                             |
| WebServer Connections, WebSocket Connections                    | Offene Verbindungen zum WebServer bzw. per WebSocket (nur wenn Symcon sie liefert) |
| Process Handles, Threads, Virtualsize, Workingsetsize, Pagefile | Daten des Symcon-Prozesses                                                     |
| Process Count                                                   | Anzahl der Prozesse des Systems                                                |
| System RAM Physical/Pagefile/Virtual Free                       | Freier Arbeitsspeicher in Prozent                                              |
| System CPU AVG, System CPU …                                    | Mittlere Auslastung bzw. Auslastung je CPU-Kern in Prozent                     |
| Disk …, Disk … Free                                             | Freier Speicherplatz je ausgewähltem Laufwerk in Prozent bzw. Byte             |

PRTG erlaubt höchstens 50 Kanäle je Sensor. Die einzelnen CPU-Kerne werden deshalb nur geliefert, solange diese Grenze nicht überschritten wird; der Mittelwert `System CPU AVG` immer.  
Welche Laufwerke gemeldet werden, wird in der Instanz unter `Symcon-Sensor in PRTG` ausgewählt. Ab Werk ist nur das Systemlaufwerk aktiv (Windows: Laufwerk aus `%SystemDrive%`, sonst `/`). Ist es nicht erkennbar, werden alle Laufwerke gemeldet. Nach dem Speichern einer Auswahl müssen neu hinzugekommene Laufwerke dort aktiviert werden.  
Kanäle, die Symcon nicht mehr liefert (z.B. ein abgewähltes oder entferntes Laufwerk), bleiben in PRTG bestehen und können dort gelöscht werden.  

### Graphen über den WebHook abrufen

> [!WARNING]
> Graphen über den WebHook und `PRTG_GetGraph` werden mit Version 3.00 entfernt.

Graphen aus PRTG können direkt über den WebHook abgerufen werden, z.B. für eine HTML-Box oder einen Browser:  

```text
http://<Symcon-IP>:<Symcon-Port>/hook/PRTG<InstanzID>?graph=png&id=<SensorID>
```

| Parameter    | Pflicht | Standard | Beschreibung                                                     |
| :----------- | :-----: | :------: | :--------------------------------------------------------------- |
| graph        |   ja    |          | `png` oder `svg`                                                 |
| id           |   ja    |          | Objekt-ID des Sensors in PRTG                                    |
| graphid      |  nein   |    0     | Zeitbereich: 0 = live, 1 = 48 Stunden, 2 = 30 Tage, 3 = 365 Tage |
| width        |  nein   |   800    | Breite in Pixel                                                  |
| height       |  nein   |   400    | Höhe in Pixel                                                    |
| theme        |  nein   |    0     | Darstellungsschema von PRTG (0 bis 3)                            |
| basefontsize |  nein   |    10    | Schriftgröße                                                     |
| showlegend   |  nein   |    1     | 1 = Legende anzeigen, 0 = ausblenden                             |

Sind die Parameter ungültig oder ist PRTG nicht erreichbar, antwortet der WebHook mit `400 Bad Request` und einem Fehlertext.  

## 5. Statusvariablen

Der IO besitzt keine Statusvariablen.  

## 6. Visualisierung

Der IO besitzt keine in einer Visualisierung darstellbaren Elemente.  

## 7. PHP-Befehlsreferenz

```php
string PRTG_GetGraph(integer $InstanzID, integer $Type, integer $SensorId, integer $GraphId, integer $Width, integer $Height, integer $Theme, integer $BaseFontSize, bool $ShowLegend);
```

Liefert ein PNG- oder SVG-Bild eines Graphen aus PRTG als String.  
Sind die Parameter ungültig, ist PRTG nicht erreichbar oder konnte der Graph nicht geladen werden, wird eine Fehlermeldung ausgegeben und `false` zurückgegeben.  

- `$Type`: `1` = PNG, `2` = SVG  
- `$SensorId`: Objekt-ID des Sensors in PRTG. Sie steht in PRTG in der URL der Sensorseite (`sensor.htm?id=<SensorId>`) und in der Konfiguration der [PRTG Sensor](../PRTGSensor/README.md)-Instanz.  
- `$GraphId`: Zeitbereich des Graphen: `0` = live, `1` = 48 Stunden, `2` = 30 Tage, `3` = 365 Tage  
- `$Width`: Breite des Graphen in Pixel  
- `$Height`: Höhe des Graphen in Pixel  
- `$Theme`: Darstellungsschema von PRTG (`0` bis `3`)  
- `$BaseFontSize`: Schriftgröße, `10` ist Standard  
- `$ShowLegend`: `true` = Legende anzeigen, `false` = ausblenden  

Der Rückgabewert einer Instanz-Funktion ist auf 1 MB begrenzt. Für große Graphen den [WebHook](#graphen-über-den-webhook-abrufen) verwenden.  

```php
$Svg = PRTG_GetGraph(12345, 2, 2001, 0, 800, 400, 0, 10, true);
SetValueString(23456, $Svg);
```

```php
string PRTG_CheckNotification(integer $InstanzID);
```

Prüft, ob in PRTG eine Benachrichtigungsvorlage mit der URL des Ereignis-WebHooks vorhanden und richtig eingestellt ist (siehe [Ereignisse von PRTG empfangen](#ereignisse-von-prtg-empfangen)).  
Liefert das Ergebnis als Text. Im Fehlerfall wird eine Fehlermeldung ausgegeben und `false` zurückgegeben.  

```php
string PRTG_CreateNotification(integer $InstanzID);
```

Legt in PRTG eine Benachrichtigungsvorlage mit der URL des Ereignis-WebHooks an, sofern es noch keine mit dieser URL gibt. Trigger werden nicht angelegt.  
Liefert das Ergebnis als Text. Im Fehlerfall wird eine Fehlermeldung ausgegeben und `false` zurückgegeben.  

## 8. Aktionen

Es gibt keine Aktionen für den IO.  

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)  

### 2. Spenden  
  
Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)  

## 10. Lizenz

Symcon-Modul:  
[Custom NC-SA](../LICENSE)  
