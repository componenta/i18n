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
