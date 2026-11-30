# Entscheidungen

Entscheidungslog für das Paket `tualo/votemanager-candidates`.
Alle Punkte wurden am 2026-11-28 mit dem Auftraggeber abgestimmt (siehe goals.md:
„frage bei entscheidungen nach, erfinde kein verhalten").

## 1. Wiederverwendung aus tualo/votemanager-application

**Entscheidung:** Das Paket hängt per Composer von `tualo/votemanager-application` ab und
nutzt dessen Bestandteile direkt (keine Kopien):

- **OTP-Login**: Das gemeinsame Partial `vm-application-otp-login.pug` wurde dafür aus
  `vm-application-logic.pug` extrahiert (Refactoring im application-Paket; Verhalten per
  Rendertest unverändert). Es setzt die Variable `otpJustVerified`, auf die beide Pakete
  individuell reagieren. Auch der OTP-Code-Schritt (`vm-application-otp-form.pug`) wird
  wiederverwendet; nur der E-Mail-Schritt hat eigene Texte (`vm-candidates-mail-form.pug`),
  da die Bewerbungstexte dort nicht passen.
- **Wrapper + Branding**: `vm-application-wrapper.pug` und `vm-application-config.pug`
  werden direkt genutzt. Abweichungen (Titel, Formular-Ziel, Stylesheet, Werbemittel-URL)
  liegen in `vm-candidates-config.pug`, das über den `block config` des Wrappers NACH der
  Basis-Konfiguration eingebunden wird. Dafür wurde im application-Paket das Stylesheet
  konfigurierbar gemacht (`vmStylesheet`).
- **SCSS-Basis**: `vm.candidates.scss` baut per `@use` auf `vm-application/layout` und
  `vm-application/form` auf (beide Pakete installieren in dieselbe `scss`-Tabelle; die
  Dateien liegen zur Kompilierzeit in einem Baum).
- **Auswahllisten**: Unterwahlgruppen, Beschäftigte und Bezirke kommen aus den Tabellen
  des application-Pakets.

## 2. Zugriffsbeschränkung (nur Status 2)

**Entscheidung (aus goals.md):** Arbeiten dürfen nur Bewerbungen mit
`vm_application.state = 2` (Angenommen). Für alle anderen Zustände zeigt
`vm-candidates-denied.pug` die Meldung „Die Bearbeitung Ihres Kandidatenprofils ist erst
nach der Annahme Ihrer Kandidatur durch die Kammer möglich." — die Prüfung erfolgt
serverseitig in `vm-candidates-logic.pug`; ohne Status 2 wird keine Aktion ausgeführt.

## 3. Seitenstruktur

**Entscheidung:** Eine CMS-Seite (Standard-Pfad `/profil`, Template `vm-candidates`) mit
Unteransichten über den Parameter `view`:

| Aufruf | Ansicht |
|---|---|
| (ohne) | Übersicht (dev-preview/01) |
| `?view=edit` | Profil-Formular (dev-preview/02) |
| `?view=photo` | Foto hochladen / Zuschnitt (dev-preview/03) |

## 4. Profildaten

**Entscheidung:** Eigene Tabelle `vm_candidate_profile` (Schlüssel `email`, FK auf
`vm_application`). Beim ersten Login werden die Profilfelder einmalig mit den
entsprechenden Angaben aus der Bewerbung (`vm_application.form`) vorbelegt; danach sind
Bewerbung und Profil unabhängig. Aktionswert des Formulars: `action=Speichern`.

## 5. Foto-Speicherung (dsfiles)

**Entscheidung:** Das Foto wird über den DSX-Dateimechanismus gespeichert
(`DSTable::appendFileFromUploadForm` → `__file_data` → `ds_files` / `ds_files_data`),
Verweis in `vm_candidate_photos` (`email`, `file_id`). Die Anzeige erfolgt über den
Pug-Helper `dsfiles()` (PHP-Klasse `Tualo\Office\DS\DSFiles`):
`dsfiles('vm_candidate_photos').getBase64('email', …)` liefert die data-URI. Dafür
stellt die Sicht `view_readtable_vm_candidate_photos` die `__file_*`-Spalten bereit
(Muster: `view_readtable_tualocms_bilder`); `ds.read_table` zeigt auf diese Sicht.
Pro Kandidat genau ein Foto; gemäß Screendesign muss ein vorhandenes Foto erst
gelöscht werden, bevor ein neues hochgeladen werden kann.
Aktionen: `FotoUpload`, `FotoLoeschen`.

**Wichtig (Fehlersuche 2026-11-28):** `dstable()`-Zugriffe aus CMS-Templates benötigen

1. die **ds-Registrierung** der Tabellen (Prozeduren `fill_ds`, `fill_ds_column`,
   `fill_ds_reference_table` — entspricht dem Backoffice-„DDL-Refresh") und
2. **`ds_access`-Einträge** für die Rolle `public-cms` (der CMS-Web-Benutzer).

Ohne beides schlagen Lese-/Schreibzugriffe still fehl (so blieb der Profil-Insert
wirkungslos). Beides wird jetzt automatisch am Ende der `install/ddl.sql` beider
Pakete ausgeführt und ist damit Teil der normalen Installation.

**Ergänzung (2026-11-30):** Auch die **Lesesicht** `view_readtable_vm_candidate_photos`
selbst braucht ds/ds_column-Metadaten — der DSX-Read baut sein SELECT aus den
ds_column-Einträgen der read_table; fehlen sie, liefert der Read nur `_nofields_`.
Deshalb schließt die `install/ddl.sql` mit einem globalen Sync `call fill_ds('')` +
`call fill_ds_column('')` ab (entspricht dem Backoffice-„DDL-Refresh").

## 6. Foto-Zuschnitt: Variante 1, Speicherung als Koordinaten

**Entscheidung:** Umgesetzt wird **Variante 1** des Screendesigns (Zuschnitt direkt auf
der Seite, vier Eckgriffe, Rechteck verschiebbar). Der Zuschnitt wird **nicht** als
zweites Bild gespeichert, sondern als Anteile (0..1) des Originalbilds in
`vm_candidate_profile` (`foto_x/y/w/h` + `foto_ratio` = Seitenverhältnis des Originals).
Die zugeschnittene Darstellung (Übersicht, Vorschau-Karten) erfolgt per CSS aus diesen
Werten (Mixin `candidatePhotoBox` in `vm-candidates-photo-box.pug`). Vorteil: kein
serverseitiges Bildprocessing, Original bleibt erhalten, Zuschnitt jederzeit änderbar.
Aktion: `Zuschnitt` (Button „Bildausschnitt speichern").

Das Skript liegt CSP-konform extern in `src/js/lib/photo-crop.js` (Route
`/tualocms/page/vm-candidates/photo-crop.js`, `Routes/Js.php`). Es übernimmt zusätzlich
den Upload-Komfort: nach „Datei auswählen" wird das Formular automatisch abgesendet
(ohne JavaScript: Datei wählen und „Hochladen" klicken).

## 7. Werbemittel-Button

**Entscheidung:** Der Button „Individuelle Werbemittel erstellen" führt auf eine im
Config-Template gepflegte URL (`vmWerbemittelUrl` in `vm-candidates-config.pug`).
Solange die URL leer ist (Werbemittelmanager laut Text erst ab 18.03.2027 verfügbar),
wird der Button nicht angezeigt. Ebenso ist der Wahlwebsite-Link in der Vorschau
konfigurierbar (`vmWahlwebsiteUrl`/`vmWahlwebsiteLabel`, leer = kein Link).

## 8. Mail-Versand

Wie im application-Paket: `cms.spoolerHtml` an genau einer Stelle (im gemeinsamen
OTP-Partial), Umstellung auf z.B. msgraph-mail bleibt vertagt (geplanter Name der
einheitlichen Funktion: `mailSend`, siehe dev-docs im application-Paket).

## 9. Technische Hinweise

- **js-phpize**: `.delete(...)` kann in Pug-Templates nicht direkt aufgerufen werden
  (`delete` ist ein JS-Schlüsselwort); stattdessen
  `call_user_func([dstable('…'), 'delete'], {…})`. Zusammengesetzte Bedingungen müssen
  einzeln geklammert werden (siehe dev-docs des application-Pakets, Punkt 10).
- Die Installation der Pug-Templates/SCSS folgt exakt dem Muster des application-Pakets
  (Laufzeit-Import, `insert ignore`, `--force` = in-place-Update wegen Fremdschlüssel
  `tualocms_page.pug_file`).

## 10. Validierung

- pug-php-Rendertests (gleiche Engine wie Produktion) für: Login, OTP, Zugriff verweigert
  (Status 1/3), Übersicht (inkl. Namensauflösung der Auswahllisten), Profil-Initialisierung
  aus der Bewerbung, Speichern, Foto-Upload/-Löschen, Zuschnitt speichern, CSS-Zuschnitt
  in der Übersicht — alle grün.
- Browsertest des Zuschnitts mit Playwright: Initialwerte aus der DB, Griff ziehen
  (Größe), Rechteck verschieben (Position, mit Begrenzung) — Werte landen korrekt in den
  versteckten Feldern.
- SCSS beider Pakete kompiliert gemeinsam fehlerfrei (dart-sass, Laufzeit-Layout).

## 11. Keine Inline-Styles (CSP) — 2026-11-28

Die Foto-Boxen (Übersicht, Vorschau-Karten) setzten den Bildausschnitt zunächst über
`style=`-Attribute. Da die CSP Inline-Styles unterbinden kann (gleiches Thema wie bei
Inline-Skripten), wurde umgestellt:

- Das Mixin `candidatePhotoBox` gibt die Crop-Werte als `data-crop-x/y/w/h/ratio`
  am Container (`.profile-photo--cropped`) aus — ohne `style=`-Attribute.
- `js/lib/photo-box.js` (extern, Route `…/vm-candidates/photo-box.js`) wendet die
  Maße per CSSOM an (`element.style.…` ist von der CSP-Direktive `style-src`
  nicht betroffen).
- Statische Regeln liegen in `vm-candidates/_candidates.scss`.
- Fallback ohne JavaScript: das Foto erscheint unbeschnitten skaliert (Breite 100%).
