<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Tests\Unit;

use KraenzleRitter\MarkdownToXml\Construct\Constructs;
use KraenzleRitter\MarkdownToXml\Construct\LeafConstruct;
use KraenzleRitter\MarkdownToXml\Construct\PairedConstruct;
use KraenzleRitter\MarkdownToXml\Converter;
use KraenzleRitter\MarkdownToXml\Options;
use KraenzleRitter\MarkdownToXml\Profile\Profile;

final class ConstructTest extends TestCase
{
    private function lub(): Converter
    {
        return $this->tei(Options::make()->withConstructs(
            Constructs::gap(),
            Constructs::unclearDoubleBrackets(),
            Constructs::supplied(),
            Constructs::deletionBraces(),
        ));
    }

    public function test_supplied_unclear_gap_deletion(): void
    {
        $this->assertSame(
            '<p>a <supplied>b</supplied> <unclear>c</unclear> <gap/> <gap/> <del>d</del></p>',
            $this->xml($this->lub(), 'a [b] [[c]] […] [...] {d}'),
        );
    }

    public function test_a_markdown_link_is_not_supplied(): void
    {
        $this->assertSame(
            '<p><supplied>Hrsg.</supplied> <ref target="https://x.org">Link</ref></p>',
            $this->xml($this->lub(), '[Hrsg.] [Link](https://x.org)'),
        );
    }

    public function test_a_reference_link_is_not_supplied(): void
    {
        $this->assertSame('<p><ref target="https://x.org">ref</ref></p>', $this->xml($this->lub(), "[ref]\n\n[ref]: https://x.org"));
    }

    public function test_constructs_nest_and_contain_markdown(): void
    {
        $this->assertSame(
            '<p><supplied>a <hi rend="italic">b</hi> <unclear>c</unclear> <ref target="https://x.org">d</ref></supplied></p>',
            $this->xml($this->lub(), '[a *b* [[c]] [d](https://x.org)]'),
        );
    }

    public function test_constructs_span_line_breaks(): void
    {
        $this->assertSame('<p><supplied>Rand<lb/>vermerk</supplied></p>', $this->xml($this->lub(), "[Rand\nvermerk]"));
    }

    public function test_unbalanced_delimiters_stay_text(): void
    {
        $converter = $this->lub();

        $this->assertSame('<p>a [b c</p>', $this->xml($converter, 'a [b c'));
        $this->assertSame('<p>a b] c</p>', $this->xml($converter, 'a b] c'));
    }

    public function test_crossing_emphasis_turns_the_pair_back_into_text(): void
    {
        $converter = $this->lub();

        $this->assertSame('<p><hi rend="italic">a [b</hi> c]</p>', $this->xml($converter, '*a [b* c]'));
        $this->assertNotEmpty($converter->warnings());
    }

    public function test_escaped_brackets_are_text(): void
    {
        $this->assertSame('<p>[a]</p>', $this->xml($this->lub(), '\[a\]'));
    }

    public function test_flanking_keeps_number_ranges(): void
    {
        $converter = $this->tei(Options::make()->withConstructs(...Constructs::markdownToTeiConventions()));

        $this->assertSame(
            '<p>1914--1918 und 2001--2005, <del>weg</del> und <add>neu</add>, <note type="editorial">Anm.</note>, <unclear>x</unclear></p>',
            $this->xml($converter, '1914--1918 und 2001--2005, --weg-- und ++neu++, ((Anm.)), {x}'),
        );
    }

    public function test_a_profile_without_the_role_keeps_the_source(): void
    {
        $converter = new Converter(Profile::ead2002(), Options::make()->withConstructs(Constructs::supplied(), Constructs::gap()));

        $this->assertSame('<p>a [b] […]</p>', $this->xml($converter, 'a [b] […]'));
    }

    public function test_project_specific_constructs(): void
    {
        $profile = Profile::tei()->withRoles([
            'sic' => 'sic',
            'folio' => 'milestone[@unit="folio"][@n={folio}]',
        ]);
        $options = Options::make()->withConstructs(
            new PairedConstruct('sic', '<<', '>>'),
            new LeafConstruct('folio', regex: '\|fol\. (?<folio>\d+[rv])\|'),
        );

        $this->assertSame(
            '<p>ein <sic>fehller</sic> <milestone unit="folio" n="12v"/> weiter</p>',
            $this->xml(new Converter($profile, $options), 'ein <<fehller>> |fol. 12v| weiter'),
        );
    }

    public function test_a_converter_can_be_reused(): void
    {
        $converter = $this->lub();

        $this->assertSame('<p><supplied>a</supplied></p>', $this->xml($converter, '[a]'));
        $this->assertSame('<p><supplied>b</supplied> c</p>', $this->xml($converter, '[b] c'));
    }
}
