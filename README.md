[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FPRTG%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-prtg-prtg-in-ips-einbinden-und-ips-in-prtg-ueberwachen/47105)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FPRTG%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#6-lizenz)
[![Check Style](https://github.com/Nall-chan/PRTG/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/PRTG/actions)
[![Run Tests](https://github.com/Nall-chan/PRTG/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/PRTG/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#3-spenden)[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#3-spenden)  

# Symcon-Modul: PRTG  <!-- omit in toc -->  

Einbinden von PRTG Geräten und Sensoren in Symcon und Überwachen von Symcon in PRTG.  

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [Vorbemerkungen](#vorbemerkungen)
  - [Zur Library](#zur-library)
  - [Zur Integration von PRTG](#zur-integration-von-prtg)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Enthaltende Module](#4-enthaltende-module)
  - [PRTG IO](#prtg-io)
  - [PRTG Konfigurator](#prtg-konfigurator)
  - [PRTG Gerät](#prtg-gerät)
  - [PRTG Sensor](#prtg-sensor)
- [5. Anhang](#5-anhang)
  - [1. GUID der Module](#1-guid-der-module)
  - [2. Changelog](#2-changelog)
  - [3. Spenden](#3-spenden)
- [6. Lizenz](#6-lizenz)

## 1. Funktionsumfang

- Darstellen des Zustands von Geräten und Sensoren aus PRTG in Symcon, inklusive der Werte aller Kanäle eines Sensors.  
- Pausieren und Fortsetzen der Überwachung sowie Bestätigen von Alarmen aus Symcon heraus.  
- Zeitnahes Aktualisieren in Symcon, wenn PRTG eine Statusänderung meldet.  
- Bereitstellen von Systeminformationen aus Symcon für einen Sensor in PRTG.  
- Abrufen von Graphen aus PRTG.  

## Vorbemerkungen

### Zur Library

Die Library nutzt die [HTTP-API](https://www.paessler.com/manuals/prtg/http_api) von PRTG.  
Die Instanzen fragen PRTG zyklisch ab. Zusätzlich kann PRTG Statusänderungen per WebHook an Symcon melden, damit Symcon nicht bis zur nächsten Abfrage warten muss.  

### Zur Integration von PRTG

Der im [PRTG IO](PRTGIO/README.md) verwendete Benutzer sollte in PRTG administrative Rechte bekommen, um die Überwachung zu steuern und Alarme bestätigen zu können.  
Die Kommunikation zwischen Symcon und PRTG kann per HTTP oder per HTTPS (SSL/TLS) erfolgen. Hierzu ist die URL im [PRTG IO](PRTGIO/README.md) entsprechend anzupassen.  

> [!IMPORTANT]
> Bei unverschlüsselter Übertragung (HTTP) werden die Zugangsdaten im Klartext übertragen. Für einen PRTG-Server außerhalb des eigenen Netzwerks immer HTTPS verwenden.

## 2. Voraussetzungen

- Symcon ab Version 9.0  
- PRTG mit erreichbarer Weboberfläche  

## 3. Software-Installation

Über den Module Store in Symcon die Library `PRTG` hinzufügen.  
![Module Store](imgs/install.png)  

Die Abfrage, ob ein [Konfigurator](PRTGConfigurator/README.md) angelegt werden soll, ist zu bestätigen.  
Es wird automatisch die Konfiguration für den benötigten [IO](PRTGIO/README.md#4-einrichten-der-instanzen-in-symcon) abgefragt.  

> [!TIP]
> Zuerst den [PRTG IO](PRTGIO/README.md) erstellen und fertig konfigurieren, sowie in PRTG alle gewünschten Einstellungen vornehmen. Danach die Geräte und Sensoren über den [PRTG Konfigurator](PRTGConfigurator/README.md) anlegen.

## 4. Enthaltende Module

### [PRTG IO](PRTGIO/README.md)

- Schnittstelle zwischen den Geräte- und Sensor-Instanzen und PRTG.  
- Empfangen von Ereignissen aus PRTG über einen WebHook.  
- Prüfen und Anlegen der dazu nötigen Benachrichtigungsvorlage in PRTG.  
- Bereitstellen von Systeminformationen aus Symcon für einen Sensor in PRTG.  
- Abrufen von Graphen aus PRTG.  

### [PRTG Konfigurator](PRTGConfigurator/README.md)

- Auflisten aller in PRTG verfügbaren Geräte und Sensoren.  
- Anlegen von Geräte- und Sensor-Instanzen in Symcon.  

### [PRTG Gerät](PRTGDevice/README.md)

- Darstellen des Zustands eines Gerätes und der Anzahl seiner Sensoren je Zustand.  
- Pausieren und Fortsetzen der Überwachung über die Visualisierung, Aktionen und PHP-Skripte.  

### [PRTG Sensor](PRTGSensor/README.md)

- Darstellen des Zustands eines Sensors und der Werte aller seiner Kanäle.  
- Pausieren und Fortsetzen der Überwachung über die Visualisierung, Aktionen und PHP-Skripte.  
- Bestätigen von Alarmen über die Visualisierung, Aktionen und PHP-Skripte.  

## 5. Anhang

### 1. GUID der Module

|       Modul       |     Typ      | Prefix |                  GUID                  |
| :---------------: | :----------: | :----: | :------------------------------------: |
|      PRTG IO      |     I/O      |  PRTG  | {67470842-FB5E-485B-92A2-4401E371E6FC} |
| PRTG Configurator | Configurator |  PRTG  | {32B8B831-91B2-44B5-9B66-9F1685647216} |
|    PRTG Device    |    Device    |  PRTG  | {95C47F84-8DF2-4370-90BD-3ED34C65ED7B} |
|    PRTG Sensor    |    Device    |  PRTG  | {A37FD212-2E5B-4B65-83F2-956CB5BBB2FA} |

### 2. Changelog

**Version 2.80:**  

**Neue Funktionen**  

- Sensor: Eigene Kachel für die Kachel Visualisierung mit Zustand, Bedienung, Verlaufsgraphen ausgewählter Kanäle und der Liste aller Kanäle. Die Verlaufsdaten kommen aus PRTG (Zeiträume 2 Stunden, 2 Tage, 30 Tage und 365 Tage), ein Archiv in Symcon ist nicht nötig.  
- Sensor: In der Kanalübersicht legt `Graph in der Kachel` fest, welche Kanäle die Kachel ab Werk als Graph zeigt (ohne Auswahl der Primärkanal von PRTG).  

**Geändertes Verhalten**  

- Sensor: Vorhandene Kacheln von Sensor-Instanzen zeigen die neue Kachel. Die bisherige Liste der Statusvariablen lässt sich in der Visualisierung an der Kachel wieder einstellen.  

**Version 2.73:**  

**Neue Funktionen**  

- IO: Das Zeitlimit für Anfragen an PRTG ist unter `Experteneinstellungen` einstellbar (Standard unverändert 5 Sekunden).  
- IO: Ereignisse von PRTG lassen sich wie die übrigen Abrufe am WebHook per Basic-Authentifizierung schützen (`Auch Ereignisse von PRTG schützen`, ab Werk aus).  
- IO: Die Schaltfläche `Benachrichtigung in PRTG prüfen` (und `PRTG_CheckNotification`) prüft, ob in PRTG eine Benachrichtigungsvorlage mit der URL des Ereignis-WebHooks vorhanden und richtig eingestellt ist.  
- IO: Die Schaltfläche `Benachrichtigung in PRTG anlegen` (und `PRTG_CreateNotification`) legt diese Benachrichtigungsvorlage nach einer Rückfrage in PRTG an. Die Trigger sind weiterhin in PRTG einzutragen.  

**Geändertes Verhalten**  

- Gerät: Der Status `Fehler (Bestätigt)` zeigt wie beim Sensor einen Haken statt des Warnsymbols.  

**Version 2.72:**  

**Geändertes Verhalten**  

- Gerät und Sensor: Die Meldungen `PRTG nicht erreichbar`, `PRTG: Ungültige Antwort` usw. nennen den technischen Grund (HTTP-Code, Dauer, cURL-Fehler, Anfang einer ungültigen Antwort).  

**Fehlerbehebungen**  

- IO: Bricht die Übertragung mitten in der Antwort ab (z.B. durch Zeitüberschreitung), wird `PRTG nicht erreichbar` statt `PRTG: Ungültige Antwort` gemeldet. Bei der Anmeldung galt dieser Fall als falsche Zugangsdaten.  

**Version 2.71:**  

> [!IMPORTANT]
> IO: Der Symcon-Sensor meldet ab Werk nur noch das Systemlaufwerk an PRTG, auch bei vorhandenen Instanzen. Weitere Laufwerke werden in der Instanz unter `Symcon-Sensor in PRTG` aktiviert.  

**Neue Funktionen**  

- IO: Die Laufwerke, die der Symcon-Sensor an PRTG meldet, sind auswählbar.  

**Geändertes Verhalten**  

- IO: Die Zusammenfassung zeigt den PRTG-Server auch an, wenn die Instanz inaktiv ist.  

**Behobene falsche Werte in Statusvariablen**  

- Sensor: Kanäle, deren Werte PRTG skaliert (z.B. Temperatur, Spannung und Restlaufzeit einer USV per SNMP), zeigten um den Faktor 10 oder 100 zu hohe Werte.  
- Sensor: Bei skalierten Kanälen gingen Nachkommastellen verloren, wenn PRTG den Wert gerundet anzeigt (z.B. 20 % statt 20,8 %).  

**Version 2.70:**  

> [!IMPORTANT]
> Diese Version benötigt Symcon 9.0.  
> Neu angelegte Geräte- und Sensor-Instanzen benennen sich und ihre Kanäle nicht mehr automatisch nach den Namen in PRTG um. Das kann in der Instanzkonfiguration eingeschaltet werden. Vorhandene Instanzen behalten ihre bisherige Einstellung.  
> Sensor: Kanäle mit Zahlenwert, deren Einheit bisher nicht erkannt wurde (z.B. `°C`, `V` oder die Einheiten eines englisch eingestellten PRTG), werden als Zahl angelegt. Ist dafür bereits eine Variable vom Typ String vorhanden, meldet die Instanz den abweichenden Typ im Log und schreibt keinen Wert. Abhilfe: Variable löschen oder in der Kanalübersicht `Ignoriere Einheit und Typ` setzen.  
> Graphen über den WebHook und `PRTG_GetGraph` werden mit Version 3.00 entfernt.

**Neue Funktionen und Aktionen**  

- IO: Benutzername und Passwort (Basic-Authentifizierung) für Abrufe über den WebHook (Symcon-Sensor, Graphen).  
- IO: Der Symcon-Sensor liefert zusätzlich `Kernel Uptime`, `Instances with error` sowie, wenn Symcon sie bereitstellt, `WebServer Connections` und `WebSocket Connections`.  

**Geändertes Verhalten**  

- IO: Symcon-Sensor: Die Meldungen pro Minute gelten für die Zeit seit der letzten Abfrage statt als Mittelwert seit dem Zurücksetzen der Statistik. Einzelne CPU-Kerne werden nur geliefert, solange PRTG nicht mehr als 50 Kanäle bekommt.  
- Konfigurator: Die Zusammenfassung zeigt den PRTG-Server des IO an.  
- IO: Graphen nutzen die SSL-Einstellungen der Instanz. `PRTG_GetGraph` meldet Fehler (z.B. ungültige Parameter, PRTG nicht erreichbar) an den Aufrufer.  
- IO: Passwort und Passwort-Hash werden im Debug nicht mehr angezeigt.  
- Sensor: Einheiten eines englisch eingestellten PRTG (z.B. `msec`, `kbit/s`, `Mbit/s`, `KByte`) werden erkannt.  
- Gerät und Sensor: Nach dem Start, nach Änderungen an der Instanz und beim Verbinden des IO wird nicht mehr sofort abgefragt. Neue Werte kommen mit dem nächsten Intervall oder mit einem Ereignis von PRTG. Bisher fragten dabei alle Instanzen gleichzeitig an, wodurch Symcon bei vielen Instanzen Abfragen verwarf.  
- Gerät und Sensor: Existiert das Objekt in PRTG nicht mehr, zeigt die Instanz den Status `Objekt in PRTG nicht gefunden` und meldet dies im Log.  
- Gerät und Sensor: Die PHP-Befehle und die Bedienung der Statusvariablen melden bei einem Fehler den Grund (z.B. `PRTG nicht erreichbar`), statt nur `false` zurückzugeben. Fehler bei Abfragen per Intervall oder Ereignis stehen im Log.  
- Gerät und Sensor: Nach Pausieren, Fortsetzen und Quittieren zeigen die Statusvariablen den neuen Zustand sofort. Bisher blieb der alte Zustand bis zur nächsten Abfrage stehen, weil PRTG ihn verzögert meldet.  

**Behobene falsche Werte in Statusvariablen**  

- Gerät und Sensor: Der Status wurde nach Änderungen an der Instanz oder nach einem Modul-Update auf `Kein Test` gesetzt.  
- Sensor: Bandbreiten ab 1 Mbit/s wurden mit der Einheit `KB` statt `Mbit/Sek.` angezeigt.  
- Sensor: Werte mit der Einheit Anzahl pro Sekunde, Anzahl pro Minute und `Items` konnten je nach PRTG-Version um den Faktor 10 falsch sein.  
- Gerät und Sensor: Während einer Pause für eine bestimmte Zeit zeigte `Überwachung` den Wert aktiv. Die Überwachung ließ sich dadurch nicht über die Variable fortsetzen.  

**Fehlerbehebungen**  

- IO: Der WebHook lieferte keine Graphen.  
- IO: Konnte PRTG einen Graphen nicht erzeugen (z.B. bei einer unbekannten Sensor-ID), lieferten WebHook und `PRTG_GetGraph` die Fehlermeldung von PRTG als Bild aus. Jetzt antwortet der WebHook mit `400 Bad Request`, `PRTG_GetGraph` meldet einen Fehler. Ein ungültiger Wert für `graph` ergibt ebenfalls `400 Bad Request` statt `404 Not Found`.  
- Gerät, Sensor und Konfigurator: Eine fehlgeschlagene Anfrage an den IO führte zu einem PHP-Fehler.  
- Sensor: Mit gesetztem `Ignoriere Einheit und Typ` wurde eine vorhandene Variable mit abweichendem Typ durch eine neue ersetzt. Sie bleibt jetzt erhalten und der Wert wird in ihren Typ umgewandelt.  
- IO: Ungültige Antworten von PRTG wurden nicht als Fehler erkannt.  
- IO: Symcon-Sensor: Der Kanal `Message Time` enthielt keinen sinnvollen Wert. Er entfällt und kann in PRTG gelöscht werden.  
- IO: `Deaktiviere Prüfung des Zertifikat` war ohne Wirkung. Die Prüfung des Zertifikats wird damit jetzt vollständig abgeschaltet.  
- Gerät und Sensor: Ein Ereignis von PRTG löste auch bei Instanzen mit ähnlicher ID eine Abfrage aus (z.B. bei ID 12 durch ein Ereignis für ID 1234).  
- Sensor: Die Einstellung `Ignoriere Einheit und Typ` ging bei einem Neustart von Symcon verloren.  
- Sensor: Die Kanalübersicht zeigte bei Kanälen mit Text (z.B. `Good (2048)`) das letzte Wort als Einheit.  
- Gerät und Sensor: Das Pausieren nutzte eine Adresse, die nicht der PRTG-API entspricht.  

**Version 2.60:**  

> [!IMPORTANT]
> Diese Version benötigt Symcon 9.0.  
> Die Variablenprofile wurden durch Darstellungen ersetzt. Speicher- und Bandbreitenwerte der Sensoren werden jetzt ohne Umrechnung als Rohwert aus PRTG (Byte bzw. Byte/s) gespeichert.

**Geändertes Verhalten**  

- Sensor: Die Einheiten aus PRTG werden zuverlässiger erkannt.  
- Sensor: Fehlende Einheiten und Kanäle, die einen anderen Variablentyp benötigen als die vorhandene Variable, werden im Log gemeldet.  
- Sensor: Die Instanzkonfiguration zeigt eine Übersicht der Kanäle mit ihren erkannten Einheiten und Variablentypen.  
- IO: Der Symcon-Sensor für PRTG liefert zusätzlich die Größe der Nachrichtenwarteschlange, die Anzahl langsamer Nachrichten sowie die durchschnittliche Laufzeit und den Speicherverbrauch der PHP-Threads.  

**Version 2.52:**  

- Version für Symcon 7.0.  

**Version 2.51:**  

- Sensor und Device Intervall konnte beim starten von Symcon falsch sein.  

**Version 2.50:**  

- Wurde ein Sensor pausiert, so wurden alle Statusvariablen neu als String angelegt und die alten somit gelöscht.  
- Aktionen hinzugefügt.  
- Dynamische Konfigurationsformulare und somit einfacher zu konfigurieren.  
- IO zeigt den Event Webhook für PRTG an.  
- Event Webhook mit verbesserten NAT Support.  
- Event Webhook unterstützt abweichenden Port (z.B. für NAT).  

**Version 2.30:**  

- Werte für Mbit/sek. und kbit/sek. waren um den Faktor 10 zu groß.  

**Version 2.20:**  

- Fehler im Symcon-Sensor behoben, wenn PRTG 'Keine Daten' als Nutzdaten übertragen hat.  

**Version 2.10:**  

- Fehler im Symcon-Sensor behoben, wenn Laufwerke keine Bezeichnung hatten  
- Fehler im Symcon-Sensor behoben, wenn Pagefile genutzt wird  

**Version 2.00:**  

- Release für Symcon 5.1 und den Module-Store  

**Version 1.36:**  

- Location Feld in create verschoben  

**Version 1.35:**  

- Fehler im Konfigurator, wenn die Kategorie in der Kategorieauswahl nicht auf oberster Ebene war.  
- Fehlende Übersetzung ergänzt.  
- Konfigurator meldet wenn IO nicht aktiv ist.  

**Version 1.31:**  

- Darstellungsfehler im Konfigurator beseitigt  
- Formen nutzen jetzt NumberSpinner mit Suffix anstatt IntervalBox  

**Version 1.30:**  

- Fehlerbehandlung Datenaustausch überarbeitet  
- Konfigurator erstellt Instanz unterhalb von Kategorien mit dem Namen des jeweiligen Gerätes  

**Version 1.20:**  

- Sensordaten eines SSL-Zertifikatssensor verursachten Fehler  

**Version 1.10:**  

- SSL Checks sind desaktivierbar  
- Sensorwerte mit Laufzeit Tage verursachten Fehler  

**Version 1.0:**  

- Erstes offizielles Release  

### 3. Spenden  
  
Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)  

## 6. Lizenz

Symcon-Modul:  
[Custom NC-SA](LICENSE)  
