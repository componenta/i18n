<?php

declare(strict_types=1);

namespace Componenta\I18n;

final class TranslationNotFoundException extends \RuntimeException implements I18nExceptionInterface
{
    public function __construct(public readonly string $id, public readonly Locale $locale, public readonly string $domain)
    {
        parent::__construct(sprintf('Translation "%s" not found for %s in "%s".', $id, $locale->tag, $domain));
    }
}
