<!--
  Coretsia Framework (Monorepo)

  Project: Coretsia Framework (Monorepo)
  Authors: Vladyslav Mudrichenko and contributors
  Copyright (c) 2026 Vladyslav Mudrichenko

  SPDX-FileCopyrightText: 2026 Vladyslav Mudrichenko
  SPDX-License-Identifier: Apache-2.0

  For contributors list, see git history.
  See LICENSE and NOTICE in the project root for full license information.
-->

# Coretsia Branding Spec

Canonical branding guidance for the Coretsia visual identity. This document defines the canonical symbol and integrated wordmark geometry, color palette, spacing model, artboard positioning, safe area, favicon and icon usage, light/dark surface compatibility, and canonical typography policy.

---

## 1. Scope

This document defines the canonical visual rules for the approved Coretsia symbol and integrated wordmark:

- single-contour geometric C-shaped symbol
- solid red primary symbol
- concentric circular geometry with asymmetric orthogonal terminals
- consistent geometry across all color variants and digital sizes
- symbol-only usage for avatar/icon surfaces
- integrated wordmark with the canonical symbol replacing the uppercase `C`
- Manrope Bold letterforms for the remaining lowercase letters
- canonical red square accent above the lowercase `i`
- integrated wordmark usage for README, docs, and site contexts

This document is design guidance for brand consistency. It is not a generated artifact.

---

## 2. Brand intent

The Coretsia mark MUST communicate the following qualities:

- core / foundation / "серцевина"
- modular architecture
- deterministic-by-default
- strict boundaries / SSoT
- serious framework-level identity

The approved symbol expresses these qualities through:

- a single continuous C-shaped contour
- a central negative space representing the core
- explicit geometric boundaries
- deterministic construction rules
- controlled asymmetry between the upper and lower terminals
- strong silhouette at small sizes

The integrated wordmark extends the same visual identity through:

- direct integration of the canonical symbol into the brand name
- consistent symbol geometry between symbol-only and full-brand usage
- controlled typographic weight and spacing
- a square red accent reflecting the orthogonal symbol terminals
- a unified visual composition without duplication of the uppercase `C`

---

## 3. Canonical mark

### 3.1 Primary symbol

The canonical Coretsia symbol uses the Round 08 Short Sharp Top construction.

The canonical symbol master is `coretsia-symbol-master-red.svg`.

The primary color treatment is Solid Red.

The canonical Coretsia symbol is symbol-only and consists of:

- a single continuous C-shaped contour
- concentric outer and inner circular arcs
- central negative space
- a straight horizontal upper arm
- a sharp orthogonal upper terminal
- a shorter vertical lower terminal
- a controlled upper overhang derived from the band thickness
- a single solid fill
- no ornamental or decorative noise

The primary symbol color is `#E8212D`.

The symbol MUST preserve the same canonical geometry across all color variants, backgrounds, and digital sizes.

The central negative space MUST remain transparent. It MUST NOT be filled with a separate core, background color, or decorative element.

### 3.2 Integrated wordmark

The canonical full Coretsia mark is an integrated horizontal wordmark.

The integrated wordmark consists of:

- the canonical symbol replacing the uppercase `C`
- the lowercase letterforms `oretsia`
- Manrope Bold (700) vector letterforms
- a canonical red square accent above the lowercase `i`
- controlled horizontal spacing between the symbol and the lowercase `o`
- baseline-relative vertical alignment
- identical geometry across light and dark variants

The integrated composition MUST read as `Coretsia`.

The canonical symbol MUST NOT be followed by a separate full `Coretsia` wordmark.

The symbol and the dot above the lowercase `i` MUST use `#E8212D` in the primary color variants.

The remaining letterforms MUST use the approved neutral color appropriate to the target background.

The integrated wordmark MUST preserve the canonical proportions, spacing, alignment, and letterform geometry defined in this document.

The canonical symbol remains the primary standalone identifier.

---

## 4. Color system

### 4.1 Primary palette

| Token             |       Hex | Use                                  |
|-------------------|----------:|--------------------------------------|
| Coretsia Red      | `#E8212D` | primary symbol / wordmark accent     |
| Coretsia Graphite | `#111317` | light-surface letterforms / neutral  |
| Slate Light       | `#F5F7FA` | dark-surface letterforms / neutral   |
| Canvas Light      | `#F8F8F8` | preferred light background           |
| Canvas Dark       | `#0F1115` | preferred dark background            |

Coretsia Red is the primary identification color of the Coretsia symbol and the canonical square wordmark accent.

Coretsia Graphite and Slate Light are neutral colors used for typography, monochrome brand assets, and supporting visual elements.

The primary symbol MUST use a single solid fill.

The primary integrated wordmark MUST use exactly two colors:

- Coretsia Red for the integrated symbol and the square dot above the lowercase `i`
- Coretsia Graphite or Slate Light for the remaining letterforms

The red elements MUST remain identical across the light and dark variants.

Gradients, faceted shading, secondary red tones, and internal color segmentation MUST NOT be used within the canonical symbol.

### 4.2 Light version

For light surfaces, use:

- standalone and integrated symbol: `#E8212D`
- remaining wordmark letterforms: `#111317`
- square dot above the lowercase `i`: `#E8212D`
- background: `#F8F8F8` or `#FFFFFF`
- negative space: transparent

### 4.3 Dark version

For dark surfaces, use:

- standalone and integrated symbol: `#E8212D`
- remaining wordmark letterforms: `#F5F7FA`
- square dot above the lowercase `i`: `#E8212D`
- background: `#0F1115`
- negative space: transparent

The primary symbol MUST remain identical in both light and dark versions.

A separate theme-specific primary symbol asset MUST NOT be maintained.

The integrated wordmark uses separate light and dark assets. Both assets MUST preserve identical geometry, positioning, and red elements.

The specified background colors describe the intended usage surfaces. Canonical SVG assets MUST retain transparent backgrounds.

### 4.4 Monochrome fallback

Monochrome assets MAY be derived from the canonical symbol or integrated wordmark where the primary color treatment is unsuitable.

Approved monochrome colors are:

- mono for light surfaces (`mono-light` assets): `#111317`
- mono for dark surfaces (`mono-dark` assets): `#F5F7FA`

In monochrome mode:

- the entire symbol uses a single neutral color
- the canonical symbol geometry remains unchanged
- the negative space remains transparent
- no gradients or shading are used

When the integrated wordmark is used in monochrome mode, all visible elements, including the integrated symbol and the square dot above the lowercase `i`, MUST use the same monochrome color.

Monochrome assets are derived usage variants and MUST NOT replace the primary canonical masters.

### 4.5 Adaptive symbol

An adaptive symbol MAY be provided for inline SVG usage.

The adaptive symbol MUST:

- use `currentColor`
- preserve the canonical `viewBox`
- preserve the canonical path geometry
- preserve the canonical positioning transform
- remain visually identical to the primary symbol except for its fill color

The adaptive symbol is a technical integration asset and MUST NOT replace the primary red symbol in canonical brand usage.

External SVG image assets and favicons MUST NOT rely on inheriting `currentColor` from the embedding document.

---

## 5. Geometry and proportions

To keep the specification resolution-independent, a base unit is defined.

### 5.1 Unit

Let:

- R = outer circle radius
- r = inner circle radius
- x = symbol band thickness
- x = R - r

Symbol spacing and proportional guidance is expressed relative to `x`.

Let `s` be the uniform symbol scale used within the integrated wordmark.

The integrated symbol band thickness is defined as `x * s`.

Exact canonical SVG coordinates and artboard dimensions are specified separately from external safe area requirements.

### 5.2 Symbol proportions

The canonical symbol uses the following construction parameters:

| Parameter                  | Value | Relation |
|----------------------------|------:|---------:|
| Outer circle radius        |   420 |   2.625x |
| Inner circle radius        |   260 |   1.625x |
| Band thickness             |   160 |       1x |
| Lower terminal offset      |   160 |       1x |
| Upper terminal overhang    |    80 |     0.5x |
| Upper terminal offset      |   240 |     1.5x |
| Upper terminal height      |   160 |       1x |
| Total visual symbol width  |   660 |   4.125x |
| Total visual symbol height |   840 |    5.25x |
| Terminal corner radius     |     0 |       0x |

The upper terminal overhang MUST equal half of the band thickness.

The canonical construction relationships are:

- band thickness: `R - r`
- lower terminal offset: `x`
- upper terminal overhang: `0.5x`
- upper terminal offset: `1.5x`

These relationships define the canonical Round 08 Short Sharp Top silhouette.

### 5.3 Geometry rules

The symbol MUST remain:

- a single continuous contour
- concentric in its circular construction
- asymmetric in its terminal positions
- sharp and orthogonal at the terminal edges
- readable at small sizes
- free of internal decorative segmentation

The upper and lower terminal positions MUST preserve their canonical proportional relationship.

The upper and lower terminals MUST NOT be rounded, extended, shortened, or otherwise modified independently of the canonical geometry.

### 5.4 Canonical SVG geometry

The canonical symbol master uses:

- `viewBox`: `0 0 960 960`
- positioning transform: `translate(70 -20)`
- uniform geometry scale: `1`
- primary fill: `#E8212D`
- outer circle center: `(500, 500)`
- inner circle center: `(500, 500)`
- outer circle radius: `420`
- inner circle radius: `260`
- upper outer tangent: `(500, 80)`
- upper inner tangent: `(500, 240)`
- upper terminal X coordinate: `740`
- lower terminal X coordinate: `660`
- lower inner terminal Y coordinate: `704.939015`
- lower outer terminal Y coordinate: `888.329757`

The canonical SVG path is:

`M 500 80 L 740 80 L 740 240 L 500 240 A 260 260 0 1 0 660 704.939015 L 660 888.329757 A 420 420 0 1 1 500 80 Z`

The canonical symbol master, `coretsia-symbol-master-red.svg`, is the single source of truth for the symbol path geometry.

All standalone symbol color variants MUST preserve the canonical `viewBox`, path geometry, and positioning transform.

Only the fill color MAY differ between standalone symbol color variants.

The integrated wordmark MUST reuse the canonical symbol path without modification.

The integrated symbol MAY use only the canonical uniform scaling and positioning transform defined in section 5.6.

Raster exports and composed icon assets MAY apply uniform scaling and translation for placement within their target canvas.

Non-uniform scaling, independent terminal adjustment, and geometry-specific favicon modifications MUST NOT be used.

### 5.5 Canonical symbol artboard

The canonical standalone symbol uses a square transparent artboard.

| Parameter                  |     Value |
|----------------------------|----------:|
| Artboard width             |       960 |
| Artboard height            |       960 |
| Visible symbol width       |       660 |
| Visible symbol height      |       840 |
| Left margin                |       150 |
| Right margin               |       150 |
| Top margin                 |        60 |
| Bottom margin              |        60 |
| Horizontal center          |       480 |
| Vertical center            |       480 |
| Visual width / canvas      |    68.75% |
| Visual height / canvas     |    87.50% |

The symbol MUST be centered by its visible geometric bounds.

The canonical positioning transform is `translate(70 -20)`.

The canonical symbol path MUST remain at its original construction scale.

The built-in artboard margins provide controlled rasterization space and MUST NOT be confused with external brand safe area requirements.

### 5.6 Canonical integrated wordmark geometry

The canonical integrated wordmark uses the original symbol path and outlined Manrope Bold (700) lowercase letterforms.

The construction reference uses:

- Manrope cap-height: `1440`
- Manrope x-height: `1080`
- letterform baseline: `0`
- symbol height / cap-height ratio: `1.3:1`
- uniform symbol scale: `2.2285714286`

The canonical SVG geometry uses:

- `viewBox`: `-140 -1973 8290.571429 2152`
- symbol transform: `translate(-178.285714 -2011.285714) scale(2.2285714286)`
- letterform group transform: `translate(-99.428571 0)`

The canonical composition uses the following parameters:

| Parameter                         |       Value |
|-----------------------------------|------------:|
| Visible symbol height             |        1872 |
| Visible symbol width              | 1470.857143 |
| Integrated symbol band thickness  |  356.571429 |
| Lower symbol terminal X           | 1292.571429 |
| Upper symbol terminal X           | 1470.857143 |
| Lowercase `o` left bound          | 1432.571429 |
| Horizontal gap from lower terminal|         140 |
| Upper terminal overlap above `o`  |   38.285714 |
| Symbol top bound                  |       -1833 |
| Symbol bottom bound               |          39 |
| Rounded letterform bottom bound   |          30 |
| Symbol overshoot                  |           9 |
| Square dot side length            |         241 |
| Lowercase `i` stem width          |         241 |

The horizontal gap MUST be measured from the right edge of the lower symbol terminal to the left visible bound of the lowercase `o`.

The upper symbol terminal MUST extend horizontally beyond the left visible bound of the lowercase `o`.

This horizontal overlap MUST NOT introduce an intersection between the visible contours.

The symbol MUST retain its canonical vertical position relative to the letterform baseline.

The symbol is intentionally heavier than the remaining letterforms. The symbol band thickness MUST NOT be independently reduced to match the letterform stroke weight.

The canonical wordmark SVG paths are the source of truth for the approved letterform geometry, spacing, and accent placement.

Reconstructing the canonical wordmark through runtime text rendering MUST NOT be used.

### 5.7 Canonical integrated wordmark artboard

The canonical integrated wordmark uses a transparent horizontal artboard centered by the visible bounds of the complete composition.

| Parameter                  |       Value |
|----------------------------|------------:|
| Artboard width             | 8290.571429 |
| Artboard height            |        2152 |
| Visible composition width  | 8010.571429 |
| Visible composition height |        1872 |
| Left visible bound         |           0 |
| Right visible bound        | 8010.571429 |
| Top visible bound          |       -1833 |
| Bottom visible bound       |          39 |
| Left margin                |         140 |
| Right margin               |         140 |
| Top margin                 |         140 |
| Bottom margin              |         140 |
| Horizontal center          | 4005.285714 |
| Vertical center            |        -897 |

Both canonical integrated wordmark color variants MUST preserve the same:

- `viewBox`
- symbol path and transform
- letterform paths and group transform
- square accent path and position
- visible composition bounds
- artboard margins

The integrated wordmark MUST NOT be independently recentered, cropped, rescaled, or respaced between color variants.

Minor decimal serialization differences resulting from finite SVG coordinate precision are acceptable only when they do not change the canonical rendered geometry.

---

## 6. Safe area

Safe area MUST be measured from the visible bounds of the complete brand asset, not from the SVG artboard boundaries.

The built-in SVG artboard margins are distinct from external safe area requirements.

External layouts MUST provide additional spacing where the built-in artboard margins are insufficient to satisfy the required safe area.

### 6.1 Symbol-only safe area

Minimum safe area around the standalone symbol:

- 0.5x on all sides

Preferred safe area:

- 0.75x on all sides

The canonical standalone symbol artboard provides:

- horizontal margins: 150 units
- vertical margins: 60 units

The built-in margins MUST be counted toward the required safe area.

No text, iconography, border, or decorative element may intrude into the required safe area.

### 6.2 Integrated wordmark safe area

For the canonical integrated wordmark, the reference unit is the scaled symbol band thickness `x * s`.

Minimum safe area around the complete composition:

- 0.5 times the integrated symbol band thickness

Preferred safe area:

- 0.75 times the integrated symbol band thickness

The canonical integrated wordmark artboard provides:

- 140 units on all sides

The built-in margins MUST be counted toward the required safe area.

The internal spacing between the integrated symbol and the lowercase `o` is part of the canonical wordmark geometry and MUST NOT be treated as an external safe area.

External safe area requirements MUST NOT be satisfied by modifying the canonical SVG geometry or artboard.

---

## 7. Size rules

### 7.1 Symbol-only sizes

Minimum digital sizes, measured by the rendered square SVG artboard:

- 16 px — favicon usage with canonical symbol geometry
- 24 px — minimum UI usage
- 32 px — minimum GitHub/avatar-like usage
- 64 px+ — preferred general digital usage

### 7.2 Integrated wordmark sizes

Minimum rendered artboard height for the integrated wordmark:

- 24 px — absolute minimum
- 32 px — recommended minimum
- 48 px+ — preferred for docs/site header use

The canonical integrated wordmark artboard aspect ratio is approximately `3.8525:1`.

The integrated wordmark MUST preserve its canonical aspect ratio when displayed or rasterized.

The integrated wordmark MUST NOT be used where the letterforms or the square accent become unreadable.

Use the standalone symbol where the available display area is insufficient for the integrated wordmark.

---

## 8. Favicon and small-size usage

Favicon and app/site icon assets MUST be derived from `coretsia-symbol-master-red.svg`.

Favicon assets MUST preserve the canonical standalone symbol artboard, path geometry, positioning transform, and primary red fill.

The canonical symbol geometry MUST remain unchanged across all digital sizes.

Small-size readability MUST be achieved through consistent geometry, controlled contrast, and correct rasterization rather than through independent geometric adaptations.

### 8.1 64 px and above

Use the canonical symbol:

- original path geometry
- original terminal proportions
- single solid fill: `#E8212D`
- transparent negative space

### 8.2 32 px

Use the same canonical symbol geometry.

Verify:

- silhouette clarity
- central negative space readability
- upper and lower terminal separation
- contrast against the intended background

### 8.3 16 px

Use the same canonical symbol geometry.

The 16 px favicon MUST:

- preserve the canonical C-shaped silhouette
- preserve the upper terminal overhang
- preserve the lower terminal position
- use the canonical red fill: `#E8212D`
- preserve transparent negative space
- preserve the canonical `960 x 960` square artboard
- preserve the canonical positioning transform
- use correct rasterization of the canonical SVG master
- retain at least one fully transparent outer pixel row and column on each side in the reference rasterization

A dedicated geometrically modified micro symbol MUST NOT be introduced.

The canonical artboard is designed to provide the following geometric margins at `16 x 16` px:

- horizontal margins: `2.5 px`
- vertical margins: `1 px`

The canonical favicon uses the standalone symbol only.

The integrated wordmark MUST NOT be used as a favicon.

### 8.4 Canonical 16 px rule

At 16 px, priority order is:

1. silhouette
2. negative space readability
3. terminal separation
4. contrast

Favicon readability MUST be verified at the native raster size on both preferred light and dark backgrounds.

---

## 9. Light / dark variants

### 9.1 Light variant

Use on:

- documentation
- README
- GitHub Pages
- light UI sections
- light presentation surfaces

Specification:

- standalone symbol asset: `coretsia-symbol-master-red.svg`
- integrated wordmark asset: `coretsia-wordmark-light.svg`
- intended background: `#F8F8F8` or `#FFFFFF`
- standalone and integrated symbol: `#E8212D`
- remaining wordmark letterforms: `#111317`
- square dot above the lowercase `i`: `#E8212D`
- SVG background: transparent
- negative space: transparent

### 9.2 Dark variant

Use on:

- dark site hero sections
- IDE-like UI surfaces
- splash/promo surfaces
- dark theme documentation previews

Specification:

- standalone symbol asset: `coretsia-symbol-master-red.svg`
- integrated wordmark asset: `coretsia-wordmark-dark.svg`
- intended background: `#0F1115`
- standalone and integrated symbol: `#E8212D`
- remaining wordmark letterforms: `#F5F7FA`
- square dot above the lowercase `i`: `#E8212D`
- SVG background: transparent
- negative space: transparent

### 9.3 Contrast rule

The canonical red symbol is designed to provide balanced contrast on both preferred background colors.

| Brand element                 | Color     | Background | Contrast ratio |
|-------------------------------|-----------|------------|---------------:|
| Symbol / wordmark accent      | `#E8212D` | `#F8F8F8`  |         4.22:1 |
| Symbol / wordmark accent      | `#E8212D` | `#0F1115`  |         4.22:1 |
| Symbol / wordmark accent      | `#E8212D` | `#FFFFFF`  |         4.48:1 |
| Light variant letterforms     | `#111317` | `#F8F8F8`  |        17.51:1 |
| Dark variant letterforms      | `#F5F7FA` | `#0F1115`  |        17.61:1 |

The primary symbol and the square wordmark accent SHOULD maintain a contrast ratio of at least 3:1 against their immediate background as a brand-specific visual clarity requirement.

The remaining wordmark letterforms MUST use the approved neutral color appropriate to the target background.

Do not use:

- `#111317` monochrome symbol on dark backgrounds
- `#F5F7FA` monochrome symbol on light backgrounds
- the primary red symbol on backgrounds with insufficient contrast

If the primary color treatment does not provide sufficient contrast, use an approved monochrome variant where available or select a suitable background.

Contrast adjustments MUST NOT introduce changes to the canonical symbol or integrated wordmark geometry.

The symbol contrast requirements do not replace accessibility contrast requirements for UI text or interactive elements.

---

## 10. GitHub organization avatar spec

For GitHub organization avatar usage, the canonical form is:

- symbol-only
- centered on a square artboard
- no wordmark
- no decorative background texture

### 10.1 Canonical avatar setup

- artboard: square
- background: `#F8F8F8`
- symbol color: `#E8212D`
- symbol centered by its visible bounds
- visual symbol height: 76–80% of canvas height
- canonical symbol proportions preserved

The avatar MUST be derived from `coretsia-symbol-master-red.svg`.

The avatar is a composed derivative asset and MAY apply uniform scaling and translation to achieve the required canvas coverage.

Avatar-specific spacing MUST NOT modify the canonical standalone symbol master.

### 10.2 Circular mask tolerance

If the avatar is expected to be displayed inside a circular mask:

- visual symbol height: 64–68% of canvas height
- symbol centered by its visible bounds
- all visible symbol edges contained within the circular mask
- canonical symbol proportions preserved

This prevents edge collisions and maintains optical balance.

### 10.3 Recommended exports

- `1024x1024 PNG`
- `512x512 PNG`
- optional transparent PNG
- SVG source-of-truth master

---

## 11. Website icon / app icon spec

### 11.1 Primary icon form

Website/app icon usage MUST use:

- square canvas
- symbol-only
- canonical symbol geometry
- single solid fill: `#E8212D`
- centered composition
- preserved symbol proportions

Preferred backgrounds:

- transparent, where supported
- light: `#F8F8F8`
- dark: `#0F1115`

The primary symbol color MUST remain unchanged across light and dark icon backgrounds.

Favicon assets MUST preserve the canonical SVG path geometry, `viewBox`, positioning transform, and primary red fill defined by `coretsia-symbol-master-red.svg`.

The canonical standalone symbol artboard MUST be used for direct favicon rasterization.

Composed app icon assets MAY apply uniform scaling and translation to center the visible symbol within the target canvas and satisfy platform-specific safe area requirements.

Such placement adjustments MUST NOT modify the canonical symbol master or introduce alternative symbol geometry.

Icon backgrounds MUST remain separate from the canonical symbol geometry.

### 11.2 Recommended export set

- `16x16`
- `32x32`
- `48x48`
- `64x64`
- `180x180` (Apple touch)
- `192x192`
- `512x512`
- `512x512` (Android maskable)

The `512x512` Android maskable export is a composed app icon asset. It MUST be declared with `"purpose": "maskable"` in the web app manifest and MUST NOT be declared as `"any"`.

---

## 12. Wordmark and typography spec

### 12.1 Canonical typography policy

Coretsia uses a two-role typography system:

- canonical wordmark design source: `Manrope Bold (700)`
- canonical UI/content font: `Inter`

These roles are distinct and MUST NOT be treated as interchangeable in canonical brand usage.

### 12.2 Wordmark font

The canonical Coretsia wordmark design source is:

- Manrope Bold (700)

The integrated wordmark reads:

- `Coretsia`

The canonical wordmark construction consists of:

- the canonical Coretsia symbol replacing the uppercase `C`
- Manrope Bold vector letterforms for `oretsia`
- a custom square accent replacing the original dot above the lowercase `i`

The wordmark MUST preserve:

- strong readability
- modern technical character
- restrained geometric feel
- no futuristic distortion
- clear compatibility with the Coretsia symbol geometry
- the approved Manrope Bold letterform geometry
- canonical letterform weight and spacing
- the canonical symbol-to-cap-height ratio
- the canonical baseline-relative symbol positioning
- the custom square accent geometry

The uppercase `C` MUST use the canonical Coretsia symbol path instead of a Manrope glyph.

The dot above the lowercase `i` is the canonical wordmark accent.

The accent MUST:

- use a square vector contour
- preserve a side length of 241 canonical wordmark units
- match the width of the lowercase `i` stem
- remain horizontally centered above the lowercase `i` stem
- preserve its canonical vertical position
- use `#E8212D` in the primary color variants

The stem of the lowercase `i` MUST retain the primary letterform color.

The custom square accent MUST NOT be replaced by the original font dot.

No additional glyph accent, color segmentation, or decorative element is permitted.

### 12.3 Wordmark delivery rule

For production brand usage, the Coretsia integrated wordmark MUST be delivered as a canonical vector SVG asset.

The canonical integrated wordmark assets are:

- `coretsia-wordmark-light.svg`
- `coretsia-wordmark-dark.svg`

Canonical integrated wordmarks for site, documentation, README, and promotional usage MUST NOT depend on runtime font loading for correct rendering.

This means:

- the integrated wordmark is treated as a complete brand asset
- the canonical symbol replaces the uppercase `C`
- `Manrope Bold (700)` is the canonical design source for the remaining letterforms
- letterforms are delivered as vector paths
- the square dot above the lowercase `i` is delivered as a separate vector path
- the remaining letterforms and square accent share the canonical group transform
- the symbol preserves the canonical path and uniform positioning transform
- the integrated wordmark geometry is identical across all color variants
- `Manrope` does not need to be loaded as a required runtime webfont for normal site rendering

The approved SVG paths are authoritative for the canonical wordmark geometry.

The integrated wordmark MUST NOT be reconstructed using runtime text elements, independently positioned letters, substituted fonts, or a separate full wordmark placed next to the symbol.

Light and dark variants MUST differ visually only in the approved neutral letterform fill.

Theme-specific semantic descriptions MAY differ without affecting the canonical geometry.

### 12.4 UI and content font

The canonical UI/content font is:

- Inter

`Inter` MUST be used for:

- navigation
- body text
- buttons
- forms
- interface labels
- general website and documentation UI typography

### 12.5 Runtime webfont policy

For canonical website runtime typography, Coretsia MUST use:

- one self-hosted canonical webfont only: `Inter`

Runtime loading of additional brand font families is discouraged unless explicitly required for a non-canonical experimental surface.

The canonical production direction is:

- `Manrope Bold (700)` for integrated wordmark design source
- `Inter` for runtime UI/content typography
- integrated wordmark delivered as a self-contained SVG asset
- website typography delivered with a single self-hosted runtime webfont

### 12.6 Wordmark color

For light backgrounds:

- integrated symbol: `#E8212D`
- remaining letterforms: `#111317`
- square dot above the lowercase `i`: `#E8212D`

For dark backgrounds:

- integrated symbol: `#E8212D`
- remaining letterforms: `#F5F7FA`
- square dot above the lowercase `i`: `#E8212D`

The integrated symbol and the wordmark accent MUST use the same canonical red color.

The red elements MUST remain unchanged across light and dark color variants.

All remaining letterform elements MUST use the approved neutral color appropriate to the target background.

The lowercase `i` stem MUST use the same neutral color as the other lowercase letterforms.

For monochrome usage, the entire integrated wordmark, including the integrated symbol and the square dot above the lowercase `i`, MUST use a single approved monochrome color.

The canonical wordmark accent applies only to approved brand assets. It MUST NOT be applied automatically to ordinary textual occurrences of `Coretsia` within UI or content typography.

### 12.7 Proportion

The canonical integrated wordmark proportion is fixed.

The ratio between the visible symbol height and the Manrope reference cap-height MUST be `1.3:1`.

The canonical construction uses:

- visible symbol height: 1872
- reference cap-height: 1440
- reference x-height: 1080
- integrated symbol band thickness: 356.571429
- lowercase `i` stem width: 241
- horizontal gap from the lower symbol terminal to the lowercase `o`: 140
- horizontal overlap of the upper terminal above the lowercase `o`: 38.285714
- symbol overshoot relative to the rounded letterform bottom bound: 9

The integrated symbol intentionally has greater visual weight than the remaining letterforms.

This weight relationship is part of the approved brand identity and MUST NOT be independently adjusted.

The canonical symbol-to-letterform scale, spacing, baseline alignment, and accent proportions MUST remain unchanged across all integrated wordmark variants.

### 12.8 SVG structure

Canonical SVG assets MUST remain self-contained, readable, and free of unnecessary rendering dependencies.

The canonical standalone symbol contains:

- one visible vector path
- one canonical positioning transform
- one primary solid fill

The canonical integrated wordmark contains:

- one canonical symbol path
- seven lowercase letterform paths
- one separate square accent path
- one letterform group
- two approved solid fill colors

The canonical integrated wordmark path identifiers are:

- `symbol-C`
- `glyph-o`
- `glyph-r`
- `glyph-e`
- `glyph-t`
- `glyph-s`
- `glyph-i`
- `glyph-a`
- `accent-i-dot`

Canonical SVG assets MUST include:

- the SVG namespace
- the canonical `viewBox`
- semantic image role
- accessible title and description
- canonical path geometry
- required positioning transforms
- approved fill values

Canonical SVG assets MUST NOT include:

- runtime text elements
- embedded or externally loaded fonts
- embedded raster images
- scripts
- external resource dependencies
- decorative backgrounds
- unnecessary groups or hidden elements
- redundant rendering attributes
- graphics editor-specific metadata

The canonical SVG masters SHOULD preserve readable XML formatting and stable semantic path identifiers.

Canonical masters MUST NOT be destructively optimized in a way that changes path geometry, removes required semantic information, or prevents deterministic verification.

When multiple canonical SVG assets are embedded inline within the same document, the integration MUST ensure that document-level identifiers remain unique.

---

## 13. Background rules

Allowed backgrounds:

- solid white
- `#F8F8F8`
- `#0F1115`
- very clean neutral surfaces

Not recommended:

- noisy textures
- photography
- loud gradients
- colored surfaces with weak contrast against the primary red symbol
- complex patterned backgrounds

The standalone symbol and integrated wordmark depend on silhouette clarity and controlled contrast.

Canonical SVG assets MUST retain transparent backgrounds.

Background colors, avatar surfaces, and app icon containers MUST remain separate from the canonical symbol and integrated wordmark geometry.

---

## 14. Incorrect use

The following uses are not allowed:

- distorting symbol proportions
- rotating or mirroring the symbol
- modifying the canonical circular geometry
- extending or shortening either terminal
- rounding or beveling the sharp terminal corners
- adding a separate central core
- filling the central negative space
- introducing internal symbol segmentation
- introducing multiple colors within the primary symbol
- using unauthorized symbol colors
- adding gradients or faceted shading
- adding outlines or decorative borders to the symbol
- adding glow or neon effects
- adding drop shadows
- placing the symbol on low-contrast backgrounds
- introducing independently modified favicon geometry
- placing the canonical symbol next to a separate full `Coretsia` wordmark
- duplicating the uppercase `C` in the integrated wordmark
- replacing the integrated symbol with a font glyph
- changing the approved Manrope Bold letterform weight
- substituting the canonical letterforms with another font
- modifying individual letterform geometry
- modifying the canonical symbol-to-cap-height ratio
- modifying the canonical gap between the symbol and the lowercase `o`
- modifying the canonical symbol baseline-relative positioning
- modifying canonical letterform spacing
- recoloring individual letterforms beyond the approved color treatment
- replacing the square wordmark accent with a circular or original font dot
- modifying the canonical wordmark accent geometry or position
- independently modifying the canonical artboard or positioning between color variants
- reconstructing the canonical wordmark using runtime text rendering

---

## 15. Canonical asset set

The approved canonical SVG asset set consists of one standalone symbol and two integrated wordmark color variants.

Additional preview, icon, monochrome, and integration assets are derived from the canonical SVG masters.

### 15.1 Symbol assets

Canonical master:

- `coretsia-symbol-master-red.svg`

Asset color definition:

| Asset                            | Fill      | Intended usage                |
|----------------------------------|-----------|-------------------------------|
| `coretsia-symbol-master-red.svg` | `#E8212D` | primary symbol on both themes |

The primary red symbol is the single source of truth for the canonical symbol path geometry.

The canonical standalone symbol MUST preserve:

- `viewBox`: `0 0 960 960`
- canonical path geometry
- transform: `translate(70 -20)`
- fill: `#E8212D`
- transparent background

Separate light and dark primary red symbol assets MUST NOT be maintained.

### 15.2 Integrated wordmark assets

Canonical integrated wordmark assets:

- `coretsia-wordmark-light.svg`
- `coretsia-wordmark-dark.svg`

Asset color definitions:

| Asset                         | Symbol fill | Letterform fill | Accent fill |
|-------------------------------|-------------|-----------------|-------------|
| `coretsia-wordmark-light.svg` | `#E8212D`   | `#111317`       | `#E8212D`   |
| `coretsia-wordmark-dark.svg`  | `#E8212D`   | `#F5F7FA`       | `#E8212D`   |

Both assets MUST preserve identical:

- canonical symbol path
- symbol positioning transform
- letterform paths
- letterform group transform
- square accent path
- wordmark proportions and spacing
- baseline-relative positioning
- artboard dimensions and `viewBox`
- transparent background

The canonical integrated wordmark geometry is defined by `coretsia-wordmark-light.svg`.

The dark variant MUST be derived from the same geometry by replacing the neutral letterform fill with `#F5F7FA`.

The integrated symbol and square accent MUST retain `#E8212D`.

Separate horizontal lockup assets combining the symbol with a full `Coretsia` wordmark MUST NOT be maintained as part of the canonical asset set.

### 15.3 Optional derived SVG assets

The following derived assets MAY be provided when required by a specific integration or usage surface:

| Asset                              | Fill           | Intended usage               |
|------------------------------------|----------------|------------------------------|
| `coretsia-symbol-mono-light.svg`   | `#111317`      | monochrome on light surfaces |
| `coretsia-symbol-mono-dark.svg`    | `#F5F7FA`      | monochrome on dark surfaces  |
| `coretsia-symbol-adaptive.svg`     | `currentColor` | inline SVG integration       |
| `coretsia-wordmark-mono-light.svg` | `#111317`      | monochrome on light surfaces |
| `coretsia-wordmark-mono-dark.svg`  | `#F5F7FA`      | monochrome on dark surfaces  |

Derived SVG assets MUST preserve the geometry, positioning, and artboard of their corresponding canonical master.

Monochrome integrated wordmark assets MUST apply the same monochrome fill to the symbol, all remaining letterforms, and the square accent.

Adaptive assets MUST NOT replace the primary canonical assets in standard brand usage.

Derived assets MUST NOT introduce independent geometry or become alternative sources of truth.

### 15.4 Preview assets

Recommended avatar preview assets:

- `coretsia-github-avatar-512.png`
- `coretsia-github-avatar-1024.png`

Preview and avatar assets MUST be derived from the corresponding canonical SVG master.

Raster preview assets MUST preserve the canonical geometry and approved colors.

Preview backgrounds and presentation-specific placement MUST remain separate from the canonical SVG masters.

### 15.5 Icon assets

- `favicon.svg`
- `favicon.ico`
- `favicon-16x16.png`
- `favicon-32x32.png`
- `favicon-48x48.png`
- `favicon-64x64.png`
- `android-chrome-192x192.png`
- `android-chrome-512x512.png`
- `android-chrome-maskable-512x512.png`
- `apple-touch-icon.svg`
- `apple-touch-icon.png`

All favicon and icon assets MUST be derived from `coretsia-symbol-master-red.svg`.

The `favicon.svg` asset MUST preserve the canonical symbol:

- `viewBox`
- path geometry
- positioning transform
- primary red fill
- transparent background

Raster favicon exports MUST preserve the canonical symbol proportions, artboard placement, transparent negative space, and primary red fill.

Composed app icon assets MAY include an approved background and canvas-specific placement without modifying the canonical symbol geometry.

The `apple-touch-icon.svg` and `apple-touch-icon.png` assets are composed app icon assets. They use an opaque `#F8F8F8` background and the canonical symbol path with its canonical positioning transform, uniformly scaled by `0.84` around the artboard center. They MUST NOT introduce independent symbol geometry.

The `android-chrome-maskable-512x512.png` asset is a composed app icon asset. It uses an opaque `#F8F8F8` background and the canonical symbol path with its canonical positioning transform, uniformly scaled by `0.70` around the artboard center. All visible symbol pixels MUST remain inside the central circular safe zone with a diameter of 80% of the canvas. It MUST NOT introduce independent symbol geometry.

---

## 16. Canonical usage summary

### 16.1 Primary usage

- GitHub org / favicon / icon: standalone symbol
- README / website / docs header: integrated wordmark
- canonical symbol geometry: Round 08 Short Sharp Top
- canonical symbol master: `coretsia-symbol-master-red.svg`
- canonical integrated wordmark: `coretsia-wordmark-light.svg`
- dark integrated wordmark: `coretsia-wordmark-dark.svg`
- primary symbol color: `#E8212D`
- primary red symbol: identical on light and dark surfaces
- standalone symbol artboard: `960 x 960`
- standalone symbol positioning: centered by visible geometric bounds
- integrated wordmark construction: canonical symbol + `oretsia`
- canonical wordmark design source: Manrope Bold (700)
- symbol-to-cap-height ratio: `1.3:1`
- lower terminal to lowercase `o` gap: `140`
- canonical wordmark accent: red square dot above the lowercase `i`
- light variant letterform color: `#111317`
- dark variant letterform color: `#F5F7FA`
- integrated wordmark artboard margins: `140` on all sides
- monochrome usage: optional derived neutral variants
- inline SVG integration: optional derived `currentColor` symbol
- small sizes: unchanged canonical symbol geometry
- canonical SVG masters: authoritative sources of geometry and placement
- canonical SVG backgrounds: transparent
- canonical UI/content font: Inter
- runtime website font policy: one self-hosted runtime webfont only
- wordmark delivery policy: self-contained SVG asset without runtime font dependencies

### 16.2 One-line summary

Coretsia mark = a deterministic solid red C-shaped symbol with controlled asymmetric terminals, integrated into a Manrope Bold wordmark with a canonical red square accent and consistent light/dark geometry.
