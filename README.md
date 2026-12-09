# markdown-to-xml

[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.2-blue.svg)](https://php.net/)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)
[![CI](https://github.com/kraenzle-ritter/markdown-to-xml/actions/workflows/ci.yml/badge.svg)](https://github.com/kraenzle-ritter/markdown-to-xml/actions/workflows/ci.yml)
[![Quality Assurance](https://github.com/kraenzle-ritter/markdown-to-xml/actions/workflows/qa.yml/badge.svg)](https://github.com/kraenzle-ritter/markdown-to-xml/actions/workflows/qa.yml)
[![Downloads](https://img.shields.io/packagist/dt/kraenzle-ritter/markdown-to-xml)](https://packagist.org/packages/kraenzle-ritter/markdown-to-xml)
[![Latest Version](https://img.shields.io/packagist/v/kraenzle-ritter/markdown-to-xml)](https://packagist.org/packages/kraenzle-ritter/markdown-to-xml)
[![TEI P5](https://img.shields.io/badge/TEI-P5-orange.svg)](https://tei-c.org/)
[![EAD](https://img.shields.io/badge/EAD-2002%20%7C%203-orange.svg)](https://www.loc.gov/ead/)
[![Composer](https://img.shields.io/badge/composer-ready-blue.svg)](https://getcomposer.org/)

Markdown to XML for archives and editions: TEI, EAD 2002 and EAD3 from one parser, configurable per project and extensible with project-specific syntax. Replaces `kraenzle-ritter/markdown-to-tei` and `kraenzle-ritter/markdown-to-ead`.

```php
use KraenzleRitter\MarkdownToXml\Converter;
use KraenzleRitter\MarkdownToXml\Profile\Profile;

$converter = new Converter(Profile::tei());

$note->appendChild($converter->toFragment($markdown, $note->ownerDocument));
// or
$xml = $converter->toXml($markdown);
$converter->warnings(); // what could not be rendered as asked
```

## How it works

One pass over the [league/commonmark](https://commonmark.thephpleague.com) syntax tree, building DOM nodes directly. No HTML in between, no regular expressions on XML, no `loadXML()` of strings: the result is always well-formed and every character is escaped exactly once. The converter never throws because of content; whatever it cannot render as asked stays text and is reported in `warnings()`.

## Profiles

A profile says which element a *role* becomes. Built in: `Profile::tei()`, `Profile::ead2002()`, `Profile::ead3()`.

| role | TEI | EAD 2002 | EAD3 |
|---|---|---|---|
| paragraph | `p` | `p` | `p` |
| heading (`heading.1` …) | `head[@type=main/section/subsection]` | `p` | `p` |
| list.bullet / list.ordered | `list[@type=unordered/ordered]` | `list[@type=marked]` / `list` | `list[@listtype=unordered]` |
| item / item.ordered | `item` / `item[@n]` | `item` (number as text) | `item` (number as text) |
| emphasis / strong | `hi[@rend=italic/bold]` | `emph[@render=italic/bold]` | `emph[@render=…]` |
| link | `ref[@target]` | `extref[@xlink:href]` | `ref[@href]` |
| line_break | `lb` | `lb` | `lb` |
| image | `graphic[@url]` | `extref` with the description | `ref` with the description |

Adjust with `with()`:

```php
$profile = Profile::tei()
    ->with('strong', 'hi[@rend="b"]')          // other element
    ->with('code', null)                        // no element, content kept
    ->with('image', false)                      // dropped
    ->with('link', fn ($node, $ctx, array $vars) => str_starts_with((string) $vars['url'], '/objects/')
        ? $ctx->createElement('ref[@type="identifier"][@target={t}]', ['t' => 'lub-objects-'.basename($vars['url'])])
        : $ctx->createElement('ref[@target={url}]', $vars))
    ->withNamespace(null);                      // no TEI namespace
```

Element specs: `name[@attr="value"][@attr={placeholder}]`. Placeholders: `url`, `title`, `alt`, `level`, `start`, `number`, `id`, `n` (counter per element name), `role`. An attribute whose whole value is an empty placeholder is left out.

## Options

```php
use KraenzleRitter\MarkdownToXml\Options;
use KraenzleRitter\MarkdownToXml\Options\{SoftBreak, RawHtml, Unknown};

Options::make()
    ->withSoftBreak(SoftBreak::LineBreak)   // single line break: <lb/> (default) | Space | Newline
    ->withRawHtml(RawHtml::Map)             // HTML in the source: Map (default) | Escape | Strip | Pass
    ->withAllowedElements(['persName' => ['ref'], 'date' => true])  // passed through under Map
    ->withUnknown(Unknown::Text)            // role without mapping: Text (default) | Element | Drop
    ->withExtensions(new TableExtension)    // league/commonmark extensions
    ->withBlockSeparator("\n");
```

Raw HTML under `Map`: known tags (`b`, `i`, `a`, `br`, `sup`, `p`, `ul`, …) become the profile's elements, allowed elements pass through with their allowed attributes, `script`/`style`/`iframe` go with their content, other tags go and their content stays. An opening tag that is never closed is text (`<ab> 1770`, `<Frankfurt>`). Comments are kept (`--` made valid) unless `withComments(false)`.

Unsafe link targets (`javascript:` and the like) are removed; the link text stays.

## Constructs

Project-specific syntax, none enabled by default:

```php
use KraenzleRitter\MarkdownToXml\Construct\Constructs;

Options::make()->withConstructs(
    Constructs::gap(),                   // […] [...]  → gap
    Constructs::unclearDoubleBrackets(), // [[x]]       → unclear
    Constructs::supplied(),              // [x]         → supplied (not a Markdown link [x](…))
    Constructs::deletionBraces(),        // {x}         → del
);
Constructs::markdownToTeiConventions();  // [x] {x} ((x)) --x-- ++x++ as in markdown-to-tei 1.x
```

Paired constructs nest, contain Markdown and span line breaks. A pair that is not balanced, or crosses emphasis, stays text with a warning. `--x--` and `++x++` need flanking, so `1914--1918` stays a date range.

Own constructs:

```php
use KraenzleRitter\MarkdownToXml\Construct\{PairedConstruct, LeafConstruct};

$options = Options::make()->withConstructs(
    new PairedConstruct('sic', '<<', '>>'),
    new LeafConstruct('folio', regex: '\|fol\. (?<folio>\d+[rv])\|'),
);
$profile = Profile::tei()->withRoles([
    'sic' => 'sic',
    'folio' => 'milestone[@unit="folio"][@n={folio}]',
]);
```

A profile without a mapping for a construct's role keeps the source text (`[x]` stays `[x]` in EAD).

## Transcription mode

Line-oriented diplomatic transcriptions: every source line is a line of the original (`<lb n/>`), `## <image id>` a page break (`<pb facs n/>`), `¶` (and, optionally, an empty line) a new paragraph. A line ending in `-` joins the next (`<lb break="no"/>`), except before «und», «oder» … (a suspended compound: «graf- / unnd herrschafften»). `withJoinMark('=')` names a mark that joins always, before «und» too: «urkh=» / «und haben» gives «urkh<lb break="no"/>und haben» (on in the `lub` preset). `#`, `-`, `1.` at the start of a line are text. Constructs, comments and, if enabled, links and emphasis work within lines. `withLineSeparator("\n")` puts a newline before each `<lb/>` and `<pb/>` that does not start its parent, so the XML has one source line per line and words stay apart when the text is read without the elements (on in the `lub` and `sgMissiven` presets).

## Presets

```php
use KraenzleRitter\MarkdownToXml\Presets;

Presets::antonTei();     // Anton notes → TEI, with TEI inline elements passed through
Presets::antonEad2002();
Presets::antonEad3();
Presets::lub();          // lub3 transcriptions
Presets::sgMissiven();   // St. Gallen Missiven (zero)
```

## Comparison tools

`tools/` compares the presets with the conversions they replace, on real data:

```bash
php tools/compare-lub.php <lub3-data>/1_transkriptionen/13_converted
php tools/compare-sg.php <sg-missiven>/2_transcriptions
php tools/compare-anton.php <anton checkout> <dir with base64 notes, one per line>
```

They report identical files, differences explained by known causes, and the rest. `compare-anton.php` never prints note text, only counts and masked structure.

## Tests

```bash
composer install
composer test   # PHPUnit
composer cs     # PSR-12 (composer cbf fixes)
```
