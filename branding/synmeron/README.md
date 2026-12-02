# SYNMERON — Brand identity

**One Platform. Infinite Possibilities.**

Status: owner-approved visual direction, name and slogan. Repository integration pending scope approval.

## Brand positioning
SYNMERON is a modular business management platform for service businesses, with a shared CRM/ERP core and independently activated industry modules. The initial six modules are Cleaning (residential and commercial), Painting, Construction, Framing, Epoxy Services and Landscape. The name is an original commercial coinage inspired by the Greek roots syn (together) and meros (part), not an attested ancient Greek word.

## Approved artwork
The geometric S emblem represents interconnected modules. The custom wordmark, turquoise accent in the E, and navy/teal visual treatment must remain recognizable. Use the original image files without stretching, recoloring, redrawing or cropping the emblem or lettering.

| Asset | Pixel dimensions | Format |
|---|---|---|
| `logo-original.png` | 1254 × 1254 | PNG |
| `logo-slogan.png` | 1254 × 1254 | PNG |
| `platform-hero.png` | 1672 × 941 | PNG |

Use `logo-original.png` for brand presentation without a tagline; `logo-slogan.png` for the full signature; `platform-hero.png` for conceptual platform presentations. The hero represents planned modules, not proof that those modules have shipped.

## Color system
The following proposed digital tokens are visually aligned with the approved artwork; they are not an exact extraction of the gradient artwork.

| Token | HEX |
|---|---|
| navy | `#071426` |
| navy_deep | `#020B19` |
| teal | `#00DCC0` |
| emerald | `#00B49A` |
| slate | `#315878` |
| white | `#F7F9FC` |

Use deep navy for backgrounds, teal for brand accents, white for primary text and slate as a secondary accent. Validate actual foreground/background contrast before UI adoption (WCAG AA: 4.5:1 for normal text, 3:1 for large text). Do not rely on color alone to communicate states.

## Typography and usage
The approved wordmark is custom lettering in raster artwork, not an installable font. Use a neutral system sans-serif for initial UI proposals; choose and license a production UI family separately. Provide meaningful alt text (SYNMERON — One Platform. Infinite Possibilities.) where the full mark is informative. Use proportional scaling and sufficient clear space. Transparent, vector, favicon and monochrome variants are not included and require separate visual approval.

## Product naming
Use SYNMERON as the parent brand and names such as SYNMERON CRM, SYNMERON Finance, SYNMERON Cleaning and SYNMERON Painting for product families. Keep Li Rocha Cleaning Services as an independent business brand and proposed first tenant. Do not replace its existing assets, public website, application UI or production settings in this branding-only package.

## Governance
Domain and trademark clearance are not established. Do not imply registered trademark status or commercial readiness. No application code, dependencies, production data, VPS, deployment, or previous module changes are authorized by this package.

## Integrity and validation
Verify the original raster files decode and match `SHA256SUMS`; validate `tokens.json`; review the exact Git diff; run the inherited Quality Gate for the candidate branch. Rollback: abandon the isolated branding branch, or use an approved revert if subsequently merged.
