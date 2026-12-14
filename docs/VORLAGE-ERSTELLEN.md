# Eine Vorlage erstellen

Anleitung zum POD Mockup Calculator. Die formale Beschreibung der Verfahren steht in
[FUNKTIONSWEISE.md](FUNKTIONSWEISE.md), der Überblick im [README](../README.md).

Eine Vorlage ist ein Ordner. Man erstellt sie einmal je Artikel und Ansicht; danach rechnet jeder, der den Ordner hat,
beliebig viele Motive hinein.

Welche Art?

| Das Produkt ist … | Art | Aufwand |
|---|---|---|
| eben und von vorn oder schräg fotografiert (Brett, Schiefer, Poster, Untersetzer, Schild) | flach | ein Foto, vier Zahlen |
| gewölbt, weich oder teilweise verdeckt (Tasse, Flasche, Decke, Kissen, Kleidung, Brotdose mit runden Kanten) | Szene | neun Bilder rendern, ein Befehl |

## Flache Vorlage

### 1. Foto

Ein Foto des **leeren** Produkts als `photo.jpg` – freigestellt oder in einer Umgebung. 1.000 bis 1.500 Pixel Kantenlänge
reichen für Shop und Anzeigen. Das Produkt sollte eben im Bild liegen; schräg ist in Ordnung, solange die Fläche nicht
gewölbt ist.

### 2. Druckfläche ausmessen

Die Druckfläche ist der Bereich, den die Druckdatei füllt – nicht das ganze Produkt, wenn die Druckerei einen Rand
lässt. Im Bildbearbeitungsprogramm die Pixelkoordinaten ablesen:

- liegt das Produkt gerade: linke obere Ecke, Breite und Höhe → `area`
- liegt es schräg: die vier Ecken im Uhrzeigersinn ab links oben → `corners`

Das Seitenverhältnis muss zur Druckdatei passen. Ist die Druckdatei 220 × 120 mm, dann hat auch das Rechteck im Foto
dieses Verhältnis (bei `area`), sonst wird das Motiv verzerrt. Bei `corners` ergibt sich die Verzerrung aus der
Perspektive.

### 3. Maske (nur wenn nötig)

Reicht die Druckfläche über das Produkt hinaus – rundes Brett, Herz, Baumscheibe mit Naturkante –, braucht es eine
Maske: `mask.png`, so groß wie das Foto, **weiß, wo Produkt ist**, sonst durchsichtig oder schwarz. Weiche Kanten sind
erwünscht (ein, zwei Pixel), sonst franst der Druck am Rand aus.

Liegt die Druckfläche ganz auf dem Produkt, kann die Maske entfallen.

### 4. `template.json`

```json
{
    "type": "flat",
    "name": "Schneidebrett rund, freigestellt, Gravur",
    "photo": "photo.jpg",
    "mask": "mask.png",
    "area": { "left": 156, "top": 156, "width": 712, "height": 712 },
    "print": [2800, 2800],
    "look": { "mode": "burn", "factors": [0.52, 0.36, 0.22] },
    "motif": { "cx": 0.5, "cy": 0.5, "width": 0.68, "height": 0.39 }
}
```

| Angabe | Bedeutung |
|---|---|
| `type` | `flat` |
| `name` | frei, für Listen und Meldungen |
| `photo`, `mask` | Dateinamen im Ordner; `mask` darf fehlen |
| `area` | Druckfläche als Rechteck in Pixeln des Fotos: `left`, `top`, `width`, `height` |
| `corners` | statt `area`: vier Punkte `[x, y]` – oben links, oben rechts, unten rechts, unten links |
| `print` | Maß der Druckdatei in Pixeln, wie die Druckerei sie verlangt. Fürs Rechnen zählt nur das Verhältnis. |
| `look` | Materialwirkung, siehe README. Fehlt sie: `multiply`. |
| `motif` | wohin ein einzelnes Motiv gehört: Mitte (`cx`, `cy`) und Größe (`width`, `height`) als Anteil der Druckfläche. Fehlt es: mittig, 90 %. |

`motif` ist die Stelle für Wissen über den Artikel: Beim runden Brett mit Saftrille soll ein Motiv innerhalb der Rille
bleiben, beim Herz etwas über der Mitte sitzen.

### 5. Prüfen

```bash
php bin/mockup info templates/mein-brett
php bin/mockup render templates/mein-brett muster/code1.png probe.jpg
```

Ein Streifenmuster als Druckdatei zeigt sofort, ob die Fläche stimmt: Die Streifen müssen genau an den Kanten der
Druckfläche enden und gerade laufen.

**Gravurfarbe abstimmen:** Ein Foto eines echten gravierten Stücks neben das gerechnete Bild legen und die drei
`factors` ändern, bis der Braunton passt. Kleinere Werte = dunkler; Blau am kleinsten = wärmer.

## Szene

### 1. Testmuster schreiben

```bash
php bin/mockup patterns 1000 389 muster/
```

Breite und Höhe im **Seitenverhältnis der Druckdatei** (hier 2700 × 1050), lange Seite etwa 1.000 Pixel. Größer bringt
nichts: Die Muster unterscheiden ohnehin nur 256 Stufen je Richtung. Es entstehen neun Dateien: `white`, `black`,
`code0` bis `code5` und `blank`.

<img src="figures/patterns.png" width="760" alt="Die neun Musterdateien: Weiß, Schwarz, sechs farbige Streifenmuster, ein transparentes Bild">

### 2. Die neun Muster in die Szene rendern

Jede der neun Dateien so behandeln, als wäre sie ein Motiv, und das Ergebnis unter demselben Namen ablegen
(`aufnahmen/white.png` … – PNG, JPG oder WebP).

Womit, ist gleich – entscheidend ist, dass alle neun Bilder aus **genau derselben Szene** kommen:

- **Photoshop:** Mockup-Datei mit Smartobjekt. Inhalt des Smartobjekts durch das Muster ersetzen, exportieren, neun
  Mal. Mit einer Aktion oder einem Skript ist das eine Minute.
- **Blender** oder ein anderes 3D-Programm: Muster als Textur des Produkts, rendern.
- **Mockup-Generator eines Fertigers:** Muster als Druckdatei hochladen. Für Printful erledigt das
  `Calibration\PrintfulSource` samt Wartezeiten (ein Auftrag rendert alle Ansichten und Farben eines Artikels auf
  einmal).
- **Echtes Foto:** Geht auch – Muster drucken lassen oder mit einem Beamer aufs Produkt projizieren, Kamera auf dem
  Stativ. Das ist aufwendig und lohnt nur, wenn es die Szene anders nicht gibt.

So sehen die neun Aufnahmen aus, hier für eine Tasse, zusammen mit der daraus berechneten Positionskarte (die Aufnahmen
sind aus der fertigen Vorlage zurückgerechnet, die Originale wurden nicht aufbewahrt):

<img src="figures/tasse-captures.jpg" width="880" alt="Neun Aufnahmen der Muster auf einer Tasse und die dekodierte Positionskarte">

Weitere Beispiele (Decke mit Faltenwurf, schwarzes T-Shirt) zeigt das [README](../README.md#kalibrierung-einer-szene-ein--und-ausgabedaten).

Worauf es ankommt:

| Regel | Warum |
|---|---|
| Kamera, Ausschnitt und Bildgröße bei allen neun gleich | Die Auswertung vergleicht Pixel für Pixel. |
| Muster füllt die ganze Druckfläche, nicht eingepasst oder beschnitten | Sonst stimmt die Zuordnung nicht mit späteren Druckdateien. |
| Kein Rauschen, keine Körnung, kein Weichzeichner, die bei jedem Export anders ausfallen | Sie verfälschen einzelne Bits. Feste Effekte (Schatten, Stoffstruktur) stören nicht. |
| JPG nur mit hoher Qualität (über 90) | Kompression verschmiert die feinen Streifen. |
| `blank` nur bei nicht weißem Produkt nötig | Es zeigt das unbedruckte Material für durchsichtige Stellen des Motivs. |
| Hoch- und Querformat sind zwei Szenen | Die Zuordnung ist eine andere. |

### 3. Auswerten

```bash
php bin/mockup calibrate aufnahmen/ templates/meine-tasse --print=2700x1050 --name="Tasse auf dem Brett" --width=900
```

`--width` ist die Breite des fertigen Bildes; die Aufnahmen werden darauf verkleinert. `--print` ist das Maß der
Druckdatei der Druckerei. Es entsteht der Ordner mit `template.json`, `base.jpg`, `map.bin` und – wenn `blank` dabei
war – `blank.jpg`.

Im Code:

```php
use Deichsysteme\MockupCalculator\Calibration\Decoder;

Decoder::decode('aufnahmen', 900, ['name' => 'Tasse auf dem Brett', 'print' => [2700, 1050]])
    ->save('templates/meine-tasse');
```

### 4. Prüfen

```bash
php bin/mockup map templates/meine-tasse karte.jpg
php bin/mockup render templates/meine-tasse muster/code1.png probe.jpg
```

Die Karte muss ein **glatter Farbverlauf** über das Produkt sein. Was man sonst sehen kann:

| Bild | Ursache | Abhilfe |
|---|---|---|
| Flecken oder Sprünge im Verlauf | Rauschen, starke Kompression, Glanzlicht | Aufnahmen ohne Körnung und als PNG; Glanz im Mockup abschwächen |
| Löcher im Produkt | dort unterscheiden sich Weiß und Schwarz kaum (sehr dunkler Schatten, Spiegelung) | Szene heller ausleuchten |
| Karte reicht über das Produkt hinaus | Hintergrund ändert sich zwischen den Aufnahmen | Schatten oder Spiegelung des Drucks im Hintergrund abschalten |
| Motiv später seitenverkehrt oder gedreht | – | nichts: So liegt die Druckdatei auf dem Produkt. Die Karte bildet ab, was die Szene tut. |
| Motiv später verzerrt | Muster hatte ein anderes Seitenverhältnis als die Druckdatei | Muster neu schreiben, neu einmessen |

### 5. Angaben ergänzen

`template.json` einer Szene:

```json
{
    "type": "scene",
    "name": "Tasse auf dem Brett",
    "print": [2700, 1050],
    "look": { "mode": "multiply" },
    "motif": { "cx": 0.23, "cy": 0.5, "width": 0.3, "height": 0.7 }
}
```

`motif` darf fehlen: Dann nimmt der Rechner die Mitte dessen, was die Kamera von der Druckfläche sieht – bei einer
Tasse die zugewandte Seite. Eintragen sollte man es, wenn das Motiv an einer bestimmten Stelle sitzen soll (Brust
eines T-Shirts, Mitte eines Kissens).

### Mehrere Farben, eine Karte

Gibt es denselben Artikel in zehn Farben im selben Bildausschnitt, misst man einmal ein und tauscht die Fotos:

```php
$rot = $szene->withImages(Image::load('weiss-bedruckt-rot.jpg'), Image::load('leer-rot.jpg'));
```

Dazu braucht man je Farbe die Weiß-Aufnahme und die leere Aufnahme, nicht alle neun.

## Für Druckereien: Vorlagen bereitstellen

Eine Vorlage enthält nichts Vertrauliches – ein Foto, eine Karte, ein paar Zahlen. Sie lässt sich als ZIP oder über
eine Schnittstelle je Artikel ausliefern, zum Beispiel:

```
GET /produkte/PR-10043/vorlagen
→ [ { "name": "Freigestellt", "url": "…/PR-10043-plain.zip" },
    { "name": "Auf dem Tisch", "url": "…/PR-10043-szene.zip" } ]
```

Der Gestalter, der die Mockups heute für die eigene Seite baut, rendert je Artikel und Ansicht einmal zusätzlich die
neun Muster (oder misst bei flachen Artikeln vier Zahlen aus). Danach erzeugt jeder Händler seine Produktbilder selbst,
für beliebig viele Motive und live im eigenen Gestaltungswerkzeug, ohne die Server der Druckerei zu belasten. Ändert
sich ein Artikel, ändert sich eine Vorlage.

Für den Endkunden hat das einen unmittelbaren Nutzen: Die Vorschau im Shop entsteht aus derselben Druckdatei, die
anschließend in die Fertigung geht, und aus dem Foto des tatsächlichen Artikels. Was der Kunde bei der Bestellung
sieht, entspricht dem, was gedruckt wird.
