<?php

declare(strict_types=1);

namespace Componenta\I18n;

final readonly class Translator implements TranslatorInterface
{
    public function __construct(
        private MessageCatalogueInterface $catalogue,
        private MessageFormatterInterface $formatter,
        private Locale $defaultLocale,
        private LocaleFallbackInterface $fallback = new LocaleFallback(),
        private MissingTranslationHandlerInterface $missing = new ReturnIdMissingTranslationHandler(),
    ) {}

    public function translate(string $id, array $parameters = [], ?Locale $locale = null, string $domain = 'messages'): string
    {
        $requested = $locale ?? $this->defaultLocale;
        $message = $this->catalogue->find($id, $requested, $domain);
        if ($message !== null) {
            return $this->formatter->format($message, $parameters, $requested);
        }

        $seen = [$requested->tag => true];
        foreach ($this->fallback->resolve($requested) as $candidate) {
            if (isset($seen[$candidate->tag])) {
                continue;
            }
            $seen[$candidate->tag] = true;
            $message = $this->catalogue->find($id, $candidate, $domain);
            if ($message !== null) {
                return $this->formatter->format($message, $parameters, $candidate);
            }
        }

        return $this->missing->handle($id, $requested, $domain);
    }
}
