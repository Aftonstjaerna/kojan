# Kojan

En app för hela familjen: chatt, kalender, bilder, filer, listor, matsedel och sysslor, på en egen server.

- `server/` läggs på webbservern (PHP 7.4+ med pdo_sqlite, https).
- `src/` är gränssnittet, `android/` och `desktop/` är skalen.
- `dist/` innehåller den senaste signerade uppdateringen, som installerade servrar hämtar själva.
- `python3 release.py 1.2.0` ger ut en ny version. Signeringsnycklarna finns inte i repot.
