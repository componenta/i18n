<?php

declare(strict_types=1);

namespace Componenta\I18n;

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
     */
    public function compile(iterable $locales, iterable $domains): array
    {
        $domainSet = [];
        foreach ($domains as $domain) {
            $domainSet[$domain] = $domain;
        }
        ksort($domainSet, SORT_STRING);
        $localeSet = [];
        foreach ($locales as $locale) {
            $localeSet[$locale->tag] = $locale;
        }
        ksort($localeSet, SORT_STRING);

        $result = [];
        foreach ($localeSet as $locale) {
            foreach ($domainSet as $domain) {
                $messages = $this->loader->load($locale, $domain);
                if ($messages === null) {
                    continue;
                }
                $snapshot = [];
                foreach ($messages as $id => $message) {
                    $snapshot[$id] = $message;
                }
                ksort($snapshot, SORT_STRING);
                $result[$locale->tag][$domain] = $snapshot;
            }
        }
        return $result;
    }
}
