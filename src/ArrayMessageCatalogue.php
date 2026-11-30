<?php

declare(strict_types=1);

namespace Componenta\I18n;

/** Immutable snapshot of flat messages indexed by locale and domain. */
final readonly class ArrayMessageCatalogue implements MessageCatalogueInterface
{
    /** @var array<string, array<string, array<int|string, string>>> */
    private array $messages;

    /** @param array<array-key, mixed> $messages */
    public function __construct(array $messages)
    {
        $snapshot = [];
        foreach ($messages as $tag => $domains) {
            if (!is_string($tag) || !is_array($domains)) {
                throw new CatalogueException('Expected a language tag and a map of domains.');
            }
            $locale = new Locale($tag);
            if (isset($snapshot[$locale->tag])) {
                throw new CatalogueException('Duplicate normalized locale.');
            }
            $snapshot[$locale->tag] = [];
            foreach ($domains as $domain => $entries) {
                if (!is_string($domain) || !is_array($entries)) {
                    throw new CatalogueException('Expected a domain name and a map of messages.');
                }
                $snapshot[$locale->tag][$domain] = [];
                foreach ($entries as $id => $message) {
                    if (!is_string($message)) {
                        throw new CatalogueException('Expected a string message.');
                    }
                    $snapshot[$locale->tag][$domain][$id] = $message;
                }
            }
        }
        $this->messages = $snapshot;
    }

    #[\Override]
    public function find(string $id, Locale $locale, string $domain): ?string
    {
        return $this->messages[$locale->tag][$domain][$id] ?? null;
    }
}
