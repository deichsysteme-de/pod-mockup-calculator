# Funktionsweise

Dieses Dokument beschreibt die Verfahren des POD Mockup Calculator formal: das Bildmodell, die beiden
Abbildungstypen, die Kalibrierung einer Szene über Gray-kodierte Muster und das Dateiformat. Für die Anwendung genügt
das [README](../README.md).

## Inhalt

1. [Bildmodell](#1-bildmodell)
2. [Materialmodelle](#2-materialmodelle)
3. [Flache Vorlage: projektive Abbildung](#3-flache-vorlage-projektive-abbildung)
4. [Kalibrierte Szene: Positionskarte](#4-kalibrierte-szene-positionskarte)
5. [Kalibrierung](#5-kalibrierung)
6. [Abtastung der Druckdatei](#6-abtastung-der-druckdatei)
7. [Dateiformat](#7-dateiformat)
8. [Grenzen des Modells](#8-grenzen-des-modells)
9. [Einordnung](#9-einordnung)

## 1. Bildmodell

Gegeben sind

- das Foto der Ansicht, *F : Ω → [0, 1]³*, auf dem Pixelraster *Ω = {0, …, W−1} × {0, …, H−1}*,
- die Druckdatei mit Farbe *D : [0, 1)² → [0, 1]³* und Deckkraft *a : [0, 1)² → [0, 1]* über normierten Koordinaten
  *(u, v)* (Ursprung links oben, *u* entlang der Breite),
- eine **Rückwärtsabbildung** *φ : Ω_P → [0, 1)²*, die jedem Bildpunkt der im Foto sichtbaren Druckfläche
  *Ω_P ⊆ Ω* die Koordinate in der Druckdatei zuordnet,
- ein Deckungsgrad *c : Ω_P → [0, 1]*, der den Rand der Druckfläche und Verdeckungen beschreibt,
- ein Materialmodell *B*, das Fotofarbe und Druckfarbe verrechnet (Abschnitt 2).

Die Produktabbildung *I* entsteht je Bildpunkt *p ∈ Ω_P* aus

```
m(p) = c(p) · a(φ(p))
I(p) = B(F(p), D(φ(p)), m(p))
```

und *I(p) = F(p)* außerhalb von *Ω_P*. Die beiden Vorlagentypen unterscheiden sich darin, wie *φ* und *c*
dargestellt werden: parametrisch als Homographie mit Maske (Abschnitt 3) oder tabelliert als Positionskarte
(Abschnitt 4). Gerechnet wird durchgehend in Rückwärtsrichtung, also vom Zielbildpunkt zur Quelle. Dadurch wird jeder
Zielbildpunkt genau einmal geschrieben; Lücken oder Mehrfachtreffer wie bei einer Vorwärtsabbildung entstehen nicht.

Alle Operationen arbeiten direkt auf den 8-Bit-Werten der Eingabedateien (sRGB), ohne Linearisierung. Für die
multiplikativen Modelle ist das eine bewusste Näherung, die mit den Ergebnissen üblicher Bildbearbeitungsprogramme
(Ebenenmodus „Multiplizieren“) übereinstimmt.

## 2. Materialmodelle

Mit Fotofarbe *F*, Druckfarbe *D*, Deckungsgrad *α = m(p)*, jeweils je Farbkanal, und der Luma
*Y(D) = 0,299 D_R + 0,587 D_G + 0,114 D_B* (Rec. 601):

**`multiply`: lasierender Farbauftrag.**

```
F′ = F · (1 − α · (1 − D))  =  (1 − α) · F + α · F · D
```

Für *α = 1* ist das das Produkt *F · D*. Weiß (*D = 1*) ist das neutrale Element, Schwarz (*D = 0*) das absorbierende.
Physikalisch entspricht das einer Farbschicht, die das vom Träger remittierte Licht kanalweise filtert. Da *F* als
Faktor erhalten bleibt, überträgt sich die gesamte Helligkeitsstruktur des Fotos (Maserung, Schattierung, Faltenwurf)
auf den Druck.

**`burn`: Lasergravur auf Holz.**

```
t  = α · (1 − Y(D))
F′ = F · (1 − t · (1 − k)),   k ∈ [0, 1]³
```

Die Gravur kennt keine Farbe, nur eine Tiefe *t ∈ [0, 1]*, die aus der Luma des Motivs folgt. Der Vektor *k* gibt
die Remission des Materials bei voller Tiefe je Kanal an, für Birke etwa *k = (0,57; 0,39; 0,23)*. Wegen
*k_B < k_G < k_R* verschiebt sich der Farbton nach Braun. Auch dieses Modell ist multiplikativ.

**`lighten`: Gravur auf Schiefer oder eloxiertem Metall.**

```
t  = α · s · (1 − Y(D))
F′ = F + t · (Z − F)
```

Lineare Interpolation zwischen Fotofarbe und Zielfarbe *Z*; die Stärke *s < 1* lässt die Struktur des Materials
anteilig bestehen.

**`opaque`: deckender Farbauftrag.**

```
F′ = F + α · s · (D − F)
```

Gewöhnliche Alpha-Überblendung mit einer um *s* reduzierten Deckkraft (Vorgabe 0,94).

## 3. Flache Vorlage: projektive Abbildung

### 3.1 Homographie

Die Abbildung einer ebenen Druckfläche in das Foto einer Lochkamera ist eine projektive Transformation
(Homographie) der Ebene. In homogenen Koordinaten:

```
⎛x·w⎞   ⎛a b c⎞ ⎛u⎞
⎜y·w⎟ = ⎜d e f⎟ ⎜v⎟ ,     x = (a·u + b·v + c) / (g·u + h·v + 1)
⎝ w ⎠   ⎝g h 1⎠ ⎝1⎠       y = (d·u + e·v + f) / (g·u + h·v + 1)
```

Die Matrix *M* hat acht Freiheitsgrade und ist durch vier Punktkorrespondenzen in allgemeiner Lage eindeutig
bestimmt. Die Vorlage gibt die Bildpunkte *q₀ … q₃* der Ecken des Einheitsquadrats an, im Uhrzeigersinn ab links
oben: *(0,0) ↦ q₀*, *(1,0) ↦ q₁*, *(1,1) ↦ q₂*, *(0,1) ↦ q₃*. Für diesen Fall existiert eine geschlossene Lösung
(Heckbert 1989). Mit *qᵢ = (xᵢ, yᵢ)* und

```
Σx = x₀ − x₁ + x₂ − x₃        Δx₁ = x₁ − x₂        Δx₂ = x₃ − x₂
Σy = y₀ − y₁ + y₂ − y₃        Δy₁ = y₁ − y₂        Δy₂ = y₃ − y₂
```

gilt: Ist *Σx = Σy = 0*, so ist das Viereck ein Parallelogramm und die Abbildung affin (*g = h = 0*). Andernfalls

```
g = (Σx · Δy₂ − Δx₂ · Σy) / (Δx₁ · Δy₂ − Δy₁ · Δx₂)
h = (Δx₁ · Σy − Σx · Δy₁) / (Δx₁ · Δy₂ − Δy₁ · Δx₂)

a = x₁ − x₀ + g·x₁      b = x₃ − x₀ + h·x₃      c = x₀
d = y₁ − y₀ + g·y₁      e = y₃ − y₀ + h·y₃      f = y₀
```

Benötigt wird die Rückwärtsabbildung *φ = M⁻¹*. Da homogene Matrizen nur bis auf einen Skalar bestimmt sind, genügt
die Adjunkte *adj(M)*; die Division durch die Determinante entfällt. Degenerierte Eingaben (*det M ≈ 0* oder ein
verschwindender Nenner von *g*, *h*) werden beim Erzeugen der Vorlage mit einer Ausnahme abgewiesen.

Die Angabe `area` (achsenparalleles Rechteck) ist der affine Sonderfall und wird intern in vier Eckpunkte überführt.

### 3.2 Auswertung

Für jeden Bildpunkt im umschließenden Rechteck der vier Ecken wird *φ* am Pixelmittelpunkt *(x + ½, y + ½)*
ausgewertet. Liegt das Ergebnis außerhalb von *[0, 1)²*, bleibt der Bildpunkt unverändert. Der Deckungsgrad ist

```
c(p) = Maske_α(p) · Maske_R(p) / 255
```

also das Produkt aus Alphakanal und Rotkanal der optionalen Maske; damit sind sowohl Masken mit Transparenz als auch
reine Graustufenmasken zulässig. Ohne Maske ist *c ≡ 1*.

Eine Homographie verteilt die perspektivische Verkürzung korrekt: Gleiche Abstände auf der Druckfläche werden mit
wachsender Entfernung zur Kamera im Bild kürzer. Eine bilineare Interpolation zwischen den vier Ecken würde dieselben
Eckpunkte treffen, die Verkürzung im Inneren aber falsch wiedergeben.

## 4. Kalibrierte Szene: Positionskarte

Für nicht ebene Oberflächen existiert keine Abbildung mit wenigen Parametern. Die Szene speichert *φ* und *c* deshalb
explizit als dünn besetzte Tabelle über *Ω_P*:

```
K = { (iₖ, uₖ, vₖ, cₖ) | k = 1 … N },   iₖ = y · W + x
uₖ, vₖ ∈ {0, …, 65535}   (Festkomma, φ(pₖ) = (uₖ, vₖ) / 65536)
cₖ ∈ {0, …, 255}
```

Die Karte kodiert Krümmung, Faltenwurf, Perspektive und Verdeckung in einer einheitlichen Darstellung. Ob die
Oberfläche ein Zylinder, ein drapiertes Textil oder ein getragenes Kleidungsstück ist, ist für die Auswertung
unerheblich.

### 4.1 Auswertung

Eine Szene enthält bis zu zwei Fotos derselben Ansicht: *F_w* (Artikel mit vollflächig weißem Druck) und optional
*F_0* (unbedruckter Artikel). Für jeden Karteneintrag *k* mit Bildpunkt *p*:

```
m     = cₖ / 255 · a(φ(p))
S     = F_w(p)   für multiply oder falls F_0 fehlt, sonst F_0(p)
E     = F_0(p)   falls vorhanden, sonst F_w(p)
I(p)  = (1 − m) · E + m · B(S, D(φ(p)), 1)
```

Die Trennung von *S* (Fläche, auf die das Materialmodell wirkt) und *E* (Bild ohne Druck) bildet dunkle
Trägermaterialien korrekt ab: *F_w* zeigt, wie eine weiß unterlegte Druckfläche unter der Beleuchtung der Szene
aussieht, einschließlich aller Schattierungen. Das multiplikative Modell auf *F_w* liefert daher den Farbdruck, und
an transparenten Stellen der Druckdatei (*a = 0*) bleibt das unbedruckte Textil *F_0* sichtbar.

Liegt nur ein Foto vor (*F_0 = F_w*), ist dieser Ausdruck für alle vier Materialmodelle identisch mit
*B(F_w(p), D(φ(p)), m)* aus Abschnitt 1. Der Aufwand ist *O(N)*; es findet weder eine Geometrieberechnung noch eine
Beleuchtungsrechnung statt.

### 4.2 Sichtbarer Bereich

Bei gekrümmten oder drapierten Artikeln sieht die Kamera nur einen Teil der Druckfläche. `Scene::visibleBox()`
bestimmt ihn als achsenparalleles Rechteck zwischen dem 2-%- und dem 98-%-Quantil der *u*- und *v*-Werte der Karte.
Die Quantile unterdrücken die stark gestauchten Randbereiche. Fehlt in der Vorlage die Angabe `motif`, platziert die
Bibliothek ein Einzelmotiv zentriert in 80 % dieses Bereichs.

## 5. Kalibrierung

### 5.1 Prinzip

Die Karte wird gemessen, nicht modelliert. Jedes Werkzeug, das eine Szene erzeugt, besitzt eine Stelle, an der das
Motiv eingesetzt wird. Setzt man dort Muster ein, deren Farbe die eigene Position kodiert, lässt sich *φ* im
Ergebnisbild je Bildpunkt ablesen. Das Verfahren behandelt die Szene als Black Box und setzt lediglich voraus, dass
sie deterministisch ist.

Ein einzelnes Muster mit kontinuierlichem Farbverlauf (*R ∝ u*, *G ∝ v*) wäre nicht robust: Schattierung, Farbstich
des Materials, Tonwertkurven des Renderers und verlustbehaftete Kompression verfälschen Zwischentöne unmittelbar zu
Positionsfehlern. Stattdessen wird die Position binär kodiert, sodass jede Aufnahme je Kanal nur eine
Schwellwertentscheidung erfordert.

### 5.2 Kodierung (`Calibration\GrayCode`)

Jede Achse wird in *2⁸ = 256* Stufen quantisiert, *q = ⌊256 · x / Breite⌋*, und als reflektierter Gray-Code
dargestellt:

```
g = q ⊕ (q ≫ 1)
```

Die 16 Bitebenen *(u₇ … u₀, v₇ … v₀)* werden in dieser Reihenfolge auf die Farbkanäle R, G, B von sechs
Musterbildern `code0` … `code5` verteilt, ein Bit je Kanal (`code5` belegt nur R). Zwei weitere Muster, `white` und
`black`, dienen als Referenz; ein neuntes, bis auf ein einzelnes Pixel transparentes Muster `blank` liefert *F_0*.

<img src="figures/patterns.png" width="760" alt="Die neun Kalibriermuster">

**Zur Wahl des Gray-Codes.** Im Dualcode wechseln an manchen Stufengrenzen mehrere Bits gleichzeitig, an der Grenze
127 | 128 alle acht. Ein Bildpunkt auf einer solchen Grenze, die im Foto stets unscharf ist, kann jedes dieser Bits
unabhängig falsch lesen und im ungünstigsten Fall jede beliebige Stufe ergeben. Im Gray-Code haben benachbarte
Codewörter den Hamming-Abstand 1. Auf einer Stufengrenze ist daher genau ein Bit unbestimmt, und beide möglichen
Lesarten ergeben eine der beiden angrenzenden Stufen. Der Dekodierfehler an Streifengrenzen ist damit auf eine Stufe
beschränkt. Dieselbe Eigenschaft nutzen Verfahren der Streifenprojektion in der optischen 3D-Messtechnik.

### 5.3 Dekodierung (`Calibration\Decoder`)

Eingabe sind die Aufnahmen *P_white*, *P_black*, *P_code0 … P_code5* mit Werten in {0, …, 255}. Je Bildpunkt *p*
und Farbkanal *κ ∈ {R, G, B}*:

1. **Deckungsgrad.** Aus dem mittleren Kontrast der Referenzaufnahmen:

   ```
   Δ(p) = ⅓ · Σ_κ (P_white,κ(p) − P_black,κ(p))
   c(p) = clamp((Δ(p) − 30) / 50, 0, 1)
   ```

   Bildpunkte mit *c = 0* gehören nicht zur Druckfläche. Der lineare Übergang zwischen 30 und 80 Graustufen bildet
   Mischpixel am Rand der Druckfläche und an Verdeckungskanten auf Teildeckung ab.

2. **Adaptive Schwelle.** Für jeden Kanal

   ```
   τ_κ(p) = ½ · (P_white,κ(p) + P_black,κ(p))
   bit    = [ P_code,κ(p) > τ_κ(p) ]
   ```

   Die Schwelle ist lokal und kanalweise. Multiplikative Einflüsse (Schattierung, Materialfarbe) und additive
   Einflüsse (Streulicht, Grundhelligkeit) wirken auf Referenz und Muster gleichermaßen und heben sich in der
   Entscheidung auf.

3. **Gray-Code invertieren.** Aus den gelesenen Bits *g₇ … g₀* je Achse über das Präfix-XOR

   ```
   bᵢ = g₇ ⊕ g₆ ⊕ … ⊕ gᵢ
   ```

   Der dekodierten Stufe wird der Zellmittelpunkt *q + ½* zugeordnet.

Das Ergebnis ist eine Treppenfunktion mit 256 Stufen je Achse. Zwei Nachverarbeitungsschritte machen daraus eine
stetige Karte:

4. **Normalisierte Faltung.** *u* und *v* werden mit einem Tiefpass *G* geglättet, gewichtet mit dem Deckungsgrad:

   ```
   û = (G ∗ (c · u)) / (G ∗ c)
   ```

   Die Gewichtung verhindert, dass Werte von außerhalb der Druckfläche in den Rand einfließen. *G* ist die dreifache
   Anwendung eines separierbaren Rechteckfilters der Breite 5, was einen Gauß-Filter mit *σ ≈ 2,4* Bildpunkten
   annähert (Varianz *3 · (5² − 1) / 12 = 6*). Unter der Annahme, dass *φ* lokal stetig ist, rekonstruiert die
   Glättung Werte zwischen den Quantisierungsstufen; die effektive Auflösung liegt danach unter einer Stufe.

5. **Ausreißerunterdrückung.** Bildpunkte mit *|u − û| > 3* oder *|v − v̂| > 3* Stufen (Glanzlichter, harte Falten,
   Kompressionsartefakte) erhalten das Gewicht 0; die Faltung wird mit den bereinigten Gewichten wiederholt. Die
   verworfenen Bildpunkte bleiben Teil der Karte und erhalten den Wert ihrer Umgebung.

Abschließend werden *û*, *v̂* von 256 Stufen auf 16 Bit skaliert und zusammen mit *c* als Karte abgelegt.
`P_white` wird zum Grundfoto *F_w*.

<img src="figures/kuscheldecke-sofa-map.jpg" width="440" alt="Positionskarte einer Decke in Falschfarben">

Die Abbildung zeigt eine dekodierte Karte in Falschfarben (Rot ∝ *u*, Grün ∝ *v*), erzeugt mit
`php bin/mockup map`. Der Verlauf ist stetig und folgt dem Faltenwurf; der vom Kissen verdeckte Bereich ist nicht
Teil der Karte.

### 5.4 Genauigkeit

Der Test `CalibrationTest::test_decoding_the_shots_finds_the_true_mapping` kalibriert eine synthetische Szene mit
bekannter Abbildung: einen Zylinder in orthografischer Ansicht, von dessen Abwicklung 60 % sichtbar sind,

```
u(x) = 0,2 + 0,6 · (½ + arcsin(ξ) / π),   ξ ∈ (−1, 1) quer über den Zylinder
```

mit einer zum Rand abfallenden Schattierung *0,6 + 0,4 · √(1 − ξ²)*. Im geprüften Bereich bleibt der maximale Fehler
unter 2/256 ≈ 0,8 % der Druckbreite. Ausgenommen sind die äußersten 11 % der Breite je Seite, in denen eine Stufe
mehrere Bildpunkte überdeckt, sowie 5 % der Höhe am oberen und unteren Rand. Der Test deckt die Dekodierung ab, nicht die Wiedergabetreue eines konkreten
Renderwerkzeugs.

## 6. Abtastung der Druckdatei

Druckdateien sind typischerweise um ein Vielfaches höher aufgelöst als ihre Darstellung im Foto. Eine direkte
Punktabtastung verletzt dann das Abtasttheorem; feine Strukturen erzeugen Aliasing. Die Bibliothek trennt deshalb
Vorfilterung und Interpolation:

1. **Vorfilterung.** Die Druckdatei wird mit Flächenmittelung (`imagecopyresampled`) auf die Zielauflösung
   verkleinert. Bei der flachen Vorlage ist das die Kantenlänge des Vierecks im Foto. Bei der Szene wird die
   Auflösung so gewählt, dass auf jeden bedruckten Bildpunkt etwa drei Druckpixel entfallen:

   ```
   s = min(1, √(3 · N / (A_vis · P_w · P_h)))
   ```

   mit dem sichtbaren Flächenanteil *A_vis* aus Abschnitt 4.2 und der Druckgröße *P_w × P_h*. Das Seitenverhältnis
   der übergebenen Datei bleibt erhalten; eine Datei mit falschem Seitenverhältnis erscheint verzerrt und wird nicht
   stillschweigend korrigiert.

2. **Interpolation.** `Sampler` interpoliert bilinear zwischen den vier Nachbarpixeln, mit vormultipliziertem Alpha:

   ```
   a = Σᵢ wᵢ · aᵢ          C = (Σᵢ wᵢ · aᵢ · Cᵢ) / a
   ```

   Ohne die Gewichtung mit *aᵢ* würde die (unsichtbare) Farbe transparenter Nachbarpixel in die Kante eines Motivs
   einfließen und dort einen Farbsaum erzeugen.

Pixelmittelpunkte liegen durchgehend bei halbzahligen Koordinaten; die Abtastposition im verkleinerten Raster ist
*(u · W_s − ½, v · H_s − ½)*.

## 7. Dateiformat

Eine Vorlage ist ein Verzeichnis. `template.json` enthält die Metadaten, `type` unterscheidet `flat` und `scene`.

**Flache Vorlage:** `photo.jpg`, optional `mask.png`; die Geometrie (`area` oder `corners`) steht in
`template.json`.

**Szene:**

| Datei | Inhalt |
|---|---|
| `template.json` | `type: "scene"`, `name`, `print` (Pixelmaß der Druckdatei), `look`, optional `motif` |
| `base.jpg` | *F_w*: Ansicht mit weiß bedrucktem Artikel |
| `blank.jpg` | optional *F_0*: Ansicht mit unbedrucktem Artikel |
| `map.bin` | Positionskarte |

`map.bin` ist ein zlib-Datenstrom (`gzcompress`). Entpackt, Little Endian, als Struktur von Feldern statt als Feld
von Strukturen (das komprimiert besser, da jedes Feld für sich glatt ist):

| Versatz | Länge | Typ | Inhalt |
|---|---|---|---|
| 0 | 4 | `uint32` | Breite *W* des Fotos |
| 4 | 4 | `uint32` | Höhe *H* des Fotos |
| 8 | 4 | `uint32` | Anzahl *N* der Einträge |
| 12 | 4 *N* | `uint32[N]` | Pixelindex *i = y · W + x* |
| 12 + 4 *N* | 2 *N* | `uint16[N]` | *u* |
| 12 + 6 *N* | 2 *N* | `uint16[N]` | *v* |
| 12 + 8 *N* | *N* | `uint8[N]` | Deckungsgrad *c* |

Das Format ist sprachunabhängig gehalten. Eine Implementierung der Auswertung aus Abschnitt 4.1 in einer anderen
Umgebung (Canvas im Browser, Python, Shader) benötigt nur diese Tabelle und die Formeln aus Abschnitt 2.

## 8. Grenzen des Modells

- **Eine Koordinate je Bildpunkt.** *φ* ist eine Funktion. Halbtransparente oder spiegelnde Artikel, bei denen ein
  Bildpunkt mehrere Stellen der Druckfläche zeigt, sind nicht darstellbar.
- **Keine Tiefenunschärfe im Druck.** Das Motiv wird scharf abgetastet, auch wenn der Artikel im Foto unscharf ist.
  Die Karte enthält keine Information über den lokalen Unschärfekreis.
- **Beleuchtung ist eingefroren.** Die Schattierung stammt aus *F_w*. Effekte, die erst das Druckverfahren erzeugt
  (Metallic, Folie, Relief einer Stickerei, Kante einer Gravur), werden nicht synthetisiert.
- **Farbraum.** Es wird in sRGB-Werten gerechnet, ohne Farbmanagement. Die Abbildung ist eine Visualisierung, kein
  Proof.
- **Auflösung der Kodierung.** 256 Stufen je Achse mit Interpolation; für Produktabbildungen ausreichend, für die
  Druckvorstufe nicht.

## 9. Einordnung

Die Bausteine sind etablierte Verfahren:

- Die geschlossene Lösung der Homographie zwischen Einheitsquadrat und Viereck stammt aus P. Heckbert,
  *Fundamentals of Texture Mapping and Image Warping*, Master's Thesis, UC Berkeley, 1989.
- Gray-kodierte Streifenmuster sind das Standardverfahren zur Korrespondenzbestimmung in der Streifenprojektion
  (strukturiertes Licht) und bei der Kalibrierung von Projektor-Kamera-Systemen.
- Tabellierte Rückwärtsabbildungen sind in der Bildverarbeitung als *inverse warp map* und in der Filmproduktion als
  *UV-Pass* beziehungsweise *ST-Map* gebräuchlich.
- Die gewichtete Glättung ist eine normalisierte Faltung (Knutsson und Westin, 1993).

Der Beitrag der Bibliothek liegt in der Kombination für den Anwendungsfall Print-on-Demand: Die Kalibrierung benötigt
kein 3D-Modell und keinen Zugriff auf das Innere des Renderwerkzeugs, das Vorlagenformat ist klein und
sprachunabhängig, und die Auswertung kommt mit der Standardbildbibliothek einer Skriptsprache aus.
