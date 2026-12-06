# E-Mail-Texte – zum Gegenlesen für Manuela

Stand: 6. Dezember 2026. So sehen die automatischen E-Mails aus, sobald die Formulare von Zoho auf unser eigenes System umgestellt sind. Wortlaut nach Manuelas bisheriger Anmeldebestätigung («Hi …, danke für deine Anmeldung für: …, Lieber Gruss»), ergänzt um alle Angaben zur Buchung. Die Beispiele sind mit Testdaten erzeugt (erfundene Namen, Camp vom April 2027).

**Gestaltung:** Horse & Mind Design – Logo oben (in der Mail eingebettet, keine Bilder aus dem Internet, kein Tracking), weisse Karte mit Old-Rose-Linie, Status-Label (grün = erhalten/bestätigt, orange = Warteliste), Überschrift in Serifenschrift (Fraunces gibt es in Mailprogrammen nicht → Georgia), Angaben in einer beigen Karte, Button «Manuela anrufen» in der Akzentfarbe. Jede Mail hat zusätzlich eine reine Textversion (unten).

| Camp-Anmeldung | Warteliste | Erstgespräch | Hinweis an Manuela |
|---|---|---|---|
| ![](mail-previews/camp-0.png) | ![](mail-previews/waitlist-0.png) | ![](mail-previews/appointment-0.png) | ![](mail-previews/camp-1.png) |

**Bitte prüfen:** Ton, Inhalt, was fehlt. Änderungswünsche einfach notieren – die Texte stehen im Code in `api/app/src/Notifications.php`.

**Offene Fragen:**

1. Nach einer Camp-Anmeldung: Was passiert als Nächstes – Rechnung, Einzahlungsschein, Bezahlung vor Ort? Soll das in der Bestätigung stehen? (Jetzt: «Ich werde dich so bald als möglich kontaktieren.»)
2. Gibt es etwas, das Eltern sofort wissen müssen (Mitbringen, Treffpunkt – neuer Ort svevatoka ab Mitte Dezember)?
3. Erstgespräch verschieben/absagen: Telefon oder «einfach auf diese E-Mail antworten» – passt das?

Absender aller Kunden-Mails ist Manuelas Adresse; Antworten landen direkt bei ihr. Die Hinweise an Manuela + info@ haben als Antwortadresse die Kundin/den Kunden – «Antworten» schreibt also direkt der Familie.

## Textversionen

### Camp-Anmeldung (Platz frei) – an die Familie / den Kunden

**Betreff:** Anmeldebestätigung: Das Land der Gefühle (Mo, 19.4. – Do, 22.4.2027)

```text
Hi Sandra,

danke für deine Anmeldung für:

Camp: Das Land der Gefühle
Datum: Mo, 19.4. – Do, 22.4.2027
Zeit: 08:30–11:30 Uhr
Kinder: Mia (8), Noah (6)
Preis: CHF 360 pro Kind

Ich werde dich so bald als möglich kontaktieren.

Falls du Fragen zum Camp hast, kannst du mich telefonisch erreichen unter +41 76 507 78 37.

Freue mich auf dich und bis bald.

Lieber Gruss,
Manuela Pattynama
```

### Camp-Anmeldung (Platz frei) – Hinweis an Manuela + info@

**Betreff:** Neue Camp-Anmeldung: Das Land der Gefühle Mo, 19.4. – Do, 22.4.2027 – Sandra Keller

```text
Name: Sandra Keller
E-Mail: sandra.keller@example.ch
Telefon: +41 79 111 22 33
Adresse: Weg 1, 8400 Winterthur
Camp: Das Land der Gefühle, Mo, 19.4. – Do, 22.4.2027
Kind: Mia (8)
  Hinweise: Pollenallergie
Kind: Noah (6)
Nachricht: Gerne zusammen.
AGB akzeptiert: Ja
Datenschutz akzeptiert: Ja
Quelle: web:kids-camp · Buchung #1

Antworten auf diese E-Mail gehen direkt an Sandra Keller.

Im CRM öffnen: https://horseandmind.ch/admin/
```

### Camp-Anmeldung (Warteliste) – an die Familie / den Kunden

**Betreff:** Warteliste: Das Land der Gefühle (Mo, 12.7. – Do, 15.7.2027)

```text
Hi Sandra,

danke für deine Anmeldung für:

Camp: Das Land der Gefühle
Datum: Mo, 12.7. – Do, 15.7.2027
Zeit: 09:00–12:00 Uhr
Kinder: Mia (8), Noah (6)

Das Camp ist im Moment leider ausgebucht – du stehst auf der Warteliste. Sobald ein Platz frei wird, melde ich mich bei dir.

Falls du Fragen zum Camp hast, kannst du mich telefonisch erreichen unter +41 76 507 78 37.

Freue mich auf dich und bis bald.

Lieber Gruss,
Manuela Pattynama
```

### Camp-Anmeldung (Warteliste) – Hinweis an Manuela + info@

**Betreff:** Neue Camp-Anmeldung: Das Land der Gefühle Mo, 12.7. – Do, 15.7.2027 – Sandra Keller (Warteliste)

```text
Name: Sandra Keller
E-Mail: sandra.keller@example.ch
Telefon: +41 79 111 22 33
Adresse: Weg 1, 8400 Winterthur
Camp: Das Land der Gefühle, Mo, 12.7. – Do, 15.7.2027 – WARTELISTE
Kind: Mia (8)
  Hinweise: Pollenallergie
Kind: Noah (6)
Nachricht: Gerne zusammen.
AGB akzeptiert: Ja
Datenschutz akzeptiert: Ja
Quelle: web:kids-camp · Buchung #1

Antworten auf diese E-Mail gehen direkt an Sandra Keller.

Im CRM öffnen: https://horseandmind.ch/admin/
```

### Camp-Interesse (noch kein Datum) – an die Familie / den Kunden

**Betreff:** Danke für dein Interesse an den Camps

```text
Hi Sandra,

danke für dein Interesse an den Camps!

Kinder: Mia (8), Noah (6)

Sobald die nächsten Daten feststehen, melde ich mich bei dir.

Falls du Fragen zu den Camps hast, kannst du mich telefonisch erreichen unter +41 76 507 78 37.

Freue mich auf dich und bis bald.

Lieber Gruss,
Manuela Pattynama
```

### Camp-Interesse (noch kein Datum) – Hinweis an Manuela + info@

**Betreff:** Neues Camp-Interesse – Sandra Keller

```text
Name: Sandra Keller
E-Mail: sandra.keller@example.ch
Telefon: +41 79 111 22 33
Adresse: Weg 1, 8400 Winterthur
Kind: Mia (8)
  Hinweise: Pollenallergie
Kind: Noah (6)
Nachricht: Gerne zusammen.
AGB akzeptiert: Ja
Datenschutz akzeptiert: Ja
Quelle: web:kids-camp · Buchung #1

Antworten auf diese E-Mail gehen direkt an Sandra Keller.

Im CRM öffnen: https://horseandmind.ch/admin/
```

### Erstgespräch gebucht – an die Familie / den Kunden

**Betreff:** Anmeldebestätigung: Erstgespräch am Di, 2.3.2027 um 14:00 Uhr

```text
Hi Thomas,

danke für deine Anmeldung für:

Termin: Kostenloses Erstgespräch
Datum: Di, 2.3.2027
Zeit: 14:00–14:30 Uhr
Wo: Am Telefon

Ich rufe dich zur vereinbarten Zeit unter +41 78 222 33 44 an.

Im Anhang findest du den Termin für deinen Kalender.

Falls du den Termin verschieben musst oder Fragen hast, kannst du mich telefonisch erreichen unter +41 76 507 78 37 oder einfach auf diese E-Mail antworten.

Freue mich auf dich und bis bald.

Lieber Gruss,
Manuela Pattynama
```

### Erstgespräch gebucht – Hinweis an Manuela + info@

**Betreff:** Neuer Termin: Erstgespräch Di, 2.3.2027 14:00 – Thomas Meier

```text
Name: Thomas Meier
E-Mail: thomas.meier@example.ch
Telefon: +41 78 222 33 44
Termin: Erstgespräch, Di, 2.3.2027, 14:00 Uhr
Nachricht: Unser Sohn hat oft Bauchweh.
Datenschutz akzeptiert: Ja
Quelle: web:termin · Buchung #1

Antworten auf diese E-Mail gehen direkt an Thomas Meier.

Im CRM öffnen: https://horseandmind.ch/admin/
```

