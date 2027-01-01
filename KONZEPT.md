# EÜDOK – Konzept

Name: **EÜDOK** – Einsatz- & Übungsdokumentation (technische Schreibweise für Ordner/Dateien:
`euedok`)
Stand: 05.11.2026 · Erste Nutzer: ein kleines Team (ca. 5 Personen mit Zugang)
Status: **Stufe 1 umgesetzt und im Produktivbetrieb seit 17.10.2026** (Testdaten an diesem Tag
gelöscht, Einstellungen übernommen). Divera247 mit echtem Schlüssel angebunden. Aktualisierung
über Einstellungen → Update (Abschnitt 8c).

## 1. Ziel

Webbasiertes Tool zum Erstellen und Ablegen von Einsatz- und Übungsberichten, das
im Browser auf **Handy, Tablet und PC** bedient wird und auf einem gewöhnlichen
Webhosting-Paket (z. B. Netcup) läuft. Jeder Bericht wird als **JSON** (für spätere
Auswertungen, Importe, andere Exporte) und als **PDF** (zum Ablegen/Weitergeben)
gespeichert.

Oberstes Ziel der Bedienung: **extrem schnell und einfach auszufüllen** – auch mit
dem Handy direkt nach dem Einsatz am Fahrzeug.

Das Tool ist **allgemeingültig** aufgebaut: Alles Einheits-Spezifische steht in der
Konfiguration, nicht im Code. Jede Einheit / Feuerwehr betreibt **eine eigene
Installation**. Der Quellcode liegt öffentlich auf GitHub (`ugdrohnelandshutland/euedok`);
fertige Versionen werden dort als signierte Releases veröffentlicht (Abschnitt 8c).
Einheitsdaten, Zugangsdaten und Server-Adressen stehen nie im Repository.

## 2. Festgelegte Entscheidungen

| Thema | Entscheidung |
|---|---|
| Technik | PHP ≥ 8.1, kein Framework, keine Datenbank |
| Speicherung | JSON-Dateien + PDF im Dateisystem, außerhalb des Web-Roots |
| Zugänge | Verwaltung im Browser (Einstellungen → Zugänge); Passwörter (mind. 10 Zeichen) nur als bcrypt-Hash gespeichert. Benutzername: a–z, 0–9, `. _ - @`, 3–100 Zeichen – also auch eine E-Mail-Adresse; Groß-/Kleinschreibung egal. Jeder Benutzer ändert sein Passwort selbst unter „Mein Zugang“ (`/account`, aktuelles Passwort nötig, nach 5 Fehlversuchen Abmeldung). Admins können je Zugang „Passwort beim nächsten Login ändern“ setzen: Bis dahin ist nur „Mein Zugang“ erreichbar. Optional Zwei-Faktor-Anmeldung per Authenticator-App (TOTP, `spomky-labs/otphp`): Einrichten unter „Mein Zugang“ (QR-Code, erster Code schaltet ein), Code nach dem Passwort auf `/login/code` (±30 s, jeder Code nur einmal, Fehlversuche zählen zur Login-Sperre); „angemeldet bleiben“ fragt bis zum Ablauf keinen Code. Admins können 2FA je Zugang oder für alle Admins vorschreiben (Einrichtung vor allem anderen) und zurücksetzen; keine Wiederherstellungscodes. Schlüssel verschlüsselt in `users.json`. Erneute Eingabe des eigenen Passworts bei: Passwort eines Zugangs setzen/Zugang anlegen, „2FA zurücksetzen“, eigene 2FA einschalten (Fehlversuche zählen zur Sitzungssperre) |
| Technische Namen | **Business-Englisch** für alle Pfade, Ordner, Dateinamen, URLs, JSON-Schlüssel und IDs (z. B. `reports/`, `/reports/E-2026-003`, `breathing_minutes`). **Deutsch** nur für Dokumentation und Oberfläche (Texte, Beschriftungen, Feldbezeichnungen). Siehe Abschnitt 8a |
| Adressen | Sprechende Pfade ohne `.php` (z. B. `/reports`, `/settings/users`) – Abschnitt 8b |
| Updates | Über **Einstellungen → Update**: Suche nach neuen Versionen **nur auf Klick**, Installation nur signierter Pakete aus den GitHub-Releases, vorherige Version bleibt zum Zurückholen (Abschnitt 8c) |
| Protokolle | Eigenes Protokollsystem je Bereich (Anmeldung, Berichte, Mail, PDF, Divera, QR, Update, Fehler) mit einstellbarer Stufe; im Browser einsehbar und als ZIP herunterladbar |
| Einstellungen | **Ausschließlich über die Einstellungsseite im Browser – schon ab Stufe 1.** Keine Konfigurationsdateien, die von Hand bearbeitet werden; Ersteinrichtung per Assistent |
| Rollen | Keine Freigabe-Rollen; jeder schließt seine Berichte selbst ab. Merkmal: „darf Einstellungen ändern“; zusätzlich „Auswertungen ansehen“ (Abschnitt 6). Zusätzlich technische QR-Zugänge, die nur „Bericht erstellen“ dürfen (7b) |
| Unterschriften | Keine. PDF trägt Vermerk „Abgeschlossen durch … am …“ |
| PDF-Layout | Festes **Formular-Layout** (geschlossenes Raster, nummerierte Abschnitte, Personal zweispaltig, Einheitsführer hervorgehoben); Kopf aus der Einheit, Fußzeile mit drei frei gestaltbaren Feldern (links/Mitte/rechts) |
| PDF-Erzeugung | Serverseitig (sieht auf jedem Gerät gleich aus) |
| Logo | Erst zum Release; bis dahin Platzhalter (Name der Einheit als Schriftzug) |
| Mandanten | Eine Installation pro Einheit |
| Personalliste im PDF | Nur eingesetzte Personen (nicht alle mit Leerzeilen) |
| Funktionen | **Gestrichen** – weder im Bericht noch in der Verwaltung |
| Personenfelder | Je eingesetzter Person **optionale Zusatzfelder**, in der Verwaltung konfigurierbar (wie bei den Fahrzeugen). Beispiel: „Atemschutz-Minuten“ |
| Atemschutzzeit | Nur pro Person (nicht pro Gerät) – umgesetzt als konfiguriertes Personenfeld „Atemschutz-Minuten“ (optional, mit Summe) |
| Auswertungen | Abschnitt 6: Bereich „Auswertungen“ mit Gesamtsummen, Export als PDF und Excel (feste Werte, keine Formeln), eigenes Recht „Auswertungen ansehen“. JSON-Dateien bleiben ohne das Tool lesbar |
| Pflichtfelder | Konfigurierbar; Standard: Art, Beginn, Ende, Ort, Thema, mind. eine Person, Einheitsführer |
| Einheitsführer | Wird **automatisch** gesetzt (Ersteller bzw. angemeldete Person, sonst erste eingesetzte Person) und in der Personalliste mit einem Stern markiert; „Ändern“ wählt aus den eingesetzten Personen. Gleiche Bezeichnung für alle Berichtsarten |
| Alarmierung | Konfigurierbare Schnellauswahl **plus** freie Eingabe abweichender Quellen; frei eingegebene Quellen bleiben nur im jeweiligen Bericht (kein neuer Vorschlag) |
| Weitere Einheiten | Optionales Modul (Standard aus), nur bei Einsätzen: welche anderen Organisationen vor Ort waren (Polizei, THW, FF Musterdorf) – **nur der Name**, Vorauswahl plus freie Eingabe, nie Pflichtfeld; freie Eingaben bleiben nur im Bericht |
| Konfigurierbarkeit | **Alle** Listen und Einstellungen sind konfigurierbar (Personal, Geräte, Fahrzeuge, Alarmierung, Berichtsarten, Kopf/Fußzeile …) – nichts ist im Code festgeschrieben |
| Funkloch-Schutz | Entwurf wird zusätzlich im Browser zwischengespeichert |
| Mailversand | Abgeschlossene Berichte werden automatisch mit PDF + JSON im Anhang an die in den Einstellungen hinterlegte(n) Adresse(n) geschickt (siehe Abschnitt 7a) |
| QR-Schnellerfassung | QR-Aufkleber im Fahrzeug / Gerätehaus führt **ohne Anmeldung** über einen kryptischen Link direkt zu „Neuer Bericht“ – nur erstellen und verschicken, nichts ansehen (siehe Abschnitt 7b) |
| Divera247 – Einsatzdaten | Optional, sauber getrennt: **Einsatz** ← Divera-**Alarme**, **Übung** ← Divera-**Termine** der letzten 24 h; gefundene Daten inkl. Personal (Rückmeldung bzw. Zusage) werden nach Rückfrage übernommen – auch über den QR-Zugang (siehe Abschnitt 7c) |
| Divera247 – Personal | Optional einschaltbar: Personalliste wird **live** aus Divera247 abgerufen statt in EÜDOK gepflegt – kein Sync, keine doppelte Pflege (siehe Abschnitt 7c) |
| Fahrzeuge | Optionales Modul: eingesetzte Fahrzeuge erfassen, je Fahrzeug **optionale Zusatzfelder** (konfigurierbar; Beispiel: nur „Kilometer“ = gefahrene km); Fahrzeugquelle wie beim Personal: **EÜDOK-Liste oder Divera247 live**; erscheint auch im PDF (siehe Abschnitt 7d) |
| Zusatzprotokolle | Vorhandene PDF-Formulare aus einem abgeschlossenen Bericht ausfüllen, herunterladen und per Knopf senden (siehe Abschnitt 7f) |
| Gestaltung | Eigenständige Gestaltung: Navy/Teal, Schemata „Tag“ und „Nacht“, Systemschriften, einheitliche Radien, Linien und Wortmarke (siehe Abschnitt 3a) |

## 3. Bedienkonzept – schnell und einfach

**Grundsätze**
- **Mobile first:** Eine Spalte auf dem Handy, zwei Spalten auf Tablet/PC
- **Große Tippflächen** (mind. 48 px), keine winzigen Checkboxen
- **Tippen statt Tippen:** Auswahl-Kacheln („Chips“) statt Dropdowns, wo immer möglich
- **Passende Tastaturen:** Zahlenfeld für Zahlenfelder (z. B. Atemschutz-Minuten, Kilometer), Datums-/Uhrzeit-Auswahl des Geräts
- **Kein Speichern-Vergessen:** automatisches Zwischenspeichern bei jeder Änderung
- **Sehr schnell:** kein Framework, keine externen Bibliotheken oder Schriften im
  Browser, Seiten wenige KB groß – lädt auch bei schlechtem Netz sofort
- **Wie eine App:** lässt sich über „Zum Startbildschirm hinzufügen“ mit eigenem Symbol
  starten (Web-App-Manifest)

**Startseite**
- Zwei große Knöpfe: **„Neuer Einsatz“** und **„Neue Übung“**
- Darunter: eigene offene Entwürfe, dann die letzten Berichte
- Name unter dem App-Symbol auf dem Startbildschirm einstellbar (Einstellungen → Einheit,
  leer = „EÜDOK“)

**Formular**
- Handy: eine Spalte mit Schritten (Basisdaten · Personal · Geräte · Bericht), Fortschritt
  „Pflichtangaben x / y“ und „Weiter“; Beschriftungen stehen über den Feldern
- PC/Tablet: zwei Spalten, alle Abschnitte auf einer Seite
- Entwürfe lassen sich löschen – in der Übersicht und im Formular (nur Entwürfe,
  abgeschlossene Berichte nie)

**Sinnvolle Vorbelegungen**
- Beginn = jetzt (auf 5 min gerundet), Ende mit Knopf **„Jetzt“** setzen
- Dauer wird automatisch berechnet (auch über Mitternacht)
- Angemeldeter Benutzer ist bereits als Person eingetragen
- Falls Divera247 aktiv: Kopfdaten und Personal nach Rückfrage übernehmen – bei Einsätzen
  aus dem Alarm, bei Übungen aus dem Termin (Abschnitt 7c)
- Thema/Stichwort: Vorschläge aus früheren Berichten beim Tippen

**Personal auswählen**
- Alle aktiven Personen als Kacheln, **häufig eingesetzte zuerst**, mit Suchfeld
- Antippen = hinzugefügt; darunter erscheinen pro Person die konfigurierten
  **Personenfelder** – Beispiel: **„Atemschutz-Minuten“** (optional, Zahlentastatur)
- Bei Zahlenfeldern mit „Summe“ wird die Summe live angezeigt (z. B. Atemschutzzeit gesamt)
- Keine Funktionen (bewusst gestrichen)

**Geräte auswählen**
- Alle aktiven Geräte als Kacheln zum An-/Abtippen: ungewählt mit „+“, gewählt mit Haken –
  gleiche Breite, damit beim Antippen nichts in die nächste Zeile rutscht; die Anzahl
  „x gewählt“ steht rechts in der Titelzeile

**Fahrzeuge** (nur wenn das Modul aktiv ist)
- Aktive Fahrzeuge als Kacheln; je gewähltem Fahrzeug die konfigurierten
  **Fahrzeugfelder** – Beispiel: **„Kilometer“** (optional) – Details Abschnitt 7d

**Alarmierung**
- Konfigurierte Quellen als Kacheln zur Schnellauswahl
- Kachel **„Andere …“** öffnet ein Textfeld für abweichende Quellen
- Frei eingegebene Quellen werden nur im Bericht gespeichert und **nicht** als neuer
  Vorschlag übernommen – die Schnellauswahl ändert sich nur über die Konfiguration

**Weitere Einheiten** (nur bei Einsätzen und wenn das Modul aktiv ist)
- Einklappbarer Kasten „Weitere Einheiten (optional)“ zwischen Bericht und Defekten, rechts „N gewählt“
- Auswahl wie bei den Geräten (eine Spalte, ab 700 px zwei), darunter Eingabezeile mit „Hinzufügen“;
  ein schon vorhandener Name wählt den Eintrag aus statt ihn zu doppeln

**Abschließen**
- Ein Knopf; fehlende Pflichtfelder werden klar markiert und angesprungen
- Danach sofort PDF zum Ansehen / Teilen
- Rückmeldung „Per Mail versendet an …“ bzw. deutlicher Hinweis, falls der Versand
  fehlgeschlagen ist

## 3a. Gestaltung

EÜDOK hat eine eigenständige, einheitliche Gestaltung (Navy und Teal, Schemata „Tag“
und „Nacht“, Systemschriften). Festgelegt sind folgende Gestaltungswerte:

- **Zwei Schemata:** „Nacht“ (Navy: Grund `#09111c`, Flächen `#102031`,
  Linien `#294057`/`#476079`, Text `#e3edf7`/`#a4bacb`, Akzent Teal `#58d5cc`,
  gefüllte Bedienelemente `#258078`) und „Tag“ (Grund `#e8eef3`, Flächen weiß,
  Linien `#b9c8d4`, Text `#0b1a28`/`#3b5063`, Teal `#0f6f68`/`#1d6f68`).
  Automatisch nach Gerät, umschaltbar mit dem gleichen Tag/Nacht-Schalter.
- **Teal heißt „bedienbar“:** gewählte Kacheln, eingeschaltete Schalter, Hauptknöpfe,
  Fokus. Signalfarben bleiben Zuständen vorbehalten: Grün `#0b7a3e` = abgeschlossen /
  versendet, Bernstein `#f2b01e` = Hinweis / Mail-Fehler, Rot `#c4202b` = Fehler,
  Pflichtangabe fehlt – und als einziges auffälliges Element der Block der Berichtsart
  **Einsatz**; Übung in ruhigem Navy/Grau. Je Berichtsart
  einstellbar unter „Darstellung“: **„Einsatz (rot)“** (Block mit Sirene) oder
  **„Neutral (blau)“** (Block mit Zielsymbol) – betrifft nur die Anzeige, nicht PDF oder Nummern.
- **Formen:** Radien 7 px (Knöpfe, Felder), 12 px (Karten, Kacheln), 16 px (Dialoge);
  1-px-Linien; weicher Schatten nur bei Dialogen und Meldungen.
- **Schrift:** Systemschriften (`system-ui`, Segoe UI, Roboto …); Wortmarke im Kopf:
  „EÜ**DOK**“ mit Teal-Teil; daneben ein Label in
  gesperrten Großbuchstaben (z. B. „FF MUSTERSTADT“), dünne Linie unter
  dem Kopf.
- **Berichtskarten mit Farbblock links:** farbiger Block links (Einsatz/Übung),
  daneben Titel und Metazeile.
- **Tippflächen ≥ 48 px**, Hover nur mit Maus, `:active` als Rückmeldung bei Touch.
- **App-Symbol** aus derselben Familie: Navy-Quadrat, Teal-Schild, darin ein Bericht
  mit Haken.

## 4. Konfigurierbar pro Einheit

**Alles, was hier steht, wird ausschließlich über die Einstellungsseite im Browser
gepflegt – von Anfang an (Stufe 1).** Niemand muss Dateien auf dem Server bearbeiten.
Zugriff haben nur Zugänge mit dem Recht „Einstellungen ändern“. Intern legt EÜDOK die
Einstellungen als Dateien im geschützten Bereich `data/settings/` ab – das ist reine
Speicherung, kein Bearbeitungsweg. Beim ersten Aufruf führt ein **Einrichtungsassistent**
durch Name der Einheit, ersten Zugang (mit Einstellungsrecht) und Grundwerte.

Bereiche der Einstellungsseite: Einheit (Name, App-Name, Fußzeile) ·
Berichtsarten & Nummern · Pflichtfelder & Module · Zusatzfelder · Personal · Geräte ·
Fahrzeuge · Alarmierung · Weitere Einheiten · Mailversand · Divera247 · Zugänge · QR-Zugänge · Protokolle ·
Änderungsprotokoll · Update

- Name, Untertitel, App-Name (Startbildschirm), Logo (ab Release)
- **PDF-Fußzeile:** drei Felder (links, Mitte, rechts) mit einfacher Formatierung
  (`**fett**`, `*kursiv*`, `__unterstrichen__`, Zeilenumbrüche) und Platzhaltern
  `{nummer}` `{seite}` `{seiten}` `{datum}` `{einheit}`; Standard rechts:
  „{nummer} · Seite {seite} / {seiten}“
- Berichtsarten (Standard: Einsatz, Übung; erweiterbar z. B. Ausbildung, Wartung) mit
  Darstellung „Einsatz (rot)“ / „Neutral (blau)“ und Divera-Quelle (Alarme / Termine / keine)
- Nummernformat je Art (Standard: `E-{YYYY}-{NNN}`, `U-{YYYY}-{NNN}`, Zählung pro Jahr)
- Module an/aus: Personal, Geräte, **Fahrzeuge**, Defekte/Vorfälle, Alarmierung, **Weitere Einheiten** (Standard aus), **Abweichende Zeiten pro Person** (Standard an), **Am Gerätehaus verblieben** (Standard aus, gewertete Minuten einstellbar, Startwert 10), **Abweichende Zeiten pro Fahrzeug** (Standard an)
- Pflichtfelder zum Abschließen (Standard: Art, Beginn, Ende, Ort, Thema,
  mind. eine Person, Einheitsführer)
- **Zusatzfelder** – drei Arten, gleiche Feldtypen (Zahl, Text, Auswahl, Haken, Datum),
  jeweils mit Bezeichnung, Einheit (z. B. „min“, „km“), optional/Pflicht, Reihenfolge und –
  bei Zahlen – „Summe anzeigen“; erscheinen in Formular, PDF und JSON:
  - **Berichtsfelder** – einmal je Bericht
  - **Personenfelder** – je eingesetzter Person (z. B. „Atemschutz-Minuten“, Zahl, min, Summe)
  - **Fahrzeugfelder** – je eingesetztem Fahrzeug (z. B. „Kilometer“, Zahl, km, Summe)
  Felder werden deaktiviert statt gelöscht, damit alte Berichte vollständig bleiben.
- **Mailversand:** an/aus, Empfänger (eine oder mehrere Adressen), Absender,
  SMTP-Zugang, Betreffvorlage (siehe Abschnitt 7a)
- **Divera247:** an/aus, API-Schlüssel, Zeitfenster, Personalquelle (EÜDOK oder Divera),
  Fahrzeugquelle, Zuordnung der Rückmeldungen (siehe Abschnitt 7c)
- **Stammdaten:**
  - **Personal** – Nachname, Vorname, E-Mail (optional), aktiv/inaktiv. Entfällt, wenn die
    Personalquelle „Divera247“ eingestellt ist.
  - **Geräte** – Bezeichnung, aktiv/inaktiv
  - **Fahrzeuge** (optional) – EÜDOK-Liste oder live aus Divera247 (Bezeichnung,
    Funkrufname, Kennzeichen, aktiv/inaktiv) (Abschnitt 7d)
  - **Alarmierungsquellen** – Schnellauswahl-Liste
  - **Weitere Einheiten** – Vorauswahl (Start: Polizei, Rettungsdienst, THW), löschbar statt aktiv/inaktiv; bestehende Berichte behalten gelöschte Einheiten

Ausgeschiedene Personen / Geräte / Fahrzeuge werden auf *inaktiv* gesetzt, nicht gelöscht – so
bleiben alte Berichte und Auswertungen vollständig.

### Beispiel einer Konfiguration

Der Einrichtungsassistent startet **komplett leer**: ohne Preset und ohne Demodaten.
Alle Listen legt die Einheit selbst an, und sie sind jederzeit über die Einstellungsseite
im Browser änderbar. Die folgenden Werte der fiktiven Freiwilligen Feuerwehr Musterstadt
zeigen nur beispielhaft, wie eine Konfiguration aussehen kann; sie werden **nicht**
installiert.

**Alarmierungsquellen:** ILS Musterkreis · Polizei · Einsatzleitung Feuerwehr vor Ort ·
Kreisbrandinspektion · Landratsamt Musterkreis · Übungsplan / eigene Planung

**Geräte:** Tauchpumpe 1 · Tauchpumpe 2 · Stromerzeuger · Beleuchtungssatz ·
Funkgeräte · Verkehrsabsicherung

**Personal:** live aus Divera247 (Personalquelle „Divera247“) oder als eigene
EÜDOK-Liste.

**Personenfelder:** „Atemschutz-Minuten“ (Zahl, min, optional, Summe anzeigen).

**Fahrzeugfelder:** „Kilometer“ (Zahl, km, optional).

**Fahrzeuge:** Modul optional; Beispiel: ein Fahrzeug „MTW“.

**Divera247:** optional angebunden (API-Schlüssel in den Einstellungen) – Einsätze aus Alarmen, Übungen aus
Terminen, Personal und Fahrzeuge live.

## 5. Berichtsinhalt (Basis: bisheriges Formular)

**Kopf:** Art · Nummer (automatisch) · Beginn · Ende · Dauer (berechnet) · Ort ·
Thema/Stichwort · Alarmierung durch

**Bericht / getroffene Maßnahmen** – Freitext, beliebige Länge

**Weitere Einheiten** (optional) – nur Namen; im PDF direkt nach dem Bericht, alphabetisch in zwei Spalten wie die Geräte, nur wenn
vorhanden (auch bei später ausgeschaltetem Modul)

**Defekte / Vorfälle** – Freitext; Hinweis „Defekte sind sofort dem Leiter zu melden“

**Eingesetzte Geräte** – Auswahl aus Stammdaten

**Eingesetzte Fahrzeuge** (optional) – Auswahl aus Stammdaten oder live aus Divera247, je
Fahrzeug die Fahrzeugfelder (Beispiel: „Kilometer“, optional)

**Eingesetztes Personal** – Auswahl aus Stammdaten oder live aus Divera247, je Person
die Personenfelder (z. B. „Atemschutz-Minuten“, optional)

**Einheitsführer** – automatisch vorbelegt, änderbar aus dem eingesetzten Personal
(Abschnitt 2)

**Divera-Bezug** (wenn übernommen) – Alarm-Nummer und Alarmtext aus Divera247

## 6. Auswertungen

**Status: umgesetzt am 23.12.2026** (Konzept vom 20.12.2026); die Rückmeldung der Kollegen
(unten) steht noch aus.

Bisher waren Auswertungen ausdrücklich extern vorgesehen. Die JSON-Dateien bleiben
weiterhin ohne das Tool vollständig lesbar, und der ZIP-Export bleibt.

### Grundsätze (entschieden)

- Neuer Menüpunkt **„Auswertungen“** neben „Berichte“ und „Einstellungen“
- Neues Recht **„Auswertungen ansehen“** am Zugang, weil die Auswertungen personenbezogen
  sind (Namen, Einsatzzeiten). Ohne das Recht kein Menüpunkt, keine Seite, kein Export.
  Admins („Einstellungen ändern“) haben es immer, allen anderen wird es einzeln vergeben.
  QR-Zugänge haben das Recht nie
- **Filter für alle Auswertungen:** Zeitraum (Jahr oder von–bis) und Art (Einsätze,
  Übungen oder beide); je nach Auswertung zusätzlich Person oder Fahrzeug
- Gezählt werden **nur abgeschlossene Berichte**, jeweils in der neuesten Revision
- **Jede Tabelle hat eine Gesamtsumme**, als Summenzeile am Ende. Gestaltet wie die
  dunkle Zusammenfassung im Formular. Bei Personal gibt es zusätzlich den Durchschnitt pro Person
- **Ausgabe:** Bildschirm, **PDF** (mPDF, gleicher Kopf und Fuß wie die Berichte) und
  **Excel (.xlsx)**. Export immer genau mit den Filtern, die gerade eingestellt sind
- **Zwei Summen klar getrennt:** *Einsatzdauer* ist die Summe der Berichtsdauer (Einsatz
  3 h = 3 h). *Personalstunden* ist die Summe der Stunden aller Personen (3 h × 10
  Personen = 30 h)

### Zahlenfelder – allgemeingültig (entschieden)

Nichts ist auf ein bestimmtes Feld zugeschnitten (z. B. Atemschutz). Für **jedes**
Personen- und Fahrzeugfeld vom Typ Zahl gilt automatisch, auch für selbst angelegte:

- Spalte **Summe** des Felds pro Person bzw. Fahrzeug
- Spalte **Anzahl**: in wie vielen Berichten der Wert größer als 0 ist
- **Sortierbar** nach jeder Spalte
- Filter **„nur mit Wert in …“** mit Auswahl des Felds; Zeilen mit 0 fallen dann weg
- In der Summenzeile stehen Summe und Anzahl
- **Welche Felder erscheinen:** jedes Zahlenfeld, das im gewählten Zeitraum in mindestens
  einem Bericht vorkommt. Der Name kommt aus den aktuellen Einstellungen. Wurde das Feld
  inzwischen gelöscht, gilt der Name aus `field_definitions` im Bericht

Beispiel: Wer war dieses Jahr wie viel unter Atemschutz? Dafür A2 Personal mit Zeitraum
2026 öffnen, nach „Atemschutz Summe“ sortieren und auf „nur mit Wert in Atemschutz“
filtern. Die Summenzeile zeigt die Gesamtminuten. Details pro Person stehen in A5.

### Die Auswertungen

**A1 Jahresübersicht**
- Kennzahlen: Anzahl Berichte, Einsätze, Übungen, Einsatzdauer gesamt, Personalstunden gesamt
- Tabelle nach Schlagwort-Gruppe (siehe unten): Anzahl, Einsatzdauer, Personalstunden, Ø Personen
  je Bericht
- Tabelle nach Monat (Januar–Dezember, ausgeschrieben): Einsätze, Übungen, Einsatzdauer, Personalstunden.
  Balkendiagramm nur am Bildschirm und im PDF
- Summenzeile über alle Spalten

**Schlagwort-Gruppen** (Entscheidung vom 23.12.2026, ersetzt die Tabelle nach Alarmquelle)
- Themen sind Freitext und fast nie gleich. Deshalb legt man unter „Einstellungen →
  Auswertungen“ Gruppen mit Suchwörtern an. Startwerte: BMA (Suchwort
  „Brandmeldeanlage“), Sicherheitswache, Verkehrssicherung, ABC, Brand, THL, Übung. Die speziellen
  Gruppen stehen oben, damit z. B. eine Brandsicherheitswache nicht unter „Brand“ zählt
- Ein Bericht gehört zur ersten Gruppe von oben, deren Suchwort im Thema vorkommt
  (Groß- und Kleinschreibung egal, auch als Wortteil). Ohne Treffer: „Sonstiges“
- Zugeordnet wird erst beim Auswerten. Änderungen gelten damit auch für alte Berichte,
  die Berichte selbst bleiben unverändert
- Die Einstellungsseite zeigt, wo die letzten 20 Berichte landen

**A2 Personal**: eine Zeile pro Person
- Einsätze, Übungen, Stunden (mit abweichenden Zeiten), Übungsbeteiligung in %
- dazu je Zahlenfeld die Spalten Summe und Anzahl
- Summenzeile mit Anzahl Personen und allen Zahlenspalten, außerdem eine Ø-Zeile pro Person
- Klick auf eine Person öffnet ihren Einzelnachweis (A5)

**A3 Fahrzeuge**: eine Zeile pro Fahrzeug
- Anzahl Einsätze und Übungen
- Dauer aus Aus- und Einrückzeit. Fehlt eine der beiden Zeiten, gilt die Berichtszeit
- dazu je Fahrzeug-Zahlenfeld die Spalten Summe und Anzahl (z. B. Kilometer)
- Summenzeile mit Gesamtdauer und allen Feldern

**A4 Geräte**: eine Zeile pro Gerät
- Anzahl Berichte, davon Einsätze und Übungen, letzter Einsatz (Datum)
- Summenzeile

**A5 Einzelnachweis Person**: Auswahl einer Person und eines Zeitraums
- eine Zeile pro Bericht: Datum, Nummer, Art, Stichwort, eigene Zeit von–bis, Stunden,
  Werte der Personenfelder
- Summenzeile: Anzahl Berichte, Stunden, Summen der Felder

**A6 Rohdaten** (nur Excel, zum Weiterverarbeiten, z. B. mit Pivot-Tabellen): drei Blätter
- *Berichte*: eine Zeile pro Bericht. Nummer, Art, Alarmquelle, Beginn, Ende, Dauer, Ort,
  Stichwort, Einsatzleiter, Anzahl Personen, Anzahl Fahrzeuge, Zusatzfelder
- *Personal*: eine Zeile pro Person und Bericht. Nummer, Datum, Person, eigene Zeit,
  Stunden, Personenfelder
- *Fahrzeuge*: eine Zeile pro Fahrzeug und Bericht. Nummer, Datum, Fahrzeug, Aus- und
  Einrückzeit, Dauer, Fahrzeugfelder
- Die Summenzeile steht über der Kopfzeile, damit die Tabelle für Pivot-Tabellen sauber bleibt

### Erweiterbarkeit (Anforderung vom 23.12.2026)

A1–A6 sind nur die ersten Auswertungen. Weitere müssen sich später ohne Umbau ergänzen
lassen. Dafür sind Berechnung und Ausgabe getrennt:

- **Gemeinsame Grundlage:** Berichte laden (abgeschlossen, neueste Revision), Zeitraum und
  Art filtern, Stunden und Zahlenfelder berechnen. Das gibt es genau einmal, damit alle
  Auswertungen gleich zählen
- **Eine Auswertung** besteht aus Name, Kurzbeschreibung, benötigten Filtern und einer
  Berechnung. Sie liefert eine oder mehrere Tabellen: Spalten mit Typ (Text, Zahl, Dauer,
  Datum), Zeilen und Summenzeile
- **Gemeinsame Ausgabe:** Bildschirm, Handy, PDF und Excel stellen jede solche Tabelle dar,
  ohne die einzelne Auswertung zu kennen
- **Zentrale Liste** aller Auswertungen. Daraus entstehen Auswahl, Adresse
  (`/analysis/<name>`) und Exporte
- **Neue Auswertung** = Berechnung schreiben, in die Liste eintragen, Test ergänzen.
  Recht, Filter, Summenzeile und Exporte gelten automatisch
- Eigener Code ist nur für Sonderdarstellungen nötig, z. B. ein neues Diagramm
- Nicht vorgesehen: Auswertungen in der Oberfläche selbst zusammenstellen. Eine neue
  Auswertung kommt mit einem Update

### Excel-Export (entschieden)

- **Keine Formeln.** Alle Summen und Durchschnitte berechnet EÜDOK und schreibt sie als
  feste Werte in die Datei. Excel rechnet nichts
- Folge: Filtert man in Excel, bleibt die Summenzeile unverändert. Gefiltert wird deshalb
  in EÜDOK vor dem Export
- Zahlen und Datumswerte als echte Werte, nicht als Text. Kopfzeile fixiert.
  Ein Tabellenblatt pro Auswertung. Kein Autofilter
- Zeiten zweimal: als Text `142:15` zum Lesen und als Zahl `142,25` (Stunden dezimal)
- Technik: eine kleine eigene Klasse schreibt die .xlsx-Datei über `ext-zip`, das ohnehin
  Pflicht ist. Keine neue Abhängigkeit, kein PhpSpreadsheet

### Darstellung (Entwurf)

- **Desktop:** oben die Auswertung, darunter Zeitraum und Art, rechts die Knöpfe PDF und
  Excel. Darunter die Kennzahlen und die Tabelle mit Summenzeile. Bei vielen Spalten lässt
  sich die Tabelle seitlich scrollen
- **Handy:** eine Zeile pro Person bzw. Fahrzeug mit allen Werten untereinander. Am Ende
  die Summe als dunkler Block. PDF und Excel sind dort nur als Symbole zu sehen
- **PDF:** Summenzeile fett mit Linie darüber, Kopfzeile auf jeder Seite wiederholt, die
  Summe nur am Ende. Ab etwa 8 Spalten im Querformat. Eine Auswertung pro PDF

### Datenschutz (Vorschlag)

- Jeder Export wird protokolliert: wer, welche Auswertung, welcher Zeitraum. Inhalte
  werden nicht protokolliert
- Im Dateinamen steht kein Personenname

### Entschieden am 20.12.2026

- Erste Version: **alle sechs Auswertungen** (A1–A6)
- Stunden pro Person **mit den abweichenden Zeiten** (gekommen/gegangen), nicht mit der
  Berichtsdauer
- Excel **ohne Autofilter**
- **Admins dürfen immer alles**, also auch die Auswertungen (geändert am 23.12.2026).
  Allen anderen Zugängen wird „Auswertungen ansehen“ einzeln vergeben
- Pfad **`/analysis`**, ein eigener Bereich wie `/settings` (Abschnitt 8b)

### Offene Fragen

- Rückmeldung der Kollegen: Fehlt eine Auswertung, ist eine überflüssig, welche ist am dringendsten?

## 7. Abläufe

1. **Neuer Bericht:** „Neuer Einsatz“ / „Neue Übung“ → Nummer wird vergeben
2. **Ausfüllen:** wird laufend automatisch gespeichert
3. **Entwurf:** jederzeit weiter bearbeitbar, auch von einem anderen Gerät; nicht mehr
   benötigte Entwürfe lassen sich löschen (Übersicht oder Formular, mit Rückfrage)
4. **Abschließen:** JSON + PDF werden geschrieben und **per Mail versendet**
5. **Nachträgliche Änderung:** erlaubt; PDF wird neu erzeugt, Änderung wird im
   JSON protokolliert (wer, wann) und die neue Fassung **erneut per Mail versendet**
6. **Übersicht:** Liste nach Jahr/Art, Suche, PDF-Download, ZIP-Export aller JSON,
   Versandstatus je Bericht

## 7a. Automatischer Mailversand

**Auslöser:** ausschließlich das **Abschließen** (bestätigt). Eine Korrektur an einem
bereits abgeschlossenen Bericht wird ebenfalls über „Abschließen“ gespeichert und
deshalb erneut versendet. Entwürfe und das automatische Zwischenspeichern lösen
**keinen** Versand aus.

**Inhalt der Mail**
- Betreff (Vorlage konfigurierbar), z. B.
  `[EÜDOK] Einsatz E-2026-003 – Vermisste Person – 12.10.2026`
- Bei Änderungen: Betreff mit Zusatz `– Korrektur 1`, `– Korrektur 2` …
- Text: kurze Zusammenfassung (Art, Nummer, Datum, Ort, Thema, Einheitsführer,
  abgeschlossen durch)
- Anhänge: `Einsatzbericht_E-2026-003.pdf` und `Einsatzbericht_E-2026-003.json`

**Technik**
- Versand per **SMTP** über ein normales Postfach (z. B. bei Netcup angelegtes
  `berichte@example.org`) – zuverlässiger als die PHP-Funktion `mail()`,
  die oft im Spam landet
- Mail-Bibliothek PHPMailer (einmalig mit hochgeladen, keine Installation nötig)
- Mehrere Empfänger möglich (z. B. Leitung + Ablage-Postfach)

**Fehlerfall**
- Der Bericht ist **immer** gespeichert, auch wenn der Versand scheitert
- Fehlgeschlagener Versand wird in der Übersicht markiert, mit Knopf
  **„Erneut senden“**
- Jeder Versandversuch steht in der `history` des Berichts (wann, an wen, Erfolg/Fehler)

**Einstellungen** (Einstellungsseite → Mailversand):
an/aus · Empfänger · Absendername/-adresse · SMTP-Server, Port, Benutzer, Passwort ·
Betreffvorlage · Testmail-Knopf

## 7b. Schnellerfassung per QR-Code (ohne Anmeldung)

**Warum:** Einsätze kommen plötzlich. Im Stress ist man nicht angemeldet, hat das
Passwort nicht im Kopf oder das eigene Handy nicht dabei. Der Bericht soll trotzdem
sofort erfasst werden können.

**Ablauf**
1. Im Fahrzeug / Gerätehaus klebt ein QR-Code („EÜDOK – Einsatzbericht erstellen“)
2. Handy-Kamera drauf → der kryptische Link öffnet **direkt das Formular „Neuer Bericht“**
   – ohne Anmeldung, ohne Startseite
3. Ausfüllen wie gewohnt; zusätzliches Pflichtfeld **„Erstellt durch“** (Auswahl aus dem
   Personal, da niemand angemeldet ist). Das Gerät merkt sich die letzte Auswahl.
4. Abschließen → JSON + PDF + Mail wie gewohnt
5. Bestätigung mit Berichtsnummer und **„PDF ansehen / herunterladen“** – damit der
   Gruppenführer prüfen kann, was er ausgefüllt hat; danach „Weiteren Bericht erstellen“

**Was über den QR-Zugang möglich ist – und was nicht**

| Möglich | Nicht möglich |
|---|---|
| Neuen Bericht erstellen (Einsatz vorausgewählt, Übung umschaltbar) | Übersicht, alte oder fremde Berichte ansehen |
| Eigenen, noch offenen Entwurf **auf demselben Gerät** fortsetzen | Andere abgeschlossene Berichte öffnen oder herunterladen; Berichte korrigieren |
| Abschließen und versenden | Einstellungen, Zugänge, ZIP-Export |
| **PDF des gerade abgeschlossenen Berichts** ansehen / herunterladen / teilen | |
| | Thema-Vorschläge aus früheren Berichten (würden alte Inhalte verraten) |

Sichtbar sind nur die Auswahllisten, die zum Ausfüllen nötig sind: Personal (Namen),
Geräte, Fahrzeuge, Alarmierungsquellen, Weitere Einheiten (nur bei aktivem Modul; deshalb dort keine
Personennamen oder Telefonnummern) – und, falls Divera aktiv ist, das
Popup mit Alarmen der letzten 24 h (7c).

**Technik**
- Link mit kryptischem Schlüssel, z. B. `https://<adresse>/q/7KQ2-M9XF-…`
  (mind. 128 Bit Zufall – nicht erratbar). Gespeichert wird auf dem Server nur ein Hash.
- Im Hintergrund ein **technischer Dienst-Zugang** je QR-Code (z. B. „qr-mtw“) mit genau
  einem Recht: „Bericht erstellen“. Kein Passwort-Login für diesen Zugang möglich.
- Beim Öffnen des Links entsteht eine kurze, auf das Formular beschränkte Sitzung.
- **PDF nach dem Abschließen:** Der Download-Link gilt nur für den eben abgeschlossenen
  Bericht, nur in dieser Sitzung auf diesem Gerät und nur befristet (z. B. 24 Stunden);
  danach ist das PDF über den QR-Zugang nicht mehr abrufbar. Das JSON wird über QR nicht
  angeboten. Korrekturen weiterhin nur nach Anmeldung.
- **Optionale PIN (je QR-Zugang einstellbar, Standard: aus):**
  - 4–6-stellige Zahl, Abfrage mit großer Zifferntastatur direkt nach dem Scannen
  - Auf dem Gerät für eine einstellbare Zeit gemerkt (z. B. 30 Tage), damit im Einsatz
    nicht jedes Mal getippt werden muss; „jedes Mal fragen“ ebenfalls möglich
  - Schutz gegen Raten: nach 10 falschen PINs innerhalb einer Stunde ist der QR-Zugang
    1 Stunde komplett gesperrt (unabhängig von Gerät/IP, auch für gemerkte Geräte),
    Hinweis per Mail an die Leitung; Schlüssel erneuern hebt die Sperre sofort auf
  - PIN wird nur als Hash gespeichert; Ändern der PIN macht gemerkte Geräte ungültig
  - Sinnvoll z. B., wenn der Aufkleber an einer Stelle hängt, an die auch Fremde kommen
- **Mehrere QR-Zugänge** möglich, jeweils mit Bezeichnung (z. B. „MTW“,
  „Gerätehaus“); jeder einzeln **sperrbar und erneuerbar** (neuer Schlüssel → neuer
  Aufkleber, alter Link sofort ungültig).
- Link und Druckvorlage sind nur **30 Minuten** nach dem Anlegen bzw. Erneuern sichtbar
  (nur in der Sitzung der Person, die ihn erzeugt hat) – danach nur noch über „Schlüssel
  erneuern“.
- Entwürfe: werden wie üblich laufend gespeichert (Gerät + Server). Auf dem QR-Gerät
  über ein Geräte-Cookie fortsetzbar; angemeldete Nutzer sehen den Entwurf in der
  Übersicht (Kennzeichen „QR“) und können ihn fertigstellen.
- Kennzeichnung: In der JSON-`history` `"source": "qr:mtw"`, im PDF-Vermerk
  „Abgeschlossen durch Max Muster (Schnellerfassung · MTW) am …“,
  in der Übersicht ein „QR“-Kennzeichen.

**Schutz gegen Missbrauch**
- Begrenzung: z. B. höchstens 5 abgeschlossene Berichte pro Stunde und QR-Zugang
- Keine Indizierung durch Suchmaschinen (`noindex`), Link taucht nirgends öffentlich auf
- Jeder über QR erstellte Bericht geht sofort per Mail an die Leitung → Missbrauch fällt
  sofort auf; Sperre mit einem Klick
- Aufkleber nur **innen** im Fahrzeug / Gerätehaus anbringen

**QR-Aufkleber**
- Einstellungsseite „QR-Zugänge“ (ab Stufe 1): Zugang anlegen, Bezeichnung, PIN an/aus,
  sperren, Schlüssel erneuern – und **Druckvorlage** für den Aufkleber (QR-Code,
  Bezeichnung, Hinweis „Nur für Mitglieder der Einheit“) als PDF

## 7c. Anbindung Divera247 (optional)

Viele Einheiten alarmieren über **Divera247**. Divera bietet eine Web-API, die mit einem
API-Schlüssel (Accesskey) der Einheit abgefragt wird. EÜDOK nutzt sie **nur lesend** und
nur, wenn sie in den Einstellungen eingeschaltet ist. Andere Einheiten ohne Divera
merken davon nichts.

### A) Einsatzdaten beim Anlegen eines Berichts übernehmen

**Ablauf**
1. „Neuer Einsatz“ oder „Neue Übung“ (auch über QR) → EÜDOK fragt im Hintergrund bei
   Divera247 nach – **streng getrennt:**
   - **Neuer Einsatz → nur Alarme** der letzten 24 Stunden
   - **Neue Übung → nur Termine** der letzten 24 Stunden (keine Alarme)
   Zeitfenster einstellbar.
2. Nichts gefunden → das Formular öffnet sich ganz normal, kein Hinweis nötig.
3. Gefunden → **Popup** „Einsatz in Divera gefunden“ bzw. „Übung in Divera gefunden“ mit
   Stichwort/Titel, Zeit, Adresse und Anzahl Rückmeldungen/Zusagen. Knöpfe: **„Übernehmen“** / **„Ohne Divera-Daten weiter“**.
4. Mehrere Alarme bzw. Termine im Zeitfenster → Liste zur Auswahl (neuester oben).
5. Ein Alarm/Termin, der schon in einem EÜDOK-Bericht übernommen wurde, ist gekennzeichnet
   („bereits in E-2026-003“), damit kein doppelter Bericht entsteht.

**Einsatz – was aus dem Alarm übernommen wird** (soweit vorhanden; alles bleibt änderbar)

| EÜDOK-Feld | aus Divera247 |
|---|---|
| Beginn | Alarmzeit |
| Ende | Abschlusszeit, falls der Alarm in Divera bereits beendet ist |
| Thema / Stichwort | Alarmstichwort / Titel |
| Ort | Einsatzadresse |
| Alarmierung durch | einstellbare Standard-Quelle für Divera-Alarme (z. B. „ILS Musterkreis“) |
| Personal | Personen, deren Rückmeldung einem der als „eingesetzt“ markierten Status entspricht (Mehrfachauswahl, Beispiel: „5 Minuten“, „10 Minuten“) |
| Fahrzeuge | dem Alarm zugeordnete Divera-Fahrzeuge (wenn das Fahrzeug-Modul aktiv ist) |
| Divera-Bezug | Alarm-Nummer und Alarmtext (im JSON; im PDF optional) |

Der Freitext „Bericht / Maßnahmen“ wird **nicht** vorbefüllt – er beschreibt, was
tatsächlich passiert ist.

**Übung – was aus dem Termin übernommen wird** (bestätigt): Quelle sind **ausschließlich**
Divera-**Termine** (z. B. Übungsabend) der letzten 24 Stunden – Alarme werden bei
Übungen nicht angeboten.

| EÜDOK-Feld | aus dem Divera-Termin |
|---|---|
| Beginn / Ende | Beginn und Ende des Termins |
| Thema | Titel des Termins |
| Ort | Ort des Termins |
| Alarmierung durch | einstellbare Standard-Quelle für Übungen (z. B. „Übungsplan / eigene Planung“) |
| Personal | Personen mit **Zusage** – als Vorauswahl, jederzeit änderbar |
| Fahrzeuge | keine (Termine haben keine Fahrzeugzuordnung) – manuell wählen |
| Divera-Bezug | Termin-Nummer und Beschreibung (im JSON) |

Die genauen API-Felder für Termine und Zusagen werden bei der Umsetzung geprüft.

### B) Personal live aus Divera247 (statt eigener Liste)

- Einstellung **Personalquelle:** „EÜDOK-Liste“ (Standard) oder „Divera247 (live)“
- Bei „Divera247“ wird die Personalliste bei Bedarf **live** abgerufen (Formular öffnen,
  Personal-Auswahl, QR „Erstellt durch“) – **kein Abgleich, keine Kopie zum Pflegen**.
  Die Personalseite in den Einstellungen zeigt dann nur „wird in Divera247 verwaltet“.
- **Ausfallsicherheit:** Ist Divera nicht erreichbar, wird die zuletzt erfolgreich
  abgerufene Liste verwendet und als „Stand: …“ gekennzeichnet – reiner Puffer, kein Sync
  (bestätigt). Ein Gruppenfilter ist für kleine Einheiten nicht nötig.
- **Zuordnung Zugang ↔ Person:** Jeder EÜDOK-Zugang wird einmalig einer Person
  (Divera-Benutzer) zugeordnet, damit „angemeldete Person ist eingetragen“ weiter klappt.
- Berichte speichern Name **und** Divera-Benutzer-ID → alte Berichte bleiben vollständig,
  auch wenn jemand in Divera gelöscht wird.
- **Personenfelder:** Nachname, Vorname, E-Mail (lokal oder aus Divera); `name` bleibt
  „Nachname, Vorname“ und ist die einzige Darstellung in Auswahl, Chips, PDF und Listen.
  Alteinträge nur mit `name` werden beim Lesen am ersten „, “ geteilt.
- **E-Mail-Adressen aus Divera:** Endpunkt `GET /api/v3/user-cluster-relations`
  (gleicher Schlüssel, Zuordnung über die UCR-ID, 60 s Puffer). Dafür muss der Schlüssel
  zu einem **Systembenutzer mit Admin-Rechten** (inkl. „Verwaltung → Personal“) gehören;
  sonst antwortet Divera mit 403 und das Personal funktioniert ohne Adressen weiter
  (Warnung im Protokoll, Verbindung gilt nicht als gestört).
- **Datenschutz:** E-Mail-Adressen bleiben in Stammdaten bzw. Puffer; Berichte (JSON, PDF)
  speichern nur ID und Name.

### Technik & Datenschutz
- Abruf ausschließlich **serverseitig** (PHP → Divera-API über HTTPS). Der API-Schlüssel
  wird auf der Einstellungsseite eingegeben, serverseitig verschlüsselt gespeichert und
  danach nie wieder angezeigt (nur „hinterlegt ✓“ / „ersetzen“); er kommt **nie** in den
  Browser.
- Divera-API v2: `/api/v2/pull/all` (Personal, Fahrzeuge, Rückmeldestatus der Einheit),
  `/api/v2/alarms` (Alarme mit Rückmeldungen), `/api/v2/events` (Termine mit Zusagen) und
  `/api/v2/using-vehicles/get-status-log` (Statuswechsel der Fahrzeuge für Aus-/Einrückzeiten:
  Status 3 = ausgerückt, erster Status 2 danach = eingerückt; nur Status 4 ohne 3 = beteiligt, ausgerückt = Beginn;
  Wechsel ab dem nächsten Alarm zählen nicht; nur bei Fahrzeugquelle Divera). Bei der Alarm-Übernahme werden auch
  nicht alarmierte Fahrzeuge mit Status 3/4 nach Alarmbeginn ergänzt; Fahrzeuge, deren letzter Statuswechsel laut
  `pull/all` (`fmsstatus_ts`) vor Alarmbeginn liegt, werden nicht abgefragt. Dieser Endpunkt ist nicht
  dokumentiert (Divera nutzt ihn im eigenen Dashboard): `id` filtert auf ein Fahrzeug, `ts` liefert
  Einträge ab diesem Zeitpunkt, höchstens 5 je Fahrzeug; Blättern oder Endzeit gibt es nicht.
  Antworten werden 60 Sekunden zwischengespeichert. Rückmelde-IDs werden als Text
  verglichen (Divera liefert sie teils als Zahl, teils als Text).
- Bei Fehlern und Übernahmen speichert das Protokoll die Rohantwort von Divera (30 Tage), damit sich
  Abweichungen der API nachvollziehen lassen.
- Kurzes Zeitlimit (ca. 3 s): Ist Divera langsam oder nicht erreichbar, öffnet das
  Formular trotzdem sofort – Hinweis „Divera nicht erreichbar – bitte manuell ausfüllen“.
- Es werden nur die übernommenen Daten gespeichert; Divera bleibt die Quelle.
- **QR-Zugang (bestätigt):** Über den QR-Code wird Divera ebenfalls abgefragt – gerade im
  Stress hilfreich. Das Popup zeigt dann nur Alarme/Termine des Zeitfensters, keine
  Berichte. Für andere Einheiten abschaltbar.

**Einstellungen** (Einstellungsseite → Divera247):
an/aus · API-Schlüssel · Zeitfenster (Standard 24 h) · für Einsätze / für Übungen ·
Standard-Alarmierungsquelle je Berichtsart · Rückmeldestatus, die als „eingesetzt“ gelten ·
Personalquelle · Fahrzeugquelle · Divera-Abfrage über QR an/aus · Testabruf-Knopf

**Rückmeldestatus „war beim Einsatz dabei“ (Mehrfachauswahl):**
- Die Liste der Rückmeldestatus wird live aus Divera247 geladen und als Häkchen-Liste
  angezeigt; **beliebig viele** Status können als „eingesetzt“ markiert werden.
- Wer im Alarm einen dieser Status gemeldet hat, ist im Bericht vorausgewählt; alle
  anderen Rückmeldungen (z. B. „Nein“, „Später“) werden ignoriert.
- **Beispiel:** „5 Minuten“ und „10 Minuten“.
- Gespeichert werden Divera-Status-ID **und** Bezeichnung; wird ein Status in Divera
  umbenannt oder gelöscht, erscheint in den Einstellungen ein Hinweis.
- Bei Übungen gelten stattdessen die **Zusagen** zum Divera-Termin (eigene Einstellung
  „Zusage zählt als eingesetzt“, Standard: an).

## 7d. Fahrzeuge (optionales Modul)

- Modul an/aus; ist es aus, erscheint nirgends etwas von Fahrzeugen.
- **Fahrzeugquelle (genau wie beim Personal, geändert 16.10.2026):** „EÜDOK-Liste“ (Standard)
  **oder** „Divera247 (live)“ – keine Mischung.
  - Divera live: Fahrzeugliste wird live abgerufen (Name, Funkrufname, ggf. Kennzeichen);
    bei Ausfall der zuletzt abgerufene Stand als Puffer – kein Sync, keine doppelte Pflege.
    Die Fahrzeug-Seite in den Einstellungen zeigt dann nur „wird in Divera247 verwaltet“.
  - EÜDOK-Liste: Fahrzeuge werden in den Einstellungen gepflegt.
  - Aus einem Divera-Alarm werden die zugeordneten Fahrzeuge vorausgewählt; bei Quelle
    „EÜDOK-Liste“ über Bezeichnung bzw. Funkrufname zugeordnet.
- **Stammdaten selbst hinterlegter Fahrzeuge:** Bezeichnung, Funkrufname, Kennzeichen,
  aktiv/inaktiv
- **Fahrzeugfelder** werden in der Verwaltung konfiguriert (gleiches Prinzip wie die
  Personenfelder, Abschnitt 4) und gelten für alle Fahrzeuge – auch für Divera-Fahrzeuge,
  da Divera diese Felder nicht kennt.
- **Beispiel:** nur **„Kilometer“** (gefahrene km, ganze Zahl, **optional**) – kein
  Kilometerstand, keine Betriebsstunden, kein Fahrer.
- **Im Bericht:** Fahrzeuge als Kacheln antippen, darunter je Fahrzeug die Felder
  (Zahlentastatur, dürfen leer bleiben).
- **Im PDF:** Abschnitt „Eingesetzte Fahrzeuge“ (Fahrzeug, Funkrufname, Fahrzeugfelder –
  falls angegeben).
- **Im JSON:** je Fahrzeug ID, Bezeichnung, Herkunft (Divera / selbst hinterlegt) und die
  Feldwerte (leere Felder = `null`).

## 7e. Einsatzbestätigungen (Teilnahmebestätigung per Mail)

- **Wo:** In der Ansicht eines **abgeschlossenen Einsatzes** öffnet
  „Einsatzbestätigungen“ (`/reports/<Nr>/confirmations`) die Liste aller Personen: Auswahl,
  Name, E-Mail (aus den Stammdaten bzw. Divera, änderbar, wird geprüft), **Von/Bis**
  (Datum + Uhrzeit, vorbelegt mit der abweichenden Zeit der Person, sonst Beginn/Ende).
- **Die geänderten Zeiten gelten nur für die Bestätigung** – der abgeschlossene Bericht
  (JSON, PDF, Index) wird nie verändert. Von muss vor Bis liegen.
- **Versand:** je ausgewählter Person ein PDF und eine Mail an die Person, in Kopie an die
  CC-Adressen aus den Einstellungen; Ergebnis je Person (versendet / Fehler). Ohne Betreff
  und Mailtext oder bei ausgeschaltetem Mailversand wird nichts versendet (Hinweis).
- **Recht:** wie „Erneut senden“ – jeder angemeldete Zugang; ohne Anmeldung bzw. über die
  QR-Schnellerfassung nicht.
- **Im Bericht:** Abschnitt „Einsatzbestätigungen“ (nur wenn vorhanden) mit Name, Zeitraum,
  Versandzeit, Status, PDF-Download (`/reports/<Nr>/confirmations/<Datei>.pdf`, nur Dateien
  aus dem Versandprotokoll dieses Berichts) und „Erneut senden“ (Person vorausgewählt).
- **Ablage** im Jahresordner des Berichts, Präfix passend zur Berichtsart
  (`Einsatzbestaetigung_…`, `Uebungsbestaetigung_…`):
  `Einsatzbestaetigung_E-2026-040_Muster_Max.pdf`, erneuter Versand →
  `…_2.pdf`, `…_3.pdf` (alte bleiben). Versandprotokoll `Einsatzbestaetigung_E-2026-040.json`:
  Liste mit `person_id, name, email, cc, template, template_label, sender, from, to, file,
  sent_at, by, by_name, success, error` (`sender` = Benutzer-Platzhalterwerte zum Versandzeitpunkt;
  „Erneut senden“ nutzt sie wieder, auch wenn jemand anderes angemeldet ist).
- **Vorerst nur Einsätze:** Bei Übungen ist der Knopf ausgeblendet und `/reports/<Nr>/confirmations`
  gesperrt (Hinweis, Weiterleitung zum Bericht). Benennung und Ablage für Übungen
  (`Uebungsbestaetigung_…`) sind vorbereitet und werden später freigeschaltet.
- **Einstellungen → Einsatzbestätigung** (`settings/confirmation.json`): CC-Adressen,
  Betreff, Mailtext, Vorlagen und Felder. Platzhalter: `{nachname} {vorname} {name} {email}
  {datum}` (Berichtsbeginn) `{von} {bis}` (Uhrzeit) `{von_datum} {bis_datum}` (Datum)
  `{dauer} {berichtsnummer} {berichtsart} {stichwort} {ort} {einheit} {einheitsfuehrer}
  {heute}`; **angemeldeter Benutzer (Versender):** `{benutzer_nachname} {benutzer_vorname}
  {benutzer_name}` („Nachname, Vorname“) `{benutzer_email}` (aus der dem Zugang zugeordneten
  Person im Personal; ohne Zuordnung ist `{benutzer_name}` der Anzeigename, der Rest leer).
  `{leiter}` heißt jetzt `{einheitsfuehrer}`, der alte Name wird weiter ersetzt.
  Unbekannte Platzhalter bleiben stehen. Standard-Mailtext: „Hallo {vorname} {nachname},
  anbei deine Bestätigung für {berichtsart} {berichtsnummer} am {datum}. im Auftrag EÜDOK
  von {einheit}“ (mit Leerzeilen).
- **Vorlage (Beispiel, eingerichtet 04.11.2026):** Word-Vorlage als PDF (PDF 1.7 ohne
  Objekt-Streams, von FPDI lesbar). Felder: Vor- und Nachname, `{datum}`, `{von} – {bis}`,
  `{dauer}` (Stundenzahl), `{heute}` bei „Datum:“ unter „Für die Richtigkeit“. Die Vorlage
  enthält Namen, Telefonnummern und Logos und liegt nur in `data/templates/`, nie im Repo
  (`.gitignore` schließt zusätzlich alle `*.pdf` und `*.doc(x)` aus).
- **Mehrere Vorlagen:** `templates` (je `id, label, file, name, pages, uploaded_at`) und
  `default_template`; die **Felder** sind für alle Vorlagen gleich. Bezeichnung, Standard,
  Löschen und Upload in den Einstellungen; Vorschau mit Vorlagenauswahl. Im Versanddialog
  erscheint ab zwei Vorlagen das Feld „Vorlage“ (vorbelegt mit dem Standard, gilt für den ganzen
  Versand, id wird serverseitig geprüft); bei einer Vorlage wird sie still genommen, bei keiner
  das eingebaute Layout. Gelöschte Vorlage beim erneuten Senden → Standard. Altbestand
  (`template`) wird beim Laden zur Vorlage „Standard“ migriert.
- **Vorlage (optional):** PDF (max. 5 MB, muss mit `%PDF` beginnen) unter
  `data/templates/einsatzbestaetigung_<id>.pdf` (die erste, migrierte bleibt
  `einsatzbestaetigung.pdf`). EÜDOK importiert jede Seite mit FPDI (über mPDF)
  und setzt die Felder darauf: Text/Platzhalter, Seite, x/y in mm (y = Oberkante),
  Breite (0 = automatisch), Schriftgröße, fett, Ausrichtung, Zeilen (1 = einzeilig,
  verkleinert/gekürzt; mehr = Umbruch). „Vorschau“ (optional mit 10-mm-Raster) zeigt den
  gespeicherten Stand mit Beispieldaten. Ohne Vorlage gilt ein eingebautes Layout.
- **Einschränkung:** Der freie FPDI-Parser liest keine PDFs mit komprimierten
  Querverweisen/Objekt-Streams (meist PDF ≥ 1.5, z. B. Word-Standardexport). Solche Dateien
  werden beim Hochladen abgelehnt – in Word „PDF/A-kompatibel“ aktivieren oder als PDF 1.4
  speichern.

## 7f. Zusatzprotokolle

> **Umgesetzt am 26.12.2026.** Ohne hinterlegte Vorlage ist im Bericht nichts davon zu sehen.

**Ziel:** Aus einem abgeschlossenen Einsatz- oder Übungsbericht ein vorhandenes PDF-Formular
ausfüllen (Beispiel: „Protokoll zum DEFI-Einsatz“ des Ärztlichen Leiters Rettungsdienst). Bekannte
Angaben kommen aus dem Bericht, fehlende werden beim Ausfüllen abgefragt.

### Entschieden

| Thema | Entscheidung |
|---|---|
| Name | „Zusatzprotokolle“; Knopf im Bericht „Protokoll erstellen“. Nur „Protokolle“ geht nicht, so heißt in den Einstellungen schon der Bereich der Systemprotokolle |
| Ergebnis | Das **Original-PDF wird ausgefüllt**, nicht nachgebaut. Es darf nicht auffallen, dass EÜDOK es erzeugt hat |
| Ausfüllen | Eigene Seite mit Live-Vorschau, kein Pop-up (am Handy zu eng) |
| Bericht | Bleibt unverändert; Änderungen gelten nur für das Protokoll |
| Weitergabe | Download und Mail **per Knopf**, nie automatisch. Empfänger je Vorlage hinterlegt, vor dem Senden änderbar |
| Recht | Eigenes Recht „Zusatzprotokolle“ für Erstellen und Ansehen, je Zugang einzeln vergeben; Admins immer |
| Korrektur | Angaben werden wieder geladen, Speichern erzeugt eine **neue Fassung**; alte bleiben erhalten |
| Unterschrift | Vorerst keine |

### Bedienung

1. **Bericht** (nur abgeschlossen): Knopf „Protokoll erstellen“ neben „Einsatzbestätigungen“ öffnet
   die Auswahl der Vorlagen, die für diese Berichtsart freigegeben sind.
2. **Ausfüllen:** Kopf mit Rücksprung zum Bericht, Name der Vorlage, Thema und Zeitraum.
   - Karte „Bitte ergänzen“ zuerst, mit Zähler („6 offen“ / „vollständig“); Pflichtfelder mit Stern.
   - Karte „Aus dem Bericht übernommen“ darunter; alles änderbar.
   - Eingaben je Art: Text, mehrzeilig, Datum, Uhrzeit; Auswahl als Chips (erneutes Antippen hebt auf).
   - PC und Tablet: Vorschau rechts, bleibt beim Scrollen stehen und füllt sich live. Offene
     Pflichtfelder sind orange umrandet, das aktive Feld in Teal. Klick auf ein Feld springt zur Eingabe.
   - Handy: feste Leiste unten mit „Vorschau“ (öffnet die PDF-Ansicht) und „Protokoll erstellen“.
   - Fehlen Pflichtangaben: Meldung mit Anzahl, Felder rot markiert, Sprung zum ersten Feld.
3. **Fertig:** zurück im Bericht mit Erfolgsmeldung. Karte „Zusatzprotokolle (n)“ listet jede Fassung
   mit Zeit, Ersteller und Versandstatus. Neueste Fassung: „PDF“, „Senden“, „Korrigieren“; ältere nur „PDF“.
4. **Senden:** Dialog mit Empfänger, Betreff und Anhangname, dazu der Hinweis auf Gesundheitsangaben.

### Einstellungen → Zusatzprotokolle

Bereich unter „Versand & Anbindung“, nach „Einsatzbestätigung“; mehrere Vorlagen möglich.

- **Je Vorlage:** Bezeichnung, verfügbar bei (Einsätzen / Übungen / beidem), Empfänger; PDF austauschen,
  entfernen; Anzeige von Dateiname, Seitenzahl und Anzahl erkannter Felder.
- **Ausgefüllte Felder fest ins PDF übernehmen** (Schalter je Vorlage mit Formularfeldern, Vorgabe aus):
  siehe „Feldarten im PDF“.
- **Felder zuordnen:** links die Feldliste, rechts die Vorlage. Das gewählte Feld wird auf der Vorlage
  umrandet, Klick auf der Vorlage wählt die Zeile. Am Handy steht die Vorlage über der Liste.
- **Je Feld:** *Bezeichnung* (die Namen im PDF sind oft unbrauchbar, z. B. „Text2“) · *Art* (Text,
  Mehrzeilig, Datum, Uhrzeit, Auswahl) · *Inhalt* (Wert aus dem Bericht, fester Text, beim Ausfüllen,
  leer lassen) · *Pflicht*.
- Ankreuzkästchen einer Zeile schlägt EÜDOK als **eine Auswahl** vor; die Gruppen im PDF selbst sind
  dafür nicht verlässlich. Die Beschriftung der Möglichkeiten wird von Hand eingetragen.

### Beispiel Defi-Protokoll (1 Seite, 28 Felder: 14 Text, 14 Kästchen)

| Inhalt | Felder |
|---|---|
| Aus dem Bericht | Einsatzdatum, Einsatzende |
| Aus dem Bericht, bitte prüfen | Alarmierung (aus „Beginn“), Einsatzort und Einsatzstraße (aus „Ort“ aufgeteilt), Ausrücken, Feuerwehr am Einsatzort und Einsatzklar (falls Zeiten vorhanden), Kurzbeschreibung (aus den Maßnahmen) |
| Fester Text | Kontaktdaten der Feuerwehr |
| Beim Ausfüllen, Pflicht (Vorschlag) | Einsatzschlagwort, Laienreanimation, Erstdiagnose AED, ersteintreffendes Rettungsmittel |
| Beim Ausfüllen, freiwillig | Bemerkungen / Fragen an den ÄLRD |
| Leer lassen | Eintreffzeit erstes Rettungsmittel, Patientennummer, Zielklinik („Wird vom ÄLRD eruiert!“) |

### Feldarten im PDF

- **Zeichenbegrenzung:** steht beim Ausfüllen am Feld; zu lange Eingaben werden mit Meldung abgewiesen, nie gekürzt.
  Datum und Uhrzeit verlieren bei Platzmangel nur die Trennzeichen (TTMMJJJJ, HHMM).
- **Ein Zeichen je Kasten:** Zeichen werden wie im Original einzeln in die Kästen gesetzt.
- **Dropdowns und Listenfelder:** als Auswahl mit den Werten aus dem PDF, bis 8 Werte als Kacheln. Auch Werte aus
  dem Bericht sind möglich, sofern sie genau so in der Liste stehen; sonst bleibt das Feld offen. Es gilt immer
  genau ein Wert. Dropdowns mit freier Eingabe sind Textfelder.
- Unterschriftsfelder und Druckknöpfe bleiben unberührt.
- **Fest übernehmen** (je Vorlage): Was EÜDOK ausgefüllt hat, wird in den Seiteninhalt gezeichnet und als Feld
  entfernt. Eine beantwortete Auswahl entfällt ganz, ein Optionsfeld immer als Ganzes. Leere Felder bleiben
  ausfüllbar und ohne Schreibschutz. Überschriebene Altwerte der Vorlage bleiben auch hier in der Datei auslesbar.

### Ort, Straße und Statuszeiten

- **Ort und Straße:** Quellen „Bericht: Ort ohne Straße“ und „Bericht: Straße“ teilen das Berichtsfeld „Ort“
  erst im Protokoll auf. Nur eindeutige Fälle (Teil mit Postleitzahl = Ort; Straße an Hausnummer oder Endung
  erkannt), sonst steht alles im Ort und die Straße bleibt offen.
- **Statuszeiten aus Divera:** Bei der Alarmübernahme und über den Uhr-Knopf merkt sich EÜDOK je Fahrzeug
  `status_times` mit `departed` (Status 3), `arrived` (erster Status 4) und `clear` (letzter Status 1 danach).
  Sie erscheinen bewusst **nirgends** im Bericht, Formular, PDF oder in Auswertungen und sind dort nicht
  änderbar; nur der JSON-Download enthält sie.
- **Quellen in der Zuordnung:** „Divera: Einsatzbereit über Funk“ (Status 1), „Divera: Einsatzbereit auf Wache“
  (Status 2, aus „Eingerückt“ im Bericht), „Divera: Einsatz übernommen“ (Status 3), „Divera: Ankunft am
  Einsatzort“ (Status 4).
- **Weitere Quellen:** Berichtsart, Einsatzdauer, Alarmierung durch, Anzahl und Namen des Personals, Fahrzeuge,
  Geräte, Name der Feuerwehr, heutiges Datum, „Ausgefüllt von“ (angemeldeter Benutzer) und jedes Zusatzfeld des
  Berichts („Feld: …“). Listen stehen in mehrzeiligen Feldern untereinander, sonst mit Semikolon getrennt.
- **Plausibel:** Zeiten außerhalb von Beginn/Ende oder in falscher Folge fallen still weg, geprüft beim
  Abruf und noch einmal beim Erstellen des Protokolls.
- **Mehrere Fahrzeuge:** frühestes Ausrücken, früheste Ankunft, letztes „einsatzklar“ und Einrücken. Fehlt die
  Zeit bei einem beteiligten Fahrzeug, bleibt das Feld offen. Von Hand eingetragenes „Ausgerückt“ und „Eingerückt“ hat Vorrang.
- Was sich nicht ermitteln lässt, steht beim Ausfüllen unter „Bitte ergänzen“.

### Technik: Original-PDF ausfüllen

Am Defi-Formular mit PHP und den vorhandenen Bibliotheken erprobt (26.12.2026):

- **Inkrementelles Update:** Die Bytes des Originals bleiben unverändert, angehängt werden nur geänderte
  Formularfelder samt Querverweistabelle. Lesen der Objekte mit dem FPDI-Parser, keine neue Bibliothek.
- **Text:** Wert (`/V`) und eigene Darstellung (`/AP`) in der Schrift, die das Formular vorgibt
  (dort Helvetica). 12 pt, bei Platzmangel schrittweise bis 6 pt; mehrzeilig mit Umbruch.
  Hintergrund und Rahmen eines Felds (`/MK`) müssen mitgezeichnet werden, sonst fehlen sie.
- **Kästchen:** nur auf den vorhandenen Ein-Zustand schalten (`/AS`, `/V`). Der Haken ist dann der des
  Originals und kann je nach Kästchen leicht anders aussehen.
- Ausgefüllte Felder werden schreibgeschützt (`/Ff`), außer mit „Fest übernehmen“ (dann entfallen sie).
- **Nicht über FPDI importieren:** Dabei gehen die Formularfelder verloren.
- **PDFs ohne Formularfelder:** Ausweichweg wie bei den Einsatzbestätigungen (Abschnitt 7e), Positionen
  in mm und Text auf die importierte Seite. Hier gibt es die Art „Auswahl“ nicht.
- **Einschränkung** wie in 7e: PDFs mit komprimierten Querverweisen/Objekt-Streams werden abgelehnt.
- **Vorlage muss leer sein:** Überschriebene Altwerte bleiben beim inkrementellen Update in der Datei
  auslesbar. Beim Hochladen warnt EÜDOK bei vorbelegten Feldern; sie stehen zunächst auf „Leer lassen“.
- **Schrift:** Standardschrift passend zur Vorgabe des Formulars (Helvetica, Times oder Courier), nicht
  dessen eigene eingebettete Schrift.
- **Zeichen:** Akzentbuchstaben außerhalb von Windows-1252 werden zum Grundbuchstaben (č → c). Andere
  fremde Zeichen und Text, der auch mit 6 pt nicht passt, werden mit Meldung am Feld abgelehnt.
- **Fassungen** zählen je Vorlage. PDF austauschen behält die Zuordnung gleichnamiger Felder.
- **Neue Vorlage:** verfügbar bei Einsätzen, Felder auf „Beim Ausfüllen“ ohne Pflicht. Zuordnung,
  Pflicht und Namen der Möglichkeiten werden von Hand gesetzt. Eine vorgeschlagene Auswahl lässt sich
  in einzelne Kästchen trennen, aber nicht mit einer anderen zusammenlegen; Reihenfolge wie im PDF.
- **Code:** `app/PdfForm.php` (Formular lesen und füllen), `app/Supplements.php` (Vorlagen, Werte,
  Fassungen, Versand), `public/supplements.php`; Selbsttest `tools/selftest-supplements.php`.

### Datenschutz

- Protokolle können Gesundheitsangaben enthalten. PDF **und** gespeicherte Eingaben (nötig für
  „Korrigieren“) liegen geschützt beim Bericht und sind nur mit dem Recht abrufbar.
- Eingaben gehören nicht in Systemprotokolle, Berichts-JSON oder den automatischen Mailversand.
- Vorlagen liegen nur in `data/templates/`, nie im Repo.
- Ablage in `data/reports/<Jahr>/<Berichtsdatei>_supplements/` (`log.json` und PDFs).
- Der **ZIP-Export enthält Zusatzprotokolle nicht**, weil ihn jeder Zugang herunterladen darf.

### Noch offen

- Rückmeldung des Kollegen zum Konzept-PDF
- Darf das Defi-Protokoll mit Gesundheitsangaben per normaler Mail verschickt werden?
- Welche Angaben sind im Defi-Protokoll wirklich Pflicht? Welche weiteren Formulare kommen dazu?
- Prüfung eines ausgefüllten PDFs in Adobe Reader (bisher nur zwei andere Anzeigeprogramme)

### Entwürfe (nur lokal, nicht im Repo)

- `design/EUEDOK-Konzept-Zusatzprotokolle.pdf` – Konzept mit Screenshots für die Kollegen
- `design/zusatzprotokolle/Entwurf-Zusatzprotokolle.html` – klickbarer Entwurf mit dem echten CSS
- `design/zusatzprotokolle/pdf-ausfuellen-probe.php` – Machbarkeitsprobe zum Ausfüllen des Originals

## 8. Ablage auf dem Server

```
euedok/
  public/                     Web-Root (in Plesk als Dokumentstamm eintragen,
                              dort heißt der Standard „httpdocs“) – nur Einstiegspunkte;
                              aufgerufen über sprechende Pfade (Abschnitt 8b)
    .htaccess                 HTTPS-Pflicht, Umschreiben der Pfade, Sperren
    index.php                 Login, Startseite, Übersicht, Aktionen
    report.php                Berichtsformular und -ansicht
    quick-entry.php           QR-Schnellerfassung (/q/<key>, /q)
    download.php              PDF/JSON/ZIP-Auslieferung (nur mit Berechtigung)
    settings.php              Einstellungsseite
    setup.php                 Einrichtungsassistent (nur beim ersten Aufruf)
    api.php                   Speichern/Abschließen aus dem Formular (JSON)
    manifest.php              Web-App-Manifest (/manifest.webmanifest, App-Name)
    assets/
      css/  js/  icons/
  app/                        Programmlogik (PHP) – nicht per Web erreichbar
  vendor/                     Bibliotheken (PDF, Mail)
  data/                       alle Daten und Einstellungen – nicht per Web erreichbar,
                              wird bei Updates nie überschrieben
    settings/                 von EÜDOK selbst geschrieben – bearbeitet wird nur über
                              die Einstellungsseite im Browser
      unit.json               Einheit: Name, Farben, Kopf/Fußzeile, Module, Nummernformat
      master-data.json        Personal, Geräte, Fahrzeuge, Alarmierungsquellen, Weitere Einheiten
      custom-fields.json      Berichts-, Personen- und Fahrzeugfelder
      users.json              Zugänge (Passwort-Hashes, Rechte)
      qr-access.json          QR-Zugänge (Schlüssel-Hash, PIN-Hash, aktiv)
      mail.json               Mailversand (SMTP-Passwort verschlüsselt)
      divera.json             Divera247 (API-Schlüssel verschlüsselt)
      confirmation.json       Einsatzbestätigung: CC, Mailtext, Vorlage, Feldpositionen
    keys/                     bei der Einrichtung erzeugter Verschlüsselungsschlüssel
                              (unbedingt behalten – ohne ihn sind SMTP-Passwort und
                              Divera-Schlüssel nicht mehr lesbar)
    auth/                     „angemeldet bleiben“-Tokens, Sperrzähler (Login, QR-PIN),
                              gemerkte QR-Geräte
    sessions/                 Sitzungen (alte werden automatisch entfernt)
    cache/                    Divera-Antworten (60 s) und letzte Listen als Puffer
    logs/
      <bereich>.log           app, auth, report, mail, pdf, divera, qr, update, error
                              (je max. 20 MB, 5 alte Dateien bleiben)
      settings-audit.log      Änderungsprotokoll der Einstellungen
      divera-raw/             Divera-Rohantworten bei Fehlern/Übernahmen (30 Tage)
    locks/                    Datei-Sperren für gleichzeitige Zugriffe
    mail-outbox/              nur lokal: Mails als Datei statt Versand (Entwicklung)
    updates/
      previous/               vorherige Programmversion (für „Zurück“)
      history.json            Verlauf der Updates
    maintenance.json          nur während eines Updates (wenige Sekunden)
    templates/
      einsatzbestaetigung.pdf Vorlage der Einsatzbestätigung (optional)
    branding/
      logo.png                (ab Release)
    reports/
      index.json              Übersicht (jederzeit aus den Dateien neu aufbaubar)
      counters.json           laufende Nummern je Berichtsart und Jahr
      2026/
        Einsatzbericht_E-2026-003.json
        Einsatzbericht_E-2026-003.pdf
        Uebungsbericht_U-2026-016.json
        Einsatzbestaetigung_E-2026-003_Muster_Max.pdf   (…_2.pdf bei erneutem Versand)
        Einsatzbestaetigung_E-2026-003.json             Versandprotokoll der Bestätigungen
```

Update über Einstellungen → Update (Abschnitt 8c); dabei werden nur `public/`, `app/` und
`vendor/` getauscht. `data/` wird nie überschrieben.

**Neustart des Produktivbetriebs (z. B. nach der Testphase):** In `data/` werden `reports/`,
`sessions/`, `auth/`, `logs/`, `cache/`, `locks/` und `updates/history.json` geleert;
`settings/`, `keys/`, `branding/` und `updates/previous/` bleiben. Die Berichtsnummern
beginnen danach wieder bei `…-001`.

## 8a. Namenskonvention

- **Technisch = Business-Englisch:** Ordner, Dateien, URLs/Routen, JSON-Schlüssel,
  IDs, Status- und Typwerte, Feld-IDs – kurz, sprechend, kleingeschrieben, Wörter mit
  Bindestrich (Dateien/Ordner/URLs) bzw. Unterstrich (JSON-Schlüssel/Feld-IDs).
- **Fachlich = Deutsch:** alles, was Menschen lesen – Oberfläche, Beschriftungen,
  Feldbezeichnungen (`label`), PDF-Inhalt, Mails, diese Dokumentation.
- **Begriffe:** Einsatz = `incident`, Übung = `exercise`, Bericht = `report`,
  Personal = `personnel`, Geräte = `equipment`, Fahrzeuge = `vehicles`,
  Alarmierung = `alert_source`, Weitere Einheiten = `other_units`, Einsatzleitung = `lead`, Zusatzfelder = `custom_fields`,
  Verlauf = `history`, Entwurf = `draft`, Abgeschlossen = `closed`,
  Divera-Termin = `event`, Schnellerfassung = `quick-entry`.
- **Einzige Ausnahme – Dateinamen der Berichte auf Deutsch**, weil sie per Mail
  verschickt und heruntergeladen werden: `<Berichtsart>bericht_<Berichtsnummer>`, z. B.
  `Einsatzbericht_E-2026-003.pdf` / `.json`, `Uebungsbericht_U-2026-016.pdf` / `.json`.
  Ohne Umlaute und Leerzeichen (Ü → Ue), damit jedes Mailprogramm sie sauber anzeigt.
  Die Bezeichnung kommt aus der Berichtsart, die Berichtsnummer (z. B. „E-2026-003“) aus
  dem einstellbaren Nummernformat der Einheit. Der Ordner bleibt englisch (`reports/`).

## 8b. Adressen (sprechende Pfade)

Seiten werden ohne `.php` aufgerufen. `public/.htaccess` schreibt die Pfade intern auf die
PHP-Dateien um; `tools/dev-router.php` bildet dieselben Regeln für den lokalen PHP-Server
nach. Im Code werden Links immer als Pfad erzeugt (`base_url('reports/…')`), nie mit Dateinamen.

| Pfad | Inhalt |
|---|---|
| `/` | Startseite (ohne Anmeldung: Login) |
| `/login` | Anmeldung; geschützte Seiten leiten hierher und nach der Anmeldung zurück |
| `/reports` | Übersicht (Filter als Parameter, z. B. `?year=2026&type=incident`) |
| `/reports/E-2026-003` | Bericht ansehen bzw. Entwurf bearbeiten |
| `/reports/E-2026-003/edit` | abgeschlossenen Bericht korrigieren |
| `/reports/E-2026-003/confirmations` | Einsatzbestätigungen versenden |
| `/reports/E-2026-003/confirmations/<Datei>.pdf` | versendete Bestätigung (nur Dateien aus dem Versandprotokoll) |
| `/reports/E-2026-003/pdf` · `/json` | Download |
| `/reports/2026.zip` · `/reports/all.zip` | ZIP-Export eines Jahres bzw. aller Berichte |
| `/analysis` · `/analysis/<name>` | Auswertungen (Abschnitt 6; Recht „Auswertungen ansehen“), `<name>`: `overview`, `personnel`, `vehicles`, `equipment`, `person`, `raw` |
| `/analysis/<name>.pdf` · `.xlsx` | Export mit den Filtern aus den Parametern |
| `/settings` · `/settings/<bereich>` | Einstellungen, z. B. `/settings/users`, `/settings/update` |
| `/setup` | Einrichtungsassistent (nur vor der Einrichtung) |
| `/q/<schlüssel>` · `/q` | QR-Schnellerfassung (Aufkleber-Link bzw. laufende QR-Sitzung) |
| `/actions/<aktion>` | Formular-Aktionen (login, logout, new, discard, resend) – nur POST |
| `/manifest.webmanifest` | Web-App-Manifest |

Unbekannte Pfade ergeben „404“. `api.php` bleibt als interne Schnittstelle des Formulars.

## 8c. Updates und Releases

**Release erstellen (Entwickler-PC)**
1. Version in `app/bootstrap.php` setzen und committen
2. `tools\build-release.ps1 -Version x.y.z`: exportiert den Stand aus Git, installiert
   die Bibliotheken ohne Entwicklungs-Pakete, entfernt nicht benötigte PDF-Schriften,
   prüft Syntax und erzeugt ein Test-PDF, baut `build\euedok-x.y.z.zip` und signiert es
   (`.zip.sig`, Ed25519), setzt den Tag `vx.y.z`
3. `main` und Tag pushen, GitHub-Release zum Tag anlegen und **beide Dateien** anhängen
   (`gh release create …`)

Der private Signaturschlüssel liegt nur auf dem Entwickler-PC
(`%USERPROFILE%\.euedok\release-signing.key`, erzeugt mit
`php tools/release-tool.php keygen`); EÜDOK kennt nur den öffentlichen Schlüssel. Geht der
private Schlüssel verloren, muss einmal per FTP aktualisiert und ein neuer Schlüssel
hinterlegt werden.

**Update installieren (Einstellungen → Update, Recht „Einstellungen ändern“)**
- Zeigt installierte Version, PHP-Version und Hinweise, falls ein Update nicht möglich
  wäre (fehlende PHP-Erweiterung, Ordner nicht beschreibbar).
- **„Jetzt nach Updates suchen“** fragt die GitHub-Releases ab – **nur auf Klick**, keine
  automatische Suche, keine Benachrichtigung.
- Installation mit Passwortbestätigung:
  1. ZIP und Signatur laden, **Signatur prüfen** – nur von uns signierte Pakete werden
     installiert (schützt auch, falls ein Admin- oder GitHub-Konto übernommen wird)
  2. Entpacken, Inhalt und Mindest-PHP-Version prüfen; Rechte wie beim FTP-Upload
     (Ordner 0755, Dateien 0644 – sonst antwortet der Webserver mit 403)
  3. Kurzer **Wartungsmodus** („Update läuft“) für die Sekunden des Tauschs
  4. `app/` und `vendor/` per Umbenennen tauschen, in `public/` nur den Inhalt (der
     Dokumentstamm bleibt bestehen, cPanel-Blöcke in `.htaccess` und fremde Dateien
     bleiben erhalten – außer eigenen PHP-Dateien direkt in `public/`, die wandern mit in
     die Sicherung und sind nach dem nächsten Update weg); der alte Stand wandert nach
     `data/updates/previous/`
  5. **Selbsttest** (Aufruf von `/login`); schlägt er fehl, wird automatisch die vorherige
     Version wiederhergestellt
  6. Eintrag im Update-Verlauf und Änderungsprotokoll, Mail an die Leitung
- **„Vorherige Version wiederherstellen“** tauscht aktuellen und vorherigen Stand (eine
  Generation).
- Notfall, falls die Seite gar nicht mehr startet: per FTP `app/`, `public/`, `vendor/`
  durch die aus `data/updates/previous/` ersetzen.

**Erstinstallation / Notfall per FTP:** `tools\deploy.ps1 -Version x.y.z` lädt
`public/`, `app/`, `vendor/` per FTPS (WinSCP) hoch; `data/` wird nie angefasst. Server,
Benutzer und Live-Adresse stehen nur lokal in `tools\deploy.local.psd1` (nicht im
Repository), das Passwort wird bei jedem Lauf abgefragt.

## 9. Datenformate (Entwurf)

### custom-fields.json (Auszug)

```json
{
  "report":  [],
  "person":  [
    { "id": "breathing_minutes", "label": "Atemschutz-Minuten", "type": "number", "unit": "min",
      "required": false, "show_total": true, "active": true }
  ],
  "vehicle": [
    { "id": "distance_km", "label": "Kilometer", "type": "number", "unit": "km",
      "required": false, "show_total": true, "active": true }
  ]
}
```

### master-data.json (Auszug)

```json
{
  "personnel": [
    { "id": "muster-m", "name": "Muster, Max", "lastname": "Muster", "firstname": "Max", "email": "", "active": true },
    { "id": "beispiel-e", "name": "Beispiel, Erika", "lastname": "Beispiel", "firstname": "Erika", "email": "erika@example.org", "active": true }
  ],
  "equipment": [
    { "id": "pump-1", "label": "Tauchpumpe 1", "active": true }
  ],
  "vehicles": [
    { "id": "trailer-1", "label": "Anhänger", "radio_call_sign": "",
      "license_plate": "LA-XX 456", "active": true }
  ],
  "alert_sources": [
    { "id": "ils", "label": "ILS Musterkreis" },
    { "id": "police", "label": "Polizei" }
  ],
  "other_units": [
    { "id": "police", "label": "Polizei" },
    { "id": "thw", "label": "THW" }
  ],
  "subject_groups": [
    { "id": "brand", "label": "Brand", "keywords": "Brand, Rauch", "active": true }
  ]
}
```

### Bericht (`reports/2026/Einsatzbericht_E-2026-003.json`)

```json
{
  "schema_version": 1,
  "report_number": "E-2026-003",
  "type": { "id": "incident", "label": "Einsatz" },
  "start": "2026-10-12T21:40",
  "end": "2026-10-13T01:15",
  "duration_min": 215,
  "location": "Musterstadt, Mühlbachauen",
  "subject": "Vermisste Person",
  "alert_source": { "id": "ils", "label": "ILS Musterkreis" },
  "other_units": [
    { "id": "police", "label": "Polizei" },
    { "id": null, "label": "Tierarzt" }
  ],
  "narrative": "…",
  "defects": "",
  "equipment": [
    { "id": "pump-1", "label": "Tauchpumpe 1" },
    { "id": "generator", "label": "Stromerzeuger" }
  ],
  "personnel": [
    { "id": "muster-m", "name": "Muster, Max", "fields": { "breathing_minutes": null } },
    { "id": "beispiel-e", "name": "Beispiel, Erika", "fields": { "breathing_minutes": 85 },
      "from": "2026-10-12T23:30" },
    { "id": "div-48211", "name": "Probe, Paul", "divera_id": 48211,
      "fields": { "breathing_minutes": 42 } }
  ],
  "lead": "muster-m",
  "vehicles": [
    { "id": "div-veh-311", "label": "MTW", "source": "divera",
      "fields": { "distance_km": 37 } },
    { "id": "trailer-1", "label": "Anhänger", "source": "local",
      "fields": { "distance_km": null } }
  ],
  "divera": { "type": "alarm", "id": 9912345, "title": "Vermisste Person",
              "text": "…", "imported_at": "2026-10-12T21:44:10" },
  "field_definitions": {
    "breathing_minutes": { "label": "Atemschutz-Minuten", "unit": "min" },
    "distance_km":    { "label": "Kilometer", "unit": "km" }
  },
  "custom_fields": {},
  "status": "closed",
  "history": [
    { "action": "created", "by": "mmuster", "at": "2026-10-13T08:12:00" },
    { "action": "closed",  "by": "mmuster", "at": "2026-10-13T08:30:00" },
    { "action": "mail_sent", "to": ["leitung@example.org"], "success": true,
      "at": "2026-10-13T08:30:04" }
  ]
}
```

**Abweichende Zeit pro Person** (optional, Modul „Abweichende Zeiten pro Person“): `from`
(gekommen) und/oder `to` (gegangen) im Personeneintrag, Format wie `start`/`end` (`YYYY-MM-DDTHH:MM`).
Fehlt ein Wert, gilt Beginn bzw. Ende des Berichts; ohne Abweichung gibt es keine Schlüssel. Der Server
verwirft falsche Formate und ungültige Daten; bewusst gesetzte Werte bleiben auch dann erhalten, wenn sie gleich Beginn/Ende sind (z. B. „Jetzt“ in der Startminute); beim Abschließen muss `from` < `to` gelten und
beides in [Beginn, Ende] liegen (sonst Fehler „ptime“). Eingabe im Formular nur als Uhrzeit: das Datum
ist der Tag, an dem die Uhrzeit in [Beginn, Ende] liegt (ohne Ende: Beginn + 1 Tag). Dauert der Bericht
über 24 h oder passt die Uhrzeit auf mehrere Tage, erscheint zusätzlich eine Tagesauswahl. Ist das Modul
aus, bleiben gespeicherte Zeiten erhalten und stehen weiter im PDF.
UI: Auswahl-Chips bleiben reine An/Aus-Schalter (nur ein Uhr-Punkt als Overlay bei abweichender Zeit); Zeit-Knopf und Zeitzeile (immer sichtbar, unter dem Namen) stehen an der Person unter „Eingesetzt“, eine Warnung bei Fehler darunter; im Dialog setzt „Jetzt“ die echte aktuelle Zeit samt Datum.

**Am Gerätehaus verblieben** (optional, Modul `at_station`, nur bei Einsätzen): Haus-Knopf an der eingesetzten Person.
`at_station` im Personeneintrag hält die gewerteten Minuten fest; daraus setzt der Server `to` = Beginn + Minuten, höchstens
Ende. Ändern sich Beginn oder Ende, wird neu gerechnet; eine geänderte Einstellung wirkt nur auf neue Markierungen.
Markieren ersetzt eine abweichende Zeit durch die Pauschale; Zurücknehmen holt sie wieder (nur bis zum Neuladen).
`at_station: 0` = markiert, Zeit danach über „Zeit“ selbst eingetragen. Im PDF steht vor der Zeit ein kleines
Haus, bei jeder anderen abweichenden Zeit (auch bei Fahrzeugen) eine Uhr. Auswertungen und Einsatzbestätigungen nutzen die
abweichende Zeit ohne eigene Kennzeichnung. Personenfelder bleiben im Formular ausgegraut stehen, damit die Karte
beim Antippen gleich hoch bleibt und kein Knopf verrutscht; sie werden leer gespeichert und sind nicht Pflicht; die Person kann nicht
Einheitsführer sein und erfüllt die Pflichtangabe „mindestens eine Person“ nicht.


- IDs **und** Bezeichnungen (`label`) werden gespeichert, damit Berichte auch nach
  Änderungen an den Stammdaten korrekt lesbar und auswertbar bleiben.
- Frei eingegebene Alarmierung: `{ "id": null, "label": "Bergwacht Musterstadt" }`
- Weitere Einheiten: freie Eingabe mit `"id": null`; die gespeicherte `label` bleibt auch nach Umbenennen in den
  Einstellungen; `other_units` fehlt, wenn das Modul nie genutzt wurde, und bei Übungen
- Personal aus Divera247: ID `div-<Divera-Benutzer-ID>` plus `divera_id`; Fahrzeuge aus
  Divera entsprechend `div-veh-<ID>` mit `"source": "divera"`, eigene mit `"source": "local"`
- Feldwerte stehen je Person/Fahrzeug unter `fields`; `field_definitions` hält Bezeichnung
  und Einheit fest, damit der Bericht auch nach Änderungen an den Feldern lesbar bleibt
- `divera.type` ist bei Einsätzen `"alarm"`, bei Übungen `"event"` (Divera-Termin)
- `type.id`: `"incident"` (Einsatz) oder `"exercise"` (Übung); `status`: `"draft"` oder `"closed"`
- `vehicles` und `divera` fehlen, wenn das Modul bzw. die Anbindung nicht genutzt wird
- Über QR erstellt: `history`-Einträge tragen `"by": "qr-mtw", "source": "qr:mtw"` und
  zusätzlich `"created_by": "muster-m"` (gewählte Person)
- `schema_version` erlaubt spätere Format-Erweiterungen.

## 10. Sicherheit / Datenschutz

- Nur HTTPS, Login-Pflicht für alles inkl. PDF-Download – **einzige Ausnahme:**
  QR-Schnellerfassung, die nur das Erstellen eines neuen Berichts erlaubt (7b),
  optional zusätzlich mit PIN abgesichert
- Daten außerhalb des Web-Roots, zusätzlich `.htaccess`-Sperre als Rückfallebene;
  EÜDOK startet nicht, wenn der Dokumentstamm fälschlich auf den Projektordner zeigt
- Angemeldet bleiben auf dem eigenen Gerät (Standard 30 Tage), damit am Einsatzort kein
  Passwort getippt werden muss; Abmelden jederzeit möglich. Das Token wird bei jeder
  Nutzung ausgetauscht (altes gilt nur noch 60 Sekunden)
- **Anmeldung:** 5 Fehlversuche je Benutzername → 15 Minuten Sperre; 20 Fehlversuche je
  IP-Adresse (über alle Namen) → 15 Minuten Sperre. Zähler werden vor der Passwortprüfung
  atomar erhöht (keine Umgehung durch parallele Anfragen); gleiche Antwortzeit für bekannte
  und unbekannte Benutzernamen
- Nach einer Passwortänderung enden alle älteren Sitzungen und „angemeldet bleiben“-Tokens;
  Deaktivieren eines Zugangs beendet alle seine Anmeldungen
- Weiterleitung nach der Anmeldung nur auf eigene Seiten (kein Umleiten auf fremde Adressen)
- **QR-PIN:** 10 falsche PINs innerhalb einer Stunde sperren den QR-Zugang 1 Stunde
  komplett (Abschnitt 7b); höchstens 5 abgeschlossene Berichte je Stunde und QR-Zugang
- Sicherheits-Header (u. a. Content-Security-Policy ohne Inline-Skripte, HSTS), CSRF-Token
  für jede Aktion, Sitzungsdateien im geschützten `data/sessions/`
- Updates nur als signierte Pakete, Installation mit Passwortbestätigung (Abschnitt 8c)
- Protokolle enthalten nie Passwörter, PINs oder Schlüssel
- Schreiben mit Datei-Sperre (zwei gleichzeitige Bearbeiter überschreiben sich nicht)
- Backup: ZIP-Export aller Berichte per Klick; zusätzlich liegt durch den Mailversand
  jeder Bericht automatisch ein zweites Mal im Empfänger-Postfach
- Alle Einstellungen nur über die Einstellungsseite (Recht „Einstellungen ändern“);
  jede Änderung wird protokolliert (wer, wann, was)
- SMTP-Passwort und Divera-API-Schlüssel werden im Browser eingegeben, serverseitig
  verschlüsselt gespeichert und nie wieder im Klartext angezeigt
- Divera-Abruf nur serverseitig und nur lesend; der Schlüssel erscheint nie im Browser,
  in Mails oder im JSON
- Hinweis: Mails werden zwischen den Servern per TLS übertragen, liegen aber im
  Postfach unverschlüsselt – Empfänger sollten dienstliche Postfächer sein

## 11. Ausbaustufen

**Stufe 1 – erste nutzbare Version** (umgesetzt, produktiv seit 17.10.2026)
Login · Startseite · Formular (mobil optimiert) · JSON + PDF · automatischer
Mailversand · **QR-Schnellerfassung** inkl. Verwaltung und Druckvorlage ·
**Fahrzeug-Modul** · **Divera247: Einsatz- und Übungsdaten, Personal und Fahrzeuge live** ·
Übersicht · ZIP-Export · Zusatzfelder (Berichts-, Personen-, Fahrzeugfelder) ·
**Einstellungsseite im Browser für alle Einstellungen** (Einheit, Berichtsarten,
Pflichtfelder, Module, Zusatzfelder, Personal, Geräte, Fahrzeuge, Alarmierung, Weitere Einheiten,
Mailversand, Divera247, Zugänge, QR-Zugänge) · **Einrichtungsassistent**
(startet komplett leer, ohne Preset und ohne Demodaten)

**Nachgezogen nach Stufe 1 (Versionen 1.1 – 1.4)**
PDF-Formular-Layout mit Einheitsführer · Fußzeilen-Editor · Entwürfe löschen ·
automatischer Einheitsführer · Fahrzeugquelle EÜDOK/Divera · Protokolle mit
Protokollstufe und ZIP-Download · App-Name auf dem Startbildschirm · Sicherheits-Härtung
(Abschnitt 10) · **Update-Funktion über GitHub-Releases** · Darstellung je Berichtsart ·
E-Mail-Adresse als Benutzername · ruhige Geräteauswahl am Handy · **sprechende Pfade
ohne `.php`**

**Stufe 2 – Release für andere Einheiten**
Logo-Upload · Beispiel-Startwerte „Feuerwehr“ im Einrichtungsassistenten ·
Einstellungen sichern / auf eine andere Installation übertragen (Export/Import) ·
Installationsanleitung (Quellcode und Releases sind bereits öffentlich)

**Stufe 3 – optional**
Anhänge (Fotos, Flug-Logs) · Import alter Berichte · Ablage der PDFs in Nextcloud
(WebDAV) · Standort per GPS übernehmen

## 12. Offene Punkte

- **Auswertungen** (Abschnitt 6): umgesetzt; Rückmeldung der Kollegen abwarten
- **Zusatzprotokolle** (Abschnitt 7f): umgesetzt; offene Fragen dort

**Später nachzureichen:**
- Logo (zum Release, Stufe 2)
- Selbst hinterlegte Fahrzeuge, die nicht in Divera sind (falls es welche gibt)

Erledigt: Divera247-Schlüssel, Personal und Fahrzeuge aus Divera247.

**Arbeitsweise:** lokal entwickeln und testen (XAMPP, `php -S localhost:8080 -t public
tools/dev-router.php`), Commits und Releases nur auf ausdrückliche Anweisung.
