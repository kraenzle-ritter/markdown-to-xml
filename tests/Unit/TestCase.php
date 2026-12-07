<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Tests\Unit;

use KraenzleRitter\MarkdownToXml\Converter;
use KraenzleRitter\MarkdownToXml\Options;
use KraenzleRitter\MarkdownToXml\Profile\Profile;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    /** XML without the namespace declarations, for readable assertions. */
    protected function xml(Converter $converter, string $markdown): string
    {
        return (string) preg_replace('/ xmlns(:\w+)?="[^"]+"/', '', $converter->toXml($markdown));
    }

    protected function tei(?Options $options = null): Converter
    {
        return new Converter(Profile::tei(), $options ?? new Options());
    }
}
