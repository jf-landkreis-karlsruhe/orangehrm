# Vision: Personenregister der Jugendfeuerwehr Landkreis Karlsruhe

- **Stand:** 2026-11-16
- **Status:** Entwurf

Dieses Dokument beschreibt, **was** wir mit diesem OrangeHRM-Fork erreichen wollen und für
wen. **Wie** wir das in OrangeHRM umsetzen, beschreibt ein späteres technisches Konzept.
Konkrete Änderungen am Code werden wie bisher als Specs unter `docs/specs/` festgehalten.

## 1. Zweck

Ein zentrales, aktuelles Register aller Funktionsträger der Jugendfeuerwehr Landkreis
Karlsruhe mit den Daten aus dem Personalbogen für Jugendfeuerwehrwarte.

Es ist **kein HR-System**. Urlaub, Arbeitszeit, Recruiting, Leistungsbeurteilung, Spesen
und Ähnliches brauchen wir nicht.

## 2. Leitprinzipien

- **Konfiguration vor Code.** Wir schneiden OrangeHRM vor allem über Einstellungen zu,
  blenden nicht benötigte Module aus und passen die deutschen Übersetzungen an unsere
  Begriffe an, z. B. „Mitarbeiter“ → „Person“ und „Filiale“ → „Gemeinde“. Code ändern
  wir nur dort, wo Konfiguration nicht reicht.
- **Nah an Upstream bleiben.** Der Fork übernimmt regelmäßig neue OrangeHRM-Versionen
  (siehe `AGENTS.md`). Je weniger wir am Code ändern, desto einfacher bleibt das.
- **Datensparsamkeit.** Wir erfassen nur die Daten aus dem Personalbogen. Jede Person
  sieht nur die Daten, die sie für ihre Aufgabe braucht.
- **Die Funktion bleibt, die Person wechselt.** Logins und E-Mail-Adressen gehören zu
  einem Amt, nicht zu der Person, die es gerade ausübt.

## 3. Organisationsstruktur

Das Register bildet zwei Säulen ab.

**Kreisebene**

```
Schriftführer/in
Kreisjugendwarte (3)
└── Arbeitskreis- bzw. Fachgebietsleiter (je genau ein Arbeitskreis/Fachgebiet)
    └── Mitarbeiter im Arbeitskreis
```

Arbeitskreise und Fachgebiete behandeln wir gleich, eine Unterscheidung ist nicht nötig.

**Gemeindeebene**

```
Gemeinde-Jugendwart (z. B. Gemeinde Karlsbad)
└── Abteilungsjugendwarte (z. B. Abteilung Langensteinbach, Abteilung Ittersbach)
```

Eine Person kann **mehrere Rollen** haben, z. B. Gemeinde-Jugendwart und gleichzeitig
Mitarbeiter in einem Arbeitskreis. Sie steht trotzdem nur einmal im Register.

## 4. Rollen und Rechte

| Rolle | Login | Sieht | Bearbeitet |
|---|---|---|---|
| Schriftführer/in | ja | alles | alles |
| Kreisjugendwart (3) | ja | alles | alles |
| ein festgelegter Arbeitskreisleiter (z. B. für Verwaltung/IT) | ja | alles | alles |
| Arbeitskreis-/Fachgebietsleiter | ja | eigenen Arbeitskreis vollständig, sonst das Verzeichnis | sich selbst und die Mitarbeiter des eigenen Arbeitskreises |
| Mitarbeiter im Arbeitskreis | nein | – | – (gepflegt vom Arbeitskreisleiter oder von der Schriftführung) |
| Gemeinde-Jugendwart | ja | eigene Abteilungsjugendwarte vollständig, sonst das Verzeichnis | sich selbst und die eigenen Abteilungsjugendwarte |
| Abteilungsjugendwart | ja | sich selbst, sonst das Verzeichnis | sich selbst |

„Verzeichnis“ heißt: Name und E-Mail aller Funktionsträger mit Login (siehe Abschnitt 8).
Mitarbeiter im Arbeitskreis stehen nicht im Verzeichnis. Ihre Namen sehen nur der
eigene Arbeitskreisleiter, die Kreisjugendwarte und die Schriftführung.

Hat eine Person mehrere Rollen, gelten die Rechte aller ihrer Rollen zusammen.

## 5. Funktions-Logins und Amtswechsel

- Jede Funktion mit Login bekommt von uns eine Funktions-E-Mail-Adresse und einen Login
  über den Jugendfeuerwehr-Keycloak: Schriftführung, Kreisjugendwarte,
  Arbeitskreis-/Fachgebietsleiter, Gemeinde-Jugendwarte und Abteilungsjugendwarte.
- Wechselt die Person im Amt, bleiben Login und E-Mail gleich. Die neue Person wird
  eingetragen und mit dem Funktions-Login verknüpft.
- Von der bisherigen Person behalten wir als **Historie des Amtes** nur den Namen und die
  Amtszeit (von–bis). Weitere Daten der ausgeschiedenen Person brauchen wir nicht.
- Die Historie sieht nur, wer die Funktion auch bearbeiten darf: die Person selbst, ihr
  Gemeinde-Jugendwart bzw. Arbeitskreisleiter, die Kreisjugendwarte und die Schriftführung.

## 6. Daten pro Person

Grundlage ist der *Personalbogen für Jugendfeuerwehrwarte* (Stand 2024).

**Feuerwehr**
- Freiwillige Feuerwehr der Gemeinde/Stadt, Abteilung
- Eintritt in die Jugendfeuerwehr, Eintritt in die Freiwillige Feuerwehr
- Dienstgrad
- Im Amt seit (z. B. „Jugendfeuerwehrwart seit“), bei Mitarbeit im Arbeitskreis Beginn und
  Ende der Mitarbeit

**Persönliches und Kontakt**
- Name, Vorname, Geburtsdatum
- Straße/Hausnummer, PLZ/Wohnort
- Telefon privat, Handy, E-Mail

**Absolvierte Lehrgänge**
- Feste Liste: Jugendfeuerwehrwart, Grundlehrgang Jugendarbeit 1, Grundlehrgang Jugendarbeit 2
- Weitere Lehrgänge als freie Einträge

**Erhaltene Ehrungen**, jeweils mit Datum („am“) und Ort („in“), aus einer festen Liste:
- Ehrennadel der JF Landkreis Karlsruhe in Silber / in Gold
- Jugendnadel der JF Baden-Württemberg
- Floriansplakette der JF Baden-Württemberg
- Ehrennadel der JF Baden-Württemberg in Silber / in Gold
- Ehrennadel der Deutschen JF in Silber / in Gold

**Überörtliche Tätigkeiten** in Arbeitskreisen der JF Landkreis Karlsruhe, jeweils mit
Tätigkeit/Arbeitskreis und von–bis.

**Fristen**, jeweils „gültig bis“. Diese Nachweise pflegen nur die Personen mit
Vollzugriff (Abschnitt 4). Die Person selbst und ihre Vorgesetzten sehen sie nur. Ehrungen
dagegen trägt jeder selbst ein.
- Juleica, zusätzlich immer mit **Juleica-Nummer**
- Erweitertes Führungszeugnis
- Fortbildung zum Schutz vor sexualisierter Gewalt

**Einwilligung zur Datenverarbeitung:** „liegt vor seit …“ (siehe Abschnitt 7).

**Bewusst nicht erfasst:** Beförderungshistorie, Gehalt, Urlaub, Arbeitszeit und alle
übrigen HR-Daten von OrangeHRM.

## 7. Wie die Daten ins System kommen

- **Neuaufnahme über den Papier-Personalbogen.** Die Einwilligung zur Datenverarbeitung
  braucht eine Unterschrift. Deshalb schicken neue Funktionsträger den Personalbogen wie
  bisher an die Schriftführung. Diese trägt die Daten ein und vermerkt, dass die
  Einwilligung vorliegt.
- **Pflege durch die Funktionsträger.** Danach halten die Funktionsträger ihre Daten im
  Rahmen ihrer Rechte (Abschnitt 4) selbst aktuell. Mitarbeiter im Arbeitskreis ohne Login
  werden vom Arbeitskreisleiter oder von der Schriftführung gepflegt.
- **Kein Personenwechsel ohne neuen Bogen.** Weil Logins zur Funktion gehören, könnte ein
  Nachfolger sonst einfach die Daten der bisherigen Person überschreiben. Deshalb dürfen
  **Name und Geburtsdatum** nur die Schriftführung und die Kreisjugendwarte ändern. Alles
  andere, etwa die Anschrift nach einem Umzug oder die Handynummer, pflegt jeder selbst.
  Ein neuer Amtsinhaber braucht einen neuen Personalbogen und wird als neue Person
  angelegt (Abschnitt 5).

## 8. Was das System liefert

- **Verzeichnis:** Name und E-Mail aller Funktionsträger mit Login, sichtbar für alle, die
  einen Login haben. Mitarbeiter im Arbeitskreis stehen nicht darin.
- **E-Mail-Verteiler** zum Kopieren oder als CSV, etwa für Einladungen:

  | Verteiler | Sichtbar für |
  |---|---|
  | Alle Gemeinde- und Abteilungsjugendwarte | Kreisjugendwarte, Schriftführung |
  | Arbeitskreis/Fachgebiet X (Leiter und Mitarbeiter) | Leiter dieses Arbeitskreises, Kreisjugendwarte, Schriftführung |
- **Fristenübersicht:** Bei wem laufen Juleica, Führungszeugnis oder die Fortbildung zu
  sexualisierter Gewalt bald ab, oder sind sie schon abgelaufen? Die Übersicht ist für
  Schriftführung und Kreisjugendwarte gedacht. Automatische Erinnerungen per E-Mail gibt
  es vorerst nicht.

## 9. Nicht-Ziele (vorerst)

- Urlaub, Arbeitszeit, Anwesenheit, Recruiting, Leistungsbeurteilung, Spesen, Buzz
- Automatische Erinnerungsmails zu Fristen
- Digitale Einwilligung, z. B. beim ersten Login
- Erzeugen des Personalbogens als PDF aus dem System
- Ehrungsvorschläge oder Berechnung fälliger Ehrungen
- Verwaltung der Jugendlichen (Mitglieder der Jugendfeuerwehren)

## 10. Offene Fragen

Geklärt: Mitarbeiter im Arbeitskreis stehen nicht im Verzeichnis (Abschnitt 4). Die
Historie sieht nur, wer die Funktion bearbeiten darf (Abschnitt 5).

Noch offen; einen Umsetzungsvorschlag macht das technische Konzept in `docs/KONZEPT.md`:

- Lassen sich die Rechte aus Abschnitt 4 mit den Bordmitteln von OrangeHRM abbilden
  (Admin, ESS, Vorgesetzte, Verzeichnis, Rechte pro Datengruppe), oder brauchen wir
  eigene Rollen?
- Wie bilden wir Personen mit mehreren Rollen in der Organisationsstruktur ab?
- Wann löschen wir die Daten ausgeschiedener Personen (DSGVO), und nutzen wir dafür das
  Lösch-Modul von OrangeHRM?

## 11. Nächster Schritt

Ein technisches Konzept bildet die Abschnitte 3 bis 8 auf OrangeHRM ab. Dazu gehören
Organisationseinheiten, benutzerdefinierte Felder, Qualifikationen, Mitgliedschaften,
Vorgesetzten-Beziehungen, das Verzeichnis, die Modul-Schalter und die Übersetzungen. Es
zeigt außerdem, wo Konfiguration nicht reicht. Diese Code-Änderungen beschreiben wir
anschließend als Specs unter `docs/specs/`.
