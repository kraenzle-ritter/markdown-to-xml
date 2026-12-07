<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml;

use DOMDocument;
use DOMDocumentFragment;
use KraenzleRitter\MarkdownToXml\Construct\PairMarkers;
use KraenzleRitter\MarkdownToXml\Options\Mode;
use KraenzleRitter\MarkdownToXml\Profile\Profile;
use KraenzleRitter\MarkdownToXml\Render\DomRenderer;
use KraenzleRitter\MarkdownToXml\Transcription\Preprocessor;
use KraenzleRitter\MarkdownToXml\Transcription\TranscriptionExtension;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Parser\MarkdownParser;

/**
 * Markdown (or a line-oriented transcription) to XML elements of a profile.
 *
 *     $converter = new Converter(Profile::tei());
 *     $parent->appendChild($converter->toFragment($markdown, $parent->ownerDocument));
 *
 * Never throws on content: what it cannot render as asked ends up as text and
 * in {@see warnings()}.
 */
final class Converter
{
    private ?MarkdownParser $parser = null;

    private readonly Warnings $warnings;

    public function __construct(
        private readonly Profile $profile,
        private readonly Options $options = new Options(),
    ) {
        $this->warnings = new Warnings();
    }

    public function toFragment(string $markdown, DOMDocument $document): DOMDocumentFragment
    {
        $this->warnings->clear();

        $markdown = $this->clean($markdown);
        if ($this->options->mode === Mode::Transcription) {
            $markdown = (new Preprocessor($this->options))($markdown);
        }

        $tree = $this->parser()->parse($markdown);

        return (new DomRenderer($this->profile, $this->options, $this->warnings))->render($tree, $document);
    }

    /** The elements as an XML string (no declaration, no wrapper). */
    public function toXml(string $markdown): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $fragment = $this->toFragment($markdown, $document);

        $xml = '';
        foreach ($fragment->childNodes as $node) {
            $xml .= $document->saveXML($node);
        }

        return $xml;
    }

    /** @return list<string> what the last conversion could not render as asked */
    public function warnings(): array
    {
        return $this->warnings->all();
    }

    public function profile(): Profile
    {
        return $this->profile;
    }

    public function options(): Options
    {
        return $this->options;
    }

    private function clean(string $markdown): string
    {
        $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);

        if (! mb_check_encoding($markdown, 'UTF-8')) {
            $this->warnings->add('input is not valid UTF-8, converted');
            $markdown = mb_convert_encoding($markdown, 'UTF-8', 'UTF-8');
        }

        // Characters XML 1.0 cannot carry.
        $cleaned = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{FFFE}\x{FFFF}]/u', '', $markdown);
        if ($cleaned !== $markdown) {
            $this->warnings->add('control characters removed');
        }

        return $cleaned;
    }

    private function parser(): MarkdownParser
    {
        if ($this->parser !== null) {
            return $this->parser;
        }

        $environment = new Environment([
            'html_input' => 'allow',
            'allow_unsafe_links' => true,
            'max_nesting_level' => 100,
        ]);

        if ($this->options->mode === Mode::Markdown) {
            $environment->addExtension(new CommonMarkCoreExtension());
            foreach ($this->options->extensions as $extension) {
                $environment->addExtension($extension);
            }
        } else {
            $environment->addExtension(new TranscriptionExtension($this->options));
        }

        foreach ($this->options->constructs as $construct) {
            $construct->register($environment);
        }

        $environment->addEventListener(DocumentParsedEvent::class, new PairMarkers($this->warnings));

        return $this->parser = new MarkdownParser($environment);
    }
}
