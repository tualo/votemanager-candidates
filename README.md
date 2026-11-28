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
| `install-sql-votemanager-candidates --client=<MANDANT>` | legt die Tabellen an (`vm_candidate_profile`, `vm_candidate_photos`) |
| `install-pug-votemanager-candidates --client=<MANDANT> [--force]` | installiert die Pug-Templates in `ds_pug_templates` |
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
| `vmWahlwebsiteUrl`, `vmWahlwebsiteLabel` | Link zur Wahlwebsite in der Vorschau (leer = kein Link) |
| `vmWerbemittelUrl` | Ziel des Buttons „Individuelle Werbemittel erstellen"; leer = Button ausgeblendet |

## 4. Zugriff und Status

Arbeiten können nur Kandidaturen mit Status `2` (Angenommen) in `vm_application`.
Alle anderen Status sehen nach dem Login nur die Meldung, dass die Bearbeitung erst
nach der Annahme durch die Kammer möglich ist. Die Freischaltung erfolgt also durch
die Sachbearbeitung über das Setzen von `vm_application.state = 2`.

## 5. Profildaten

- Tabelle `vm_candidate_profile` (Schlüssel `email`): Unternehmenstätigkeit,
  Beschäftigte, Unterwahlgruppe, Bezirk, Website, LinkedIn, Instagram, TikTok,
  Facebook, Wahlslogan, Statement sowie der Foto-Bildausschnitt
  (`foto_x/y/w/h`, `foto_ratio` als Anteile des Originalbilds).
- Beim ersten Login wird das Profil einmalig mit den entsprechenden Angaben aus der
  Bewerbung (`vm_application.form`) vorbelegt.
- Die Auswahllisten (Unterwahlgruppen, Beschäftigte, Bezirke) sind dieselben Tabellen
  wie im Bewerbungsportal (`vm_application_*`, siehe README von
  votemanager-application).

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
