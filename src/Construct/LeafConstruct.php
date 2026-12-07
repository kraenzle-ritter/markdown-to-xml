<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Construct;

use KraenzleRitter\MarkdownToXml\Node\ConstructNode;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * A construct without content: one of a set of literals (`[…]`, `[...]`) or a
 * regex whose named groups become placeholder values.
 */
class LeafConstruct implements Construct, InlineParserInterface
{
    /**
     * @param  list<string>  $literals
     * @param  string|null  $regex  without delimiters, as for {@see InlineParserMatch::regex()}
     */
    public function __construct(
        private readonly string $role,
        private readonly array $literals = [],
        private readonly ?string $regex = null,
        private readonly int $priority = 100,
    ) {
    }

    public function role(): string
    {
        return $this->role;
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addInlineParser($this, $this->priority);
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        return $this->regex !== null
            ? InlineParserMatch::regex($this->regex)
            : InlineParserMatch::oneOf(...$this->literals);
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $match = $inlineContext->getFullMatch();
        // league's engine combines all match regexes, so named groups are lost;
        // match again for them.
        $vars = [];
        if ($this->regex !== null && preg_match('/' . str_replace('/', '\\/', $this->regex) . '/u', $match, $m)) {
            foreach ($m as $key => $value) {
                if (is_string($key)) {
                    $vars[$key] = $value;
                }
            }
        }

        $inlineContext->getCursor()->advanceBy($inlineContext->getFullMatchLength());
        $inlineContext->getContainer()->appendChild(new ConstructNode($this->role, $match, '', $vars, true));

        return true;
    }
}
