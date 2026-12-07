<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Construct;

use KraenzleRitter\MarkdownToXml\Node\MarkerNode;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentPreParsedEvent;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * Content between an opening and a closing delimiter: `[x]`, `[[x]]`, `{x}`,
 * `((x))`, `--x--`, `++x++`.
 *
 * The parser does not parse the content itself. At the opening delimiter it
 * looks ahead for the matching closer; if there is one, it leaves an opening
 * marker and remembers where the closer is. At that position it leaves the
 * closing marker. Everything in between is parsed as usual — emphasis, links,
 * other constructs, line breaks — and {@see PairMarkers} wraps it afterwards.
 * A pair whose markers end up in different parents (crossing emphasis, say)
 * turns back into text, with a warning.
 */
class PairedConstruct implements Construct, InlineParserInterface
{
    /** @var array<int, array<int, int>> container id => [close position => pair id] */
    private array $expected = [];

    private static int $nextPairId = 1;

    /**
     * @param  string  $notFollowedBy  regex (anchored at the position after the closer); if it matches, the opener is not this construct (e.g. a Markdown link)
     * @param  bool  $flanking  opener must not follow a letter/digit and must precede non-space; closer the reverse (`--`, `++`)
     */
    public function __construct(
        private readonly string $role,
        private readonly string $open,
        private readonly string $close,
        private readonly int $priority = 100,
        private readonly ?string $notFollowedBy = null,
        private readonly bool $flanking = false,
        private readonly bool $multiline = true,
        private readonly bool $notAReference = false,
    ) {
    }

    public function role(): string
    {
        return $this->role;
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addInlineParser($this, $this->priority);
        $environment->addEventListener(DocumentPreParsedEvent::class, function (): void {
            $this->expected = [];
        });
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        return $this->open === $this->close
            ? InlineParserMatch::string($this->open)
            : InlineParserMatch::oneOf($this->open, $this->close);
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $cursor = $inlineContext->getCursor();
        $container = spl_object_id($inlineContext->getContainer());
        $position = $cursor->getPosition();

        // A closer we found earlier?
        if (isset($this->expected[$container][$position]) && $this->startsWith($cursor->getRemainder(), $this->close)) {
            $pairId = $this->expected[$container][$position];
            unset($this->expected[$container][$position]);
            $cursor->advanceBy(mb_strlen($this->close));
            $inlineContext->getContainer()->appendChild($this->marker($pairId, false));

            return true;
        }

        $remainder = $cursor->getRemainder();
        if (! $this->startsWith($remainder, $this->open)) {
            return false;
        }

        if ($this->flanking && ! $this->leftFlanking($position > 0 ? $cursor->peek(-1) : null, mb_substr($remainder, mb_strlen($this->open), 1))) {
            return false;
        }

        $closeAt = $this->findCloser($remainder);
        if ($closeAt === null) {
            return false;
        }

        $chars = mb_strlen($this->open);
        $content = mb_substr($remainder, $chars, $closeAt - $chars);
        if (! $this->multiline && str_contains($content, "\n")) {
            return false;
        }

        $after = mb_substr($remainder, $closeAt + mb_strlen($this->close));
        if ($this->notFollowedBy !== null && preg_match($this->notFollowedBy, $after) === 1) {
            return false;
        }

        if ($this->notAReference && $inlineContext->getReferenceMap()->contains($content)) {
            return false;
        }

        $pairId = self::$nextPairId++;
        $this->expected[$container][$position + $closeAt] = $pairId;
        $cursor->advanceBy($chars);
        $inlineContext->getContainer()->appendChild($this->marker($pairId, true));

        return true;
    }

    /** Character offset of the matching closer in $remainder, or null. */
    private function findCloser(string $remainder): ?int
    {
        $chars = mb_str_split($remainder);
        $count = count($chars);
        $openLength = mb_strlen($this->open);
        $closeLength = mb_strlen($this->close);
        $symmetric = $this->open === $this->close;
        $depth = 0;

        for ($i = $openLength; $i < $count;) {
            if ($chars[$i] === '\\') {
                $i += 2;

                continue;
            }

            if (! $symmetric && $this->matchesAt($chars, $i, $this->open)) {
                $depth++;
                $i += $openLength;

                continue;
            }

            if ($this->matchesAt($chars, $i, $this->close)) {
                if ($i === $openLength) {
                    return null; // empty content
                }

                if ($this->flanking && ! $this->rightFlanking($chars[$i - 1], $chars[$i + $closeLength] ?? null)) {
                    $i++;

                    continue;
                }

                if ($depth === 0) {
                    return $i;
                }

                $depth--;
                $i += $closeLength;

                continue;
            }

            $i++;
        }

        return null;
    }

    /** @param list<string> $chars */
    private function matchesAt(array $chars, int $i, string $needle): bool
    {
        foreach (mb_str_split($needle) as $offset => $char) {
            if (($chars[$i + $offset] ?? null) !== $char) {
                return false;
            }
        }

        return true;
    }

    private function leftFlanking(?string $before, string $after): bool
    {
        return ($before === null || ! preg_match('/[\p{L}\p{N}]/u', $before))
            && $after !== '' && ! preg_match('/\s/u', $after);
    }

    private function rightFlanking(string $before, ?string $after): bool
    {
        return ! preg_match('/\s/u', $before)
            && ($after === null || ! preg_match('/[\p{L}\p{N}]/u', $after));
    }

    private function startsWith(string $haystack, string $needle): bool
    {
        return str_starts_with($haystack, $needle);
    }

    private function marker(int $pairId, bool $opening): MarkerNode
    {
        return new MarkerNode(
            $pairId,
            $this->role,
            $opening,
            $opening ? $this->open : $this->close,
            $this->open,
            $this->close,
        );
    }
}
