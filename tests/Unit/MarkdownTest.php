<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Tests\Unit;

use KraenzleRitter\MarkdownToXml\Converter;
use KraenzleRitter\MarkdownToXml\Options;
use KraenzleRitter\MarkdownToXml\Options\SoftBreak;
use KraenzleRitter\MarkdownToXml\Options\Unknown;
use KraenzleRitter\MarkdownToXml\Profile\Profile;
use League\CommonMark\Extension\Table\TableExtension;

final class MarkdownTest extends TestCase
{
    public function test_paragraphs_emphasis_and_links_in_tei(): void
    {
        $this->assertSame(
            '<p>Ein <hi rend="italic">kurzer</hi> <hi rend="bold">Text</hi> mit <ref target="https://example.org">Link</ref>.</p><p>Zweiter Absatz.</p>',
            $this->xml($this->tei(), "Ein *kurzer* **Text** mit [Link](https://example.org).\n\nZweiter Absatz."),
        );
    }

    public function test_the_same_markdown_in_ead_2002_and_ead3(): void
    {
        $markdown = "**fett** und [Link](https://example.org \"Titel\")\n\n1. eins\n2. zwei";

        $this->assertSame(
            '<p><emph render="bold">fett</emph> und <extref xlink:href="https://example.org" xlink:title="Titel">Link</extref></p><list type="simple"><item>1. eins</item><item>2. zwei</item></list>',
            $this->xml(new Converter(Profile::ead2002()), $markdown),
        );
        $this->assertSame(
            '<p><emph render="bold">fett</emph> und <ref href="https://example.org" linktitle="Titel">Link</ref></p><list listtype="unordered" mark="none"><item>1. eins</item><item>2. zwei</item></list>',
            $this->xml(new Converter(Profile::ead3()), $markdown),
        );
    }

    public function test_ead_2002_links_carry_the_xlink_namespace(): void
    {
        $xml = (new Converter(Profile::ead2002()))->toXml('[x](https://example.org)');

        $this->assertStringContainsString('xmlns:xlink="http://www.w3.org/1999/xlink"', $xml);
    }

    public function test_a_single_line_break_is_a_line_break_by_default(): void
    {
        $this->assertSame('<p>eins<lb/>zwei</p>', $this->xml($this->tei(), "eins\nzwei"));
    }

    public function test_a_soft_break_can_be_a_space_or_a_newline(): void
    {
        $this->assertSame('<p>eins zwei</p>', $this->xml($this->tei(Options::make()->withSoftBreak(SoftBreak::Space)), "eins\nzwei"));
        $this->assertSame("<p>eins\nzwei</p>", $this->xml($this->tei(Options::make()->withSoftBreak(SoftBreak::Newline)), "eins\nzwei"));
    }

    public function test_a_hard_break_is_always_a_line_break(): void
    {
        $options = Options::make()->withSoftBreak(SoftBreak::Space);

        $this->assertSame('<p>eins<lb/>zwei</p>', $this->xml($this->tei($options), "eins  \nzwei"));
        $this->assertSame('<p>eins<lb/>zwei</p>', $this->xml($this->tei($options), "eins\\\nzwei"));
    }

    public function test_ordered_lists_keep_their_numbers(): void
    {
        $this->assertSame(
            '<list type="ordered"><item n="20">Jahrgang</item><item n="21">Jahrgang</item></list>',
            $this->xml($this->tei(), "20. Jahrgang\n21. Jahrgang"),
        );
        $this->assertSame(
            '<list type="simple"><item><p>3) a</p></item><item><p>4) b</p></item></list>',
            $this->xml(new Converter(Profile::ead2002()), "3) a\n\n4) b"),
        );
    }

    public function test_tight_lists_have_no_paragraphs_loose_lists_do(): void
    {
        $this->assertSame('<list type="unordered"><item>a</item><item>b</item></list>', $this->xml($this->tei(), "- a\n- b"));
        $this->assertSame('<list type="unordered"><item><p>a</p></item><item><p>b</p></item></list>', $this->xml($this->tei(), "- a\n\n- b"));
    }

    public function test_headings_quotes_code_and_rules_in_tei(): void
    {
        $this->assertSame(
            '<head type="main">Titel</head><head type="section">Teil</head><head>Tief</head><quote><p>Zitat</p></quote><ab type="code">x &lt; y</ab><milestone unit="section"/><p>a <code>b</code></p>',
            $this->xml($this->tei(), "# Titel\n\n## Teil\n\n#### Tief\n\n> Zitat\n\n    x < y\n\n---\n\na `b`"),
        );
    }

    public function test_text_is_escaped_once(): void
    {
        $this->assertSame('<p>Müller &amp; Söhne &lt;GmbH&gt; &amp;amp;</p>', $this->xml($this->tei(), 'Müller & Söhne \<GmbH\> &amp;amp;'));
    }

    public function test_dashes_and_brackets_are_text_without_constructs(): void
    {
        $this->assertSame('<p>Hg. [Hrsg.] 1914--1918 {x} ((y)) ++z++</p>', $this->xml($this->tei(), 'Hg. [Hrsg.] 1914--1918 {x} ((y)) ++z++'));
    }

    public function test_unsafe_link_targets_are_removed_and_the_text_kept(): void
    {
        $converter = $this->tei();

        $this->assertSame('<p>klick</p>', $this->xml($converter, '[klick](javascript:alert(1))'));
        $this->assertNotEmpty($converter->warnings());
    }

    public function test_unknown_roles_become_text_by_default(): void
    {
        $converter = new Converter(Profile::ead2002());

        $this->assertSame('<p>Code</p><p>a <emph render="italic">b</emph> ~~c~~</p>', $this->xml($converter, "```\nCode\n```\n\na *b* ~~c~~"));
    }

    public function test_unknown_roles_can_use_the_fallback_element(): void
    {
        $converter = new Converter(Profile::tei()->with('emphasis', false)->withRoles(['strong' => null]), Options::make()->withUnknown(Unknown::Element));

        $this->assertSame('<p>a  c</p>', $this->xml($converter, 'a *b* **c**'), 'false drops, null unwraps');

        $converter = new Converter(new Profile('mini', ['paragraph' => 'p', 'fallback.inline' => 'seg[@type={role}]']), Options::make()->withUnknown(Unknown::Element));
        $this->assertSame('<p>a <seg type="emphasis">b</seg></p>', $this->xml($converter, 'a *b*'));
    }

    public function test_unknown_roles_can_be_dropped(): void
    {
        $converter = new Converter(new Profile('mini', ['paragraph' => 'p']), Options::make()->withUnknown(Unknown::Drop));

        $this->assertSame('<p>a </p>', $this->xml($converter, 'a *b*'));
    }

    public function test_a_closure_mapping_decides_per_node(): void
    {
        $profile = Profile::tei()->with('link', function ($node, $context, array $vars) {
            if (preg_match('#^/objects/(\d+)$#', (string) $vars['url'], $m)) {
                return $context->createElement('ref[@type="identifier"][@target={target}]', ['target' => 'lub-objects-' . $m[1]]);
            }

            return $context->createElement('ref[@target={url}]', $vars);
        });

        $this->assertSame(
            '<p><ref type="identifier" target="lub-objects-12">Urkunde</ref> und <ref target="https://x.org">x</ref></p>',
            $this->xml(new Converter($profile), '[Urkunde](/objects/12) und [x](https://x.org)'),
        );
    }

    public function test_images(): void
    {
        $this->assertSame('<p><graphic url="https://x.org/a.jpg"/></p>', $this->xml($this->tei(), '![Ansicht](https://x.org/a.jpg)'));
        $this->assertSame(
            '<p><extref xlink:href="https://x.org/a.jpg">Ansicht</extref></p>',
            $this->xml(new Converter(Profile::ead2002()), '![Ansicht](https://x.org/a.jpg)'),
        );
    }

    public function test_tables_with_the_extension(): void
    {
        $converter = $this->tei(Options::make()->withExtensions(new TableExtension()));

        $this->assertSame(
            '<table><row><cell role="label">A</cell><cell role="label">B</cell></row><row><cell>1</cell><cell>2</cell></row></table>',
            $this->xml($converter, "| A | B |\n|---|---|\n| 1 | 2 |"),
        );
    }

    public function test_control_characters_are_removed_with_a_warning(): void
    {
        $converter = $this->tei();

        $this->assertSame('<p>ab</p>', $this->xml($converter, "a\x01b"));
        $this->assertContains('control characters removed', $converter->warnings());
    }

    public function test_a_fragment_joins_a_document_in_the_same_namespace(): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML('<TEI xmlns="http://www.tei-c.org/ns/1.0"><text><body><note/></body></text></TEI>');
        $note = $dom->getElementsByTagName('note')->item(0);

        $note->appendChild((new Converter(Profile::tei()))->toFragment('*a*', $dom));

        $this->assertStringContainsString('<note><p><hi rend="italic">a</hi></p></note>', $dom->saveXML());
    }

    public function test_without_namespace(): void
    {
        $this->assertSame('<p>a</p>', (new Converter(Profile::tei()->withNamespace(null)))->toXml('a'));
    }

    public function test_block_separator(): void
    {
        $converter = $this->tei(Options::make()->withBlockSeparator("\n"));

        $this->assertSame("<p>a</p>\n<p>b</p>", $this->xml($converter, "a\n\nb"));
    }

    public function test_empty_input(): void
    {
        $this->assertSame('', $this->tei()->toXml(''));
        $this->assertSame('', $this->tei()->toXml("  \n\n "));
    }
}
