<?php

declare(strict_types=1);

namespace Componenta\I18n\Benchmarks;

use Componenta\I18n\{ArrayMessageCatalogue, IcuMessageFormatter, Locale, LocaleFallback, SimpleMessageFormatter, Translator};
use LogicException;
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
        if ($this->benchDirectTranslation() !== 'Hello, Ada!'
            || $this->benchFallbackTranslation() !== 'Bonjour, Ada!'
            || $this->benchCachedIcu() !== '2 items'
            || $this->benchUncachedIcu() !== '2 items'
        ) {
            throw new LogicException('Unexpected translation benchmark output.');
        }
    }

    public function benchDirectTranslation(): string
    {
        return $this->translator->translate('greeting', ['name'=>'Ada']);
    }

    public function benchFallbackTranslation(): string
    {
        return $this->translator->translate('greeting', ['name'=>'Ada'], $this->canadianFrench);
    }

    public function benchCachedIcu(): string
    {
        return $this->cached->format(self::ICU_PATTERN, ['n'=>2], $this->english);
    }

    public function benchUncachedIcu(): string
    {
        return $this->uncached->format(self::ICU_PATTERN, ['n'=>2], $this->english);
    }
}
