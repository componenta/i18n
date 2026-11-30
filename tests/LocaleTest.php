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


it('follows the RFC 4647 private-use truncation example', function () {
    $fallback = new LocaleFallback();
    $actual = array_map(strval(...), iterator_to_array($fallback->resolve(new Locale('zh-Hant-CN-x-private1-private2')), false));
    expect($actual)->toBe(['zh-Hant-CN-x-private1','zh-Hant-CN','zh-Hant','zh']);
});

it('does not yield an invalid singleton or repeat configured fallback tags', function () {
    $fallback = new LocaleFallback(new Locale('en-US'), new Locale('en'), new Locale('x-other'));
    $actual = array_map(strval(...), iterator_to_array($fallback->resolve(new Locale('x-example')), false));
    expect($actual)->toBe(['en-US','en','x-other']);
});

it('compares normalized locale values rather than object identity', function () {
    expect((new Locale('EN-us'))->equals(new Locale('en-US')))->toBeTrue()
        ->and((new Locale('en-US'))->equals(new Locale('en-GB')))->toBeFalse();
});


it('skips invalid intermediate parents but retains a valid base language', function () {
    $parents = (new LocaleFallback())->resolve(new Locale('en-x-a-b'));
    expect(array_map(strval(...), iterator_to_array($parents, false)))->toBe(['en']);
});

it('accepts all grandfathered tags in the RFC grammar', function (string $tag) {
    expect((new Locale(strtoupper($tag)))->tag)->toBe($tag);
})->with([
    'en-gb-oed','i-ami','i-bnn','i-default','i-enochian','i-hak','i-klingon','i-lux',
    'i-mingo','i-navajo','i-pwn','i-tao','i-tay','i-tsu','sgn-be-fr','sgn-be-nl','sgn-ch-de',
    'art-lojban','cel-gaulish','no-bok','no-nyn','zh-guoyu','zh-hakka','zh-min','zh-min-nan','zh-xiang',
]);

it('rejects invalid language tag structure independently of registry membership', function (string $tag) {
    expect(fn()=>new Locale($tag))->toThrow(InvalidLocaleException::class);
})->with([
    'e','abcdefghi','en-aaa-bbb-ccc-ddd','en-Latn-Cyrl','en-u-a','en-12345-12345',
    'en-abcde-ABCDE','en-a-12-A-34','en-1','en-01','en-x-abcdefghi',
]);
