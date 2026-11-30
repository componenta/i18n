<?php

declare(strict_types=1);

namespace Componenta\I18n;

use Componenta\I18n\Internal\LocaleHistory;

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

        $seen = [];
        LocaleHistory::add($seen, $requested->tag);
        foreach ($this->fallback->resolve($requested) as $candidate) {
            $candidate = self::requireCandidate($candidate);
            if (!LocaleHistory::add($seen, $candidate->tag)) {
                continue;
            }
            $message = $this->catalogue->find($id, $candidate, $domain);
            if ($message !== null) {
                return $this->formatter->format($message, $parameters, $candidate);
            }
        }

        return $this->missing->handle($id, $requested, $domain);
    }

    private static function requireCandidate(mixed $candidate): Locale
    {
        if (!$candidate instanceof Locale) {
            throw new InvalidLocaleException('Fallback must yield Locale values.');
        }
        return $candidate;
    }
}
