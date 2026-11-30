<?php

declare(strict_types=1);

namespace Componenta\I18n;

interface LocaleFallbackInterface
{
    /**
     * Return ordered Locale alternatives, excluding the requested locale.
     * Implementations may resolve alternatives lazily.
     *
     * @return iterable<Locale>
     * @throws I18nExceptionInterface
     */
    public function resolve(Locale $locale): iterable;
}
