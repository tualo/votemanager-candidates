# votemanager-candidates

Meta-Paket für das tualo-CMS: stellt die Pug-Templates und SCSS-Dateien für die
**Kandidaten-Profilplattform** bereit. Angenommene Kandidatinnen und Kandidaten
(Status 2 im Paket `tualo/votemanager-application`) melden sich per E-Mail +
Bestätigungscode an und pflegen dort ihr öffentliches Profil inklusive Foto mit
Bildausschnitt.

Baut auf `tualo/votemanager-application` auf (gemeinsamer OTP-Login, Branding,
SCSS-Basis, Auswahllisten). Entwicklungs-/Entscheidungsdokumentation: siehe
[dev-docs/](dev-docs/), Screendesign: siehe [dev-preview/](dev-preview/).

---

# Admin-Anleitung

## 1. Installation

```bash
composer require tualo/votemanager-candidates
```

Komplettes Setup für einen Mandanten (führt auch das Setup von
`votemanager-application` mit aus):

```bash
./tm votemanager-candidates --client=<MANDANT>
```

Paket-eigene Commands (auch einzeln aufrufbar):

| Command | Zweck |
|---|---|
| `install-sql-votemanager-candidates --client=<MANDANT>` | installiert die Feldkonfiguration und Fototabelle und übernimmt vorhandene Profile ins Bewerbungs-JSON |
| `install-pug-votemanager-candidates --client=<MANDANT> [--force]` | installiert die Pug-Templates und ergänzt fehlende Texte für Profilübersicht, Profilformular und Backoffice |
| `install-scss-votemanager-candidates --client=<MANDANT> [--force]` | installiert die SCSS-Dateien in die Tabelle `scss` |
| `install-sql-votemanager-candidates-initial --client=<MANDANT>` | legt die CMS-Seite `/profil` samt Middleware an (einmalig) |

**Wichtig:** Ohne `--force` werden nur fehlende Einträge ergänzt — eigene Anpassungen
an Templates/SCSS in der Datenbank bleiben erhalten. Mit `--force` wird auf den
Paketstand zurückgesetzt. Die Templates und SCSS-Dateien des Pakets
`votemanager-application` müssen installiert sein (macht das Setup automatisch).

## 2. CMS-Seite

Die Plattform läuft als eine CMS-Seite (Standard: Pfad `/profil`, Template
`vm-candidates`, siehe `install-sql-votemanager-candidates-initial`) mit
Unteransichten:

- `/profil` – Übersicht des persönlichen Bereichs
- `/profil?view=edit` – Profil-Formular
- `/profil?view=photo` – Foto hochladen, Bildausschnitt wählen, Foto löschen

Läuft die Seite unter einem anderen Pfad, muss `vmFormAction` im Template
`vm-candidates-config` angepasst werden.

## 3. Konfiguration (Template vm-candidates-config)

Das Branding (Logo, Footer, Mail-Absender, Farben) wird zentral im Paket
`votemanager-application` gepflegt (Template `vm-application-config`,
scss `vm-application/_variables.scss`). In `vm-candidates-config` stehen nur die
Abweichungen der Profilplattform:

| Variable | Bedeutung |
|---|---|
| `vmPortalTitle` | Seitentitel der Profilplattform |
| `vmFormAction` | Pfad der CMS-Seite (Formular-Ziel) |
| `vmStylesheet` | Stylesheet (`./scss/vm.candidates.min.css`) |
| `vmWahlwebsiteUrl`, `vmWahlwebsiteLabel` | Link zur Wahlwebsite in der Vorschau (URL leer = kein Link; Label leer = Standardtext aus `#pugtexts`) |
| `vmWerbemittelUrl` | Ziel des Buttons „Individuelle Werbemittel erstellen"; leer = Button ausgeblendet |

Die Texte der Profilübersicht liegen in `#pugtexts` unter `vm/candidates/overview/`.
Die Texte des Profilformulars liegen unter `vm/candidates/edit-form/`.
Der Pug-Import übernimmt einen vorhandenen Fußtext aus `vm/candidates/overview_foot`,
sofern der neue Schlüssel `vm/candidates/overview/footer` noch nicht belegt ist.

## 4. Zugriff und Status

Arbeiten können nur Kandidaturen mit Status `2` (Angenommen) in `vm_application`.
Alle anderen Status sehen nach dem Login nur die Meldung, dass die Bearbeitung erst
nach der Annahme durch die Kammer möglich ist. Die Freischaltung erfolgt also durch
die Sachbearbeitung über das Setzen von `vm_application.state = 2`.

## 5. Profildaten

- Die Profilfelder stehen direkt in `vm_application.form`: Unternehmenstätigkeit,
  Beschäftigte, Unterwahlgruppe, Bezirk, Website, LinkedIn, Instagram, TikTok,
  Facebook, Wahlslogan, Statement sowie der Foto-Bildausschnitt
  (`foto_x/y/w/h`, `foto_ratio` als Anteile des Originalbilds).
- Die Migration übernimmt vorhandene Profilwerte einmalig. Andere
  Bewerbungsschlüssel bleiben unverändert. `vm_candidate_profile` bleibt als
  Altbestand erhalten, wird aber von den ausgelieferten Ansichten nicht mehr benutzt.
- Die Auswahllisten (Unterwahlgruppen, Beschäftigte, Bezirke) sind dieselben Tabellen
  wie im Bewerbungsportal (`vm_application_*`, siehe README von
  votemanager-application).

### Backoffice

Unter `#votemanager-candidates` werden Kandidaturen aus Zuständen mit
`vm_application_states.use_in_candidates_form = 1` angezeigt. Der Editor
lädt die sichtbaren Felder aus `vm_candidates_fields`; `field_name` ist der
Schlüssel im Bewerbungs-JSON. Konfigurieren Sie dort Typ, Sektion, Reihenfolge,
Pflichtfeld sowie Sicht- und Bearbeitbarkeit. Die Standardinstallation legt keine
Felddefinitionen an. Optional ergänzt [dieses SQL-Skript](src/sql/seed_vm_candidates_fields.sql)
nach der Installation alle elf Eingabefelder des Profilformulars. Bestehende
Felddefinitionen bleiben unverändert. Das Kandidatenfoto wird unabhängig von der
Feldkonfiguration angezeigt und kann mit Leserecht heruntergeladen werden.
Ist ein Bildausschnitt gespeichert, zeigt das
Backoffice diesen Ausschnitt und lädt ihn als PNG herunter. Ohne gespeicherten
Ausschnitt steht weiterhin das Original zur Verfügung.

Für zusätzliche Listenspalten nach `./tm install-sql-votemanager-candidates --client=<MANDANT>`
in `vm_candidates_fields` pro bereits konfiguriertem Feld `field_list_visible = 1`
setzen. Optional schaltet `field_list_filter = 1` den Textfilter im Spaltenmenü
frei. Beispiel:

```sql
update vm_candidates_fields
set field_list_visible = 1, field_list_filter = 1
where field_backend_visible = 1 and field_name in ('vorname', 'name', 'firma');
```

Die Optionen sind standardmäßig aus und gelten nur für im Backoffice sichtbare
Felder. Gefiltert wird über alle freigegebenen Kandidaturen. Bei DS-Comboboxen
bietet das Spaltenmenü eine durchsuchbare Mehrfachauswahl; Liste und Excel-Export
filtern nach den exakt gewählten IDs. Die Tabellenspalte zeigt mit dem generischen
DS-Renderer die Bezeichnung, sonst die ID. Zum Laden von Bezeichnungen und
Optionen benötigt die Rolle Leserechte auf dem jeweiligen DS-Auswahldatensatz.
Nach der Konfiguration die Liste neu öffnen.

**Excel exportieren** enthält alle aktuell gefilterten Kandidaturen, auch über
die sichtbare Seite hinaus. Exportiert werden die Stammdaten ohne die JSON-Spalte
`form` sowie alle im Backoffice sichtbaren Felder aus `vm_candidates_fields`
mit ihren Labels als Überschriften. Für DS-Comboboxen stehen lesbare
Optionsbezeichnungen anstelle der IDs in der Datei.

Das Uhrsymbol in der Spalte **Verlauf** zeigt bei aktuell freigegebenen
Kandidaturen den ersten gespeicherten Stand und die nachfolgenden Änderungen
chronologisch. Neben den Tabellenspalten (ohne `form`) werden alte und neue
Werte der im Backoffice sichtbaren Felder aus `vm_candidates_fields` angezeigt.

Die Spalten **PDF aktuell** und **PDF Einreichung** laden den aktuellen bzw.
den bei der letzten Einreichung gespeicherten Stand herunter. Beide verwenden
die sichtbaren Definitionen aus `vm_candidates_fields` (Label, Sektion,
Reihenfolge). Die gemeinsame Vorlage `vm-application-record-pdf` wird beim
Pug-Import des Bewerbungspakets in `ds_pug_templates` eingespielt.

Mit `votemanager-candidates.read` und dem separaten Recht
`votemanager-candidates.photo.write` können Mitarbeitende bei angenommenen
Kandidaturen (`2`) Fotos hochladen, nach Bestätigung ersetzen und den
3:4-Bildausschnitt wie im Portal direkt auf dem Foto einstellen: den Rahmen
verschieben oder an seinen Ecken ziehen. Ersetzen setzt den bisherigen
Ausschnitt zurück. Die Fotoaktionen stehen als Symbole rechts im Foto-Feldsatz.
Fotoänderungen werden separat gespeichert. Nach dem Hochladen oder Ersetzen
wird die Vorschau direkt aktualisiert. Offene Änderungen an anderen Profilfeldern
bleiben im Formular erhalten und müssen separat gespeichert werden.
Erlaubt sind JPEG, PNG und WebP bis 5 MiB und 40 Megapixel;
PHP-Uploadgrenzen können den Upload zusätzlich beschränken.
Nach dem Update beider Pakete den Scope mit `./tm scopes --client=<MANDANT>`
registrieren und nur den vorgesehenen Rollen zuweisen.
Beim SQL-Upgrade werden nachträglich im Altbestand gespeicherte Ausschnitte
einmalig in `vm_application.form` übernommen, sofern sie zum aktuellen Foto
gehören und im Bewerbungs-JSON noch keine Ausschnittgröße hinterlegt ist.

Weisen Sie `votemanager-candidates.read` für die Ansicht und zusätzlich
`votemanager-candidates.write` zum Speichern, Finalisieren und Anschreiben zu.
Bearbeiten und Finalisieren ist nur für angenommene Kandidaturen (`2`) möglich.
Mit Leserecht auf `mail_inbox` öffnet **Nachrichten** in der Übersicht den
Posteingang gefiltert nach der E-Mail-Adresse der jeweiligen Kandidatur.
**Finalisieren** setzt nach Bestätigung Status `100`, ohne eine E-Mail zu senden.
**Nachricht an** versendet den eingegebenen Text an die hinterlegte Login-Adresse,
ohne den Status zu ändern. Betreff und Dialogtexte liegen unter
`vm/candidates/backoffice/` in `#pugtexts`.

Für bestehende Mandanten zuerst das SQL-Upgrade, dann die Pug-Installation
und `./tm compile --client=<MANDANT>` ausführen. Die aktualisierten Templates
`vm-candidates-logic`, `vm-candidates-overview` und `vm-application-logic`
müssen auch bei bestehenden Installationen eingespielt werden: individuelle
Anpassungen übernehmen oder die jeweiligen Pug-Installer mit `--force`
ausführen. Alte Profil-Templates dürfen während und nach der Umstellung nicht
weiter in `vm_candidate_profile` schreiben.

## 6. Kandidatenfoto

- Upload auf der Seite `?view=photo`; gespeichert wird das Original über den
  DSX-Dateimechanismus (`ds_files`/`ds_files_data`), der Verweis liegt in
  `vm_candidate_photos`.
- Der Bildausschnitt (vier Eckgriffe, Rechteck verschiebbar) wird als Koordinaten im
  Profil gespeichert und bei der Anzeige per CSS angewendet — das Original bleibt
  unverändert.
- Ein neues Foto kann erst nach dem Löschen des vorhandenen hochgeladen werden
  (Button „Foto löschen").
- Das zugehörige JavaScript wird als externe Datei ausgeliefert
  (`/tualocms/page/vm-candidates/photo-crop.js`), es sind keine Inline-Skripte nötig
  (CSP-kompatibel).

## 7. Login / Mail-Versand

Der OTP-Login (E-Mail → Bestätigungscode, Rate-Limiting, Mail-Versand über
`cms.spoolerHtml`) ist mit dem Bewerbungsportal geteilt — Konfiguration und
Entsperren von Adressen: siehe README des Pakets `votemanager-application`
(Tabelle `mail_otp_rate_limit`).

## 8. Templates aktualisieren

```bash
./tm install-pug-votemanager-candidates --client=<MANDANT> --force
./tm install-scss-votemanager-candidates --client=<MANDANT> --force
```

**Achtung:** `--force` überschreibt auch angepasste Templates (inkl.
`vm-candidates-config`) — Anpassungen vorher sichern.

## 9. Fehlersuche Foto-Upload

- **„Das Foto ist zu groß …"**: PHP-Limits `upload_max_filesize` und `post_max_size`
  auf dem Server erhöhen (typische Kandidatenfotos benötigen 10M+).
- **„… Fehlercode N"**: PHP-Upload-Fehlercode, siehe PHP-Dokumentation
  (z.B. 3 = unvollständig übertragen, 6/7 = temp-Verzeichnis/Schreibrechte).
- Wird `post_max_size` überschritten, verwirft PHP den gesamten POST — die Seite
  lädt dann ohne Meldung neu.
- Speichern/Lesen aus den Templates setzt voraus, dass die Tabellen in der
  ds-Registry registriert sind und `ds_access`-Einträge für die Rolle `public-cms`
  existieren. Beides erledigt `install-sql-votemanager-candidates` automatisch
  (bzw. der Backoffice-„DDL-Refresh").
