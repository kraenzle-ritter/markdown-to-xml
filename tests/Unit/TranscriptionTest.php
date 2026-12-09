<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Tests\Unit;

use KraenzleRitter\MarkdownToXml\Converter;
use KraenzleRitter\MarkdownToXml\Options;
use KraenzleRitter\MarkdownToXml\Options\Mode;
use KraenzleRitter\MarkdownToXml\Presets;

final class TranscriptionTest extends TestCase
{
    public function test_lub_lines_pages_and_paragraphs(): void
    {
        $source = "## lub-media-1\nWolgeborner herr,\n\neuwer gnaden\nschreiben vom [31.1.1584]\n## lub-media-2\nhabenndt wir";

        $this->assertSame(
            '<p><pb facs="lub-media-1" n="1"/>
<lb n="1"/>Wolgeborner herr,</p>'
            . '<p><lb n="2"/>euwer gnaden
<lb n="3"/>schreiben vom <supplied>31.1.1584</supplied>
<pb facs="lub-media-2" n="2"/>
<lb n="4"/>habenndt wir</p>',
            $this->xml(Presets::lub(), $source),
        );
    }

    public function test_a_line_end_hyphen_joins_the_next_line(): void
    {
        $this->assertSame(
            '<p><lb n="1"/>wildt
<lb break="no" n="2"/>predt</p>',
            $this->xml(Presets::lub(), "wildt-\npredt"),
        );
        $this->assertSame(
            '<p><lb n="1"/>wildt
<lb break="no" n="2"/>predt</p>',
            $this->xml(Presets::lub(), "wildt- \npredt"),
            'trailing whitespace after the hyphen does not matter',
        );
    }

    public function test_a_suspended_compound_keeps_its_hyphen(): void
    {
        $this->assertSame(
            '<p><lb n="1"/>alle graf-
<lb n="2"/>unnd herrschafften</p>',
            $this->xml(Presets::lub(), "alle graf-\nunnd herrschafften"),
        );
    }

    public function test_a_join_mark_joins_before_und_too(): void
    {
        $this->assertSame(
            '<p><lb n="1"/>Deß zu urkh
<lb break="no" n="2"/>und haben wür</p>',
            $this->xml(Presets::lub(), "Deß zu urkh=\nund haben wür"),
        );
        $this->assertSame(
            '<p><lb n="1"/>wildt
<lb break="no" n="2"/>predt</p>',
            $this->xml(Presets::lub(), "wildt= \npredt"),
            'trailing whitespace after the mark does not matter',
        );
        $this->assertSame(
            '<p><lb n="1"/>a = b
<lb n="2"/>c</p>',
            $this->xml(Presets::lub(), "a = b\nc"),
            'a mark inside the line is text',
        );
    }

    public function test_without_a_join_mark_the_equals_sign_is_text(): void
    {
        $this->assertSame(
            '<p><lb n="1"/>urkh=
<lb n="2"/>und</p>',
            $this->xml(Presets::sgMissiven(), "¶\nurkh=\nund"),
        );
    }

    public function test_line_starts_are_not_markdown(): void
    {
        $this->assertSame(
            '<p><lb n="1"/># keine Überschrift
<lb n="2"/>- keine Liste
<lb n="3"/>1. keine Zahl
<lb n="4"/>*kein* Kursiv</p>',
            $this->xml(Presets::lub(), "# keine Überschrift\n- keine Liste\n1. keine Zahl\n*kein* Kursiv"),
        );
    }

    public function test_comments_get_no_line_break(): void
    {
        $this->assertSame(
            '<p><lb n="1"/>a<gap/><!--Inseriert-->
<lb n="2"/>b</p>',
            $this->xml(Presets::lub(), "a[...]\n<!--Inseriert-->\nb"),
        );
    }

    public function test_sg_missiven_first_page_break_before_the_paragraph(): void
    {
        $source = "## StadtASG_1.jpg\n<!-- Maschinelle Lesung -->\nUnnser fründtlich\n\nwillig dienst\n¶\n[Brief](https://x.org) <choice><abbr>fl.</abbr><expan>Gulden</expan></choice>";

        $this->assertSame(
            '<pb facs="StadtASG_1.jpg" n="1"/><p><lb n="1"/>Unnser fründtlich
<lb n="2"/>willig dienst</p>'
            . '<p><lb n="3"/><ref target="https://x.org">Brief</ref> <choice><abbr>fl.</abbr><expan>Gulden</expan></choice></p>',
            $this->xml(Presets::sgMissiven(), $source),
        );
    }

    public function test_numbering_restarts_per_conversion(): void
    {
        $converter = Presets::lub();

        $this->assertSame('<p><lb n="1"/>a</p>', $this->xml($converter, 'a'));
        $this->assertSame('<p><lb n="1"/>b</p>', $this->xml($converter, 'b'));
    }

    public function test_presets_return_independent_converters(): void
    {
        $this->assertNotSame(Presets::lub(), Presets::lub());
        $this->assertInstanceOf(Converter::class, Presets::antonTei());
    }

    public function test_the_line_separator_is_an_option(): void
    {
        $options = Options::make()->withMode(Mode::Transcription);
        $source = "## img-1\nerste\nzweite";

        $this->assertSame(
            '<p><pb facs="img-1" n="1"/><lb n="1"/>erste<lb n="2"/>zweite</p>',
            $this->xml(new Converter(Presets::transcriptionProfile(), $options), $source),
            'none by default',
        );
        $this->assertSame(
            '<p><pb facs="img-1" n="1"/> <lb n="1"/>erste <lb n="2"/>zweite</p>',
            $this->xml(new Converter(Presets::transcriptionProfile(), $options->withLineSeparator(' ')), $source),
        );
        $this->assertSame(
            '<p>erste<lb n="1"/>zweite</p>',
            $this->xml(new Converter(Presets::transcriptionProfile(), Options::make()->withLineSeparator("\n")), "erste  \nzweite"),
            'Markdown mode is not affected',
        );
    }
}
