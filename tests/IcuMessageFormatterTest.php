<?php
declare(strict_types=1);

use Componenta\I18n\{Locale, IcuMessageFormatter, FormattingException};

it('formats Russian ICU plurals', function () {
    $formatter = new IcuMessageFormatter();
    $pattern = '{count, plural, one{# товар} few{# товара} many{# товаров} other{# товара}}';
    expect($formatter->format($pattern, ['count'=>1], new Locale('ru')))->toBe('1 товар')
        ->and($formatter->format($pattern, ['count'=>2], new Locale('ru')))->toBe('2 товара')
        ->and($formatter->format($pattern, ['count'=>5], new Locale('ru')))->toBe('5 товаров');
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('reports ICU syntax failures rather than using a second parser', function () {
    expect(fn()=>(new IcuMessageFormatter())->format('{n, plural, one{a}', ['n'=>1], new Locale('en')))->toThrow(FormattingException::class);
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('fails explicitly when ICU is unavailable', function () {
    expect(fn()=>new IcuMessageFormatter())->toThrow(FormattingException::class);
})->skip(extension_loaded('intl'), 'Only applies without intl');


it('validates patterns without requiring argument values', function () {
    $formatter = new IcuMessageFormatter();
    $locale = new Locale('en');
    $formatter->validate('{count, plural, one{# item} other{# items}}', $locale);
    expect(fn()=>$formatter->validate('{count, plural, one{# item}}', $locale))->toThrow(FormattingException::class);
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('does not change formatting behavior when compiled pattern caching is enabled', function () {
    $cold = new IcuMessageFormatter(0);
    $warm = new IcuMessageFormatter(2);
    $cases = [
        ['{n, plural, one{# item} other{# items}}',['n'=>1],'en','1 item'],
        ['{n, plural, one{# товар} few{# товара} many{# товаров} other{# товара}}',['n'=>1.5],'ru','1,5 товара'],
        ['{n, plural, one{# item} other{# items}}',['n'=>3],'en','3 items'],
        ['Hello, {name}!',['name'=>'Ada'],'en','Hello, Ada!'],
        ['{n, plural, one{# товар} few{# товара} many{# товаров} other{# товара}}',['n'=>2],'ru','2 товара'],
    ];
    foreach ([...$cases, ...$cases] as [$pattern,$parameters,$tag,$expected]) {
        $locale = new Locale($tag);
        expect($warm->format($pattern,$parameters,$locale))->toBe($expected)
            ->and($cold->format($pattern,$parameters,$locale))->toBe($expected);
    }
})->skip(!extension_loaded('intl'), 'Requires native ICU');


it('preserves timezone semantics when an object argument executes user code', function () {
    $previous = date_default_timezone_get();
    $locale = new Locale('en');
    $pattern = '{label}: {instant,time,HH:mm}';
    $cached = new IcuMessageFormatter(4);
    $uncached = new IcuMessageFormatter(0);
    $switch = new class implements Stringable {
        public function __toString(): string {
            date_default_timezone_set('Asia/Tokyo');
            return 'time';
        }
    };

    try {
        date_default_timezone_set('UTC');
        expect($cached->format($pattern, ['label'=>'time','instant'=>0], $locale))->toBe('time: 00:00');

        date_default_timezone_set('UTC');
        $expected = (new \MessageFormatter($locale->tag, $pattern))->format(['label'=>$switch,'instant'=>0]);
        expect($expected)->toBeString();
        expect(date_default_timezone_get())->toBe('Asia/Tokyo');

        date_default_timezone_set('UTC');
        expect($uncached->format($pattern, ['label'=>$switch,'instant'=>0], $locale))->toBe($expected);

        date_default_timezone_set('UTC');
        expect($cached->format($pattern, ['label'=>$switch,'instant'=>0], $locale))->toBe($expected);

        date_default_timezone_set('UTC');
        expect($cached->format($pattern, ['label'=>'time','instant'=>0], $locale))->toBe('time: 00:00');

        // A cold object call must not poison a subsequent scalar cache hit.
        $cold = new IcuMessageFormatter(4);
        expect($cold->format($pattern, ['label'=>$switch,'instant'=>0], $locale))->toBe($expected);
        date_default_timezone_set('UTC');
        expect($cold->format($pattern, ['label'=>'time','instant'=>0], $locale))->toBe('time: 00:00');
    } finally {
        date_default_timezone_set($previous);
    }
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('keeps cached and uncached date formatting equivalent after timezone changes', function () {
    $previous = date_default_timezone_get();
    $locale = new Locale('en');
    $pattern = '{instant,time,HH:mm}';
    $cached = new IcuMessageFormatter();
    $uncached = new IcuMessageFormatter(0);

    try {
        foreach (['UTC'=>'00:00', 'Asia/Tokyo'=>'09:00', 'America/New_York'=>'19:00'] as $timezone=>$expected) {
            date_default_timezone_set($timezone);
            expect($cached->format($pattern, ['instant'=>0], $locale))->toBe($expected)
                ->and($uncached->format($pattern, ['instant'=>0], $locale))->toBe($expected);
        }
        date_default_timezone_set('UTC');
        expect($cached->format($pattern, ['instant'=>0], $locale))->toBe('00:00');
    } finally {
        date_default_timezone_set($previous);
    }
})->skip(!extension_loaded('intl'), 'Requires native ICU');


it('rejects a negative ICU cache capacity', function () {
    expect(fn()=>new IcuMessageFormatter(-1))->toThrow(InvalidArgumentException::class);
});

it('retains the configured number of compiled patterns in least-recently-used order', function () {
    $formatter = new IcuMessageFormatter(2);
    $locale = new Locale('en');
    $cache = new ReflectionProperty(IcuMessageFormatter::class, 'cache');

    expect($formatter->format('First {value}', ['value' => 'A'], $locale))->toBe('First A');
    expect($formatter->format('Second {value}', ['value' => 'B'], $locale))->toBe('Second B');
    [$first, $second] = array_values($cache->getValue($formatter));
    expect($first)->toBeInstanceOf(MessageFormatter::class)
        ->and($second)->toBeInstanceOf(MessageFormatter::class)
        ->and($first)->not->toBe($second);

    expect($formatter->format('First {value}', ['value' => 'C'], $locale))->toBe('First C');
    expect(array_values($cache->getValue($formatter)))->toBe([$second, $first]);
    expect($formatter->format('Third {value}', ['value' => 'D'], $locale))->toBe('Third D');
    $retained = array_values($cache->getValue($formatter));
    expect($retained)->toHaveCount(2)
        ->and($retained[0])->toBe($first)
        ->and($retained[1]->getPattern())->toBe('Third {value}');
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('keeps the same cached plural pattern independent across locales', function () {
    $formatter = new IcuMessageFormatter(2);
    $pattern = '{count, plural, one{one} few{few} other{other}}';
    $english = new Locale('en');
    $russian = new Locale('ru');

    expect($formatter->format($pattern, ['count' => 2], $english))->toBe('other')
        ->and($formatter->format($pattern, ['count' => 2], $russian))->toBe('few')
        ->and($formatter->format($pattern, ['count' => 2], $english))->toBe('other');
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('retains exactly the default cache capacity and disables retention at zero', function () {
    $default = new IcuMessageFormatter();
    $disabled = new IcuMessageFormatter(0);
    $locale = new Locale('en');
    $cache = new ReflectionProperty(IcuMessageFormatter::class, 'cache');

    for ($index = 0; $index <= 64; $index++) {
        $pattern = 'Message ' . $index;
        expect($default->format($pattern, [], $locale))->toBe($pattern);
        expect($disabled->format($pattern, [], $locale))->toBe($pattern);
    }

    $retained = array_values($cache->getValue($default));
    expect($retained)->toHaveCount(64)
        ->and($retained[0]->getPattern())->toBe('Message 1')
        ->and($cache->getValue($disabled))->toBe([]);
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('retains scalar and null arguments while leaving native formatters from object calls out of the cache', function () {
    $formatter = new IcuMessageFormatter(2);
    $locale = new Locale('en');
    $cache = new ReflectionProperty(IcuMessageFormatter::class, 'cache');
    $label = new class implements Stringable {
        public function __toString(): string
        {
            return 'object';
        }
    };

    expect($formatter->format('Constant', ['unused' => null], $locale))->toBe('Constant');
    $retained = $cache->getValue($formatter);
    expect($retained)->toHaveCount(1);
    expect($formatter->format('Value {value}', ['value' => $label], $locale))->toBe('Value object');
    expect($cache->getValue($formatter))->toBe($retained);
    expect($formatter->format('Value {value}', ['value' => 'scalar'], $locale))->toBe('Value scalar');
    expect($cache->getValue($formatter))->toHaveCount(2);
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('drops a failed compiled formatter from a one-entry cache', function () {
    $formatter = new IcuMessageFormatter(1);
    $locale = new Locale('en');
    $cache = new ReflectionProperty(IcuMessageFormatter::class, 'cache');
    $pattern = 'Hello {name}';

    expect($formatter->format($pattern, ['name' => 'Ada'], $locale))->toBe('Hello Ada');
    $retained = array_values($cache->getValue($formatter));
    expect($retained)->toHaveCount(1);

    expect(fn () => $formatter->format($pattern, ['name' => "\xff"], $locale))->toThrow(FormattingException::class);
    expect($cache->getValue($formatter))->toBe([]);
    expect($formatter->format($pattern, ['name' => 'Grace'], $locale))->toBe('Hello Grace');
    $recreated = array_values($cache->getValue($formatter));
    expect($recreated)->toHaveCount(1)->and($recreated[0])->not->toBe($retained[0]);
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('rejects invalid UTF-8 arguments and preserves subsequent valid formatting', function () {
    $formatter = new IcuMessageFormatter();
    $locale = new Locale('en');
    expect(fn()=>$formatter->format('Hello {name}', ['name'=>"\xff"], $locale))->toThrow(FormattingException::class);
    expect($formatter->format('Hello {name}', ['name'=>'Ada'], $locale))->toBe('Hello Ada');
})->skip(!extension_loaded('intl'), 'Requires native ICU');


it('uses locale-specific plural rules for the same cached ICU pattern', function () {
    $formatter = new IcuMessageFormatter(8);
    $pattern = '{n, plural, zero{zero} one{one} two{two} few{few} many{many} other{other}}';

    foreach ([
        ['en',0,'other'], ['fr',0,'one'], ['ru',2,'few'], ['ar',2,'two'],
        ['ar',0,'zero'], ['ar',11,'many'], ['pl',2,'few'], ['ja',1,'other'],
        ['en',1,'one'], ['ru',1.5,'other'], ['pt-PT',0,'other'], ['pt-BR',0,'one'],
    ] as [$tag,$n,$expected]) {
        expect($formatter->format($pattern, ['n'=>$n], new Locale($tag)))->toBe($expected);
    }
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('preserves distinct cached patterns with identical argument values', function () {
    $locale = new Locale('en');
    $formatter = new IcuMessageFormatter(2);
    expect($formatter->format('First {x}', ['x'=>'value'], $locale))->toBe('First value')
        ->and($formatter->format('Second {x}', ['x'=>'value'], $locale))->toBe('Second value')
        ->and($formatter->format('First {x}', ['x'=>'value'], $locale))->toBe('First value');
})->skip(!extension_loaded('intl'), 'Requires native ICU');


it('keeps plural translation and locale selection independent across interleaved calls', function () {
    $pattern = '{n, plural, one{one} few{few} many{many} other{other}}';
    $formatter = new IcuMessageFormatter(1);
    $cases = [
        ['en',2,'other'], ['ru',2,'few'], ['en',1,'one'], ['ru',5,'many'],
        ['en',2,'other'], ['ru',1,'one'],
    ];
    foreach ($cases as [$tag,$count,$expected]) {
        expect($formatter->format($pattern,['n'=>$count],new Locale($tag)))->toBe($expected);
    }
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('supports ICU plural exact selectors, including zero and negative counts', function () {
    $pattern = \Componenta\I18n\IcuMessageBuilder::plural('n', ['=0'=>'zero','=1'=>'positive','=-1'=>'negative','other'=>'other']);
    $formatter = new IcuMessageFormatter();
    $locale = new Locale('en');
    expect($formatter->format($pattern,['n'=>0],$locale))->toBe('zero')
        ->and($formatter->format($pattern,['n'=>1],$locale))->toBe('positive')
        ->and($formatter->format($pattern,['n'=>-1],$locale))->toBe('negative')
        ->and($formatter->format($pattern,['n'=>2],$locale))->toBe('other');
})->skip(!extension_loaded('intl'), 'Requires native ICU');


it('bounds retained PHP memory across many distinct large ICU patterns', function () {
    $formatter = new IcuMessageFormatter(4);
    $locale = new Locale('en');
    $literal = str_repeat('x',16384);
    // Warm the formatter and runtime before measuring retained allocations.
    expect($formatter->format($literal . ' {n}',['n'=>0],$locale))->toBe($literal . ' 0');
    gc_collect_cycles();
    $before = memory_get_usage(false);

    for ($i=0; $i<512; ++$i) {
        $pattern = $literal . ' ' . $i . ' {n}';
        $result = $formatter->format($pattern,['n'=>$i],$locale);
        if ($result !== $literal . ' ' . $i . ' ' . $i) {
            test()->fail('Incorrect formatting under cache churn');
        }
    }
    unset($pattern,$result);
    gc_collect_cycles();

    // This is a coarse resource-bound regression, not an assertion about
    // private cache contents or exact allocator overhead. An unbounded
    // cache would retain at least 8 MiB of distinct PHP string keys alone.
    expect(memory_get_usage(false) - $before)->toBeLessThan(4 * 1024 * 1024);
})->skip(!extension_loaded('intl'), 'Requires native ICU');


it('reports native locale length restrictions through the formatting exception contract', function () {
    // BCP 47 permits private-use sequences longer than the ICU locale buffer.
    $locale = new Locale('en-x-' . implode('-',array_fill(0,60,'abcdefgh')));
    $formatter = new IcuMessageFormatter();
    $previous = ini_get('intl.error_level');
    ini_set('intl.error_level','0');

    try {
        expect(fn()=>$formatter->validate('Hello',$locale))->toThrow(FormattingException::class)
            ->and(fn()=>$formatter->format('Hello',[],$locale))->toThrow(FormattingException::class)
            ->and($formatter->format('Hello',[],new Locale('en')))->toBe('Hello');
    } finally {
        if ($previous !== false) {
            ini_set('intl.error_level',$previous);
        }
    }
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('treats patterns with embedded null bytes consistently with native ICU', function () {
    $locale = new Locale('en');
    $formatter = new IcuMessageFormatter(2);
    foreach (["a\0b {x}", "a\0c {x}", "a\0b {x}"] as $pattern) {
        $expected = (new \MessageFormatter($locale->tag,$pattern))->format(['x'=>'value']);
        expect($expected)->toBeString()
            ->and($formatter->format($pattern,['x'=>'value'],$locale))->toBe($expected);
    }
})->skip(!extension_loaded('intl'), 'Requires native ICU');


it('isolates patterns whose leading characters overlap timezone identifiers', function () {
    $previous = date_default_timezone_get();
    $formatter = new IcuMessageFormatter();
    $locale = new Locale('en');
    try {
        date_default_timezone_set('Etc/GMT+1');
        expect($formatter->format('0hello {name}', ['name'=>'Ada'], $locale))->toBe('0hello Ada');
        date_default_timezone_set('Etc/GMT+10');
        expect($formatter->format('hello {name}', ['name'=>'Ada'], $locale))->toBe('hello Ada');
        date_default_timezone_set('Etc/GMT+1');
        expect($formatter->format('0hello {name}', ['name'=>'Ada'], $locale))->toBe('0hello Ada');
    } finally {
        date_default_timezone_set($previous);
    }
})->skip(!extension_loaded('intl'), 'Requires native ICU');


it('preserves formatting behavior when cloning a warmed formatter', function () {
    $locale = new Locale('en');
    $pattern = '{n, plural, one{# item} other{# items}}';
    $original = new IcuMessageFormatter(1);
    expect($original->format($pattern,['n'=>1],$locale))->toBe('1 item');

    $clone = clone $original;
    expect($clone->format($pattern,['n'=>3],$locale))->toBe('3 items')
        ->and($clone->format('Hello {name}',['name'=>'Ada'],$locale))->toBe('Hello Ada')
        ->and($original->format($pattern,['n'=>2],$locale))->toBe('2 items');
})->skip(!extension_loaded('intl'), 'Requires native ICU');


it('maps user conversion failures to the formatting exception and remains usable', function () {
    $cause = new LogicException('The value cannot be rendered');
    $value = new class($cause) implements Stringable {
        public function __construct(private readonly Throwable $cause) {}
        public function __toString(): string { throw $this->cause; }
    };
    $formatter = new IcuMessageFormatter();
    $locale = new Locale('en');

    expect($formatter->format('Hello {name}', ['name'=>'Ada'], $locale))->toBe('Hello Ada');
    try {
        $formatter->format('Hello {name}', ['name'=>$value], $locale);
        test()->fail('Expected a formatting exception');
    } catch (FormattingException $error) {
        expect($error->getPrevious())->toBe($cause);
    }
    expect($formatter->format('Hello {name}', ['name'=>'Grace'], $locale))->toBe('Hello Grace');
})->skip(!extension_loaded('intl'), 'Requires native ICU');


it('normalizes compilation and formatting failures in both supported intl error modes', function (string $mode) {
    $previousExceptions = ini_get('intl.use_exceptions');
    $previousLevel = ini_get('intl.error_level');
    ini_set('intl.use_exceptions', $mode);

    try {
        $formatter = new IcuMessageFormatter();
        $locale = new Locale('en');
        $longLocale = new Locale('en-x' . str_repeat('-abcdefgh', 60));

        foreach ([
            static fn() => $formatter->validate('{n, plural, one{item}}', $locale),
            static fn() => $formatter->validate('Hello', $longLocale),
        ] as $compile) {
            try {
                $compile();
                test()->fail('Expected a compilation failure');
            } catch (FormattingException $error) {
                expect($error->getPrevious())->toBeInstanceOf(\IntlException::class);
            }
            expect(ini_get('intl.use_exceptions'))->toBe($mode)
                ->and(ini_get('intl.error_level'))->toBe($previousLevel);
        }

        try {
            $formatter->format('Hello {name}', ['name'=>"\xff"], $locale);
            test()->fail('Expected a formatting failure');
        } catch (FormattingException $error) {
            if ($mode === '1') {
                expect($error->getPrevious())->toBeInstanceOf(\IntlException::class);
            } else {
                expect($error->getMessage())->not->toBe('');
            }
        }

        expect(ini_get('intl.use_exceptions'))->toBe($mode)
            ->and(ini_get('intl.error_level'))->toBe($previousLevel)
            ->and($formatter->format('Hello {name}', ['name'=>'Ada'], $locale))->toBe('Hello Ada');
    } finally {
        if ($previousExceptions !== false) {
            ini_set('intl.use_exceptions', $previousExceptions);
        }
    }
})->with(['0','1'])->skip(!extension_loaded('intl'), 'Requires native ICU');
