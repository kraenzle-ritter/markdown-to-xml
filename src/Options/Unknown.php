<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Options;

/** What happens to a construct the profile has no element for. */
enum Unknown
{
    /** Keep the content as text (constructs keep their delimiters). */
    case Text;

    /** Use the profile's fallback element (TEI `div`/`seg` with `@type`). */
    case Element;

    /** Drop it together with its content. */
    case Drop;
}
