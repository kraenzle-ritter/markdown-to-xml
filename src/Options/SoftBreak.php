<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Options;

/** What a single line break inside a paragraph becomes. */
enum SoftBreak
{
    /** The profile's `line_break` element (TEI/EAD `<lb/>`). */
    case LineBreak;

    /** A space, as CommonMark renders it in HTML. */
    case Space;

    /** A newline character in the text. */
    case Newline;
}
