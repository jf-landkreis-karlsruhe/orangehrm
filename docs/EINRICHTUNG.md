# Anleitung: Neues OrangeHRM als Personenregister einrichten

- **Stand:** 2026-12-01
- **Bezug:** `docs/KONZEPT.md`, `docs/specs/2026-11-29-grundkonfiguration/spec.md`, `README.md`

Diese Anleitung führt von einer leeren Installation zum Personenregister, wie es in
`docs/KONZEPT.md` vorgesehen ist. Den größten Teil erledigt die Fork-Migration `5.9.0.1`
automatisch bei der Installation. Von Hand bleibt nur, was von den realen Gemeinden,
Arbeitskreisen und Personen abhängt.

## 1. Überblick: was automatisch passiert, was von Hand

| Bereich | Automatisch (Migration 5.9.0.1) | Von Hand (Admin) |
|---|---|---|
| Module | Urlaub, Zeit, Recruiting, Leistung, Spesen, Buzz aus; Verzeichnis, Wartung, Mobil bleiben an | – |
| Reiter im Personenprofil | Notfallkontakte, Angehörige, Einwanderung, Gehalt, Steuerbefreiungen, Mitgliedschaften für alle Rollen ausgeblendet | – |
| Rechte | Nachweise (Lizenzen) für ESS und Vorgesetzte nur lesbar | Benutzerrolle (Admin/ESS) je Login |
| Stammlisten | Lehrgänge, Ehrungen, Nachweise, Austrittsgrund „Amtswechsel“ | – |
| Benutzerdefinierte Felder | Eintritt JF, Eintritt FF, Dienstgrad, Einwilligung liegt vor seit | – |
| Berichtsarten | „Gemeinde“, „Arbeitskreis“ | – |
| Übersetzungen | Deutsche Texte mit unseren Begriffen (Person, Funktion, Gemeinde …) | Deutsch als Sprache einstellen |
| Organisation | – | Struktur, Funktionen |
| Personen und Logins | – | Personen, Funktions-Benutzer, „Berichtet an“, Keycloak |

Die Migration läuft genau einmal. Was ein Admin danach in der Oberfläche ändert, bleibt so
und wird beim nächsten Upgrade nicht zurückgesetzt.

## 2. Voraussetzungen

- **Image** `ghcr.io/jf-landkreis-karlsruhe/orangehrm` ab Version `5.9.0.1`. Ältere Images
  (z. B. `5.8`, `5.9`) enthalten die Grundkonfiguration nicht.
  > Stand 2026-12-01: Die Migration liegt noch auf dem Branch `reconfigure-by-migration`.
  > Ein Image gibt es erst nach dem Merge und einem Tag `v5.9.0.1`. Bis dahin lokal mit
  > `make local-build && make local-up` (siehe `README.md`, „Local live app“).
- **Leere Datenbank** (MariaDB oder MySQL) und ihre Zugangsdaten.
- **Fachliche Listen:**
  - Baum der Gemeinden, Abteilungen, Arbeitskreise und Fachgebiete;
  - Funktionen und wer sie innehat (Personalbögen);
  - Funktions-E-Mail-Adressen (werden zu Benutzernamen);
  - wer Admin wird: Schriftführung, Kreisjugendwarte, ein festgelegter Arbeitskreisleiter.
- **Keycloak:** Client-ID und Secret für den Jugendfeuerwehr-Keycloak, falls der Login
  darüber laufen soll.

## 3. Installation

1. `.env` anlegen (siehe `README.md`, „Docker Installation“):

   ```
   ORANGEHRM_DB_HOST=db
   ORANGEHRM_DB_NAME=orangehrm
   ORANGEHRM_DB_USER=orangehrm
   ORANGEHRM_DB_PASSWORD=<geheim>
   ORANGEHRM_ADMIN_USER=<erster Admin>
   ORANGEHRM_ADMIN_PASSWORD=<geheim>
   ORANGEHRM_ADMIN_FIRST_NAME=<Vorname>
   ORANGEHRM_ADMIN_LAST_NAME=<Nachname>
   ```

   Die Admin-Variablen wirken nur beim ersten Start. Ohne Vor- und Nachname heißt die
   Person des ersten Admins „OrangeHRM Admin“. Am besten nimmt man gleich die
   Schriftführung.

2. Container starten. Der `docker-entrypoint.sh` wartet auf die Datenbank und ruft
   `installer/cli_install.php` auf. Dabei laufen alle Migrationen bis `5.9.0.1`, also auch
   die Grundkonfiguration.

3. Im Log prüfen, dass die Installation ohne Fehler durchlief, und mit dem ersten Admin
   anmelden.

### Variante: bestehende Installation auf 5.9 aktualisieren

Läuft bereits ein OrangeHRM 5.9 aus unserem Fork, installiert der Entrypoint nichts neu.
Dann nach dem Wechsel auf das neue Image im Container ausführen:

```
php installer/console upgrade:run
```

Personendaten bleiben dabei unverändert. Ein zweiter Lauf meldet, dass nichts zu tun ist.

## 4. Von Hand einrichten

Die Schritte bauen aufeinander auf; die Reihenfolge einhalten.

### 4.1 Sprache auf Deutsch stellen

Admin → Configuration → Localization → Language: **Deutsch**, speichern.

Die Migration liefert die Texte, stellt die Sprache aber bewusst nicht um. Ab jetzt
erscheinen die Menüs mit unseren Begriffen; die folgenden Pfade sind auf Deutsch
angegeben.

### 4.2 Organisationsstruktur anlegen

Admin → Organisation → Struktur → Bearbeiten. Jede Person bekommt genau eine Einheit, ihre
„Heimat“ (Konzept, Abschnitt 2):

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

Arbeitskreise und Fachgebiete werden nur dann als Einheit gebraucht, wenn es reine
AK-Mitarbeiter gibt. Alle anderen Mitglieder hängen über „Berichtet an“ dran (4.6).

### 4.3 Funktionen anlegen

Admin → Stelle → Funktionen → Hinzufügen:

- Schriftführung
- Kreisjugendwart
- Arbeitskreisleiter (bzw. Fachgebietsleiter)
- Mitarbeiter im Arbeitskreis
- Gemeinde-Jugendwart
- Abteilungsjugendwart

Jede Person hat genau eine Funktion, ihre Hauptfunktion.

### 4.4 Personen anlegen

PIM → Person hinzufügen, je Personalbogen eine Person. Danach im Profil:

| Reiter | Was eintragen |
|---|---|
| Persönliche Daten | Name, Geburtsdatum; Eintritt in die Jugendfeuerwehr, Eintritt in die Freiwillige Feuerwehr (Text, z. B. `01.04.2010`), Dienstgrad |
| Kontaktdaten | Anschrift, Telefon, Handy; **Arbeits-E-Mail = Funktions-E-Mail**, weitere E-Mail = privat |
| Stelle | Funktion, Gemeinde/Arbeitskreis (Organisationseinheit), Im Amt seit; Einwilligung liegt vor seit |
| Qualifikationen | Lehrgänge (Ausbildung), Ehrungen (Fertigkeiten, „am … in …“ im Kommentar), Nachweise (Lizenzen, „gültig bis“ = Ablaufdatum, Juleica-Nummer = Lizenznummer), Überörtliche Tätigkeiten (Berufserfahrung) |

Nachweise und „Einwilligung liegt vor seit“ kann später nur ein Admin ändern. Diese Felder
trägt also am besten gleich der Admin beim Anlegen ein.

### 4.5 Funktions-Logins anlegen

Admin → Benutzerverwaltung → Benutzer → Hinzufügen, je Funktion mit Login ein Benutzer:

- **Benutzername = Funktions-E-Mail**, exakt so, wie Keycloak sie im E-Mail-Claim liefert
  (Groß-/Kleinschreibung beachten). Sonst schlägt der Keycloak-Login fehl.
- **Person** = die Person, die die Funktion gerade innehat.
- **Benutzerrolle:**

  | Funktion | Rolle |
  |---|---|
  | Schriftführung, Kreisjugendwarte, ein festgelegter Arbeitskreisleiter | Admin |
  | Gemeinde-Jugendwart, übrige Arbeitskreisleiter | ESS (Vorgesetzter wird man automatisch in 4.6) |
  | Abteilungsjugendwart | ESS |
  | Mitarbeiter im Arbeitskreis | kein Benutzer |

- Status: Aktiviert. Ein Passwort ist Pflicht, auch wenn sich alle über Keycloak anmelden.

### 4.6 „Berichtet an“ pflegen

Im Profil der untergeordneten Person → Berichtet an → Vorgesetzte hinzufügen:

| Wer | berichtet an | Berichtsart |
|---|---|---|
| Abteilungsjugendwart | Gemeinde-Jugendwart seiner Gemeinde | Gemeinde |
| Mitglied eines Arbeitskreises | Leiter des Arbeitskreises | Arbeitskreis |

Wer mehrere Rollen hat, bekommt mehrere Einträge. Nur direkte Vorgesetzte zählen;
indirekte Ketten geben keine Rechte. Die Berichtsart ändert keine Rechte, sie
unterscheidet später nur die E-Mail-Verteiler.

### 4.7 Keycloak-Login einrichten

Admin → Konfiguration → Social-Media-Authentifizierung → Hinzufügen: Name (z. B.
„Jugendfeuerwehr-Login“), Provider-URL des Keycloak-Realms, Client-ID, Client-Secret.
Benutzer werden dabei nicht automatisch angelegt; ohne Schritt 4.5 kommt niemand hinein.

## 5. Prüfen

- [ ] Info-Dialog (Benutzermenü oben rechts → Info) zeigt Version **5.9.0.1**.
- [ ] Hauptmenü zeigt nur Admin, PIM, Verzeichnis, Wartung, Dashboard (und „Mein Profil“);
      kein Urlaub, Zeit, Recruiting, Leistung, Spesen, Buzz.
- [ ] Personenprofil zeigt nur Persönliche Daten, Kontaktdaten, Stelle, Berichtet an,
      Qualifikationen.
- [ ] Admin → Qualifikationen: 4 Lehrgänge, 8 Ehrungen, 3 Nachweise. PIM → Konfiguration:
      Austrittsgrund „Amtswechsel“, Berichtsarten „Gemeinde“ und „Arbeitskreis“,
      4 benutzerdefinierte Felder.
- [ ] Oberfläche spricht von „Person“, „Funktion“, „Gemeinde/Arbeitskreis“, „Ehrungen“,
      „Nachweise“, „Lehrgänge“.
- [ ] Als Abteilungsjugendwart anmelden: eigene Nachweise sichtbar, aber ohne
      Hinzufügen/Bearbeiten/Löschen; Ehrungen selbst eintragbar.
- [ ] Als Gemeinde-Jugendwart anmelden: eigene Abteilungsjugendwarte unter PIM sichtbar und
      bearbeitbar.
- [ ] Keycloak-Login mit einer Funktions-E-Mail klappt.
- [ ] Mobil-App-Login klappt weiterhin (falls genutzt).

## 6. Fehlerbehebung

| Symptom | Ursache und Abhilfe |
|---|---|
| Version bleibt `5.9`, Module sind alle an | Image ohne Migration `5.9.0.1`. Neueres Image nehmen, dann `php installer/console upgrade:run`. |
| Upgrade bricht mit Meldung zu benutzerdefinierten Feldern ab | OrangeHRM erlaubt höchstens 10 Felder; die Migration braucht 4 freie Plätze und nennt benötigte und freie Zahl. Ungenutzte Felder unter PIM → Konfiguration → Benutzerdefinierte Felder löschen, dann `upgrade:run` erneut. |
| Texte erscheinen englisch oder mit alten Begriffen | Sprache nicht auf Deutsch gestellt (4.1). Andere Sprachen ändert die Migration nicht. |
| Altes Menü trotz Upgrade | Einmal neu laden; das Menü wird beim nächsten Seitenaufruf neu aufgebaut. |
| Keycloak-Login: Benutzer nicht gefunden | Benutzername in OrangeHRM weicht vom E-Mail-Claim ab (4.5). |
| Module oder Rechte wieder anders als hier beschrieben | Ein Admin hat sie nach der Migration geändert. Die Migration läuft nicht erneut; von Hand zurückstellen. |

## 7. Danach: Amtswechsel

Für den laufenden Betrieb beschreibt `docs/KONZEPT.md`, Abschnitt 6, den Amtswechsel: neue
Person anlegen, Funktions-Benutzer umstellen, „Berichtet an“ übertragen, bisherige Person
mit Grund „Amtswechsel“ austreten lassen.
