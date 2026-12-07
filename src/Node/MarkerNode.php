<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Node;

use League\CommonMark\Node\Inline\AbstractInline;

/**
 * Opening or closing delimiter of a paired construct, as left by the parser.
 * {@see \KraenzleRitter\MarkdownToXml\Construct\PairMarkers} replaces each
 * matched pair by a {@see ConstructNode} and turns the rest back into text.
 */
final class MarkerNode extends AbstractInline
{
    public function __construct(
        public readonly int $pairId,
        public readonly string $role,
        public readonly bool $opening,
        public readonly string $literal,
        public readonly string $openLiteral,
        public readonly string $closeLiteral,
    ) {
        parent::__construct();
    }
}
