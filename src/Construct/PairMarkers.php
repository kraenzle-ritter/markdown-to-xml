<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Construct;

use KraenzleRitter\MarkdownToXml\Node\ConstructNode;
use KraenzleRitter\MarkdownToXml\Node\MarkerNode;
use KraenzleRitter\MarkdownToXml\Warnings;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Node\Inline\Text;

/**
 * Turns matched {@see MarkerNode} pairs into {@see ConstructNode}s once the
 * document is parsed. Unmatched markers become text again.
 */
final class PairMarkers
{
    public function __construct(private readonly Warnings $warnings)
    {
    }

    public function __invoke(DocumentParsedEvent $event): void
    {
        /** @var array<int, array{0?: MarkerNode, 1?: MarkerNode}> $pairs */
        $pairs = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof MarkerNode) {
                $pairs[$node->pairId][$node->opening ? 0 : 1] = $node;
            }
        }

        foreach ($pairs as $pair) {
            $open = $pair[0] ?? null;
            $close = $pair[1] ?? null;

            if ($open !== null && $close !== null && $open->parent() === $close->parent()) {
                $construct = new ConstructNode($open->role, $open->openLiteral, $open->closeLiteral);
                $open->insertBefore($construct);
                while (($next = $open->next()) !== null && $next !== $close) {
                    $construct->appendChild($next);
                }
                $open->detach();
                $close->detach();

                continue;
            }

            foreach ([$open, $close] as $marker) {
                if ($marker !== null) {
                    $marker->replaceWith(new Text($marker->literal));
                }
            }
            $this->warnings->add(sprintf('unbalanced "%s…%s" (%s) kept as text', $open?->openLiteral ?? $close?->openLiteral, $open?->closeLiteral ?? $close?->closeLiteral, $open?->role ?? $close?->role));
        }
    }
}
