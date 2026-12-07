<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Transcription;

use KraenzleRitter\MarkdownToXml\Options;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\CommonMark\Delimiter\Processor\EmphasisDelimiterProcessor;
use League\CommonMark\Extension\CommonMark\Parser\Inline\BangParser;
use League\CommonMark\Extension\CommonMark\Parser\Inline\CloseBracketParser;
use League\CommonMark\Extension\CommonMark\Parser\Inline\EntityParser;
use League\CommonMark\Extension\CommonMark\Parser\Inline\HtmlInlineParser;
use League\CommonMark\Extension\CommonMark\Parser\Inline\OpenBracketParser;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Parser\Inline\NewlineParser;

/**
 * Inline parsing only: without block parsers every run of lines between empty
 * lines is one paragraph, so `#`, `-`, `>` or `1.` at the start of a line stay
 * text. Links and emphasis only when asked for.
 */
final class TranscriptionExtension implements ExtensionInterface
{
    public function __construct(private readonly Options $options)
    {
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment
            ->addInlineParser(new NewlineParser(), 200)
            ->addInlineParser(new EntityParser(), 70)
            ->addInlineParser(new HtmlInlineParser(), 40)
            ->addInlineParser(new PageBreak(), 250);

        if ($this->options->inlineLinks) {
            $environment
                ->addInlineParser(new CloseBracketParser(), 30)
                ->addInlineParser(new OpenBracketParser(), 20)
                ->addInlineParser(new BangParser(), 10);
        }

        if ($this->options->inlineEmphasis) {
            $environment
                ->addDelimiterProcessor(new EmphasisDelimiterProcessor('*'))
                ->addDelimiterProcessor(new EmphasisDelimiterProcessor('_'));
        }
    }
}
