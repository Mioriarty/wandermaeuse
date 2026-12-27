# wandermäuse

Reiseblog auf Laravel 13 + Inertia 3 + React 19 + TypeScript + Tailwind 4.
Öffentliche Seite auf Deutsch, Verwaltung unter `/admin`.

## Umgebung

- Lokales PHP ist **`/opt/homebrew/bin/php`** (8.3). Das `php` im PATH ist
  XAMPP 8.0 und zu alt für Laravel 13.
- Composer entsprechend als `/opt/homebrew/bin/php /usr/local/bin/composer`.
- Lokal SQLite, in Produktion MySQL.

## Wo was liegt

- Die acht Layout-Muster eines Eintrags: `app/Enums/BlockType.php` plus je eine
  Komponente in `resources/js/Components/Blocks/`. Ein neues Muster heißt: ein
  Case im Enum, eine Komponente, ein Eintrag in `Blocks/index.tsx`, ein Fall
  in `BlockEditor.tsx`, eine Skizze in `BlockTypeDialog.tsx` und eine Zeile in
  `blockConversion.ts` (was das Muster fasst, fürs Umwandeln zwischen Typen) –
  sonst nichts. `tsc` meldet, wenn eins davon fehlt.
- Fotos in Einträgen öffnen per Tippen in der Lightbox (`Lightbox.tsx`,
  eigene Pointer-Gesten, keine Bibliothek). Ein Block holt sie mit
  `useLightbox(bilder, unterschrift)` und gibt `open` als `onOpen` an `Frame`.
- Links im Text setzt nur der Link-Dialog (`LinkDialog.tsx`): angezeigter
  Text und Ziel getrennt, kein Autolink, auch nicht beim Einfuegen
  (fremde `<a>` werden beim Einfuegen entfernt). Ein Link auf einen anderen
  Eintrag traegt `data-post-id`; `App\Support\EntryLinks` setzt die `href`
  bei jeder Auslieferung neu aus dem aktuellen Slug, Gaeste bekommen bei
  unveroeffentlichtem oder geloeschtem Ziel nur den Text. Die gespeicherte
  `href` ist also nur eine Momentaufnahme – nie darauf verlassen.
- Fehler beim Speichern zeigt in der ganzen Verwaltung `SaveNotice.tsx` (im
  `AdminLayout`): abgelehnte Felder, `flash.error`, Serverfehler, fehlende
  Verbindung. Die deutschen Texte dazu stehen in `lang/de/validation.php`; ein
  neues Formularfeld bekommt dort unter `attributes` seinen Namen. Formulare
  nie ineinander schachteln – der Browser laedt dann die Seite neu, statt zu
  speichern (daran scheiterte das Hochladen der Kompositionen).
- Bilder waehlt die Verwaltung ueberall im Modal `ImageSelectModal.tsx`
  (ueber `MediaPicker`/`MultiMediaPicker`), mit derselben Lightbox zum
  Auswaehlen. Die Bildliste teilen sich alle Felder einer Seite ueber
  `MediaLibraryProvider`; hochgeladen wird per JSON an `/admin/bilder`, damit
  ungespeicherte Aenderungen im Editor bleiben.
- Einzelne Stellschrauben der Seite liegen als Schluessel und Wert in der
  Tabelle `settings` (`App\Models\Setting`). Bisher steht dort nur das
  Titelbild der Startseite, waehlbar unter `/admin/startseite`. Welches Bild
  die Startseite zeigt, entscheidet `App\Support\HomeHero` – eine Stelle fuer
  beide Seiten, damit Verwaltung und Startseite nicht auseinanderlaufen.
- Unterkuenfte (`/admin/unterkuenfte`, nur Verwaltung, nichts davon ist
  oeffentlich): Tabelle `bookings`, Arten in `App\Enums\BookingKind`
  (Unterkunft, Workaway, Nachtfahrten). `check_out` ist der Abreisetag und
  selbst keine Nacht. Welche Naechte fehlen, entscheidet allein
  `App\Support\NightCoverage` – Kalender und Uebersicht lesen beide daraus.
  "Heute Nacht" rechnet sie in `America/Mexico_City`, nicht in UTC, sonst
  waere die laufende Nacht abends schon vorbei. Preise stehen wie bezahlt
  (Betrag + Waehrung) und in Euro-Cent; umgerechnet wird von Hand, kein
  Kursdienst (gleicher Grund wie bei den Kartenkacheln).
- Reine Y-m-d-Tage im Frontend mit `formatDay`/`formatPeriod` formatieren,
  nie mit `formatDate` – das rutscht westlich von Greenwich auf den Vortag.
- Die Karte ist selbst gerendertes SVG (`RouteMap.tsx`, d3-geo, GeoJSON in
  `resources/js/lib/americas.geo.json` – Mexiko, Mittelamerika, die Karibik
  und Suedamerika; die USA und Kanada bewusst nicht, die Reise beginnt in
  Mexiko). Das 4:5 des viewBox ist genau das Seitenverhaeltnis dieser
  Landmasse in Mercator: wer Laender hinzunimmt oder entfernt, muss es
  nachrechnen, sonst steht die Karte mit Rand im Kasten. Die Karte ist eine
  Umrisszeichnung: graue Grenzen, kein Hintergrund, kein Rahmen, kein Zoom
  und keine Ortsnamen im Bild. Die Namen stehen in der Liste darunter und als
  `<title>` an jedem Punkt. Oeffentlich erscheinen nur Stationen, an denen wir
  schon angekommen sind (`Stop::started()`, ohne Ankunftsdatum also nicht);
  nur die Verwaltung sieht die kommenden, grau. Gefuellt werden nur besuchte
  Laender (`--color-map-visited`) und das, in dem wir gerade sind
  (`--color-map-current`); der Punkt, an dem wir sind (`Stop::current()`),
  steht im Akzent. Nicaragua und Costa Rica sind zu klein fuer ihre vielen
  Stationen und haben eine feste Nebenkarte im Pazifik unter Mexiko, mit
  feineren Umrissen und den Seen aus `nicaragua-costarica.geo.json` (Natural
  Earth 10m; Ringe im Uhrzeigersinn, wie d3 sie erwartet). Das Land einer
  Station ist freier Text und wird ueber den Namen zugeordnet
  (`mapCountries.ts`); wir schreiben die Laender auf Spanisch ("México"),
  die Karte kennt sie deutsch, spanisch und englisch. Einen Ort mehrmals zu
  besuchen heisst: mehrere Stationen mit gleichem Namen und gleichen
  Koordinaten ("Nochmal hin" in der Verwaltung), Slugs `san-jose`,
  `san-jose-2`, … Die Karte zeichnet sie als einen Punkt, gezaehlt werden
  Orte, nicht Besuche (`placeKey` in PHP und `places.ts`). **Keine Kartenkacheln von Dritten einbauen** – die
  Datenschutzerklärung sagt ausdrücklich zu, dass die Seite keine fremden
  Server kontaktiert. Das Gleiche gilt für Schriften und eingebettete Videos.

## Randbedingungen des Hostings

netcup Shared Hosting, kein Root, keine Dauerprozesse:

- Kein Queue-Worker. Alles Wiederkehrende hängt am Scheduler in
  `routes/console.php`, den ein Cronjob jede Minute anstößt.
- Node und Composer laufen dort nicht. Gebaut wird in GitHub Actions, der
  fertige Stand geht als tar über SSH nach `/wandermaeuse.de/httpdocs`
  (Zugangsdaten in den GitHub-Secrets). Auf dem Webspace gibt es **kein
  rsync**, nur PHP: `deploy/package.sh` packt, `deploy/install.php` spielt ein
  und löscht nur, was der vorige Deploy laut `.deploy-manifest` selbst
  mitgebracht hat. Details in `DEPLOYMENT.md`.
- Bildvarianten werden beim Upload **synchron** erzeugt, nicht per Queue – die
  Queue läuft nur einmal pro Minute.

## Sonstiges

- Öffentliche Seiten müssen auf dem Handy funktionieren (390px, keine
  Querscrollbalken, Tap-Ziele ≥ 44px). Die Verwaltung ist bewusst
  Desktop-first.
- Kein `border-radius`, Hairlines statt Schatten, Farbe nur sparsam über
  `--color-accent` (Lagune, Tuerkis-Petrol). Die Fotos tragen die Farbe, der
  Hintergrund ist fast weiß. Fehler, Warnungen und Loeschen laufen dagegen
  ueber `--color-error` (Terrakotta), nie ueber den Akzent.
- Überschriften laufen in `font-display` (Bodoni Moda, eine Didone mit starkem
  Strichkontrast). Geladen werden nur 400 und 500 – **kein `font-bold`
  darauf**, das wäre ein vom Browser gefälschtes Fett. Alles Funktionale
  (Navigation, Meta-Zeilen, `label-xs`) bleibt in `font-sans` (Inter).
  Die Verwaltung benutzt `font-ui` und behält damit echte fette Schnitte.
- Schriften werden beim Bauen heruntergeladen (`bunny(...)` in
  `vite.config.ts`) und von der eigenen Domain ausgeliefert.
- `php artisan migrate:fresh --seed` legt echte Landschaftsfotos an: der
  Seeder holt sie einmal von Wikimedia Commons (`DemoPhotoLibrary`) und legt
  sie unter `storage/app/private/demo-photos` ab, danach geht es offline. Ohne
  Netz treten farbige Platzhalter an ihre Stelle, Seeden scheitert nie daran.
- Kommentare sind eine Ebene tief verschachtelt (`parent_id` = erster Kommentar
  des Threads, `reply_to_id` = der beantwortete). Bilder von Lesern liegen in
  `comment_images`, bewusst getrennt von `media`, und werden in
  `CommentImageService` immer neu als WebP kodiert – nie die Originaldatei
  ablegen, sonst bleiben GPS-Daten und angehängter Code erhalten. Kommentare
  einzeln über Eloquent löschen, nicht per Query, sonst bleiben die Dateien
  liegen. Neue Kommentare meldet `wandermaeuse:notify-comments` bei jedem
  Scheduler-Lauf in einer Mail an alle Admin-Konten; gemeldet ist, was
  `notified_at` trägt.
- Angemeldet zeigen Startseite, Eintraege und Route auch Entwuerfe, markiert
  mit `DraftFlag`. Der Schalter "Entwuerfe zeigen" in der oeffentlichen
  Navigation nimmt sie fuer die Sitzung aus allen Listen
  (`App\Support\DraftPreview`); unter seiner Adresse bleibt ein Entwurf fuer
  Angemeldete trotzdem lesbar. Auf einem Eintrag selbst steht an seiner
  Stelle "Bearbeiten" (`editHref` an `PublicLayout`).
- `/blog` laeuft rueckwaerts durch die Reise (`Post::reverseChronological()`:
  erster Tag des Zeitraums, sonst Veroeffentlichung), nicht nach
  Veroeffentlichung – Eintraege erscheinen oft erst nach der Weiterreise. Eine
  Laenderueberschrift gilt fuer aufeinanderfolgende Eintraege: kommen wir in
  ein Land zurueck, steht es ein zweites Mal da, ohne Zusatz.
- Newsletter: Double Opt-in ist in Deutschland Pflicht. Unbestätigte Adressen
  dürfen nie eine Kampagne bekommen (`Subscriber::scopeMailable`).
- Vor dem Commit: `php artisan test` und `npx tsc --noEmit`.
