# E-Mail-Texte – zum Gegenlesen für Manuela

Stand: 6. Dezember 2026. So sehen die automatischen E-Mails aus, sobald die Formulare von Zoho auf unser eigenes System umgestellt sind. Die Beispiele sind mit Testdaten erzeugt (erfundene Namen, Camp vom April 2027).

**Bitte prüfen:** Ton, Inhalt, was fehlt. Änderungswünsche einfach notieren – ich passe die Texte an. Die Texte stehen im Code in `api/app/src/Notifications.php`.

**Offene Fragen:**

1. Nach einer Camp-Anmeldung: Was passiert als Nächstes – Rechnung, Einzahlungsschein, Bezahlung vor Ort? Was soll in der Bestätigung stehen? (Jetzt: «Ich melde mich in den nächsten Tagen mit den weiteren Infos zum Camp.»)
2. Gibt es etwas, das Eltern sofort wissen müssen (Mitbringen, Treffpunkt – neuer Ort svevatoka ab Mitte Dezember)?
3. Erstgespräch verschieben/absagen: «antworte einfach auf diese E-Mail» – passt das?
4. Telefonnummer in der Signatur: +41 76 507 78 37 – stimmt die noch?

Absender aller Kunden-Mails ist Manuelas Adresse; Antworten landen direkt bei ihr. Die Hinweise an Manuela + info@ haben als Antwortadresse die Kundin/den Kunden – «Antworten» schreibt also direkt der Familie.

### Camp-Anmeldung (Platz frei) – an die Familie / den Kunden

**Betreff:** Deine Anmeldung: Das Land der Gefühle (Mo, 19.4. – Do, 22.4.2027)

```text
Hallo Sandra

Danke für deine Anmeldung! Sie ist bei mir angekommen. Ich melde mich in den nächsten Tagen mit den weiteren Infos zum Camp.

Camp: Das Land der Gefühle
Datum: Mo, 19.4. – Do, 22.4.2027
Zeit: 08:30–11:30 Uhr
Kinder: Mia (8), Noah (6)
Preis: CHF 360 pro Kind

Hast du Fragen? Antworte einfach auf diese E-Mail.

Herzliche Grüsse
Manuela

Manuela Pattynama
Horse & Mind – pferdegestütztes Coaching
+41 76 507 78 37 · horseandmind.ch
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

Nachricht:
Gerne zusammen.

Weitere Angaben:
agb: Ja
privacy: Ja

Quelle: web:kids-camp · Buchung #1
CRM: https://horseandmind.ch/admin/

Antworten auf diese E-Mail gehen direkt an Sandra Keller.
```

### Camp-Anmeldung (Warteliste) – an die Familie / den Kunden

**Betreff:** Warteliste: Das Land der Gefühle (Mo, 12.7. – Do, 15.7.2027)

```text
Hallo Sandra

Danke für deine Anmeldung! Das Camp ist im Moment leider voll – du stehst mit deiner Anmeldung auf der Warteliste. Sobald ein Platz frei wird, melde ich mich bei dir.

Camp: Das Land der Gefühle
Datum: Mo, 12.7. – Do, 15.7.2027
Zeit: 09:00–12:00 Uhr
Kinder: Mia (8), Noah (6)

Hast du Fragen? Antworte einfach auf diese E-Mail.

Herzliche Grüsse
Manuela

Manuela Pattynama
Horse & Mind – pferdegestütztes Coaching
+41 76 507 78 37 · horseandmind.ch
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

Nachricht:
Gerne zusammen.

Weitere Angaben:
agb: Ja
privacy: Ja

Quelle: web:kids-camp · Buchung #1
CRM: https://horseandmind.ch/admin/

Antworten auf diese E-Mail gehen direkt an Sandra Keller.
```

### Camp-Interesse (noch kein Datum) – an die Familie / den Kunden

**Betreff:** Danke für dein Interesse an den Camps

```text
Hallo Sandra

Danke für dein Interesse an den Camps! Sobald die nächsten Daten feststehen, melde ich mich bei dir.

Kinder: Mia (8), Noah (6)

Hast du Fragen? Antworte einfach auf diese E-Mail.

Herzliche Grüsse
Manuela

Manuela Pattynama
Horse & Mind – pferdegestütztes Coaching
+41 76 507 78 37 · horseandmind.ch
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

Nachricht:
Gerne zusammen.

Weitere Angaben:
agb: Ja
privacy: Ja

Quelle: web:kids-camp · Buchung #1
CRM: https://horseandmind.ch/admin/

Antworten auf diese E-Mail gehen direkt an Sandra Keller.
```

### Erstgespräch gebucht – an die Familie / den Kunden

**Betreff:** Dein Erstgespräch am Di, 2.3.2027 um 14:00 Uhr

```text
Hallo Thomas

Danke für deine Buchung! Hier sind die Angaben:

Termin: Kostenloses Erstgespräch
Datum: Di, 2.3.2027
Zeit: 14:00–14:30 Uhr
Wo: Am Telefon

Ich rufe dich zur vereinbarten Zeit unter +41 78 222 33 44 an.

Im Anhang findest du den Termin für deinen Kalender.

Falls du den Termin verschieben oder absagen musst, antworte einfach auf diese E-Mail.

Herzliche Grüsse
Manuela

Manuela Pattynama
Horse & Mind – pferdegestütztes Coaching
+41 76 507 78 37 · horseandmind.ch
```

### Erstgespräch gebucht – Hinweis an Manuela + info@

**Betreff:** Neuer Termin: Erstgespräch Di, 2.3.2027 14:00 – Thomas Meier

```text
Name: Thomas Meier
E-Mail: thomas.meier@example.ch
Telefon: +41 78 222 33 44
Termin: Erstgespräch, Di, 2.3.2027, 14:00 Uhr

Nachricht:
Unser Sohn hat oft Bauchweh.

Weitere Angaben:
privacy: Ja

Quelle: web:termin · Buchung #1
CRM: https://horseandmind.ch/admin/

Antworten auf diese E-Mail gehen direkt an Thomas Meier.
```

