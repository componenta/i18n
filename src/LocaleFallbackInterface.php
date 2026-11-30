<?php

declare(strict_types=1);

namespace Componenta\I18n;

interface LocaleFallbackInterface
{
    /** @return iterable<Locale> Ordered alternatives, not including the requested locale. */
    public function resolve(Locale $locale): iterable;
}
