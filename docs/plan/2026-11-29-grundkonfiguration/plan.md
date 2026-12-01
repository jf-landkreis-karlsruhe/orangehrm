# Plan: Grundkonfiguration des Personenregisters per Migration

- **Spec:** `docs/specs/2026-11-29-grundkonfiguration/spec.md`
- **Branch:** `reconfigure-by-migration` (Basis `main`, Upstream 5.9 + Fork-Migration `5.8.1.1`)
- **Datum:** 2026-11-29

## Vorgehen

Wir legen eine neue Fork-Migration `installer/Migration/V5_9_0_1/Migration.php` an. Sie folgt dem
Muster von `V5_8_1_1` und steht als letzter Eintrag in `AppSetupUtility::MIGRATIONS_MAP`. Ihr `up()`
führt nacheinander idempotente Schritte aus:

1. Vorbedingung prüfen: genug freie Plätze für benutzerdefinierte Felder.
2. Module abschalten.
3. Rechte für ausgeblendete Reiter entziehen.
4. Nachweise für ESS/Vorgesetzte auf Leserecht setzen.
5. Stammlisten, benutzerdefinierte Felder und Berichtsarten anlegen, falls sie fehlen.
6. Deutsche Übersetzungen einfügen oder überschreiben, danach den Übersetzungs-Cache für `de`
   verwerfen.

Alles läuft über DBAL (`getConnection()`/`createQueryBuilder()`), wie in den 5.x-Migrationen.
Die Daten (Listen, Feldnamen, Datengruppen) stehen als Konstanten in der Migration, die
Übersetzungen in `installer/Migration/V5_9_0_1/translation/de.yaml` im Upstream-Format.

Zwei Dinge lassen sich nicht allein mit der Migration lösen; dafür gibt es kleine Codeänderungen:

- Menü und PIM-Reiter liegen im Session-Cache (AC-MO5). Ein neuer Request-Subscriber verwirft
  beide Caches, sobald sich `instance.version` geändert hat.
- Die Nachweis-Liste im Frontend ignoriert Rechte (AC-NW2). `EmployeeLicense.vue` wertet künftig
  `$can` aus.

Version `5.9.0.1` wird in `Config::PRODUCT_VERSION`, `build/build.xml` und
`AboutOrganizationTestCase.yaml` gesetzt.

## Betroffene Code-Teile

| Bereich | Datei(en) | Änderung |
|---|---|---|
| Migration | `installer/Migration/V5_9_0_1/Migration.php` (neu) | Alle Konfigurationsschritte |
| Übersetzungen | `installer/Migration/V5_9_0_1/translation/de.yaml` (neu) | Begriffsliste + fehlende `de`-Texte für `general`, `auth`, `pim`, `admin` |
| Fork-Helper | `installer/Util/Fork/TranslationUpsertHelper.php` (neu) | Übersetzungen einfügen **oder überschreiben** (der Upstream-`TranslationHelper` fügt nur ein) |
| Registry | `installer/Util/AppSetupUtility.php` | `'5.9.0.1' => V5_9_0_1\Migration::class` ans Ende |
| Version | `src/lib/config/Config.php`, `build/build.xml`, `src/plugins/orangehrmCorePlugin/test/fixtures/testcases/AboutOrganizationTestCase.yaml` | `5.9` → `5.9.0.1` |
| Menü-Cache | `src/plugins/orangehrmCorePlugin/Subscriber/MenuCacheVersionSubscriber.php` (neu), `src/plugins/orangehrmCorePlugin/config/CorePluginConfiguration.php` | Session-Caches von `MenuService` und `PIMLeftMenuService` verwerfen, wenn sich `instance.version` geändert hat |
| Frontend | `src/client/src/orangehrmPimPlugin/components/EmployeeLicense.vue` | Hinzufügen-Button, Auswahl-Checkboxen, Bearbeiten- und Löschen-Aktionen nur bei `$can.create/update/delete('qualification_license')` |
| Tests | `src/plugins/orangehrmCorePlugin/test/Migration/V5_9_0_1/` (neu): `MigrationTest.php`, `MigrationTranslationTest.php`, `fixtures/MigrationTest.yaml`; `src/plugins/orangehrmCorePlugin/test/Migration/MigrationMapTest.php` (neu); `src/plugins/orangehrmCorePlugin/test/Subscriber/MenuCacheVersionSubscriberTest.php` (neu) | siehe Abdeckung |

Betroffene Tabellen (nur Stammdaten und Konfiguration, keine Personendaten): `ohrm_module`,
`ohrm_user_role_data_group`, `ohrm_education`, `ohrm_skill`, `ohrm_license`,
`ohrm_emp_termination_reason`, `ohrm_emp_reporting_method`, `hs_hr_custom_fields`,
`ohrm_display_field`, `ohrm_i18n_translate`, `hs_hr_config` (`instance.version`, setzt
`AppSetupUtility::_runMigration`).

## Entwurfsentscheidungen

1. **Eine Migration `5.9.0.1` statt mehrerer (AC-G6).** Alle Schritte gehören zu einer
   Auslieferung und sind einzeln idempotent. Eine Aufteilung brächte nur zusätzliche Versions-Bumps.
   `getVersion()` gibt `'5.9.0.1'` zurück, gleich dem Map-Schlüssel. So findet
   `getCurrentProductVersionFromDatabase()` die Version wieder, und `ohrm_migration_log.version`
   (`VARCHAR(10)`) reicht.

2. **Module per SQL abschalten, so wie es die Oberfläche tut (AC-MO1/MO2).** `ModulesAPI::update`
   setzt `ohrm_module.status` und löst über `ModuleStatusChange` die Dashboard-Subscriber aus. Die
   Migration läuft ohne App-Kernel und Event-Dispatcher, deshalb bildet sie beides direkt nach:
   - `status = 0` für `leave`, `time`, `attendance`, `recruitment`, `recruitmentApply`,
     `performance`, `claim`, `buzz`;
   - `can_read = 0` für alle Zeilen der Datengruppen `dashboard_leave_widget`,
     `dashboard_time_widget` und `dashboard_buzz_widget` (wie die Subscriber
     `Leave/Time/BuzzModuleStatusChangeSubscriber`).

   Zusätzlich schalten wir `attendance` und `recruitmentApply` ab. Die Oberfläche schaltet nur
   `time` bzw. `recruitment`. `ModuleNotAvailableSubscriber` sperrt aber nach URL-Präfix, sodass
   `/attendance/…`, `/api/v2/attendance/…` und die öffentlichen Seiten `/recruitmentApply/…`
   sonst erreichbar blieben. Die Spec verlangt „Zeit inkl. Anwesenheit“ und nicht erreichbare
   Seiten (AC-MO2). `mobile`, `directory`, `maintenance`, `admin`, `pim`, `dashboard` und der
   OAuth-Mobil-Client bleiben unberührt (AC-MO3/MO4).

3. **Reiter über UI- und API-Datengruppen entziehen (AC-RE1–RE3).** Der PIM-Reiter und die
   Seiten-Controller (`getDataGroupsForCapabilityCheck`) prüfen die fachlichen Datengruppen (z. B.
   `emergency_contacts`). Die REST-APIs prüft `ApiAuthorizationSubscriber` aber über eigene
   API-Datengruppen. Nur die fachlichen Gruppen zu entziehen, würde AC-RE3 nicht erfüllen.
   Deshalb setzt die Migration `can_read/create/update/delete = 0` auf **allen** Zeilen (alle
   Rollen, `self` 0 und 1) für:
   - die 18 Datengruppen aus der Tabelle in AC-RE1;
   - die API-Datengruppen `apiv2_pim_employee_emergency_contact`,
     `apiv2_pim_employee_dependent`, `apiv2_pim_employee_immigration`,
     `apiv2_pim_employee_salary_component`, `apiv2_pim_tax_exemptions` und
     `apiv2_pim_employee_memberships`.

   `EmployeeCustomFieldAPI` prüft bereits `<screen>_custom_fields`. Die gemeinsame
   `EmployeeAttachmentAPI` (`apiv2_pim_employee_attachment`) bleibt unverändert, weil sie auch
   Persönliche Daten, Kontaktdaten, Stelle und Qualifikationen bedient (siehe Risiken).

4. **Nachweise: UI- und API-Datengruppe auf Leserecht (AC-NW1/NW3).** Für `qualification_license`
   und `apiv2_pim_employee_license` setzt die Migration `can_create/update/delete = 0` auf den
   Zeilen der Rollen `ESS` und `Supervisor` (`self` 0 und 1). `can_read` und alle Admin-Zeilen
   bleiben, wie sie sind. `qualification_skills/education/work` werden nicht angefasst (AC-NW5).

5. **Upsert nach Namen für Stammlisten, Berichtsarten und Felder (AC-SL5/SL6, AC-BA1/BA3, AC-BF5).**
   Ein Eintrag wird nur eingefügt, wenn es keinen Datensatz mit gleichem `name` gibt. Bei Feldern
   zählt `name` zusammen mit `screen`. Der Vergleich läuft über SQL `=`, also mit der
   Tabellen-Collation (`utf8mb3_general_ci`, ohne Groß-/Kleinschreibung). Bestehende Einträge
   werden weder geändert noch gelöscht.

6. **Benutzerdefinierte Felder wie `CustomFieldDao::saveCustomField` (AC-BF1–BF3).**
   - `field_num` ist die kleinste freie Nummer von 1 bis 10.
   - `type` ist `0` (Text) bzw. `1` (Auswahlliste), `screen` ist `personal` bzw. `job`.
   - `extra_data` für Dienstgrad ist die kommagetrennte Liste ohne Leerzeichen (221 Zeichen,
     geprüft).
   - Wie in `addCustomFieldToDisplayField` legt die Migration je Feld die
     `ohrm_display_field`-Zeile `hs_hr_employee.custom<N>` für PIM-Berichte an oder aktualisiert
     deren Label.
   - Die Rechte auf `personal_custom_fields` und `job_custom_fields` bleiben Upstream (AC-BF4).

7. **Platzprüfung ganz am Anfang von `up()` (AC-BF6).** Erst wenn genug Plätze frei sind, ändert
   die Migration etwas. Sonst wirft sie eine `RuntimeException` mit der Zahl der benötigten und der freien Plätze, z. B.
   `Migration 5.9.0.1 needs 3 free custom field slots, but only 1 is free (max 10)`. Die Meldung
   ist englisch wie die übrigen Installer-Meldungen. Weil `_runMigration` `instance.version` erst
   nach `up()` setzt, bleibt die Version auf `5.9`, und ein späteres `upgrade:run` holt die
   Migration nach.

8. **Übersetzungen über einen Fork-Helper statt über den Upstream-Helper (AC-UE3).**
   `installer/Util/Fork/TranslationUpsertHelper` (Konstruktor mit DBAL-`Connection`) liest dasselbe
   YAML-Format wie `TranslationHelper::addTranslations` (`{target, unitId, group}`).
   - Der Lang-String wird über `unitId` und Gruppe aufgelöst
     (`LangStringHelper::getLangStringIdByUnitIdAndGroup`). Fehlt er, bricht der Helper wie
     Upstream mit einer Exception ab. Das fängt Tippfehler im YAML ab.
   - Für Sprache `de` aktualisiert er `value` oder fügt die Übersetzung ein, jeweils mit
     `customized = 1` und `modified_at`. (Die Spalte `translated` gibt es seit 5.2 nicht mehr.
     `customized` schützt die Texte davor, dass Upstream-Migrationen sie über
     `deleteNonCustomizedLangStrings()` löschen.) Andere Sprachen fasst er nicht an (AC-UE6).
   - Ein eigener Ordner `installer/Util/Fork/` hält Merge-Konflikte mit Upstream klein und lässt
     sich in späteren Begriffs-Migrationen wiederverwenden.

9. **Übersetzungsumfang (AC-UE1/UE2).** `de.yaml` enthält genau:
   - alle Lang-Strings der Gruppen `general`, `auth`, `pim` und `admin`, die noch keine
     `de`-Übersetzung haben;
   - alle bestehenden `de`-Übersetzungen dieser Gruppen, deren englischer Quelltext einen Begriff
     aus AC-UE1 enthält oder deren deutscher Text einen alten Begriff verwendet (Mitarbeiter*,
     Stellenbezeichnung, Organisationseinheit, Fertigkeit*, Lizenz*, Ausbildung, Berufserfahrung,
     Eintrittsdatum, Filiale).

   Das Verzeichnis hat keine eigene Gruppe (`$t('general.…')`), Menü und Kopfzeile ebenfalls.
   Die Ausgangsliste erzeugen wir einmalig per SQL-Abfrage gegen eine frisch installierte
   5.9-Datenbank (`make shell-php`). Das Skript wird nicht eingecheckt.

10. **Übersetzungs-Cache direkt leeren (AC-UE4).** Die Migration ruft
    `CacheService::getCache()->clear(I18NService::CORE_I18N_CACHE_KEY_PREFIX . '.de')` auf. Das ist
    dieselbe Operation wie `I18NService::cleanCacheByLangCode`, aber ohne Service-Container, der im
    Installer fehlt.

11. **Session-Caches über `instance.version` verwerfen (AC-MO5, wirkt auch für AC-RE2).**
    Hauptmenü (`MenuService`, Keys `core.menu.*`) und PIM-Reiter (`PIMLeftMenuService`,
    `pim.leftMenu.cache`) werden pro Session gecacht. Die Sessions liegen im PHP-Standard-Pfad und
    sind für die Migration nicht erreichbar.

    Ein neuer `MenuCacheVersionSubscriber` (`KernelEvents::REQUEST`, nach dem Session-Start, nur
    bei angemeldeten Nutzern) vergleicht die Session-Variable `core.menu.cache_version` mit
    `instance.version` aus `hs_hr_config`. Weichen sie ab, ruft er
    `MenuService::invalidateCachedMenuItems()` und `PIMLeftMenuService::clearCachedMenu()` auf
    und speichert den neuen Wert. Das kostet eine Konfig-Abfrage je Request und deckt jede
    künftige Migration mit ab. Eine eigene Konfig-Variable ist nicht nötig.

12. **Tests fahren die echte Migration gegen die Test-DB.** In der Testklasse überschreibt eine
    anonyme Unterklasse von `V5_9_0_1\Migration` nur `getConnection()` und gibt die
    DBAL-Verbindung der Test-DB zurück (`Doctrine::getEntityManager()->getConnection()`). Alle
    Helper in `AbstractMigration` bauen auf `getConnection()` auf.

    Vorbedingungen kommen per `TestDataService::populate` aus einer eigenen Fixture mit
    Upstream-Ausgangszustand. Der Inhalt der Test-DB nach `cli_install` reicht nicht als Grundlage,
    weil andere Tests dieselben Tabellen leeren. Die Übersetzungstests laden zusätzlich die
    Core-Fixture `src/test/phpunit/fixtures/LangString.yaml`, die alle Lang-Strings enthält.

    Ablage: Core-Suite, `@group Migration`, wie der Präzedenzfall
    `orangehrmI18NPlugin/test/Migration/`.

## Risiken

- **Test-DB und Core-Fixtures enthalten künftig die Fork-Konfiguration.** `make test-php`
  installiert über `cli_install.php` bis `PRODUCT_VERSION` und erzeugt daraus die Core-Fixtures
  (`DataGroupPermission.yaml`, `MenuItem.yaml` …). Upstream-Tests, die sich auf Standardrechte,
  Modulstatus oder Stammlisten der installierten DB verlassen, können brechen. Betroffen sind
  z. B. Buzz-, Leave- und Time-API-Tests, die `DataGroupPermission.yaml` laden.
  *Gegenmaßnahme:* T13 lässt die ganze Suite nach frischem Test-DB-Aufbau laufen
  (`make dev-down && make test-php`). Brüche beheben wir in den Test-Fixtures, nicht in der
  Migration.
- **Cypress (nur auf `main`) testet abgeschaltete Module und Reiter.** Es wird nach dem Merge
  großflächig rot. Lokale Cypress-Läufe sind laut `AGENTS.md` außerhalb des Rahmens. Die
  betroffenen Specs in `src/test/functional/cypress/e2e/` sollten in einer Folge-Spec angepasst
  oder ausgeschlossen werden. Das sprechen wir im PR offen an.
- **Anhänge ausgeblendeter Reiter bleiben über `/api/v2/pim/employees/{n}/screen/{screen}/attachments`
  erreichbar.** Die API prüft keine Reiter-Datengruppe. Weil die Reiter nie sichtbar waren, ist das
  Risiko gering. Es gehört zu den Nicht-Zielen (weitere Stellen mit Daten ausgeblendeter Reiter)
  und wird im PR genannt.
- **Umfang und Qualität der Übersetzungen.** Mehrere hundert Texte müssen von Hand bzw. mit
  Unterstützung übersetzt werden. Zusammengesetzte Begriffe und Fälle (AC-UE1) prüft niemand
  maschinell vollständig. *Gegenmaßnahme:* Ein Denylist-Test findet alte Begriffe, ein
  Vollständigkeitstest fehlende Texte (T12). Dazu kommt eine Sichtprüfung in der Oberfläche (T13).
- **Lang-String fehlt in einer Ziel-DB.** Wenn ein Lang-String aus `de.yaml` fehlt, bricht die
  Migration ab, z. B. auf einer DB mit abweichendem Upstream-Stand. Für neue Installationen und
  5.9-DBs ist der Stand gleich. Der Test gegen `LangString.yaml` sichert das ab.
- **Web-Upgrader nach Abbruch durch AC-BF6.** `StateContainer` merkt sich in der Session
  „Migration unvollständig“. Im Web-Upgrader braucht es dann eine neue Session. Die CLI
  (`upgrade:run`) ist nicht betroffen.
- **Dateirechte im Cache.** Läuft `upgrade:run` als root, löscht `clear()` nur Dateien und legt
  keine an. Daher erwarten wir kein Problem; das prüfen wir beim Upgrade-Test in T13 mit.
- **Merge-Konflikte bei künftigen Upstream-Syncs** in `AppSetupUtility::MIGRATIONS_MAP`,
  `Config.php`, `build.xml`, `AboutOrganizationTestCase.yaml`, `CorePluginConfiguration.php` und
  `EmployeeLicense.vue`. Das ist bekannt und gering. Die Map-Regeln aus `AGENTS.md` gelten:
  Upstream-Migrationen werden **nach** `5.9.0.1` angehängt.
- **Session-Cache-Subscriber** fügt jedem Request mit Session eine Konfig-Abfrage hinzu. Die Last
  ist vernachlässigbar, ein Unit-Test sichert das Verhalten ab.

## Aufgaben

- [x] **T1:** Migration anlegen und Version anheben: `installer/Migration/V5_9_0_1/Migration.php`
  mit leerem `up()` und `getVersion(): '5.9.0.1'`, Eintrag `'5.9.0.1'` als letzter Schlüssel in
  `MIGRATIONS_MAP` (mit Fork-Kommentar). Dazu `Config::PRODUCT_VERSION`, `build/build.xml` und
  `AboutOrganizationTestCase.yaml` auf `5.9.0.1`. Neuer `MigrationMapTest`: letzter Map-Schlüssel
  = `Config::PRODUCT_VERSION` = `getVersion()` der letzten Migrationsklasse. Prüfung:
  `make test-php ARGS="--filter 'MigrationMapTest|AboutOrganization'"`.
  Erfüllt AC-G1, AC-G2, AC-G6.
- [x] **T2:** Test-Gerüst: `MigrationTest.php` mit anonymer Unterklasse (eigenes
  `getConnection()`) und `fixtures/MigrationTest.yaml` im Upstream-Ausgangszustand:
  - `Module` (alle Module aktiv);
  - `UserRole` (Admin, ESS, Supervisor);
  - `DataGroup` und `DataGroupPermission` für die betroffenen UI-, API- und Widget-Datengruppen
    sowie `qualification_skills/education/work`, `personal_custom_fields` und
    `job_custom_fields`;
  - `Education`, `Skill`, `License`, `TerminationReason` (Other, Retired …),
    `ReportingMethod` (Direct, Indirect);
  - `CustomField` leer;
  - `DisplayFieldGroup` „Custom Fields“ und `ReportGroup` `pim`.

  Hilfsmethode `runMigration()`. Erfüllt noch kein AC (Grundlage für T3–T11).
- [x] **T3:** Module abschalten: `leave`, `time`, `attendance`, `recruitment`,
  `recruitmentApply`, `performance`, `claim`, `buzz` auf `status = 0`. Dazu `can_read = 0` für
  `dashboard_leave_widget`, `dashboard_time_widget` und `dashboard_buzz_widget`. Test: Status
  dieser Module 0; `mobile`, `directory`, `maintenance`, `admin`, `pim`, `dashboard` weiter 1;
  Widget-Rechte 0. Erfüllt AC-MO1, AC-MO2, AC-MO3, AC-MO4.
- [x] **T4:** `MenuCacheVersionSubscriber` bauen und in `CorePluginConfiguration` registrieren.
  Unit-Test mit gemocktem `AuthUser`, `ConfigService`, `MenuService` und `PIMLeftMenuService`:
  - abweichende Version → beide Caches verworfen, neue Version in der Session;
  - gleiche Version → nichts passiert;
  - nicht angemeldet → nichts passiert.

  Erfüllt AC-MO5 (und den Cache-Teil von AC-RE2).
- [x] **T5:** Reiter-Rechte entziehen: alle Rechte = 0 auf allen Zeilen der 18 Datengruppen aus
  AC-RE1 und der sechs API-Datengruppen (Entscheidung 3). Tests:
  - in `ohrm_user_role_data_group` keine Zeile dieser Gruppen mit einem Recht ≠ 0;
  - Rechte auf `personal_*`, `contact_*`, `job_*`, `supervisor`/`subordinates` und
    `qualification_*` unverändert;
  - mit `BasicUserRoleManager` gegen die Test-DB: `getDataGroupPermissions([...], [], [], $self)`
    liefert für Admin, ESS und Supervisor (self und fremd) `canRead() === false`.

  Erfüllt AC-RE1, AC-RE2, AC-RE3, AC-RE4.
- [x] **T6:** Nachweise: `can_create/update/delete = 0` für `ESS` und `Supervisor` auf
  `qualification_license` und `apiv2_pim_employee_license`. Tests:
  - ESS/Supervisor (self und Untergebene) nur Leserecht;
  - Admin weiter volle Rechte;
  - `qualification_skills`, `qualification_education` und `qualification_work` sowie deren
    API-Gruppen unverändert.

  Erfüllt AC-NW1, AC-NW3, AC-NW4, AC-NW5.
- [x] **T7:** `EmployeeLicense.vue` rechteabhängig machen:
  - `ProfileActionHeader` mit `:action-button-shown="$can.create('qualification_license')"`;
  - Tabelle `:selectable="$can.delete(...)"`;
  - Spalte „Aktionen“ wie in `EmployeeSupervisors.vue` als computed `tableHeaders`, Edit/Delete
    nur bei `$can.update/delete`.

  Prüfung: `make lint-js`, Sichtprüfung als ESS und Admin in T13. Erfüllt AC-NW2.
- [x] **T8:** Stammlisten anlegen, falls nicht vorhanden: 4 × `ohrm_education`, 8 × `ohrm_skill`,
  3 × `ohrm_license`, „Amtswechsel“ in `ohrm_emp_termination_reason`. Tests:
  - jeder Eintrag genau einmal;
  - ein in der Fixture vorab angelegter, gleichnamiger Eintrag wird nicht doppelt angelegt;
  - „Other“ und „Retired“ samt IDs unverändert.

  Erfüllt AC-SL1, AC-SL2, AC-SL3, AC-SL4, AC-SL5, AC-SL6.
- [x] **T9:** Benutzerdefinierte Felder:
  - Platzprüfung als erster Schritt in `up()`;
  - Anlegen der vier Felder mit kleinster freier `field_num` und Display-Field;
  - Dienstgrad-`extra_data` als Konstante (`implode(',', DIENSTGRADE)`).

  Tests:
  - vier Felder mit Name, Screen und Typ;
  - `extra_data` genau in der Reihenfolge aus AC-BF2, ≤ 250 Zeichen;
  - Display-Fields `hs_hr_employee.custom<N>` mit Label;
  - ein vorhandenes Feld gleichen Namens im gleichen Screen wird nicht doppelt angelegt;
  - Fixture mit 8 belegten Feldern → Exception mit „needs 4 … only 2“, dabei keine Änderung an
    Modulen und Feldern (Prüfung vor allen anderen Schritten);
  - Rechte auf `job_custom_fields` unverändert.

  Erfüllt AC-BF1, AC-BF2, AC-BF4, AC-BF5, AC-BF6 (AC-BF3 über T13).
- [x] **T10:** Berichtsarten „Gemeinde“ und „Arbeitskreis“ in `ohrm_emp_reporting_method`
  anlegen, falls nicht vorhanden. Test: beide genau einmal, „Direct“ und „Indirect“ unverändert,
  keine Änderung an `ohrm_user_role_data_group` durch diesen Schritt. Erfüllt AC-BA1, AC-BA3
  (AC-BA2 über T13).
- [x] **T11:** `installer/Util/Fork/TranslationUpsertHelper` bauen, Cache leeren und in `up()`
  einhängen. `MigrationTranslationTest` lädt `LangString.yaml` (Core-Fixture) sowie
  `I18NLanguage` (`de`, `fr`) mit je einer vorhandenen Übersetzung. Tests:
  - vorhandene `de`-Übersetzung wird überschrieben;
  - fehlende wird eingefügt;
  - `fr` bleibt unverändert;
  - zweiter Lauf ergibt dieselbe Zeilenzahl und dieselben Werte;
  - unbekannte `unitId` wirft;
  - `de`-Cache-Key nach dem Lauf nicht mehr vorhanden (über
    `CacheService::getCache()->hasItem`).

  Erfüllt AC-UE3, AC-UE4, AC-UE6.
- [x] **T12:** Übersetzungsinhalt erstellen:
  1. Per SQL gegen frisch installierte 5.9-DB alle Lang-Strings der Gruppen
     `general`/`auth`/`pim`/`admin` mit englischem Wert und vorhandener `de`-Übersetzung
     exportieren.
  2. Fehlende Texte übersetzen und betroffene Texte nach der Begriffsliste umformulieren
     (Entscheidung 9).
  3. `de.yaml` schreiben.

  Statische Tests in `MigrationTranslationTest`:
  - Vollständigkeit: jeder Lang-String der vier Gruppen aus `LangString.yaml` hat eine
    Übersetzung in `V5_9_0_1/translation/de.yaml` oder in den Upstream-`de.yaml`;
  - Denylist: kein wirksamer deutscher Text (Fork überschreibt Upstream) der vier Gruppen enthält
    `Mitarbeiter`, `Filiale`, `Stellenbezeichnung`, `Organisationseinheit`, `Fertigkeit`,
    `Lizenz`, `Berufserfahrung`, `Eintrittsdatum` oder `Ausbildung` (begründete Ausnahmen als
    Allowlist-Konstante);
  - Stichproben für die neuen Begriffe (z. B. `general.employee_name`, `pim.add_employee`,
    `general.location`, `pim.license`, `pim.joined_date`).

  Erfüllt AC-UE1, AC-UE2 (AC-UE5 über T13).
- [ ] **T13:** Idempotenz als Gesamtlauf und Abschlussprüfung:
  1. Test `testRunTwiceIsIdempotent`: Migration zweimal gegen dieselbe Fixture, Zeilenzahlen
     aller betroffenen Tabellen und Werte gleich, keine Exception.
  2. Frische Installation: `make dev-down && make test-php`. Die ganze Suite muss grün sein.
     Brüche durch geänderte Core-Fixtures in den betroffenen Tests beheben (siehe Risiken).
     Danach in der installierten DB `instance.version = 5.9.0.1` prüfen.
  3. Upgrade: `make local-build && make local-up` auf `main` (5.9), danach Branch-Stand
     `make local-build && make local-up` (Volumes bleiben) und
     `docker compose -f docker/local/docker-compose.yml exec <app> php installer/console upgrade:run`.
     Geprüft werden Version `5.9.0.1`, Konfiguration vorhanden und eine vorher angelegte Person
     unverändert. Danach `upgrade:run` → „nichts zu tun“.
  4. Sichtprüfung im Browser (Admin, ESS, Vorgesetzter):
     - Menü und Dashboard ohne abgeschaltete Module, ohne Neu-Login nach dem Upgrade;
     - `/leave/viewLeaveList` und `/attendance/…` gesperrt, `/api/v2/leave/…` liefert 403;
     - Reiter ausgeblendet, `/api/v2/pim/employees/{n}/emergency-contacts` liefert 403;
     - Nachweise für ESS nur lesbar, Add/Edit/Delete fehlen, `POST …/licenses` als ESS liefert
       403;
     - Felder in Persönliche Daten/Stelle speicherbar;
     - Berichtsarten im Reiter „Berichtet an“ auswählbar;
     - Sprache Deutsch: Login, PIM, Verzeichnis und Admin mit den neuen Begriffen;
     - Mobil-App-Login (OAuth-Client aktiv) bzw. `/api/v2/…` mit Token weiter möglich.
  5. `make lint-php`, `make fix-php` (kein Diff), `make lint-js`.
  6. In `make shell-php`: `php devTools/core/console.php generate-open-api-doc --throw`.

  Erfüllt AC-G3, AC-G4, AC-G5, AC-MO2, AC-MO3, AC-RE2, AC-RE3, AC-NW2, AC-NW3, AC-BF3, AC-BA2,
  AC-UE5.

  *Stand 2026-12-01:* Schritt 1 umgesetzt (`MigrationTest::testRunTwiceIsIdempotent`). Schritt 2:
  `make test-php` nach frischem Test-DB-Aufbau lief mit 5270 Tests; die Migration lief bei der
  Installation durch (Core-Fixtures zeigen u. a. `leave` mit `status: false`), alle neuen Tests
  grün. Einziger Fehler: `WorkspaceNotificationLogDaoTest` wegen eines fehlenden
  Doctrine-Proxys für die Upstream-5.9-Entity `WorkspaceNotificationRegistration` (veraltete
  Proxies in `src/config/proxy/`, unabhängig von dieser Änderung; behebt
  `bin/console orm:generate-proxies` in `make shell-php`). Schritte 3–6 (Upgrade-Lauf,
  Sichtprüfung, Lint, OpenAPI-Prüfung) sind offen.

## Abdeckung

| AC | Aufgaben | Tests / Prüfung |
|---|---|---|
| AC-G1 | T1 | `MigrationMapTest` (letzter Schlüssel `5.9.0.1`, Klasse `V5_9_0_1\Migration`) |
| AC-G2 | T1 | `MigrationMapTest` (Map = `PRODUCT_VERSION` = `getVersion()`), `AboutOrganizationTestCase.yaml`; `build.xml` im Review |
| AC-G3 | T3–T12, T13 | Frische Installation über `make test-php` (`instance.version`, ganze Suite grün); `MigrationTest` gegen Upstream-Fixture |
| AC-G4 | T13 | Manueller Upgrade-Lauf 5.9 → 5.9.0.1 mit `docker/local`, Personendaten-Vergleich |
| AC-G5 | T3, T5, T6, T8–T11, T13 | `MigrationTest::testRunTwiceIsIdempotent`, Zweitlauf-Tests in T8/T9/T10/T11, `upgrade:run` ohne Fehler |
| AC-G6 | T1 | Eine Migration `5.9.0.1`; `MigrationMapTest` |
| AC-MO1 | T3 | `MigrationTest::testDisablesModules` |
| AC-MO2 | T3, T13 | `MigrationTest` (Widget-Datengruppen `can_read = 0`); Sichtprüfung Menü/Dashboard/URL/API (403) |
| AC-MO3 | T3, T13 | `MigrationTest` (`mobile` = 1, OAuth-Client unberührt); Sichtprüfung Mobil/Token-Login |
| AC-MO4 | T3 | `MigrationTest` (`directory`, `maintenance`, `admin`, `pim`, `dashboard` = 1) |
| AC-MO5 | T4 | `MenuCacheVersionSubscriberTest`; Sichtprüfung ohne Neu-Login (T13) |
| AC-RE1 | T5 | `MigrationTest::testRevokesHiddenTabPermissions` |
| AC-RE2 | T4, T5, T13 | `MigrationTest` (`BasicUserRoleManager::canRead` false für alle Rollen); `MenuCacheVersionSubscriberTest`; Sichtprüfung |
| AC-RE3 | T5, T13 | `MigrationTest` (API-Datengruppen ohne Rechte); Sichtprüfung 403 |
| AC-RE4 | T5 | `MigrationTest` (übrige Datengruppen unverändert) |
| AC-NW1 | T6 | `MigrationTest::testLicenseReadOnlyForEssAndSupervisor` |
| AC-NW2 | T7, T13 | `make lint-js`; Sichtprüfung als ESS/Vorgesetzter |
| AC-NW3 | T6, T13 | `MigrationTest` (`apiv2_pim_employee_license` nur Lesen); Sichtprüfung `POST` → 403 |
| AC-NW4 | T6 | `MigrationTest` (Admin-Zeilen unverändert voll) |
| AC-NW5 | T6 | `MigrationTest` (Skills/Education/Work unverändert) |
| AC-SL1 | T8 | `MigrationTest::testCreatesMasterLists` (Ausbildung) |
| AC-SL2 | T8 | `MigrationTest::testCreatesMasterLists` (Fertigkeiten) |
| AC-SL3 | T8 | `MigrationTest::testCreatesMasterLists` (Lizenzen) |
| AC-SL4 | T8 | `MigrationTest::testCreatesMasterLists` (Austrittsgrund) |
| AC-SL5 | T8 | `MigrationTest::testDoesNotDuplicateExistingMasterListEntries` |
| AC-SL6 | T8 | `MigrationTest` („Other“/„Retired“ unverändert) |
| AC-BF1 | T9 | `MigrationTest::testCreatesCustomFields` |
| AC-BF2 | T9 | `MigrationTest` (`extra_data` exakt, Länge ≤ 250) |
| AC-BF3 | T9, T13 | `MigrationTest` (Display-Field, Screen); Sichtprüfung Speichern |
| AC-BF4 | T9 | `MigrationTest` (`job_custom_fields`-Rechte unverändert) |
| AC-BF5 | T9 | `MigrationTest::testDoesNotDuplicateExistingCustomField` |
| AC-BF6 | T9 | `MigrationTest::testAbortsWhenNotEnoughCustomFieldSlots` (Meldung mit Zahlen, keine Änderungen); Version bleibt durch `_runMigration`-Ablauf |
| AC-BA1 | T10 | `MigrationTest::testCreatesReportingMethods` |
| AC-BA2 | T13 | Sichtprüfung Reiter „Berichtet an“ |
| AC-BA3 | T10 | `MigrationTest` („Direct“/„Indirect“ unverändert, keine Rechteänderung) |
| AC-UE1 | T12 | `MigrationTranslationTest` (Denylist, Stichproben) |
| AC-UE2 | T12 | `MigrationTranslationTest` (Vollständigkeit `general`/`auth`/`pim`/`admin`) |
| AC-UE3 | T11 | `MigrationTranslationTest::testOverwritesExistingGermanTranslation` |
| AC-UE4 | T11 | `MigrationTranslationTest::testClearsGermanTranslationCache` |
| AC-UE5 | T13 | Sichtprüfung mit Sprache Deutsch |
| AC-UE6 | T11 | `MigrationTranslationTest` (Zweitlauf gleich, `fr` unverändert) |
