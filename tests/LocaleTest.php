<?php
declare(strict_types=1);

use Componenta\I18n\{Locale, LocaleFallback, InvalidLocaleException};

it('normalizes well-formed language tags', function (string $input, string $expected) {
    expect((new Locale($input))->tag)->toBe($expected);
})->with([
    ['EN-us','en-US'], ['ZH-hANT-tw','zh-Hant-TW'], ['es-419','es-419'],
    ['fil','fil'], ['de-CH-1901','de-CH-1901'], ['sl-rozaj-biske','sl-rozaj-biske'],
    ['en-u-ca-gregory-x-test','en-u-ca-gregory-x-test'], ['x-TEST','x-test'],
    ['i-klingon','i-klingon'], ['sgn-BE-FR','sgn-be-fr'],
]);

it('rejects malformed tags', function (string $input) {
    expect(fn() => new Locale($input))->toThrow(InvalidLocaleException::class);
})->with(['','en_US',' en','en-','en--US','en-u','en-x','x','en-US-US','en-1901-1901','en-u-ca-u-nu','../en',"en\n"]);

it('truncates extensions and script before distinct configured fallbacks', function () {
    $resolver = new LocaleFallback(new Locale('en-US'), new Locale('en'));
    $actual = array_map(strval(...), iterator_to_array($resolver->resolve(new Locale('zh-Hant-TW-u-ca-gregory')), false));
    expect($actual)->toBe(['zh-Hant-TW-u-ca','zh-Hant-TW','zh-Hant','zh','en-US','en']);
});
