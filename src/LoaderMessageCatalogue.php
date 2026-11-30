<?php

declare(strict_types=1);

namespace Componenta\I18n;

use Componenta\I18n\Internal\MessageMap;

final readonly class LoaderMessageCatalogue implements MessageCatalogueInterface
{
    public function __construct(private MessageLoaderInterface $loader) {}

    public function find(string $id, Locale $locale, string $domain): ?string
    {
        return MessageMap::find($this->loader->load($locale, $domain), $id);
    }
}
