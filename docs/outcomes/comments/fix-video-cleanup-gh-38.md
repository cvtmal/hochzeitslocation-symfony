Hoi Junus

Videos eines abgeschickten Fragebogens werden nach 90 Tagen gelöscht. Bisher geschah das ohne Vorwarnung. Jetzt siehst du es kommen.

**Neu**

- **E-Mail 14 Tage vorher:** Sie geht an unsere Kontaktadresse und nennt die Person, die Videos und das Datum. Der Knopf öffnet die Einladung. Pro Fragebogen kommt eine E-Mail, und keine, wenn die Videos schon gelöscht sind.
- **Datum beim Video:** In der Karte «Dateien» steht unter jedem Video «wird am … gelöscht», sobald der Fragebogen abgeschickt ist.
- **Einzelne Dateien löschen:** Bei jedem Foto und Video eines abgeschickten Fragebogens gibt es den Knopf «Löschen», mit Rückfrage. Zurückholen geht nicht. Die Zeile bleibt mit «gelöscht am» stehen. Ein schon angelegter Entwurf behält seine Bilder.

Beim Übernehmen als Entwurf werden gelöschte Fotos ausgelassen, auch ein gelöschtes Autorenfoto.

**Anschauen** (lokal, nach `make db-migrate` und `make seed`)

- `/admin/einladungen`, Einladung von Dario Beispiel, Karte «Dateien»
- Die E-Mail kommt erst 76 Tage nach dem Abschicken. Mit den Demodaten siehst du sie deshalb nicht.

**Gestaltung anpassen**

- Karte und Rückfrage: `templates/admin/contributions/invitation/_files.html.twig`
- E-Mail: `templates/contributions/email/video_reminder.html.twig`

**Texte anpassen**

In `translations/contributions+intl-icu.de.yaml`: `files.deletes_on`, `files.delete` und `files.dialog.*` für die Karte, `submission.mail.video_reminder.*` für die E-Mail, `flash.file_deleted` für die Meldung nach dem Löschen.

Keine Vorlage wurde neu geschrieben. In `_files.html.twig` sind das Datum, der Knopf und die Rückfrage dazugekommen, in `_takeover.html.twig` haben sich wenige Zeilen geändert.
