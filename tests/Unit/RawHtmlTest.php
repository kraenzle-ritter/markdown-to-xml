<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Tests\Unit;

use KraenzleRitter\MarkdownToXml\Converter;
use KraenzleRitter\MarkdownToXml\Options;
use KraenzleRitter\MarkdownToXml\Options\RawHtml;
use KraenzleRitter\MarkdownToXml\Profile\Profile;

final class RawHtmlTest extends TestCase
{
    public function test_known_html_tags_become_profile_elements(): void
    {
        $this->assertSame(
            '<p><hi rend="bold">b</hi> <hi rend="italic">i</hi> <hi rend="superscript">2</hi> <ref target="https://x.org">x</ref><lb/>neu</p>',
            $this->xml($this->tei(), '<b>b</b> <i>i</i> <sup>2</sup> <a href="https://x.org">x</a><br>neu'),
        );
        $this->assertSame(
            '<p><emph render="bold">b</emph><lb/>neu</p>',
            $this->xml(new Converter(Profile::ead2002()), '<strong>b</strong><br/>neu'),
        );
    }

    /** `<br>` at the end of a line is that line's break, not a second one (anton#925). */
    public function test_a_br_before_a_line_break_is_one_line_break(): void
    {
        foreach (["A<br>\nB", "A<br/> \nB", "A\nB"] as $markdown) {
            $this->assertSame('<p>A<lb/>B</p>', $this->xml($this->tei(), $markdown));
            $this->assertSame('<p>A<lb/>B</p>', $this->xml(new Converter(Profile::ead2002()), $markdown));
        }
        $this->assertSame('<p>A<lb/><lb/>B</p>', $this->xml($this->tei(), 'A<br><br>B'), 'two that are written stay two');
        $this->assertSame('<p><hi rend="bold">A<lb/>B</hi></p>', $this->xml($this->tei(), "**A<br>\nB**"));

        $withLb = $this->tei(Options::make()->withAllowedElements(['lb' => true]));
        $this->assertSame('<p>A<lb/>B</p>', $this->xml($withLb, "A<lb/>\nB"));
    }

    public function test_a_br_that_gives_no_element_leaves_the_line_break(): void
    {
        $this->assertSame('<p>A&lt;br&gt;<lb/>B</p>', $this->xml($this->tei(Options::make()->withRawHtml(RawHtml::Escape)), "A<br>\nB"));
        $this->assertSame('<p>A<lb/>B</p>', $this->xml($this->tei(Options::make()->withRawHtml(RawHtml::Strip)), "A<br>\nB"));
    }

    public function test_unknown_tags_are_removed_and_their_content_kept(): void
    {
        $converter = $this->tei();

        $this->assertSame('<p>Brief an Barth.</p>', $this->xml($converter, 'Brief an <persName ref="p1">Barth</persName>.'));
        $this->assertContains('raw <persName> removed, content kept', $converter->warnings());
    }

    public function test_allowed_elements_pass_through_with_their_allowed_attributes(): void
    {
        $converter = $this->tei(Options::make()->withAllowedElements(['persName' => ['ref'], 'date' => true]));

        $this->assertSame(
            '<p>Brief an <persName ref="p1">Barth</persName> vom <date when="1950-01-01">1.1.1950</date>.</p>',
            $this->xml($converter, 'Brief an <persName ref="p1" style="x">Barth</persName> vom <date when="1950-01-01" onclick="x">1.1.1950</date>.'),
        );
    }

    public function test_script_and_style_are_dropped_with_their_content(): void
    {
        $this->assertSame('<p>a  b</p>', $this->xml($this->tei(), 'a <script>alert(1)</script> b'));
        $this->assertSame('', $this->xml($this->tei(), "<style>\np { color: red }\n</style>"));
    }

    public function test_unsafe_raw_links_are_unwrapped(): void
    {
        $this->assertSame('<p>klick</p>', $this->xml($this->tei(), '<a href="javascript:alert(1)">klick</a>'));
    }

    public function test_html_blocks(): void
    {
        $this->assertSame('<p>Block <hi rend="bold">fett</hi></p><p>nach</p>', $this->xml($this->tei(), "<p>Block <b>fett</b></p>\n\nnach"));
        $this->assertSame('<list type="unordered"><item>a</item><item>b</item></list>', $this->xml($this->tei(), "<ul>\n<li>a</li>\n<li>b</li>\n</ul>"));
        $this->assertSame('<p>a <hi rend="italic">b</hi></p>', $this->xml($this->tei(), "<div>\na <i>b</i>\n</div>"));
    }

    public function test_comments_are_kept_and_made_valid(): void
    {
        $this->assertSame('<p>a <!--b - - c--> d</p>', $this->xml($this->tei(), 'a <!--b -- c--> d'));
        $this->assertSame('<!-- nur Kommentar -->', $this->xml($this->tei(), '<!-- nur Kommentar -->'));
        $this->assertSame('<p>a  d</p>', $this->xml($this->tei(Options::make()->withComments(false)), 'a <!-- b --> d'));
    }

    public function test_block_tags_inside_a_paragraph_are_unwrapped(): void
    {
        $this->assertSame('<p>a b c</p>', $this->xml($this->tei(), 'a <p>b</p> c'));
    }

    public function test_unclosed_and_stray_tags_warn_but_do_not_break_the_xml(): void
    {
        $converter = $this->tei();

        $this->assertSame('<p>a &lt;b&gt;b c</p><p>d e</p>', $this->xml($converter, "a <b>b c\n\nd </b>e"));
        $this->assertContains('<b> without closing tag kept as text', $converter->warnings());
        $this->assertContains('raw </b> without opening tag', $converter->warnings());
    }

    public function test_angle_brackets_that_are_not_markup_stay_text(): void
    {
        $this->assertSame('<p>&lt;ab&gt; 1770, Teil &lt;I&gt;, &lt;Frankfurt&gt;</p>', $this->xml($this->tei(), '<ab> 1770, Teil <I>, <Frankfurt>'));
    }

    public function test_escape_keeps_tags_as_text(): void
    {
        $this->assertSame('<p>a &lt;b&gt;b&lt;/b&gt;</p>', $this->xml($this->tei(Options::make()->withRawHtml(RawHtml::Escape)), 'a <b>b</b>'));
    }

    public function test_strip_removes_tags(): void
    {
        $this->assertSame('<p>a b</p>', $this->xml($this->tei(Options::make()->withRawHtml(RawHtml::Strip)), 'a <b>b</b>'));
    }

    public function test_pass_keeps_every_tag(): void
    {
        $this->assertSame(
            '<p>D<ex>octor</ex> <choice><abbr>fl.</abbr><expan>Gulden</expan></choice></p>',
            $this->xml($this->tei(Options::make()->withRawHtml(RawHtml::Pass)), 'D<ex>octor</ex> <choice><abbr>fl.</abbr><expan>Gulden</expan></choice>'),
        );
    }
}
