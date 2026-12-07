<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml\Construct;

use League\CommonMark\Environment\EnvironmentBuilderInterface;

/**
 * A project-specific piece of syntax. It registers its parsers with the
 * league/commonmark environment and leaves {@see \KraenzleRitter\MarkdownToXml\Node\ConstructNode}s
 * (directly, or via {@see \KraenzleRitter\MarkdownToXml\Node\MarkerNode} pairs) in the tree;
 * the profile decides which element a role becomes.
 */
interface Construct
{
    /** The role the profile maps, e.g. `supplied`. */
    public function role(): string;

    public function register(EnvironmentBuilderInterface $environment): void;
}
