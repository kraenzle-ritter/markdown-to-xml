<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Options;

/** Transcription mode: what an empty line means. */
enum BlankLine
{
    /** An empty line starts a new paragraph (lub). */
    case Paragraph;

    /** Empty lines are ignored; only `¶` starts a paragraph (sg-missiven). */
    case Ignore;
}
