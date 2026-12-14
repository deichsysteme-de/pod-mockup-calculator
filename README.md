# POD Mockup Calculator

Bibliothek zur lokalen Berechnung fotorealistischer Produktabbildungen (Mockups) für Print-on-Demand-Artikel.
Je Artikel und Ansicht wird einmalig eine Vorlage erzeugt; anschließend ist jede Produktabbildung eine deterministische
Bildoperation mit linearem Aufwand in der Zahl der bedruckten Bildpunkte. Unterstützt werden ebene Druckflächen
(projektive Abbildung) und beliebig gekrümmte, gefaltete oder teilverdeckte Oberflächen (kalibrierte Positionskarte).

Laufzeitabhängigkeiten: PHP ≥ 8.2 mit den Erweiterungen `gd` und `zlib`. Kein Framework, kein Renderdienst, keine
3D-Software zur Laufzeit.

| | | |
|---|---|---|
| <img src="examples/out/fruehstuecksbrett.jpg" width="270" alt="Frühstücksbrettchen mit gravierter Altes-Land-Skyline"> | <img src="examples/out/tasse.jpg" width="270" alt="Weiße Tasse mit Altes-Land-Skyline"> | <img src="examples/out/kuscheldecke-sofa.jpg" width="270" alt="Rote Decke mit Skyline auf einem Sofa, davor ein Kissen"> |
| Flache Vorlage, Materialmodell `burn` | Kalibrierte Szene, Zylinderfläche | Kalibrierte Szene mit Faltenwurf und Verdeckung |
| <img src="examples/out/tshirt-schwarz.jpg" width="270" alt="Schwarzes T-Shirt mit heller Skyline"> | <img src="examples/out/schieferschild.jpg" width="270" alt="Schieferschild mit hell gravierter Skyline"> | <img src="examples/out/strandtuch.jpg" width="270" alt="Blaues Strandtuch mit heller Skyline über einem Hocker"> |
| Kalibrierte Szene, dunkles Trägermaterial | Flache Vorlage, Materialmodell `lighten` | Kalibrierte Szene, Druckfläche nur teilweise sichtbar |

Sämtliche Abbildungen erzeugt `php examples/render.php` aus den Vorlagen in `templates/` und einer einzigen
Motivdatei. Die Bibliothek ist aus den Produktivsystemen von [deinbrettchen.de](https://deinbrettchen.de) und
[stadtsachen.de](https://stadtsachen.de) herausgelöst; entwickelt von [Deichsysteme](https://deichsysteme.de).

## Inhalt

1. [Problemstellung](#problemstellung)
2. [Installation](#installation)
3. [Verwendung](#verwendung)
4. [Vorlagentypen](#vorlagentypen)
5. [Kalibrierung einer Szene: Ein- und Ausgabedaten](#kalibrierung-einer-szene-ein--und-ausgabedaten)
6. [Materialmodelle](#materialmodelle)
7. [Architektur](#architektur)
8. [Laufzeit und Speicherbedarf](#laufzeit-und-speicherbedarf)
9. [Einschränkungen](#einschränkungen)
10. [Tests und Reproduzierbarkeit](#tests-und-reproduzierbarkeit)
11. [Lizenz](#lizenz)

## Problemstellung

Ein Händler mit *m* Motiven und *n* Artikelansichten benötigt *m · n* Produktabbildungen. Die verbreiteten Verfahren
skalieren dafür schlecht: Der Mockup-Dienst eines Fertigers arbeitet asynchron, ist kontingentiert und liefert je
Anfrage ein Bild; die manuelle Befüllung einer Bildbearbeitungsdatei ist nicht automatisierbar. Beide Wege scheiden
für eine Vorschau in Echtzeit aus, etwa in einem Gestaltungswerkzeug im Shop.

Die Bibliothek trennt deshalb die beiden Anteile einer Produktabbildung:

- **Invariant je Ansicht:** Geometrie (Perspektive, Krümmung, Faltenwurf, Verdeckung) und Beleuchtung. Beides wird
  einmalig erfasst und als Vorlage gespeichert.
- **Variabel je Motiv:** die Druckdatei. Sie wird zur Laufzeit über die gespeicherte Geometrie in das Foto abgebildet
  und mit einem Materialmodell verrechnet.

Für einen Fertiger folgt daraus ein einfaches Bereitstellungsmodell: Er veröffentlicht je Artikelansicht eine Vorlage
(ein Verzeichnis mit drei bis vier Dateien, 0,1 bis 1,5 MB). Jeder Händler berechnet seine Abbildungen danach selbst,
ohne Anfrage an den Fertiger und in beliebiger Stückzahl. Da Vorschau und Katalogbild aus derselben Vorlage und
derselben Druckdatei entstehen, zeigt die Abbildung im Shop exakt die Datei, die später in den Druck geht.

## Installation

```bash
composer require deichsysteme/pod-mockup-calculator
```

Solange das Paket nicht über Packagist verteilt wird, als Pfad-Repository:

```json
{
    "repositories": [{ "type": "path", "url": "../pod-mockup-calculator" }],
    "require": { "deichsysteme/pod-mockup-calculator": "*" }
}
```

Ohne Composer genügt es, `src/` zu übernehmen und den Namensraum `Deichsysteme\MockupCalculator\` nach PSR-4 darauf
abzubilden. `ext-curl` wird ausschließlich von `Calibration\PrintfulSource` benötigt.

## Verwendung

### Programmierschnittstelle

```php
use Deichsysteme\MockupCalculator\{Image, Mockup};

// Einzelmotiv (Logo, Schriftzug): Position und Größe entnimmt die Bibliothek der Vorlage (Feld "motif").
$image = Mockup::renderMotif('templates/tasse', 'examples/motive/altes-land.png');
Image::save($image, 'tasse.jpg');

// Vollständige Druckdatei, die die gesamte Druckfläche belegt, etwa aus einem Gestaltungswerkzeug.
$image = Mockup::render('templates/fruehstuecksbrett', 'druckdatei.png');
```

Für Stapelverarbeitung wird die Vorlage einmal geladen und wiederverwendet; das Laden (Dekompression der
Positionskarte) dominiert sonst die Laufzeit:

```php
$template = Mockup::load('templates/tasse');
foreach ($printFiles as $name => $file) {
    Image::save($template->render(Image::load($file)), "out/{$name}.jpg");
}
```

### Kommandozeile

```bash
php bin/mockup render templates/tasse examples/motive/altes-land.png tasse.jpg --motif
php bin/mockup render templates/kuscheldecke-sofa examples/motive/altes-land.png decke.jpg \
    --motif --tint=#f6ecd9 --background=#7a2e2e
php bin/mockup info templates/tasse
```

| Befehl | Funktion |
|---|---|
| `render <template> <image> <output>` | Abbildung berechnen; `--motif` platziert ein Einzelmotiv, `--tint` färbt es um, `--background` setzt eine Grundfarbe |
| `patterns <width> <height> <dir>` | die neun Kalibriermuster schreiben |
| `calibrate <captures> <template>` | Aufnahmen der Muster dekodieren und als Szene speichern (`--width`, `--print`, `--name`) |
| `map <template> <output>` | Positionskarte einer Szene als Falschfarbenbild ausgeben |
| `info <template>` | Kenndaten einer Vorlage ausgeben |

## Vorlagentypen

Beide Typen implementieren die Schnittstelle `Template` und sind für den Aufrufer austauschbar.

### Flache Vorlage (`FlatTemplate`)

Für ebene Druckflächen: Brettchen, Schiefer, Poster, Schilder. Die Vorlage besteht aus einem Foto des unbedruckten
Artikels, der Druckfläche als achsenparallelem Rechteck (`area`) oder allgemeinem Viereck (`corners`), optional einer
Maske und dem Materialmodell. Die Zuordnung zwischen Foto und Druckdatei ist eine Homographie, die aus den vier
Eckpunkten geschlossen berechnet wird; ein Rechteck ist der affine Sonderfall.

| | | | |
|---|---|---|---|
| <img src="docs/figures/flat-area.jpg" width="200" alt="Rundes Schneidebrett, die quadratische Druckfläche rot umrandet"> | <img src="docs/figures/flat-mask.png" width="200" alt="Maske: weißer Kreis auf dunklem Grund"> | <img src="docs/figures/flat-print.png" width="200" alt="Druckdatei: Skyline auf transparentem Grund"> | <img src="docs/figures/flat-result.jpg" width="200" alt="Schneidebrett mit gravierter Skyline"> |
| Foto mit Druckfläche | Maske (Träger der Druckfläche) | Druckdatei | Ergebnis |

### Kalibrierte Szene (`Scene`)

Für alle nicht ebenen Fälle: Zylinder (Tassen, Flaschen), Textilien mit Faltenwurf, teilverdeckte Artikel. Statt
einer parametrischen Abbildung speichert die Szene eine **Positionskarte**: für jeden bedruckten Bildpunkt die
zugehörige Koordinate *(u, v)* in der Druckdatei sowie einen Deckungsgrad. Die Karte wird nicht modelliert, sondern
gemessen, indem neun Kalibriermuster anstelle eines Motivs in die Szene gerendert und die Ergebnisse dekodiert werden
(strukturierte Kodierung mit Gray-Code, siehe nächster Abschnitt). Geometrie und Verdeckung stecken danach
vollständig in der Karte, Beleuchtung und Schattierung im Grundfoto.

Die mathematische Herleitung beider Verfahren steht in [docs/FUNKTIONSWEISE.md](docs/FUNKTIONSWEISE.md).

## Kalibrierung einer Szene: Ein- und Ausgabedaten

Dieser Abschnitt beschreibt vollständig, was für eine neue Szene bereitzustellen ist.

### Eingabe: neun Musterdateien

`php bin/mockup patterns <width> <height> <dir>` schreibt neun PNG-Dateien im Seitenverhältnis der Druckdatei
(lange Seite etwa 1000 Pixel; höhere Auflösung bringt keinen Gewinn, da je Achse 256 Stufen kodiert werden):

<img src="docs/figures/patterns.png" width="800" alt="Die neun Kalibriermuster: Weiß, Schwarz, sechs farbige Streifenmuster, ein transparentes Bild">

| Datei | Inhalt | Funktion bei der Dekodierung |
|---|---|---|
| `white.png` | Vollfläche Weiß | obere Referenz je Bildpunkt und Farbkanal; wird zugleich das Grundfoto der Szene |
| `black.png` | Vollfläche Schwarz | untere Referenz; die Differenz zu `white` liefert Druckbereich und Deckungsgrad |
| `code0.png` | Bits *u₇ u₆ u₅* in R, G, B | höchstwertige Bits der horizontalen Koordinate |
| `code1.png` | Bits *u₄ u₃ u₂* | |
| `code2.png` | Bits *u₁ u₀ v₇* | Übergang zur vertikalen Koordinate |
| `code3.png` | Bits *v₆ v₅ v₄* | |
| `code4.png` | Bits *v₃ v₂ v₁* | |
| `code5.png` | Bit *v₀* in R | niedrigstwertiges Bit der vertikalen Koordinate |
| `blank.png` | transparent (bis auf ein einzelnes deckendes Pixel in der Ecke, damit die Datei nicht als leer abgewiesen wird) | Aufnahme des unbedruckten Artikels; erforderlich, sobald das Trägermaterial nicht weiß ist |

Die Koordinaten sind als 8-Bit-Gray-Code abgelegt, jeweils ein Bit je Farbkanal. Sechs Musterbilder tragen damit
2 × 8 Bit, also 256 × 256 unterscheidbare Zellen der Druckfläche.

### Zu liefern: neun Aufnahmen je Szene

Jede Musterdatei wird mit dem Werkzeug, das die Szene ohnehin erzeugt, wie ein Motiv in die Szene gerendert
(Smartobjekt einer Bildbearbeitung, Textur in einer 3D-Szene, Mockup-Generator eines Fertigers) und unter gleichem
Namen abgelegt (`white`, `black`, `code0` … `code5`, `blank`; PNG, JPEG oder WebP). Bedingungen:

- identischer Bildausschnitt und identische Auflösung für alle neun Aufnahmen,
- das Muster füllt die gesamte Druckfläche, ohne Einpassung oder Beschnitt,
- keine stochastischen Effekte, die sich zwischen den Aufnahmen ändern (Rauschen, Körnung),
- verlustbehaftete Formate nur mit hoher Qualität (JPEG ≥ 90).

Zusätzlich wird das Pixelmaß der Druckdatei benötigt (zum Beispiel 2700 × 1050). Daraus erzeugt
`php bin/mockup calibrate <captures> <template> --print=2700x1050` die Vorlage: `template.json`, `base.jpg`,
`map.bin` und gegebenenfalls `blank.jpg`.

Die folgenden Tafeln zeigen die neun Aufnahmen und die daraus dekodierte Positionskarte für drei Geometrieklassen.
Die Aufnahmen sind Reproduktionen: Jedes Muster wurde durch die fertige Karte zurückgerechnet, da die
Originalaufnahmen nach der Kalibrierung nicht archiviert wurden.

**Zylinderfläche (Tasse).** Die Kamera erfasst nur einen Teil der Abwicklung; die Streifenbreite nimmt zum Rand der
Rundung hin ab.

<img src="docs/figures/tasse-captures.jpg" width="880" alt="Neun Aufnahmen der Kalibriermuster auf einer Tasse und die dekodierte Positionskarte">

**Textil mit Faltenwurf und Verdeckung (Decke).** Das Kissen verdeckt einen Teil der Druckfläche; dort unterscheiden
sich `white` und `black` nicht, der Bereich fällt aus der Karte heraus.

<img src="docs/figures/kuscheldecke-sofa-captures.jpg" width="880" alt="Neun Aufnahmen der Kalibriermuster auf einer Decke und die dekodierte Positionskarte">

**Dunkles Trägermaterial (T-Shirt).** Die Druckfläche belegt nur einen Teil des Artikels. `blank` zeigt das
unbedruckte Textil und wird an transparenten Stellen der Druckdatei eingesetzt.

<img src="docs/figures/tshirt-schwarz-captures.jpg" width="880" alt="Neun Aufnahmen der Kalibriermuster auf einem schwarzen T-Shirt und die dekodierte Positionskarte">

### Ergebnis: Positionskarte und Verzeichnung

Die mittlere Spalte zeigt die Karte in Falschfarben (Rot ∝ *u*, Grün ∝ *v*). Die linke Spalte bildet ein
Prüfraster aus Quadraten mit einbeschriebenen Kreisen ab: Die lokale Verzeichnung der Abbildung ist daran abzulesen,
dass Quadrate zu allgemeinen Vierecken und Kreise zu Ellipsen werden.

| Prüfraster | Positionskarte | Motiv |
|---|---|---|
| <img src="docs/figures/tasse-grid.jpg" width="280" alt="Prüfraster auf der Tasse, zum Rand hin gestaucht"> | <img src="docs/figures/tasse-map.jpg" width="280" alt="Positionskarte der Tasse als Farbverlauf"> | <img src="docs/figures/tasse-result.jpg" width="280" alt="Tasse mit Skyline"> |
| <img src="docs/figures/kuscheldecke-sofa-grid.jpg" width="280" alt="Prüfraster auf der Decke, den Falten folgend"> | <img src="docs/figures/kuscheldecke-sofa-map.jpg" width="280" alt="Positionskarte der Decke, das Kissen ausgespart"> | <img src="docs/figures/kuscheldecke-sofa-result.jpg" width="280" alt="Rote Decke mit Skyline, das Kissen liegt davor"> |
| <img src="docs/figures/tshirt-schwarz-grid.jpg" width="280" alt="Prüfraster auf der Druckfläche des schwarzen T-Shirts"> | <img src="docs/figures/tshirt-schwarz-map.jpg" width="280" alt="Positionskarte des T-Shirts"> | <img src="docs/figures/tshirt-schwarz-result.jpg" width="280" alt="Schwarzes T-Shirt mit heller Skyline"> |

Die schrittweise Anleitung einschließlich Fehlerbildern steht in
[docs/VORLAGE-ERSTELLEN.md](docs/VORLAGE-ERSTELLEN.md).

## Materialmodelle

Das Materialmodell (`look.mode` in `template.json`) bestimmt, wie die Farbe *D* der Druckdatei mit der Farbe *F* des
Fotos verrechnet wird. Alle Größen sind je Farbkanal auf [0, 1] normiert; *α* ist der Deckungsgrad am Bildpunkt,
*Y(D)* = 0,299 *R* + 0,587 *G* + 0,114 *B* die Luma der Druckfarbe.

| | | | |
|---|---|---|---|
| <img src="docs/figures/look-burn.jpg" width="200" alt="Skyline braun in helles Holz graviert"> | <img src="docs/figures/look-multiply.jpg" width="200" alt="Skyline blau lasierend auf hellem Holz"> | <img src="docs/figures/look-lighten.jpg" width="200" alt="Skyline hellgrau in dunklen Schiefer graviert"> | <img src="docs/figures/look-opaque.jpg" width="200" alt="Skyline gelb deckend auf dunklem Schiefer"> |
| `burn` | `multiply` | `lighten` | `opaque` |

| Modus | Verfahren | Berechnung je Kanal | Parameter |
|---|---|---|---|
| `multiply` | lasierender Druck auf hellem Träger | *F′ = F · (1 − α · (1 − D))* | keine |
| `burn` | Lasergravur auf Holz | *t = α · (1 − Y(D))*, *F′ = F · (1 − t · (1 − k))* | `factors` *k* ∈ [0, 1]³: Remission bei voller Gravurtiefe |
| `lighten` | Gravur auf Schiefer oder eloxiertem Metall | *t = α · s · (1 − Y(D))*, *F′ = F + t · (Z − F)* | `color` *Z*: Zielfarbe, `strength` *s* |
| `opaque` | deckender Druck, etwa UV-Druck mit Weißunterlegung | *F′ = F + α · s · (D − F)* | `strength` *s*, Vorgabe 0,94 |

`multiply` und `burn` sind multiplikativ und erhalten deshalb die Textur des Fotos (Maserung, Schattierung,
Faltenwurf). Die Gravurmodelle werten ausschließlich die Luma des Motivs aus.

## Architektur

| Klasse | Verantwortung |
|---|---|
| `Mockup` | Fassade: Vorlage laden, Druckdatei oder Einzelmotiv abbilden |
| `Template` | Schnittstelle beider Vorlagentypen: `render()`, `printSize()`, `motifBox()`, `look()` |
| `FlatTemplate` | Homographie zwischen Foto und Druckfläche, Maskierung |
| `Scene` | Positionskarte mit Grundfoto; Serialisierung in das Verzeichnisformat |
| `Look` | Materialmodelle |
| `Sampler` | bilineare Abtastung der Druckdatei mit vormultipliziertem Alpha |
| `PrintFile` | Druckdatei aus einem Einzelmotiv erzeugen: einpassen, umfärben, Grundfarbe |
| `Image` | Laden, Speichern und Skalieren unter Erhalt des Alphakanals |
| `Calibration\GrayCode` | Erzeugung der Kalibriermuster, Gray-Code-Kodierung |
| `Calibration\Decoder` | Dekodierung der Aufnahmen zu einer `Scene` |
| `Calibration\Capture`, `Calibration\Source` | Automatisierung der Aufnahme über eine austauschbare Quelle |
| `Calibration\PrintfulSource` | Quelle für den Mockup-Generator von Printful (API v2) |

Mitgelieferte Vorlagen in `templates/`: `fruehstuecksbrett`, `schneidebrett-rund`, `schieferschild` (flach) sowie
`tasse`, `tshirt`, `tshirt-schwarz`, `kuscheldecke-sessel`, `kuscheldecke-sofa`, `strandtuch` (Szenen).

## Laufzeit und Speicherbedarf

Der Aufwand einer Abbildung ist *O(N)* in der Zahl *N* der bedruckten Bildpunkte zuzüglich der einmaligen
Vorfilterung der Druckdatei. Gemessen mit PHP 8.4 auf einem Arbeitsplatzrechner, Vorlage bereits geladen:

| Vorlage | Ausgabe | *N* | Rechenzeit | Spitzenspeicher |
|---|---|---|---|---|
| `fruehstuecksbrett` (flach) | 1024 × 1024 | 210 000 | 0,3 s | 50 MB |
| `tasse` (Szene) | 900 × 900 | 96 000 | 0,3 s | 80 MB |
| `kuscheldecke-sofa` (Szene) | 900 × 900 | 317 000 | 1,0 s | 120 MB |

Eine Szene belegt 0,3 bis 1,5 MB, eine flache Vorlage 0,1 bis 0,3 MB. Die Kalibrierung selbst hält mehrere
Gleitkommafelder in Bildgröße und hebt dafür das Speicherlimit auf 1 GB an; sie läuft einmal je Szene und nicht im
Produktivbetrieb.

## Einschränkungen

- **Eine Szene ist eine feste Ansicht.** Anderer Blickwinkel oder anderer Faltenwurf erfordern eine neue Kalibrierung.
  Farbvarianten desselben Artikels im selben Bildausschnitt teilen sich die Karte (`Scene::withImages()`).
- **Auflösung der Kodierung.** Kodiert werden 256 Stufen je Achse; die Dekodierung interpoliert unter der Annahme
  einer lokal stetigen Abbildung auf Zwischenwerte. Im Referenztest liegt der Maximalfehler unter 2/256 der
  Druckbreite. Das genügt für Produktabbildungen bis etwa 1500 Pixel Kantenlänge, nicht für die Druckvorstufe.
- **Eine Koordinate je Bildpunkt.** Transparente oder spiegelnde Artikel, bei denen ein Bildpunkt mehrere Stellen der
  Druckfläche zeigt, werden nicht abgebildet.
- **Keine Synthese von Oberflächeneffekten.** Glanz und Spiegelungen des Fotos bleiben erhalten; Effekte, die erst
  der Druck erzeugt (Metallic, Folie, Relief einer Stickerei), werden nicht simuliert.
- **Gravurmodelle sind empirisch.** Die Faktoren je Material sind Erfahrungswerte, keine Messwerte.

## Tests und Reproduzierbarkeit

```bash
composer install
composer test             # PHPUnit: Materialmodelle, Homographie, Maskierung, Kalibrierung, alle Vorlagen
composer examples         # berechnet examples/out neu
php docs/figures.php      # berechnet die Abbildungen der Dokumentation neu
```

Die Kalibrierung wird gegen eine synthetische Szene mit bekannter Abbildung geprüft (schattierter Zylinder, von dem
60 % der Abwicklung sichtbar sind). Sämtliche Abbildungen der Dokumentation sind aus dem Repository reproduzierbar.

## Lizenz

Der Quelltext steht unter der MIT-Lizenz, siehe [LICENSE](LICENSE). **Die Fotografien und Motive in `templates/`,
`examples/` und `docs/figures/` sind davon ausgenommen.** Herkunft und Nutzungsrechte je Datei dokumentiert
[templates/HERKUNFT.md](templates/HERKUNFT.md).

© 2026 [Deichsysteme](https://deichsysteme.de), Christian Renneberg
