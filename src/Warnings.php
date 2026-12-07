<?php

declare(strict_types=1);

namespace KraenzleRitter\MarkdownToXml;

/** Collects what a conversion could not render as asked. Never throws. */
final class Warnings
{
    /** @var list<string> */
    private array $messages = [];

    public function add(string $message): void
    {
        if (! in_array($message, $this->messages, true)) {
            $this->messages[] = $message;
        }
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->messages;
    }

    public function clear(): void
    {
        $this->messages = [];
    }
}
