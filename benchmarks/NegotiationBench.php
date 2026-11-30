<?php

declare(strict_types=1);

namespace Componenta\I18n\Benchmarks;

use Componenta\I18n\{AcceptLanguageNegotiator, Locale};
use PhpBench\Attributes as Bench;

#[Bench\BeforeMethods('setUp')]
#[Bench\Revs(100)]
#[Bench\Iterations(5)]
final class NegotiationBench
{
    private AcceptLanguageNegotiator $small;
    private AcceptLanguageNegotiator $large;
    private string $header;
    private AcceptLanguageNegotiator $long;

    public function setUp(): void
    {
        $this->small = new AcceptLanguageNegotiator(new Locale('en'),new Locale('ru'),new Locale('de'),new Locale('fr'));
        $locales = [new Locale('fr')];
        $ranges = [];
        for ($i = 0; $i < 300; ++$i) {
            $locales[] = new Locale(sprintf('en-x-l%03d',$i));
            $ranges[] = sprintf('zz-x-l%03d',$i);
        }
        $this->large = new AcceptLanguageNegotiator(...$locales);
        $this->long = new AcceptLanguageNegotiator(new Locale('en-x' . str_repeat('-abcdefgh', 3000)), new Locale('fr'));
        $this->header = implode(', ', $ranges) . ', fr;q=0.9, en;q=0.8';
    }

    public function benchCommonHeader(): void
    {
        $this->small->negotiate('fr-CA, ru;q=0.8, en;q=0.5');
    }

    public function benchLargePreferenceList(): void
    {
        $this->large->negotiate($this->header);
    }
    public function benchLongSupportedTag(): void
    {
        $this->long->negotiate('en, fr;q=0.8');
    }
}
