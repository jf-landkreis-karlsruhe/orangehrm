# Technisches Konzept: Personenregister auf OrangeHRM

- **Stand:** 2026-11-18
- **Status:** Entwurf (Vorschlag zur Abstimmung)
- **Bezug:** `docs/VISION.md`

Dieses Konzept bildet die Vision auf OrangeHRM 5.9 ab. Pro Thema steht, was **Konfiguration**
ist (Einstellungen in der Oberfläche oder Datenbankeinträge per Migration) und wo wir
**Code** brauchen. Für jede Codeänderung schreiben wir später eine eigene Spec unter
`docs/specs/`.

## 1. Grundbegriffe

| Vision | OrangeHRM | Anmerkung |
|---|---|---|
| Person | Mitarbeiter (Employee) | per Übersetzung „Person“ |
| Funktion (Gemeinde-Jugendwart, Abteilungsjugendwart, Arbeitskreisleiter, Mitarbeiter im Arbeitskreis, Kreisjugendwart, Schriftführung) | Stellenbezeichnung (Job Title) | genau eine pro Person: die Hauptfunktion |
| Gemeinde und Abteilung | Organisationseinheit (Subunit) im Baum | genau eine pro Person |
| Arbeitskreis/Fachgebiet | Organisationseinheit für reine AK-Mitarbeiter, sonst nur über „Berichtet an“ | siehe Abschnitt 2 |
| Login einer Funktion | Systembenutzer (User) | Benutzername = Funktions-E-Mail |
| Im Amt seit / Amt endet | Eintrittsdatum / Austritt (Termination) | |

## 2. Organisationsstruktur und Mehrfachrollen

**Organisationseinheiten** (Admin → Organisation → Struktur):

```
JF Landkreis Karlsruhe
├── Kreisebene
│   ├── Kreisjugendführung
│   ├── Arbeitskreis Wettbewerbe
│   └── Fachgebiet …
└── Gemeinden
    ├── Karlsbad
    │   ├── Abteilung Langensteinbach
    │   └── Abteilung Ittersbach
    └── …
```

**Zugehörigkeit zu einem Arbeitskreis über „Berichtet an“.** In OrangeHRM hat jede Person
nur eine Organisationseinheit. Die Rechte hängen aber an den „Berichtet an“-Beziehungen, und
davon darf eine Person beliebig viele haben. Deshalb:

- Die Organisationseinheit einer Person ist ihre **Heimat**: die Gemeinde bzw. Abteilung,
  bei reinen AK-Mitarbeitern der Arbeitskreis.
- Mitglied eines Arbeitskreises ist eine Person, wenn sie an dessen Leiter **berichtet**
  (Berichtsart „Arbeitskreis“).
- Abteilungsjugendwarte berichten an ihren Gemeinde-Jugendwart (Berichtsart „Gemeinde“).
- Eine Person mit mehreren Rollen hat entsprechend mehrere „Berichtet an“-Einträge, z. B.
  an ihren Gemeinde-Jugendwart und an einen Arbeitskreisleiter.

Die Berichtsarten (Admin → Konfiguration → Berichtsarten) ändern **keine** Rechte. Wir
nutzen sie nur, um die E-Mail-Verteiler zu unterscheiden (Abschnitt 7).

## 3. Rollen und Rechte

Das geht weitgehend mit den Bordmitteln von OrangeHRM:

| Rolle (Vision) | OrangeHRM | Konfiguration |
|---|---|---|
| Schriftführung, Kreisjugendwarte, ein festgelegter Arbeitskreisleiter | **Admin** | Benutzerrolle Admin am Funktions-Login; bleibt bei einem Amtswechsel erhalten |
| Gemeinde-Jugendwart, Arbeitskreisleiter | **ESS + Vorgesetzter** | Vorgesetzter wird man automatisch, sobald jemand an einen berichtet |
| Abteilungsjugendwart | **ESS** | Benutzerrolle ESS |
| Mitarbeiter im Arbeitskreis | kein Benutzer | nur Personendatensatz |

Was der Code dazu hergibt:

- **Vorgesetzte** dürfen bei ihren Untergebenen standardmäßig Persönliche Daten,
  Kontaktdaten, Qualifikationen, Mitgliedschaften und benutzerdefinierte Felder bearbeiten.
  Stelle, Gehalt und „Berichtet an“ dürfen sie nur lesen
  (`installer/Migration/V3_3_3/dbscript-2.sql`, Zeilen 1762 ff.). Das passt.
- Hat jemand **mehrere Rollen**, werden die Rechte vereinigt (`BasicUserRoleManager`).
  Ein Gemeinde-Jugendwart, der zugleich einen Arbeitskreis leitet, sieht beide Gruppen.
- **Indirekte Untergebene** zählen nicht mit, weil `include_supervisor_chain` den Wert
  `No` hat. So soll es bleiben.
- **Personen ohne Login** sind kein Problem: Es zählt nur, wer zugreift.

**Grenzen, die wir in Kauf nehmen oder später angehen:**

- Admin bedeutet **Vollzugriff einschließlich Systemkonfiguration**. Entschieden: Das
  bekommen Schriftführung, Kreisjugendwarte und ein festgelegter Arbeitskreisleiter. Eine
  Admin-Rolle ohne Konfigurationsrechte bräuchte eigenen Code und ist nicht geplant.
- Gemeinde-Jugendwart und Arbeitskreisleiter haben **dieselben Rechte**: Beide sind
  einfach „Vorgesetzte“. Laut Vision ist das gewollt.
- **Ehrungen trägt jeder selbst ein** (entschieden). Das ist die Grundeinstellung, weil
  Qualifikationen für ESS und Vorgesetzte bearbeitbar sind.
- **Nachweise** (Juleica, Führungszeugnis, Fortbildung sexualisierte Gewalt) liegen in
  einer eigenen Datengruppe (Lizenzen). Entschieden: **Nur Admins pflegen sie.** Per
  Migration entziehen wir ESS und Vorgesetzten das Anlege-, Änderungs- und Löschrecht auf
  diese Datengruppe und die zugehörige API. Lesen dürfen sie weiter. Das ist
  Konfiguration, kein Code.

## 4. Daten pro Person

| Personalbogen | OrangeHRM | Hinweis |
|---|---|---|
| Gemeinde/Stadt, Abteilung | Organisationseinheit | |
| Funktion | Stellenbezeichnung | |
| Im Amt seit | Eintrittsdatum (Stelle) | |
| Eintritt JF, Eintritt FF | benutzerdefinierte Felder (Persönliches) | Textfeld; OrangeHRM kennt keinen Datumstyp |
| Dienstgrad | benutzerdefiniertes Feld, Auswahlliste | |
| Name, Vorname, Geburtsdatum | Persönliche Daten | |
| Anschrift, Tel. privat, Handy | Kontaktdaten | |
| E-Mail | Kontaktdaten: Arbeits-E-Mail = Funktions-E-Mail, weitere E-Mail = privat | |
| Lehrgänge | Qualifikationen → **Ausbildung** | Stammliste: JF-Wart, GL Jugendarbeit 1/2, „Sonstiger Lehrgang“ (Name im Freitext) |
| Ehrungen (am, in) | Qualifikationen → **Fertigkeiten** | Stammliste: 8 Ehrungen; „am … in …“ im Kommentar, keine Datumsprüfung |
| Überörtliche Tätigkeiten (von–bis) | Qualifikationen → **Berufserfahrung** | „Arbeitgeber“ = Arbeitskreis, „Stelle“ = Tätigkeit, von–bis als Datum |
| Juleica, Führungszeugnis, Fortbildung sexualisierte Gewalt | Qualifikationen → **Lizenzen** | „gültig bis“ = Ablaufdatum, echtes Datum; Juleica-Nummer = Lizenznummer (max. 50 Zeichen) |
| Einwilligung liegt vor seit | benutzerdefiniertes Feld im Reiter **Stelle** | dort für ESS und Vorgesetzte nur lesbar, also nur von Admins setzbar |

Damit sind 4 der 10 möglichen benutzerdefinierten Felder belegt.

Bezeichnungen wie „Fertigkeiten“ → „Ehrungen“ ändern wir per Übersetzung (Abschnitt 8).
Felder, die nicht passen (z. B. „Jahre Erfahrung“ bei Fertigkeiten), bleiben sichtbar,
bis wir sie per Code ausblenden. Das hat niedrige Priorität.

## 5. Nicht benötigte Teile ausblenden

- **Module abschalten** (Admin → Konfiguration → Module): Urlaub, Zeit, Recruiting,
  Leistung, Spesen und Buzz. Eingeschaltet bleiben Verzeichnis, Wartung (brauchen wir zum
  Löschen) und Mobil (sonst sperrt OrangeHRM auch die Anmeldung über die Mobil-App).
- **Reiter im Personenprofil ausblenden:** Ein Reiter erscheint nur, wenn eine Rolle
  Leserecht auf seine Datengruppen hat (`PIMLeftMenuService::generateMenuItems`). Per
  Migration entziehen wir allen Rollen das Leserecht auf Notfallkontakte, Angehörige,
  Einwanderung, Gehalt, Steuerbefreiungen und Mitgliedschaften. Die Reiter verschwinden
  dann ohne Codeänderung.
- Die Rollenrechte liefern wir als **Fork-Migration** aus (z. B. `5.9.0.1`, siehe
  `AGENTS.md`), damit Test-, Live- und Produktionssystem gleich sind.

## 6. Funktions-Logins und Amtswechsel

**Login:** Der Keycloak-Login ordnet über den E-Mail-Claim zu. Er muss **exakt dem
OrangeHRM-Benutzernamen** entsprechen
(`orangehrmOpenidAuthenticationPlugin/Controller/OpenIdConnectRedirectController.php:102`).
Benutzer werden nicht automatisch angelegt. Also:

- Benutzername = Funktions-E-Mail, z. B. `jugendwart@karlsbad.…`.
- Ein Benutzer ist mit genau einer Person verknüpft. Die Verknüpfung lässt sich in
  Admin → Benutzer → Bearbeiten auf eine andere Person umstellen.

**Ablauf eines Amtswechsels** (Admin, ohne Code):

1. Neue Person aus dem Papier-Personalbogen anlegen (Eintrittsdatum = Amtsbeginn).
2. Funktions-Benutzer auf die neue Person umstellen.
3. „Berichtet an“ übertragen: Die neue Person berichtet an denselben Vorgesetzten. Ist sie
   selbst Vorgesetzte, übernimmt sie die Untergebenen der bisherigen Person.
4. Bisherige Person austreten lassen (Austrittsdatum = Amtsende, Grund „Amtswechsel“).
   Hat sie noch eine andere Funktion, tritt sie **nicht** aus. Wir entfernen dann nur die
   betroffene „Berichtet an“-Beziehung.

**Historie:** Ausgetretene Personen bleiben mit Name, Funktion, Organisationseinheit und
Eintritts- und Austrittsdatum erhalten. Sichtbar sind sie für Admins (PIM-Liste mit Filter
„Ehemalige“) und für ihren Vorgesetzten, solange die „Berichtet an“-Beziehung bestehen bleibt.
Das entspricht der Vision: Historie sieht, wer die Funktion bearbeiten darf.

Wenn sich die Schritte 2 bis 4 in der Praxis als fehleranfällig erweisen, bauen wir später
eine Aktion „Amtswechsel“ als eigene Spec.

**Name und Geburtsdatum sperren.** Ein Nachfolger soll mit dem Funktions-Login nicht
einfach die bisherige Person umschreiben können. In OrangeHRM gehören Vor-, Zweit- und
Nachname, Geburtsdatum und die übrigen persönlichen Angaben aber zu **einer** Datengruppe
(`personal_information`). Sie lassen sich per Rechtekonfiguration nur gemeinsam freigeben
oder sperren. Die Anschrift liegt in den Kontaktdaten und bleibt davon unberührt.
→ **Code nötig (kleine Spec):**

- **API:** `EmployeePersonalDetailAPI::update` lehnt eine Änderung von Vor-, Zweit- und
  Nachname sowie Geburtsdatum mit einem Validierungsfehler ab, wenn der Nutzer kein Admin
  ist. Unveränderte Werte werden akzeptiert, damit das Formular weiter speichern kann.
  Die Prüfung muss in der API liegen, weil die Rechteprüfung der API nicht zwischen sich
  selbst und anderen unterscheidet.
- **Oberfläche:** Im Reiter „Persönliche Daten“ sind diese Felder für Nicht-Admins
  schreibgeschützt.
- Das gilt für die eigene Person **und** für Untergebene. Auch ein Gemeinde-Jugendwart
  soll aus seinem Abteilungsjugendwart keine neue Person machen können.

## 7. Verzeichnis und E-Mail-Verteiler

**Verzeichnis** (Modul „Verzeichnis“): zeigt Name, Funktion, Organisationseinheit, Foto,
Arbeits-E-Mail und Telefon. Alle mit Login sehen es. → **Code nötig (kleine Spec):**

- Personen **ohne Systembenutzer** ausblenden, damit Mitarbeiter im Arbeitskreis nicht
  erscheinen. Das ist eine Bedingung in `EmployeeDirectoryDao` plus dieselbe Prüfung in
  `EmployeeDirectoryAPI::getOne`.
- Ehemalige Personen auch bei der Namenssuche ausblenden. Heute findet die Suche sie noch.

**E-Mail-Verteiler:** Berichte (Admin → PIM → Berichte) können Arbeits-E-Mail, Funktion
und Organisationseinheit ausgeben und nach Funktion bzw. Organisationseinheit filtern.
Für Admins reicht das für den Anfang („alle Jugendwarte“, „alle Personen im Arbeitskreis X“
als Heimat), allerdings **ohne CSV-Export**. Arbeitskreisleiter haben keinen Zugriff auf
Berichte. → **Code nötig (eigene Spec):** eine Seite „E-Mail-Verteiler“, die

- nur Personen zeigt, auf die der Nutzer ohnehin Zugriff hat (Admin: alle, Leiter: eigene
  Untergebene), womit die Rechte der Vision automatisch erfüllt sind;
- nach Funktion, Organisationseinheit und Berichtsart gruppiert;
- die Adressen zum Kopieren und als CSV anbietet.

## 8. Übersetzungen

- Deutsch wird mitgeliefert, aber nur etwa ein Drittel der Texte ist übersetzt. Der Rest
  erscheint auf Englisch.
- Texte lassen sich in Admin → Sprachpakete → Übersetzen einzeln anpassen oder als XLIFF
  importieren.
- Ausliefern wollen wir die Übersetzungen per **Fork-Migration**, z. B. Mitarbeiter →
  Person, Stellenbezeichnung → Funktion, Organisationseinheit → Gemeinde/Arbeitskreis,
  Fertigkeiten → Ehrungen, Lizenzen → Nachweise, Ausbildung → Lehrgänge,
  Berufserfahrung → Überörtliche Tätigkeiten, Eintrittsdatum → Im Amt seit.
- Der vorhandene `TranslationHelper` fügt nur fehlende Übersetzungen ein. Die Migration
  muss bestehende Übersetzungen deshalb selbst per `UPDATE` überschreiben und danach den
  Übersetzungs-Cache leeren. Das ist Code im Installer, aber unkritisch.

## 9. Fristenübersicht

- **Ohne Code:** ein Admin-Bericht mit Name, Funktion, Lizenztyp und Ablaufdatum, also
  alle Nachweise aller Personen. Der Bericht kann nicht nach Ablaufdatum filtern. Für den
  Anfang reicht das, sichtbar ist er nur für Admins.
- **Später (Spec):** eine gefilterte Ansicht „läuft in den nächsten N Monaten ab /
  abgelaufen“.

## 10. Löschen (DSGVO)

OrangeHRM bietet unter Wartung → **Daten löschen** eine vollständige Löschung an. Sie
**geht nur bei ausgetretenen Personen**, anonymisiert den Namen („Purged Employee“) und
löscht alle übrigen Daten samt Benutzer und „Berichtet an“. Nur Admins dürfen das, mit
erneuter Passworteingabe. Automatische Fristen gibt es nicht.

Die vollständige Löschung würde auch die Historie zerstören. Vorschlag in zwei Stufen:

1. **Auf Historie reduzieren.** Nach einer Frist ab Austritt (Vorschlag: 6 Monate)
   bleiben nur Name, Funktion, Organisationseinheit, Ein- und Austrittsdatum und die
   „Berichtet an“-Beziehung. Alles andere wird gelöscht: Kontaktdaten, Geburtsdatum,
   Lehrgänge, Ehrungen, Nachweise und benutzerdefinierte Felder.
   → **Code nötig (eigene Spec):** eine zweite Löschstrategie nach dem Muster der
   bestehenden (`orangehrmMaintenancePlugin/config/gdpr_purge_employee_strategy.yaml`).
   Sie wird per Konsolenbefehl ausgeführt, regelmäßig oder von Hand.
2. **Vollständig löschen** mit der Bordfunktion, z. B. bei Widerruf der Einwilligung oder
   nach einer zweiten Frist.

Die Fristen und ob das Ehrungen einschließt (Stichwort Chronik) klären wir mit der
oder dem Datenschutzverantwortlichen. → **Entscheidung nötig**

## 11. Übersicht: Konfiguration vs. Code

| Thema | Konfiguration | Code (Spec) |
|---|---|---|
| Struktur, Funktionen, Stammlisten, Felder | ✔ | |
| Rollen und Rechte | ✔ (inkl. Fork-Migration für Datengruppen) | |
| Module und Reiter ausblenden | ✔ | Einzelfelder ausblenden (optional) |
| Keycloak-Login pro Funktion | ✔ | |
| Amtswechsel | ✔ (Checkliste) | Assistent (optional, später) |
| Verzeichnis ohne AK-Mitarbeiter und Ehemalige | | ✔ klein |
| Name und Geburtsdatum nur für Admins änderbar | | ✔ klein |
| E-Mail-Verteiler mit CSV | Admin-Bericht als Notlösung | ✔ |
| Übersetzungen | ✔ Inhalt | ✔ Migration mit Überschreiben |
| Fristenübersicht | Admin-Bericht | Filter (später) |
| Löschen | Vollständig: ✔ | Reduktion auf Historie ✔ |

## 12. Vorgeschlagene Reihenfolge

1. Fork-Migration: Module, Datengruppen-Rechte, Stammlisten, benutzerdefinierte Felder,
   Übersetzungen.
2. Specs: Verzeichnis ohne Personen ohne Login; Name und Geburtsdatum sperren.
3. Testbetrieb mit einer Gemeinde und einem Arbeitskreis; Amtswechsel durchspielen.
4. Spec: E-Mail-Verteiler.
5. Spec: Reduktion auf Historie (nach Klärung mit dem Datenschutz).
6. Optional: Fristenfilter, Amtswechsel-Assistent, Felder ausblenden.

## 13. Offene Entscheidungen

- Fristen zur Reduktion und zum vollständigen Löschen (Datenschutz)?

Entschieden:

- Alle Funktionen mit Login, also auch Arbeitskreisleiter und Kreisjugendwarte, bekommen
  Funktions-Logins.
- Admin-Vollzugriff haben Schriftführung, Kreisjugendwarte und ein festgelegter
  Arbeitskreisleiter.
- Ehrungen pflegt jeder selbst. Nachweise (Juleica, Führungszeugnis, Fortbildung) pflegen
  nur Admins; alle anderen dürfen sie nur lesen.
