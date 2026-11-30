<?php

declare(strict_types=1);

namespace Componenta\I18n;

/** First catalogue containing a given key wins; misses continue to the next. */
final readonly class CompositeMessageCatalogue implements MessageCatalogueInterface
{
    /** @var list<MessageCatalogueInterface> */
    private array $catalogues;

    public function __construct(MessageCatalogueInterface ...$catalogues)
    {
        $this->catalogues = array_values($catalogues);
    }

    public function find(string $id, Locale $locale, string $domain): ?string
    {
        foreach ($this->catalogues as $catalogue) {
            $message = $catalogue->find($id, $locale, $domain);
            if ($message !== null) {
                return $message;
            }
        }
        return null;
    }
}
