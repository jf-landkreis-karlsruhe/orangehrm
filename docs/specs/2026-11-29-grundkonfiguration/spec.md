# Spec: Grundkonfiguration des Personenregisters per Migration

- **Status:** Entwurf <!-- Entwurf | Freigegeben | Umgesetzt -->
- **Datum:** 2026-11-29
- **Bezug:** `docs/VISION.md` (V2, V6, V7, V9), `docs/KONZEPT.md` (K2–K5, K7, K8),
  `AGENTS.md` (Syncing with upstream)

## Ziel / Problem

Laut Konzept schneiden wir OrangeHRM vor allem über Konfiguration auf das Personenregister
zu: Module abschalten, Reiter ausblenden, Rechte anpassen, Stammlisten, Felder,
Berichtsarten und Übersetzungen. Über die Oberfläche eingestellt, liefen Test-, Live- und
Produktionssystem schnell auseinander, und jede Neuinstallation müsste von Hand nachgezogen
werden.

Diese Spec liefert die Grundkonfiguration deshalb als Fork-Migration aus. Nach einer
Neuinstallation oder nach `php installer/console upgrade:run` haben alle Systeme dieselbe
Grundkonfiguration. Danach dürfen Admins sie in der Oberfläche weiter anpassen; die
Migration läuft nicht erneut.

Beschrieben wird beobachtbares Verhalten über Oberfläche, API und Betrieb. Wo der Bezug
zum Code für die Prüfung nötig ist, ist er genannt.

## User Stories

- Als Betreiber möchte ich, dass Test-, Live- und Produktionssystem nach dem Upgrade
  dieselbe Grundkonfiguration haben, ohne dass ich sie von Hand einstelle.
- Als Funktionsträger möchte ich nur die Module und Reiter sehen, die das Personenregister
  braucht, nicht die eines HR-Systems.
- Als Schriftführung möchte ich, dass nur Admins die Nachweise (Juleica, Führungszeugnis,
  Fortbildung) pflegen, während alle ihre Ehrungen selbst eintragen.
- Als Funktionsträger möchte ich Lehrgänge, Ehrungen, Nachweise und Dienstgrad aus festen
  Listen auswählen, statt sie frei einzutippen.
- Als Funktionsträger möchte ich auf Deutsch unsere eigenen Begriffe sehen, z. B. „Person“
  statt „Mitarbeiter“ und „Gemeinde“ statt „Filiale“.

## Akzeptanzkriterien

### Fork-Migration und Version (`AC-G`)

- **AC-G1:** Das System SOLL eine Migration `5.9.0.1` enthalten, die nach dem Muster der
  bestehenden Fork-Migration `5.8.1.1` aufgebaut ist und in `AppSetupUtility::MIGRATIONS_MAP`
  als letzter Eintrag nach `5.9` steht.
- **AC-G2:** Das System SOLL sich als Version `5.9.0.1` ausweisen (Info-Dialog, API,
  Installer). `Config::PRODUCT_VERSION`, `build/build.xml` und
  `AboutOrganizationTestCase.yaml` SOLLEN dem letzten Schlüssel der `MIGRATIONS_MAP`
  entsprechen.
- **AC-G3:** WENN OrangeHRM neu installiert wird, DANN SOLL die Installation auf Version
  `5.9.0.1` enden und die Konfiguration aus AC-MO bis AC-UE enthalten.
- **AC-G4:** WENN eine Installation auf Version `5.9` mit `upgrade:run` aktualisiert wird,
  DANN SOLL sie auf Version `5.9.0.1` enden und die Konfiguration aus AC-MO bis AC-UE
  enthalten. Personendaten SOLLEN dabei unverändert bleiben.
- **AC-G5:** Die Schritte aus AC-MO bis AC-UE SOLLEN idempotent sein: Ein erneuter Lauf
  gegen eine bereits konfigurierte Datenbank SOLL keine Duplikate anlegen und keinen Fehler
  erzeugen.
- **AC-G6:** Die Inhalte dürfen auf eine Migration `5.9.0.1` oder auf aufeinanderfolgende
  Fork-Migrationen (`5.9.0.2`, …) verteilt werden. Dann gilt AC-G2 für die letzte davon.

### Module (`AC-MO`)

- **AC-MO1:** Nach der Migration SOLLEN die Module Urlaub (`leave`), Zeit (`time`, inkl.
  Anwesenheit), Recruiting (`recruitment`), Leistung (`performance`), Spesen (`claim`) und
  Buzz (`buzz`) deaktiviert sein, wie wenn ein Admin sie unter
  Admin → Konfiguration → Module ausschaltet.
- **AC-MO2:** Die deaktivierten Module SOLLEN weder im Hauptmenü noch im Dashboard
  erscheinen. Ihre Seiten und APIs SOLLEN nicht erreichbar sein (Verhalten wie beim
  Ausschalten über die Oberfläche).
- **AC-MO3:** Das Modul Mobil (`mobile`) SOLL aktiviert bleiben. Eine Anmeldung über die
  OrangeHRM-Mobil-App SOLL nach der Migration weiterhin möglich sein (K5).
- **AC-MO4:** Die Module Verzeichnis (`directory`) und Wartung (`maintenance`) SOLLEN
  aktiviert bleiben und funktionieren, ebenso Admin, PIM und Dashboard.
- **AC-MO5:** Ein zwischengespeichertes Menü SOLL nach der Migration verworfen werden,
  sodass angemeldete Nutzer spätestens beim nächsten Seitenaufruf das neue Menü sehen.

### Reiter im Personenprofil (`AC-RE`)

- **AC-RE1:** Nach der Migration SOLL keine Benutzerrolle (Admin, ESS, Vorgesetzter)
  Leserecht auf folgende Datengruppen haben, jeweils mit ihren Anhängen und
  benutzerdefinierten Feldern:

  | Reiter | Datengruppen |
  |---|---|
  | Notfallkontakte | `emergency_contacts`, `emergency_attachment`, `emergency_custom_fields` |
  | Angehörige | `dependents`, `dependents_attachment`, `dependents_custom_fields` |
  | Einwanderung | `immigration`, `immigration_attachment`, `immigration_custom_fields` |
  | Gehalt | `salary_details`, `salary_attachment`, `salary_custom_fields` |
  | Steuerbefreiungen | `tax_exemptions`, `tax_attachment`, `tax_custom_fields` |
  | Mitgliedschaften | `membership`, `membership_attachment`, `membership_custom_fields` |

  Anlege-, Änderungs- und Löschrecht SOLLEN ebenfalls entzogen sein.
- **AC-RE2:** Die Reiter aus AC-RE1 SOLLEN für Admin, ESS und Vorgesetzte im Personenprofil
  nicht erscheinen, weder bei der eigenen Person noch bei anderen
  (`PIMLeftMenuService::generateMenuItems`).
- **AC-RE3:** Die zugehörigen APIs (z. B. Notfallkontakte, Angehörige, Einwanderung,
  Gehalt, Steuerbefreiungen und Mitgliedschaften einer Person) SOLLEN für alle Rollen mit
  403 antworten.
- **AC-RE4:** Die übrigen Reiter (Persönliche Daten, Kontaktdaten, Stelle, Berichtet an,
  Qualifikationen) SOLLEN unverändert erscheinen.

### Nachweise (Lizenzen) nur für Admins bearbeitbar (`AC-NW`)

- **AC-NW1:** Nach der Migration SOLLEN ESS und Vorgesetzte auf die Datengruppe
  `qualification_license` nur Leserecht haben, sowohl für die eigene Person als auch für
  Untergebene.
- **AC-NW2:** ESS und Vorgesetzte SOLLEN Nachweise im Reiter Qualifikationen sehen. Die
  Oberfläche SOLL ihnen keine Möglichkeit zum Anlegen, Ändern oder Löschen anbieten.
- **AC-NW3:** FALLS ESS oder Vorgesetzte über die API einen Nachweis anlegen, ändern oder
  löschen wollen, DANN SOLL die API mit 403 antworten.
- **AC-NW4:** Admins SOLLEN Nachweise aller Personen lesen, anlegen, ändern und löschen
  können.
- **AC-NW5:** Fertigkeiten (Ehrungen), Ausbildung (Lehrgänge) und Berufserfahrung
  (Überörtliche Tätigkeiten) SOLLEN für ESS und Vorgesetzte bearbeitbar bleiben wie im
  Upstream.

### Stammlisten (`AC-SL`)

- **AC-SL1:** Nach der Migration SOLL es unter Admin → Qualifikationen → Ausbildung
  folgende Einträge geben:
  - Jugendfeuerwehrwart
  - Grundlehrgang Jugendarbeit 1
  - Grundlehrgang Jugendarbeit 2
  - Sonstiger Lehrgang
- **AC-SL2:** Nach der Migration SOLL es unter Admin → Qualifikationen → Fertigkeiten
  folgende Einträge geben (die Ehrungen aus V6):
  - Ehrennadel der JF Landkreis Karlsruhe in Silber
  - Ehrennadel der JF Landkreis Karlsruhe in Gold
  - Jugendnadel der JF Baden-Württemberg
  - Floriansplakette der JF Baden-Württemberg
  - Ehrennadel der JF Baden-Württemberg in Silber
  - Ehrennadel der JF Baden-Württemberg in Gold
  - Ehrennadel der Deutschen JF in Silber
  - Ehrennadel der Deutschen JF in Gold
- **AC-SL3:** Nach der Migration SOLL es unter Admin → Qualifikationen → Lizenzen folgende
  Einträge geben:
  - Juleica
  - Erweitertes Führungszeugnis
  - Fortbildung zum Schutz vor sexualisierter Gewalt
- **AC-SL4:** Nach der Migration SOLL es unter PIM → Konfiguration → Austrittsgründe den
  Eintrag „Amtswechsel“ geben.
- **AC-SL5:** Jeder Eintrag aus AC-SL1 bis AC-SL4 SOLL genau einmal existieren. FALLS ein
  Eintrag mit gleichem Namen schon existiert (z. B. von Hand angelegt), DANN SOLL die
  Migration ihn nicht erneut anlegen.
- **AC-SL6:** Bestehende Einträge der Upstream-Stammlisten (z. B. Austrittsgründe
  „Other“, „Retired“) SOLLEN unverändert bleiben.

### Benutzerdefinierte Felder (`AC-BF`)

- **AC-BF1:** Nach der Migration SOLL es folgende benutzerdefinierte Felder geben
  (PIM → Konfiguration → Benutzerdefinierte Felder):

  | Name | Reiter | Typ |
  |---|---|---|
  | Eintritt in die Jugendfeuerwehr | Persönliche Daten | Text |
  | Eintritt in die Freiwillige Feuerwehr | Persönliche Daten | Text |
  | Dienstgrad | Persönliche Daten | Auswahlliste |
  | Einwilligung liegt vor seit | Stelle | Text |

- **AC-BF2:** Die Auswahlliste „Dienstgrad“ SOLL genau diese Werte in dieser Reihenfolge
  enthalten (Ehrenamtliche Angehörige der Gemeindefeuerwehren nach VwV Feuerwehrbekleidung
  BW, Anlage 2, Tabelle zu 1.1,
  [PDF](https://www.lfs-bw.de/fileadmin/LFS-BW/themen/gesetze_vorschriften/verwaltungsvorschriften/feuerwehrbekleidung/dokumente/VwV_Feuerwehrbekleidung_Dienstgrade_Anlage_2.pdf)):
  1. Feuerwehrfrau/-mann
  2. Oberfeuerwehrfrau/-mann
  3. Hauptfeuerwehrfrau/-mann
  4. Löschmeister/-in
  5. Oberlöschmeister/-in
  6. Hauptlöschmeister/-in
  7. Brandmeister/-in
  8. Oberbrandmeister/-in
  9. Hauptbrandmeister/-in
  10. Leitende/r Hauptbrandmeister/-in

  Die Werte stehen kommagetrennt in `extra_data` und ergeben 221 Zeichen. Das liegt unter
  der Grenze von 250 Zeichen (`CustomFieldAPI::PARAM_RULE_EXTRA_DATA_MAX_LENGTH`); eine
  Codeänderung ist nicht nötig.
- **AC-BF3:** Die Felder SOLLEN im jeweiligen Reiter des Personenprofils erscheinen und für
  alle Rollen mit Schreibrecht auf diesen Reiter speicherbar sein.
- **AC-BF4:** Das Feld „Einwilligung liegt vor seit“ SOLL für ESS und Vorgesetzte nur lesbar
  sein; nur Admins können es setzen. Das entspricht dem Upstream-Recht auf
  `job_custom_fields` und SOLL von der Migration nicht verändert werden.
- **AC-BF5:** FALLS ein benutzerdefiniertes Feld mit gleichem Namen im gleichen Reiter schon
  existiert, DANN SOLL die Migration es nicht erneut anlegen.
- **AC-BF6:** FALLS für die noch fehlenden Felder aus AC-BF1 nicht genug freie Plätze
  vorhanden sind (OrangeHRM erlaubt höchstens 10 benutzerdefinierte Felder), DANN SOLL die
  Migration abbrechen, bevor sie ein Feld anlegt. Die Fehlermeldung SOLL die Zahl der
  benötigten und der freien Plätze nennen. Die Version SOLL dann nicht auf die Version
  dieser Migration gesetzt werden, sodass ein erneuter `upgrade:run` nach dem Freiräumen
  die Migration nachholt.

### Berichtsarten (`AC-BA`)

- **AC-BA1:** Nach der Migration SOLL es unter PIM → Konfiguration → Berichtsarten die
  Einträge „Gemeinde“ und „Arbeitskreis“ geben, jeweils genau einmal.
- **AC-BA2:** Beide SOLLEN im Reiter „Berichtet an“ beim Hinzufügen und Bearbeiten von
  Vorgesetzten und Untergebenen zur Auswahl stehen.
- **AC-BA3:** Die Upstream-Berichtsarten „Direct“ und „Indirect“ SOLLEN erhalten bleiben.
  Die Berichtsarten SOLLEN keine Rechte verändern (K2).

### Übersetzungen (`AC-UE`)

- **AC-UE1:** Die Migration SOLL deutsche Übersetzungen (Sprache `de`) nach dieser
  Begriffsliste setzen:

  | Englisch (Quelle) | Deutsch (Upstream, sinngemäß) | Deutsch (neu) |
  |---|---|---|
  | Employee | Mitarbeiter | Person |
  | Job Title | Stellenbezeichnung | Funktion |
  | Sub Unit | Organisationseinheit | Gemeinde/Arbeitskreis |
  | Skills | Fertigkeiten | Ehrungen |
  | License | Lizenzen | Nachweise |
  | Education | Ausbildung | Lehrgänge |
  | Work Experience | Berufserfahrung | Überörtliche Tätigkeiten |
  | Joined Date | Eintrittsdatum | Im Amt seit |
  | Location | Filiale | Gemeinde |

  Die Begriffe gelten sinngemäß auch in zusammengesetzten Texten (z. B. „Employee Name“,
  „Add Employee“, „Employee List“) und in Plural-, Fall- und Wortbildungsformen.
- **AC-UE2:** Die Migration SOLL alle fehlenden deutschen Übersetzungen der Bereiche Login,
  PIM, Verzeichnis und Admin sowie der übergreifenden Texte (Menü, Kopfzeile,
  Schaltflächen, Validierungsmeldungen) ergänzen, unabhängig davon, ob ein Text in der
  aktuellen Konfiguration sichtbar ist. Texte mit Begriffen aus AC-UE1 verwenden dabei die
  neuen Begriffe.
- **AC-UE3:** FALLS für einen Text bereits eine deutsche Übersetzung existiert, DANN SOLL die
  Migration sie mit dem Wert aus der Begriffsliste überschreiben. (Der vorhandene
  `TranslationHelper` fügt nur fehlende Übersetzungen ein; das reicht nicht.)
- **AC-UE4:** Nach der Migration SOLL der Übersetzungs-Cache für Deutsch verworfen sein,
  sodass die neuen Texte ohne weiteren Eingriff erscheinen.
- **AC-UE5:** WENN die Sprache Deutsch eingestellt ist, DANN SOLLEN Login, PIM, Verzeichnis
  und Admin die Begriffe aus AC-UE1 zeigen.
- **AC-UE6:** Ein erneuter Lauf SOLL zum gleichen Ergebnis führen und keine doppelten
  Übersetzungen anlegen. Andere Sprachen SOLLEN unverändert bleiben.

## Nicht-Ziele

- Organisationsstruktur, Stellenbezeichnungen (Funktionen) und Benutzer anlegen. Das
  erledigen die Admins in der Oberfläche, weil es von den realen Gemeinden und
  Arbeitskreisen abhängt.
- Die Sprache Deutsch als Standard setzen.
- Unpassende Einzelfelder ausblenden, z. B. „Jahre Erfahrung“ bei Fertigkeiten (K4, eigene
  Spec mit niedriger Priorität).
- Eigene Rollen oder Änderungen an der Rechteprüfung im Code (K3).
- Name und Geburtsdatum sperren, Verzeichnis ohne Personen ohne Login, E-Mail-Verteiler,
  Fristenübersicht, Reduktion auf Historie (jeweils eigene Spec, K6, K7, K9, K10).
- Konfiguration, die ein Admin nach der Migration in der Oberfläche ändert, beim nächsten
  Upgrade wiederherstellen.
- Übersetzungen der abgeschalteten Module.
- Weitere Begriffe über die Liste in AC-UE1 hinaus. Sie folgen später mit einer eigenen
  Spec bzw. Migration.
- Weitere Stellen mit Daten der ausgeblendeten Reiter, etwa Admin → Qualifikationen →
  Mitgliedschaften oder die PIM-Berichtsfelder zu Gehalt, Notfallkontakten usw.
- Das Modul Mobil abschalten (siehe AC-MO3).

## Randbedingungen

- Basis ist der Fork auf Upstream OrangeHRM 5.9 (Version `5.9`), Spec
  `2026-11-12-ausgangsstand` gilt weiter.
- `MIGRATIONS_MAP` wird in Array-Reihenfolge abgearbeitet. Neue Fork-Migrationen werden ans
  Ende gehängt und nach dem Schema `<upstream-version>.N` benannt (`AGENTS.md`).
- Bestehende Deployments brauchen nach dem Deployment `php installer/console upgrade:run`;
  `docker-entrypoint.sh` installiert nur.
- `make test-php`, `make lint-php` und `make lint-js` SOLLEN grün sein. Die Migration wird
  durch Tests abgedeckt, mindestens für Idempotenz (AC-G5) und die Rechte aus AC-RE und
  AC-NW.

## Bekannte Lücken

<!-- Abweichungen vom gewünschten Verhalten. Jede wird in einer eigenen Spec behoben,
     die die betroffenen IDs nennt. -->

- **Konfiguration nicht dauerhaft erzwungen** (betrifft AC-MO, AC-RE, AC-NW): Ein Admin kann
  Module wieder einschalten und Rechte per Datenbank ändern. Die Migration läuft nur einmal.
- **Eintrittsdaten JF/FF als Text** (betrifft AC-BF1): OrangeHRM kennt keinen Datumstyp für
  benutzerdefinierte Felder; Eingaben werden nicht als Datum geprüft.
- **Dienstgrad-Liste nahe am Längenlimit** (betrifft AC-BF2): Weitere Werte passen nur
  begrenzt (29 Zeichen Reserve bis 250).
- **„Gemeinde“ doppelt belegt** (betrifft AC-UE1): „Filiale“ wird zu „Gemeinde“,
  „Organisationseinheit“ zu „Gemeinde/Arbeitskreis“. Beide Begriffe enthalten „Gemeinde“;
  das ist so gewollt.

## Offene Fragen

<!-- Muss leer sein, bevor die Spec freigegeben wird. Für jede Frage: festschreiben
     als Soll, oder als bekannter Mangel in die Nicht-Ziele / eine spätere Spec. -->

Keine.
