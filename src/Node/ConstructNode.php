<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Node;

use League\CommonMark\Node\Inline\AbstractInline;

/**
 * A project-specific construct (gap, supplied, page break, …). Rendered via the
 * profile's mapping for its role; without one, as its source text.
 */
final class ConstructNode extends AbstractInline
{
    /**
     * @param  array<string, string|int|null>  $vars  values for the element spec placeholders
     */
    public function __construct(
        public readonly string $role,
        public readonly string $openLiteral = '',
        public readonly string $closeLiteral = '',
        public readonly array $vars = [],
        public readonly bool $empty = false,
    ) {
        parent::__construct();
    }
}
