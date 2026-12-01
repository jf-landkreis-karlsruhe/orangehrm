# Spec: Nicht benötigte Felder im Personenprofil ausblenden

- **Status:** Entwurf <!-- Entwurf | Freigegeben | Umgesetzt -->
- **Datum:** 2026-12-01
- **Bezug:** `docs/KONZEPT.md` (K4 „Daten pro Person“, K11 „Übersicht: Konfiguration vs.
  Code“ → „Einzelfelder ausblenden“), `docs/specs/2026-11-29-grundkonfiguration/spec.md`
  (Nicht-Ziel „Unpassende Einzelfelder ausblenden“, AC-UE)

## Ziel / Problem

Die Grundkonfiguration blendet ganze Module und Reiter aus. In den verbliebenen Reitern des
Personenprofils stehen aber noch HR-Felder, die das Personenregister nicht erfasst
(Personalbogen, `docs/VISION.md` Abschnitt 6). Beispiele sind „Jahre Erfahrung“ bei
Ehrungen sowie Nationalität und Familienstand. Sie verwirren beim Ausfüllen und laden dazu
ein, Daten zu erfassen, die wir nicht brauchen.

Diese Spec blendet die Felder **nur in der Oberfläche** aus. Dafür werden die
Vue-Komponenten im Fork fest geändert, ohne neuen Konfigurationsschalter. Außerdem heißt
„Bildungsgrad“ künftig „Lehrgang“, und „Institut“ bekommt eine passende Beschriftung, weil
dort der Freitext für „Sonstiger Lehrgang“ steht.

## User Stories

- Als Funktionsträger möchte ich im Personenprofil nur die Felder des Personalbogens sehen,
  damit ich nicht rätseln muss, was in „Jahre Erfahrung“ oder „Familienstand“ gehört.
- Als Schriftführung möchte ich, dass keine unnötigen persönlichen Daten (Nationalität,
  Familienstand, Geschlecht, Führerschein) erfasst werden (Datensparsamkeit).
- Als Funktionsträger möchte ich bei Lehrgängen „Lehrgang“ statt „Bildungsgrad“ lesen und
  wissen, wo der Name eines sonstigen Lehrgangs hingehört.

## Umsetzungsansatz (entschieden)

- **Fest im Vue-Code ausblenden.** Es gibt keine Erweiterung von PIM → Konfiguration →
  Optionale Felder und keine Backend- oder API-Änderung. Die Änderungen pro Datei klein
  halten (Template-Elemente bzw. Tabellenspalten entfernen oder per `v-if` abschalten),
  damit Upstream-Merges wenig Konflikte erzeugen.
- **Die Formular-Modelle bleiben vollständig.** Ausgeblendete Felder bleiben im
  Datenmodell der Komponente und werden beim Speichern so übertragen wie bisher. Ein
  vorhandener Wert wird also weder geleert noch überschrieben.
- **Die Umbenennungen sind reine deutsche Übersetzungen.** Sie werden in die
  Übersetzungsdatei der noch nicht veröffentlichten Fork-Migration `5.9.0.1` aufgenommen
  (`installer/Migration/V5_9_0_1/translation/de.yaml`). Es gibt keine neue Migration und
  keine Versionsanhebung. Voraussetzung: `5.9.0.1` ist auf keinem zu erhaltenden System
  gelaufen (Stand heute: nur auf dem Branch `reconfigure-by-migration`, nicht auf `main`,
  ungetaggt). FALLS `5.9.0.1` vor der Umsetzung doch veröffentlicht wird, DANN gehören die
  Übersetzungen in eine neue Migration `5.9.0.2` nach den Regeln in `AGENTS.md`.

## Akzeptanzkriterien

Alle Kriterien gelten für **alle Rollen** (Admin, Vorgesetzte, ESS) und für jede
Oberflächensprache, sofern nicht anders angegeben.

### Persönliche Daten (`AC-PD`)

- **AC-PD1:** Im Reiter „Persönliche Daten“ des Personenprofils SOLLEN folgende Felder
  nicht angezeigt werden:
  - Nationalität (`general.nationality`)
  - Familienstand (`pim.marital_status`)
  - Geschlecht (`pim.gender`, Optionen männlich/weiblich)
  - Führerscheinnummer (`pim.driver_license_number`)
  - Ablaufdatum Führerschein (`pim.license_expiry_date`)
  - Andere ID (`pim.other_id`)
- **AC-PD2:** Vorname, zweiter Vorname, Nachname, Personalnummer (`general.employee_id`) und
  Geburtsdatum SOLLEN unverändert angezeigt und bearbeitbar bleiben. Die über „Optionale
  Felder“ gesteuerten Felder (Spitzname, Wehrdienst, Raucher, SSN, SIN) SOLLEN sich
  weiterhin nach dieser Konfiguration richten.
- **AC-PD3:** WENN eine Person bereits Werte in den Feldern aus AC-PD1 hat (z. B. per
  Import oder API gesetzt) und jemand die persönlichen Daten in der Oberfläche speichert,
  DANN SOLLEN diese Werte unverändert erhalten bleiben (über die API prüfbar,
  `GET /api/v2/pim/employees/{empNumber}/personal-details`).
- **AC-PD4:** Das Layout SOLL ohne leere Lücken bleiben: Keine leeren Grid-Zellen und keine
  verwaisten Trennlinien an den Stellen der entfernten Felder.

### Ehrungen (Fertigkeiten) (`AC-EH`)

- **AC-EH1:** Im Dialog „Hinzufügen“ und „Bearbeiten“ einer Ehrung SOLL das Feld „Jahre
  Erfahrung“ (`pim.years_of_experience`) nicht angezeigt werden. Ehrung (Auswahl) und
  Kommentar bleiben.
- **AC-EH2:** In der Liste der Ehrungen im Reiter „Qualifikationen“ SOLL die Spalte „Jahre
  Erfahrung“ nicht angezeigt werden.
- **AC-EH3:** Ein vorhandener Wert für Jahre Erfahrung SOLL beim Bearbeiten erhalten
  bleiben. Neue Einträge werden ohne Wert gespeichert, wie bisher bei leerem Feld.

### Lehrgänge (Ausbildung) (`AC-LG`)

- **AC-LG1:** Im Dialog „Hinzufügen“ und „Bearbeiten“ eines Lehrgangs SOLLEN die Felder
  „Fachrichtung“ (`pim.major_specialization`) und „Note/GPA“ (`pim.gpa_score`) nicht
  angezeigt werden. Lehrgang (Auswahl), Institut, Jahr, Beginn und Ende bleiben.
- **AC-LG2:** In der Liste der Lehrgänge SOLL die Spalte „Note/GPA“ nicht angezeigt werden.
  Die Spalten Lehrgang und Jahr bleiben.
- **AC-LG3:** Vorhandene Werte für Fachrichtung und Note SOLLEN beim Bearbeiten erhalten
  bleiben.

### Sprachen (`AC-SP`)

- **AC-SP1:** Im Reiter „Qualifikationen“ SOLL der Abschnitt „Sprachen“ vollständig nicht
  angezeigt werden: Überschrift, Hinzufügen-Schaltfläche und Liste. Die übrigen Abschnitte
  (Tätigkeiten, Lehrgänge, Ehrungen, Nachweise, Anhänge, benutzerdefinierte Felder) bleiben
  unverändert.
- **Hinweis:** Das Leserecht auf die Datengruppe `qualification_languages` zu entziehen,
  reicht nicht, weil `EmployeeLanguages.vue` es nicht auswertet. Deshalb wird der
  Abschnitt im Code ausgeblendet. Rechte und API bleiben unverändert.

### Beschriftungen (`AC-BS`)

- **AC-BS1:** Die deutsche Übersetzung von `general.level` (bisher „Bildungsgrad“) SOLL
  „Lehrgang“ lauten. Sie erscheint damit im PIM-Lehrgangsdialog (Hinzufügen und
  Bearbeiten), als Spaltenkopf der PIM-Lehrgangsliste und in Admin → Qualifikationen →
  Ausbildung (Liste und Dialoge). Andere Stellen verwenden den Schlüssel nicht.
- **AC-BS2:** Die deutsche Übersetzung von `pim.institute` (bisher „Institut“) SOLL
  „Bezeichnung (bei Sonstiger Lehrgang)“ lauten. Der Schlüssel wird nur im
  PIM-Lehrgangsdialog verwendet.
- **AC-BS3:** Beide Einträge SOLLEN in `installer/Migration/V5_9_0_1/translation/de.yaml`
  stehen und wie die übrigen Einträge dort per Upsert vorhandene deutsche Übersetzungen
  überschreiben (AC-UE3 der Grundkonfiguration). Der Übersetzungs-Cache wird wie bisher
  verworfen (AC-UE4). Andere Sprachen SOLLEN unverändert bleiben.
- **AC-BS4:** Ein erneuter Lauf SOLL keine doppelten Übersetzungen erzeugen (AC-UE6 gilt
  weiter).

### Qualität (`AC-Q`)

- **AC-Q1:** `make lint-js` und `make test-js` SOLLEN fehlerfrei durchlaufen.
- **AC-Q2:** `make test-php` SOLL fehlerfrei durchlaufen, insbesondere
  `src/plugins/orangehrmCorePlugin/test/Migration/V5_9_0_1/MigrationTranslationTest.php`.
  FALLS dieser Test die Einträge oder ihre Anzahl explizit prüft, DANN SOLL er um die
  beiden neuen Einträge ergänzt werden.

## Nicht-Ziele

- Änderungen an Datenbank, Entities, REST-API, Backend-Validierung oder OpenAPI-Doku. Die
  Felder bleiben über die API les- und schreibbar.
- Vorhandene Werte löschen oder migrieren.
- Ein konfigurierbarer Schalter (z. B. Erweiterung von „Optionale Felder“).
- Ausnahmen für einzelne Rollen.
- Andere Stellen mit diesen Daten: PIM-Berichte (Anzeigefelder und Kriterien, z. B.
  Nationalität, Familienstand, Geschlecht, Sprachen, Fertigkeiten mit Jahren Erfahrung),
  Mitarbeiterliste und -suche, Verzeichnis, CSV-Datenimport, Admin-Stammlisten
  (Nationalitäten, Sprachen usw.), Mobil-App.
- Reiter „Kontaktdaten“ und „Stelle“: keine Änderung.
- Tätigkeiten (Berufserfahrung) und Nachweise (Lizenzen): keine Feldänderung.
- Weitere Umbenennungen über AC-BS1/AC-BS2 hinaus.

## Betroffene Teile des Codes

| Datei | Änderung |
|---|---|
| `src/client/src/orangehrmPimPlugin/pages/employee/EmployeePersonalDetails.vue` | Felder aus AC-PD1 nicht rendern, Grid/Trenner bereinigen, Modell unverändert |
| `src/client/src/orangehrmPimPlugin/components/SaveSkill.vue`, `EditSkill.vue` | Feld „Jahre Erfahrung“ nicht rendern |
| `src/client/src/orangehrmPimPlugin/components/EmployeeSkills.vue` | Spalte `yearsOfExperience` entfernen |
| `src/client/src/orangehrmPimPlugin/components/SaveEducation.vue`, `EditEducation.vue` | Fachrichtung und Note/GPA nicht rendern |
| `src/client/src/orangehrmPimPlugin/components/EmployeeEducation.vue` | Spalte `score` entfernen |
| `src/client/src/orangehrmPimPlugin/pages/employee/EmployeeQualifications.vue` | `<employee-languages>` nicht rendern |
| `installer/Migration/V5_9_0_1/translation/de.yaml` | `level` (group `general`) → „Lehrgang“, `institute` (group `pim`) → „Bezeichnung (bei Sonstiger Lehrgang)“ |
| `src/plugins/orangehrmCorePlugin/test/Migration/V5_9_0_1/MigrationTranslationTest.php` | nur falls nötig (AC-Q2) |

## Verifikation

1. **Automatisiert:** `make lint-js`, `make test-js`, `make test-php` (mindestens
   `ARGS="--filter MigrationTranslation"` und die Suite `Core`). Vor dem Push
   `make fix-php` bzw. `make fix-js`, falls PHP-Dateien angefasst wurden.
2. **Manuell in der laufenden App:** `make local-build && make local-reset && make
   local-up`, Sprache Deutsch einstellen und als Admin sowie als ESS-Benutzer prüfen:
   - Persönliche Daten: Felder aus AC-PD1 fehlen, Layout ohne Lücken (AC-PD1, AC-PD4).
   - Qualifikationen: Kein Abschnitt „Sprachen“ (AC-SP1). In der Ehrungsliste fehlt die
     Spalte „Jahre Erfahrung“, in der Lehrgangsliste die Spalte „Note“. Die Dialoge
     entsprechen AC-EH1 und AC-LG1.
   - Beschriftungen: „Lehrgang“ in PIM und in Admin → Qualifikationen → Ausbildung.
     „Bezeichnung (bei Sonstiger Lehrgang)“ im PIM-Lehrgangsdialog (AC-BS1, AC-BS2).
3. **Werterhalt (AC-PD3, AC-EH3, AC-LG3):** Per API Nationalität, Familienstand,
   Geschlecht, Führerscheinnummer, Andere ID, Jahre Erfahrung, Fachrichtung und Note
   setzen. Dann in der Oberfläche die jeweiligen Formulare speichern und per `GET`
   prüfen, dass die Werte unverändert sind.

## Offene Fragen

Keine.
