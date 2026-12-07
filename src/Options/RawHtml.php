<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Options;

/** How HTML written into the Markdown source is treated. */
enum RawHtml
{
    /** Tags are kept as literal text. */
    case Escape;

    /** Tags are removed, their content stays. */
    case Strip;

    /**
     * Known HTML tags (`b`, `i`, `a`, `br`, `p`, …) become the profile's
     * elements, elements on the allowlist pass through unchanged, all other
     * tags are removed with their content kept (and a warning).
     */
    case Map;

    /**
     * Every tag becomes an element of the same name with its attributes
     * (except `on…`). For trusted sources that carry the target vocabulary
     * inline, e.g. transcriptions with `<choice><abbr>…</abbr></choice>`.
     */
    case Pass;
}
