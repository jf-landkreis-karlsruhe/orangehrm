# Plan: Nicht benötigte Felder im Personenprofil ausblenden

- **Spec:** `docs/specs/2026-12-01-unused-fields/spec.md`
- **Branch:** `hide-unused-fields` (Basis `main`, Upstream 5.9 + Fork-Migration `5.9.0.1`)
- **Datum:** 2026-12-02

## Vorgehen

Die Änderung hat zwei unabhängige Teile.

1. **Oberfläche (Vue):** In sieben PIM-Komponenten entfernen wir die betroffenen
   Template-Elemente bzw. Tabellenspalten. Die Datenmodelle, `onSave`-Payloads und
   Validierungsregeln bleiben, wie sie sind. Ausgeblendete Werte werden also weiter so geladen
   und zurückgeschickt wie bisher (AC-PD3, AC-EH3, AC-LG3). Eine Lücke gibt es dabei:
   `EmployeePersonalDetails.vue` verliert heute einen Familienstand, der nicht in seiner festen
   Liste `Single/Married/Other` steht (siehe Entscheidung 3). Das beheben wir mit einem
   kleinen Fallback in `updateModel()`. An Backend, API und Rechten ändert sich nichts.
2. **Beschriftungen (Installer):** Eine neue Fork-Migration `5.9.0.2` schreibt die zwei
   deutschen Übersetzungen per `TranslationUpsertHelper` und verwirft danach den
   `de`-Übersetzungs-Cache. Das Leeren des Caches ziehen wir aus `5.9.0.1` in einen kleinen
   gemeinsamen Fork-Helfer. `5.9.0.2` kommt ans Ende von `MIGRATIONS_MAP`, und die
   Produktversion wird an allen drei Stellen auf `5.9.0.2` angehoben.

## Betroffene Code-Teile

| Bereich | Datei(en) | Änderung |
|---|---|---|
| Persönliche Daten | `src/client/src/orangehrmPimPlugin/pages/employee/EmployeePersonalDetails.vue` | Grid-Items Andere ID, Führerscheinnummer, Ablaufdatum, Nationalität, Familienstand und Geschlecht entfernen; SSN/SIN in das Grid der Personalnummer ziehen; Fallback für unbekannten Familienstand bzw. unbekannte Nationalität in `updateModel()` |
| Ehrungen | `src/client/src/orangehrmPimPlugin/components/SaveSkill.vue`, `EditSkill.vue` | Grid-Item „Jahre Erfahrung“ entfernen |
| Ehrungen (Liste) | `src/client/src/orangehrmPimPlugin/components/EmployeeSkills.vue` | Header `yearsOfExperience` entfernen |
| Lehrgänge | `src/client/src/orangehrmPimPlugin/components/SaveEducation.vue`, `EditEducation.vue` | Grid-Items `major` und `score` entfernen |
| Lehrgänge (Liste) | `src/client/src/orangehrmPimPlugin/components/EmployeeEducation.vue` | Header `score` entfernen |
| Qualifikationen | `src/client/src/orangehrmPimPlugin/pages/employee/EmployeeQualifications.vue` | `<employee-languages>` samt Import und Registrierung entfernen |
| Fork-Helfer | `installer/Util/Fork/TranslationCacheHelper.php` (neu) | `clearTranslationCache(string $langCode)`, Logik 1:1 aus `V5_9_0_1\Migration` |
| Migration 5.9.0.1 | `installer/Migration/V5_9_0_1/Migration.php` | private `clearTranslationCache()` durch den Helfer ersetzen; Verhalten unverändert |
| Migration 5.9.0.2 | `installer/Migration/V5_9_0_2/Migration.php`, `installer/Migration/V5_9_0_2/translation/de.yaml` (neu) | Upsert der zwei Übersetzungen, danach Cache leeren |
| Registry | `installer/Util/AppSetupUtility.php` | `'5.9.0.2' => \OrangeHRM\Installer\Migration\V5_9_0_2\Migration::class` als letzter Eintrag, mit Kommentar |
| Version | `src/lib/config/Config.php`, `build/build.xml`, `src/plugins/orangehrmCorePlugin/test/fixtures/testcases/AboutOrganizationTestCase.yaml` | `5.9.0.1` → `5.9.0.2` |
| Tests | `src/plugins/orangehrmCorePlugin/test/Migration/MigrationMapTest.php`; `src/plugins/orangehrmCorePlugin/test/Migration/V5_9_0_2/MigrationTranslationTest.php` und `fixtures/MigrationTranslationTest.yaml` (neu) | siehe Abdeckung |

Betroffene Tabellen: nur `ohrm_i18n_translate` (zwei `de`-Zeilen) und `hs_hr_config`
(`instance.version`, setzt `AppSetupUtility::_runMigration`). Personendaten werden nicht
angefasst.

## Entwurfsentscheidungen

1. **Template-Elemente löschen statt `v-if="false"`.** Gelöschte Elemente sind im Diff
   eindeutig und erzeugen keine toten Bindings. An jeder Stelle steht ein kurzer
   HTML-Kommentar (`<!-- Fork: … ausgeblendet, docs/specs/2026-12-01-unused-fields -->`).
   So erkennt man bei einem Upstream-Merge sofort, dass die Lücke Absicht ist. Script-Teile
   (Modelle, `rules`, `maritalStatuses`, Props wie `nationalities`, `fluencies`,
   `competencies`) bleiben stehen. Das hält den Diff klein, und die Seiten-Controller
   müssen nicht geändert werden. Ungenutzte Regeln schaden nicht: `oxd-form` validiert nur
   gerenderte Felder.

2. **Layout „Persönliche Daten“ (AC-PD4).** Nach dem Entfernen ergibt sich:
   - Abschnitt 2: ein Grid mit Personalnummer, SSN (`v-if="showSsnField"`) und SIN
     (`v-if="showSinField"`). Das Führerschein-Grid fällt weg. Das bisher separate
     SSN/SIN-Grid wird mit dem Personalnummer-Grid zusammengelegt. Sonst bliebe bei
     abgeschalteten SSN/SIN-Feldern (Standard) ein leeres Grid stehen.
   - Abschnitt 3: Das Grid Nationalität/Familienstand fällt ganz weg. Im zweiten Grid bleibt
     nur Geburtsdatum. Der Trenner vor Abschnitt 3 bleibt, weil der Abschnitt nicht leer ist.
   - Abschnitt 1 (Namen, Spitzname) und Abschnitt 4 (Wehrdienst, Raucher, über
     `showDeprecatedFields`) bleiben unverändert (AC-PD2).
   - Die Klasse `--gender-grouped-field` in `employee.scss` bleibt ungenutzt stehen. Wir
     ändern keine Upstream-Styles.

3. **Werterhalt Familienstand/Nationalität (AC-PD3).** `onSave` schickt
   `maritalStatus: this.employee.maritalStatus?.id` und
   `nationalityId: this.employee.nationality?.id`. `updateModel()` sucht den API-Wert in
   `maritalStatuses` bzw. `nationalities`. Ohne Treffer ist das Ergebnis `undefined`, und
   `EmployeePersonalDetailAPI::update` setzt den Familienstand auf `''` (`getString`-Default)
   bzw. die Nationalität auf `null`. Die API erlaubt aber beliebige Strings bis zur
   Maximallänge als Familienstand (z. B. `Divorced` per Import oder API). Bisher konnte man
   das im Dropdown korrigieren. Ohne sichtbares Feld ginge der Wert beim Speichern still
   verloren. Deshalb bekommt `updateModel()` einen Fallback:
   - `maritalStatus`: ohne Treffer, aber mit gesetztem `data.maritalStatus` wird
     `{id: data.maritalStatus, label: data.maritalStatus}` übernommen;
   - `nationality`: ohne Treffer, aber mit gesetztem `data.nationality` wird
     `{id: data.nationality.id, label: data.nationality.name}` übernommen.

   Das sind wenige Zeilen in einer Methode, ohne Backend-Änderung. Für Geschlecht,
   Führerschein und Andere ID reicht die vorhandene Rundreise: Das Modell wird mit
   `{...employeeModel, ...data}` gefüllt und unverändert zurückgeschickt.

4. **Ehrungen und Lehrgänge: nur Template.** `EditSkill` lädt `yearsOfExperience` und
   schickt `parseInt(...)` zurück. Bei `null` ergibt das `NaN`, im JSON also `null`, wie
   bisher bei leerem Feld. `SaveSkill` schickt bei leerem Modell ebenfalls `null`
   (AC-EH3). `EditEducation` lädt und schickt `major` und `score` unverändert zurück
   (AC-LG3). `SaveEducation` schickt `''` wie bisher bei leeren Feldern. In den Listen
   entfernen wir nur die Header-Objekte. Das Mapping `yearsOfExperience`/`score` in
   `items` bleibt, es wird ohne Header nicht dargestellt.

5. **Sprachen: Element, Import und Registrierung entfernen (AC-SP1).** ESLint
   (`vue/no-unused-components`, `--max-warnings=0`) würde eine registrierte, aber nicht
   verwendete Komponente bemängeln. Deshalb entfernen wir Import und Eintrag in
   `components` mit. Die Props `fluencies`/`competencies` bleiben, damit
   `EmployeeQualificationsController` unverändert bleibt.

6. **Gemeinsamer Cache-Helfer `installer/Util/Fork/TranslationCacheHelper` (AC-MG2).** Die
   Klasse hat eine Methode `clearTranslationCache(string $langCode): void`. Der Code wird
   wörtlich übernommen: Er prüft `is_dir(Config::get(Config::CACHE_DIR) . '/orangehrm')` und
   ruft dann `CacheService::getCache()->clear(I18NService::CORE_I18N_CACHE_KEY_PREFIX . ".$langCode")`
   auf. Wir verwenden eine eigene Klasse statt einer Methode in `TranslationUpsertHelper`,
   weil der Upsert-Helfer nur mit der DB-Verbindung arbeitet und so ohne Cache testbar
   bleibt. `V5_9_0_1\Migration` ruft den Helfer an derselben Stelle auf. Die privaten
   Methode und die nicht mehr benötigten `use`-Zeilen (`Config`, `CacheService`,
   `I18NService`) fallen weg. Der bestehende Test
   `V5_9_0_1\MigrationTranslationTest::testClearsGermanTranslationCache` sichert ab, dass sich
   das Verhalten nicht ändert.

7. **Migration `5.9.0.2` nach dem Muster von `5.9.0.1`.** Klasse
   `OrangeHRM\Installer\Migration\V5_9_0_2\Migration extends AbstractMigration` mit
   `VERSION = '5.9.0.2'` und `TRANSLATION_LANGUAGE = 'de'`. `up()` ruft
   `(new TranslationUpsertHelper($this->getConnection()))->upsertTranslations(__DIR__, 'de')`
   und danach `TranslationCacheHelper::clearTranslationCache('de')` auf. Der Upsert-Helfer
   überschreibt vorhandene `de`-Werte, setzt `customized = 1`, lässt andere Sprachen in Ruhe
   und erzeugt bei einem zweiten Lauf keine Duplikate (AC-BS3, AC-BS4). `de.yaml` enthält
   genau die zwei Einträge aus AC-MG1 im Upstream-Format (`translations:`-Liste). Beide
   Schlüssel (`general.level`, `pim.institute`) existieren als Lang-Strings seit 5.0.0. Die
   Upstream-Texte „Bildungsgrad“/„Institut“ stammen aus `V5_0_0/translation/de.yaml` und
   werden überschrieben.

8. **Version und Map (AC-MG3–MG5, AC-MG7).** `'5.9.0.2'` wird nach `'5.9.0.1'` angehängt, mit
   Kommentar „Fork migration: German labels for education fields … Keep it after `5.9.0.1`.“
   `getVersion()` gibt den Map-Schlüssel zurück, `ohrm_migration_log.version`
   (`VARCHAR(10)`) reicht. Da `getVersionsInRange()` der Array-Reihenfolge folgt, führt
   `upgrade:run` auf einem System mit `5.9.0.1` genau `5.9.0.2` aus. Eine Neuinstallation
   durchläuft die ganze Map. In `MigrationMapTest` wird `testLastMigrationIsGrundkonfiguration`
   zu `testLastMigrationIsUnusedFieldsLabels` (letzter Schlüssel `5.9.0.2`, Klasse
   `V5_9_0_2\Migration`). Die Reihenfolgeprüfung wird auf `5.9` < `5.9.0.1` < `5.9.0.2`
   erweitert. Neu ist ein Test, der
   `(new AppSetupUtility())->getVersionsInRange('5.9.0.1', null, false)` gegen `['5.9.0.2']`
   prüft (AC-MG7, automatisierter Teil). `AppSetupUtility` hat keinen eigenen Konstruktor,
   die Methode lässt sich also ohne Seiteneffekte aufrufen.

9. **Eigener, schlanker Test für `5.9.0.2` (AC-MG6).** Der Test liegt unter
   `test/Migration/V5_9_0_2/MigrationTranslationTest.php` (Gruppen `Core`, `Migration`). Er
   hat eine eigene Fixture mit `I18NLanguage` (en_US, de, fr) und `I18NTranslation: []`,
   dazu `src/test/phpunit/fixtures/LangString.yaml`. Die Migration wird wie in
   `V5_9_0_1\MigrationTest::createMigration()` als anonyme Unterklasse erzeugt, die
   `getConnection()` auf `Doctrine::getEntityManager()->getConnection()` umbiegt. Eine
   gemeinsame Basisklasse wäre für einen Test zu viel Abstraktion, die kleinen
   Abfrage-Helfer (`getTranslation`, `insertTranslation`, `countTranslations`) werden
   kopiert. Wir ändern keine Jest-Tests: Das Repo hat keine Komponententests für PIM-Seiten,
   und eine Test-Infrastruktur für `oxd`/`$can`/`$t` aufzubauen, liegt außerhalb der Spec.
   Die Vue-Änderungen prüfen wir über Lint, Build und die manuelle Prüfung.

## Risiken

- **Upstream-Merges in den Vue-Dateien.** Ändert Upstream eines der entfernten Felder, gibt es
  einen Konflikt. Die Fork-Kommentare zeigen die Absicht. Bei der Auflösung gilt: Das Feld
  bleibt ausgeblendet, Script-Änderungen von Upstream werden übernommen.
- **Wert-Fallback im Familienstand.** Der Fallback greift nur bei unbekannten Werten. Bekannte
  Werte laufen wie bisher. Ein leerer bzw. `null`-Familienstand bleibt `undefined`, im
  Backend also `''`. Das ist der bisherige Upstream-Zustand und kein Datenverlust.
- **Hidden-Field-Validierung.** Ungültige Altwerte (z. B. eine Andere ID > 30 Zeichen per
  API) wurden bisher im Formular gemeldet. Jetzt gehen sie unvalidiert an die API, die
  dieselben Längen prüft und dann mit 422 antwortet. Der Wert ändert sich nicht, die Person
  sieht aber nur eine Fehlermeldung. Das ist unwahrscheinlich, weil die API dieselben
  Grenzen beim Schreiben erzwingt.
- **Übersetzungs-Cache.** Ohne Cache-Verzeichnis (Neuinstallation) wird nicht geleert, so wie
  bei `5.9.0.1`. Die Frontend-Übersetzungen kommen aus `core.i18n.de.*`, ein Browser kann sie
  aber noch eine Weile gecacht haben. Das gilt schon für `5.9.0.1` und wird bei der
  manuellen Prüfung mit hartem Reload berücksichtigt.
- **Denylist-Test von 5.9.0.1.** `V5_9_0_1\MigrationTranslationTest::getEffectiveTranslations()`
  kennt `5.9.0.2` nicht. Die neuen Texte enthalten keine Begriffe der Denylist
  („Lehrgang“, „Bezeichnung (bei Sonstiger Lehrgang)“), es entsteht also kein Fehlalarm. Der
  Test bleibt unverändert.
- **Bestehende Deployments** brauchen nach dem Deploy `php installer/console upgrade:run`
  (AGENTS.md). Sonst bleiben die alten Beschriftungen stehen. Die Vue-Änderungen wirken auch
  ohne Upgrade.
- **Unterbrochenes `make test-php`** kann `installer/cli_install_config.yaml` verändert
  zurücklassen. Dann `.bak` zurückspielen (AGENTS.md).

## Aufgaben

- [x] **T1:** `installer/Util/Fork/TranslationCacheHelper.php` anlegen (GPL-Header wie die
  übrigen Fork-Dateien, Namespace `OrangeHRM\Installer\Util\Fork`). `V5_9_0_1\Migration` auf
  den Helfer umstellen, die private Methode und nicht mehr benötigte Imports entfernen.
  Prüfen: `make test-php ARGS="--filter 'V5_9_0_1'"` grün, insbesondere
  `testClearsGermanTranslationCache`. (AC-MG2)
- [x] **T2:** `installer/Migration/V5_9_0_2/translation/de.yaml` mit genau den zwei Einträgen
  aus AC-MG1 und `installer/Migration/V5_9_0_2/Migration.php` anlegen (Entscheidung 7).
  Prüfen: `php -l` in `make shell-php`, Klasse per Composer-Autoload auffindbar
  (`installer/` ist bereits gemappt, wie bei `V5_9_0_1`). (AC-MG1, AC-MG2, AC-BS1, AC-BS2,
  AC-BS3)
- [x] **T3:** `test/Migration/V5_9_0_2/MigrationTranslationTest.php` mit Fixture anlegen.
  Testfälle:
  - `testSetsBothTranslations`: ohne vorherige `de`-Werte stehen danach „Lehrgang“ und
    „Bezeichnung (bei Sonstiger Lehrgang)“ in der DB, `customized = 1`.
  - `testOverwritesExistingGermanTranslation`: vorher „Bildungsgrad“/„Institut“ mit
    `customized = 0`, danach die neuen Texte.
  - `testSecondRunCreatesNoDuplicates`: Anzahl Zeilen und Werte nach zwei Läufen gleich.
  - `testKeepsOtherLanguages`: `fr`-Werte für beide Schlüssel unverändert, kein neuer
    `fr`-Eintrag.
  - `testClearsGermanTranslationCache`: `de`-Cache-Item weg, `fr` bleibt.
  - `testTranslationFileHasExactlyTwoEntries`: YAML enthält genau
    `general.level` und `pim.institute` mit den Zieltexten.
  - `testVersion`: `getVersion()` = `'5.9.0.2'`.

  Prüfen: `make test-php ARGS="--filter 'V5_9_0_2'"` grün. (AC-MG6, AC-BS3, AC-BS4, AC-MG1)
- [x] **T4:** `'5.9.0.2'` mit Kommentar ans Ende von `AppSetupUtility::MIGRATIONS_MAP`
  hängen. Version in `Config::PRODUCT_VERSION`, `build/build.xml` und
  `AboutOrganizationTestCase.yaml` auf `5.9.0.2` setzen. `MigrationMapTest` anpassen
  (Entscheidung 8): letzter Schlüssel und Klasse, Reihenfolge `5.9` < `5.9.0.1` < `5.9.0.2`,
  `getVersionsInRange('5.9.0.1', null, false) === ['5.9.0.2']`. Prüfen:
  `make test-php ARGS="--filter 'MigrationTranslation|MigrationMap|AboutOrganization'"`
  grün. (AC-MG3, AC-MG4, AC-MG5, AC-MG7)
- [x] **T5:** `EmployeePersonalDetails.vue` umbauen (Entscheidungen 1–3): Felder aus AC-PD1
  entfernen, SSN/SIN ins Personalnummer-Grid ziehen, leere Grids entfernen, Fallback in
  `updateModel()` ergänzen. Payload in `onSave` unverändert lassen. Prüfen: `make lint-js`
  grün. Sichtprüfung erfolgt in T10. (AC-PD1, AC-PD2, AC-PD3, AC-PD4)
- [x] **T6:** In `SaveSkill.vue` und `EditSkill.vue` das Grid-Item „Jahre Erfahrung“
  entfernen, in `EmployeeSkills.vue` den Header `yearsOfExperience` entfernen. Prüfen:
  `make lint-js` grün. (AC-EH1, AC-EH2, AC-EH3)
- [x] **T7:** In `SaveEducation.vue` und `EditEducation.vue` die Grid-Items `major` und
  `score` entfernen, in `EmployeeEducation.vue` den Header `score` entfernen. Prüfen:
  `make lint-js` grün. (AC-LG1, AC-LG2, AC-LG3)
- [x] **T8:** In `EmployeeQualifications.vue` `<employee-languages>`, den Import und die
  Komponentenregistrierung entfernen (Entscheidung 5). Prüfen: `make lint-js` grün.
  (AC-SP1)
- [ ] **T9:** Qualitäts-Gates: `make fix-php` und `make fix-js` (danach kein Diff),
  `make lint-php`, `make lint-js`, `make test-js`, `make test-php` (ganze Suite, mindestens
  `--testsuite Core`), dazu in `make shell-php`
  `php devTools/core/console.php generate-open-api-doc --throw`. (AC-Q1, AC-Q2)
- [ ] **T10:** Manuelle Prüfung nach Spec, Abschnitt „Verifikation“:
  - **Upgrade-Pfad:** `main` (5.9.0.1) mit `make local-build && make local-reset &&
    make local-up` installieren. Dann diesen Branch bauen, `make local-up` und im Container
    `php installer/console upgrade:run` ausführen. Prüfen, dass `instance.version` =
    `5.9.0.2` ist und nur `5.9.0.2` lief (`ohrm_migration_log`). Danach `make local-reset &&
    make local-up` für den Weg über eine Neuinstallation.
  - **Sichtprüfung** auf Deutsch als Admin und als ESS: Persönliche Daten (Felder fehlen,
    keine Lücken, auch mit SSN/SIN in „Optionale Felder“ an bzw. aus), Qualifikationen (kein
    Abschnitt „Sprachen“, Listen und Dialoge von Ehrungen und Lehrgängen), Beschriftungen in
    PIM und Admin → Qualifikationen → Ausbildung, eine andere Sprache (z. B. Englisch)
    unverändert.
  - **Werterhalt:** Per API (`PUT .../personal-details`, Skills, Educations) Nationalität,
    Familienstand (auch einen Wert außerhalb der Liste, z. B. `Divorced`), Geschlecht,
    Führerscheinnummer und -ablauf, Andere ID, Jahre Erfahrung, Fachrichtung und Note setzen.
    Dann die Formulare in der Oberfläche speichern und per `GET` vergleichen.

  (AC-MG7, AC-PD1–PD4, AC-EH1–EH3, AC-LG1–LG3, AC-SP1, AC-BS1–BS3)

## Abdeckung

| AC | Aufgaben | Tests / Prüfung |
|---|---|---|
| AC-PD1 | T5, T10 | `make lint-js`; Sichtprüfung als Admin und ESS |
| AC-PD2 | T5, T10 | Sichtprüfung inkl. Umschalten von „Optionale Felder“ (Spitzname/Wehrdienst/Raucher, SSN, SIN) |
| AC-PD3 | T5, T10 | API-Rundreise `PUT` → UI speichern → `GET` (inkl. Familienstand außerhalb der Liste) |
| AC-PD4 | T5, T10 | Sichtprüfung mit SSN/SIN an und aus (keine leeren Grids/Trenner) |
| AC-EH1 | T6, T10 | Sichtprüfung Dialoge Hinzufügen/Bearbeiten |
| AC-EH2 | T6, T10 | Sichtprüfung Ehrungsliste |
| AC-EH3 | T6, T10 | API-Rundreise Jahre Erfahrung; neuer Eintrag hat `yearsOfExperience = null` |
| AC-LG1 | T7, T10 | Sichtprüfung Dialoge Hinzufügen/Bearbeiten |
| AC-LG2 | T7, T10 | Sichtprüfung Lehrgangsliste |
| AC-LG3 | T7, T10 | API-Rundreise Fachrichtung und Note |
| AC-SP1 | T8, T10 | `make lint-js`; Sichtprüfung Reiter „Qualifikationen“ |
| AC-BS1 | T2, T3, T10 | `V5_9_0_2\MigrationTranslationTest::testSetsBothTranslations`, `testTranslationFileHasExactlyTwoEntries`; Sichtprüfung PIM und Admin |
| AC-BS2 | T2, T3, T10 | wie AC-BS1; Sichtprüfung PIM-Lehrgangsdialog |
| AC-BS3 | T2, T3, T10 | `testOverwritesExistingGermanTranslation`, `testKeepsOtherLanguages`, `testClearsGermanTranslationCache`; Sichtprüfung nach `upgrade:run` ohne weiteren Eingriff |
| AC-BS4 | T3 | `testSecondRunCreatesNoDuplicates` |
| AC-MG1 | T2, T3 | `testTranslationFileHasExactlyTwoEntries`, `testVersion` |
| AC-MG2 | T1, T2, T3 | `V5_9_0_1\MigrationTranslationTest::testClearsGermanTranslationCache` (unverändert grün), `V5_9_0_2\MigrationTranslationTest::testClearsGermanTranslationCache`; Code-Review: Prüfung auf Cache-Verzeichnis im Helfer |
| AC-MG3 | T4 | `MigrationMapTest` (letzter Schlüssel `5.9.0.2`, Klasse `V5_9_0_2\Migration`, Reihenfolge) |
| AC-MG4 | T4 | `MigrationMapTest::testProductVersionMatchesLastMigration`, `AboutOrganization`-Test; `build.xml` im Review |
| AC-MG5 | T4 | `MigrationMapTest` (umgestellte Prüfung, Reihenfolge `5.9` < `5.9.0.1` < `5.9.0.2`) |
| AC-MG6 | T3 | `V5_9_0_2\MigrationTranslationTest` (alle Fälle aus T3) |
| AC-MG7 | T4, T10 | `MigrationMapTest` (`getVersionsInRange('5.9.0.1', …) === ['5.9.0.2']`); Neuinstallation über `make test-php`; manueller Upgrade-Lauf 5.9.0.1 → 5.9.0.2 |
| AC-Q1 | T9 | `make lint-js`, `make test-js` |
| AC-Q2 | T9 | `make lint-php`, `make fix-php` ohne Diff, `make test-php`, `generate-open-api-doc --throw` |
