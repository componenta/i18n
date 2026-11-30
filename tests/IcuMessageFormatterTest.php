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
