<?php

declare(strict_types=1);

namespace Componenta\I18n;

use Componenta\I18n\Internal\MessageMap;

/** Materializes an explicitly selected set of resources for deployment. */
final readonly class CatalogueCompiler
{
    public function __construct(private MessageLoaderInterface $loader)
    {
    }

    /**
     * Produces a deterministic snapshot consumable by ArrayMessageCatalogue.
     * Absent resources are omitted, empty resources are retained. No file is
     * written and no partial result escapes if a source fails.
     *
     * @param iterable<Locale> $locales
     * @param iterable<string> $domains
     * @return array<string, array<int|string, array<int|string, string>>>
     * @throws I18nExceptionInterface
     * @throws \InvalidArgumentException If a selected domain is not a string.
     */
    public function compile(iterable $locales, iterable $domains): array
    {
        // Validate the complete selection before any resource is loaded.
        $domainSet = self::orderedDomains($domains);
        $localeSet = self::orderedLocales($locales);

        $result = [];
        foreach ($localeSet as $locale) {
            foreach ($domainSet as $domain) {
                $messages = $this->loader->load($locale, $domain);
                if ($messages === null) {
                    continue;
                }
                $snapshot = MessageMap::snapshot($messages);
                ksort($snapshot, SORT_STRING);
                $result[$locale->tag][$domain] = $snapshot;
            }
        }
        return $result;
    }

    /**
     * @param iterable<mixed> $domains
     * @return array<int|string, string>
     */
    private static function orderedDomains(iterable $domains): array
    {
        $result = [];
        foreach ($domains as $domain) {
            if (!is_string($domain)) {
                throw new \InvalidArgumentException('Expected a string catalogue domain.');
            }
            $result[$domain] = $domain;
        }
        ksort($result, SORT_STRING);
        return $result;
    }

    /**
     * @param iterable<mixed> $locales
     * @return array<string, Locale>
     */
    private static function orderedLocales(iterable $locales): array
    {
        $result = [];
        foreach ($locales as $locale) {
            if (!$locale instanceof Locale) {
                throw new InvalidLocaleException('Expected a Locale in the compilation selection.');
            }
            $result[$locale->tag] = $locale;
        }
        ksort($result, SORT_STRING);
        return $result;
    }
}
