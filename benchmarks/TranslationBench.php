<?php

declare(strict_types=1);

namespace Componenta\I18n\Benchmarks;

use Componenta\I18n\{ArrayMessageCatalogue, IcuMessageFormatter, Locale, LocaleFallback, SimpleMessageFormatter, Translator};
use PhpBench\Attributes as Bench;

#[Bench\BeforeMethods('setUp')]
#[Bench\Revs(1000)]
#[Bench\Iterations(5)]
final class TranslationBench
{
    private Translator $translator;
    private IcuMessageFormatter $cached;
    private IcuMessageFormatter $uncached;
    private Locale $english;
    private Locale $canadianFrench;
    private const string ICU_PATTERN = '{n, plural, one{# item} other{# items}}';

    public function setUp(): void
    {
        $this->english = new Locale('en');
        $this->canadianFrench = new Locale('fr-CA');
        $this->translator = new Translator(
            new ArrayMessageCatalogue([
                'en' => ['messages' => ['greeting'=>'Hello, {name}!']],
                'fr' => ['messages' => ['greeting'=>'Bonjour, {name}!']],
            ]),
            new SimpleMessageFormatter(),
            $this->english,
            new LocaleFallback($this->english),
        );
        $this->cached = new IcuMessageFormatter(64);
        $this->uncached = new IcuMessageFormatter(0);
        $this->cached->format(self::ICU_PATTERN, ['n'=>2], $this->english);
    }

    public function benchDirectTranslation(): void
    {
        $this->translator->translate('greeting', ['name'=>'Ada']);
    }

    public function benchFallbackTranslation(): void
    {
        $this->translator->translate('greeting', ['name'=>'Ada'], $this->canadianFrench);
    }

    public function benchCachedIcu(): void
    {
        $this->cached->format(self::ICU_PATTERN, ['n'=>2], $this->english);
    }

    public function benchUncachedIcu(): void
    {
        $this->uncached->format(self::ICU_PATTERN, ['n'=>2], $this->english);
    }
}
