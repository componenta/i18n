<?php
declare(strict_types=1);

use Componenta\I18n\{Locale, LocaleFallback, InvalidLocaleException};
use Componenta\I18n\Internal\LocaleHistory;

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


it('preserves the normalized locale value through serialization', function () {
    $locale = new Locale('ZH-hant-tw-u-ca-gregory');
    $restored = unserialize(serialize($locale), ['allowed_classes'=>[Locale::class]]);

    expect($restored)->toBeInstanceOf(Locale::class)
        ->and($restored->tag)->toBe('zh-Hant-TW-u-ca-gregory')
        ->and($locale->equals($restored))->toBeTrue();
});

it('validates the persisted locale payload rather than restoring unchecked state', function (array $data) {
    // A legacy payload or a damaged stored value may bypass the constructor.
    // Build the serialized object from ordinary PHP-encoded property data.
    $encoded = serialize($data);
    $class = Locale::class;
    $properties = substr($encoded, strpos($encoded, '{'));
    $payload = 'O:' . strlen($class) . ':"' . $class . '":' . count($data) . ':' . $properties;

    expect(fn()=>unserialize($payload,['allowed_classes'=>[Locale::class]]))->toThrow(InvalidLocaleException::class);
})->with([
    [[]],
    [['tag'=>null]],
    [['tag'=>42]],
    [['tag'=>['en']]],
    [['tag'=>'../en']],
    [['tag'=>'en_US']],
    [['tag'=>'en','unexpected'=>true]],
]);

it('normalizes a serialized language tag in the same way as a constructor argument', function () {
    $class = Locale::class;
    $payload = 'O:' . strlen($class) . ':"' . $class . '":1:{s:3:"tag";s:5:"EN-us";}';
    $locale = unserialize($payload,['allowed_classes'=>[Locale::class]]);

    expect($locale->tag)->toBe('en-US');
});


it('validates long well-formed language tags independently of the PCRE JIT stack', function (string $prefix) {
    $tag = $prefix . str_repeat('-abcdefgh', 20000);
    expect((new Locale($tag))->tag)->toBe($tag);
})->with(['x', 'en-x', 'en-u']);

it('rejects malformed long tags without backtracking through their valid prefix', function () {
    $tag = 'en-x' . str_repeat('-abcdefgh', 20000) . '-abcdefghi';
    expect(fn()=>new Locale($tag))->toThrow(InvalidLocaleException::class);
});


it('preserves fallback boundaries across consecutive private-use singletons and multiple extensions', function () {
    $locale = new Locale('en-u-ca-gregory-t-en-us-x-p-q');
    $fallback = new LocaleFallback(new Locale('en-GB'));

    expect(array_map(strval(...), iterator_to_array($fallback->resolve($locale), false)))->toBe([
        'en-u-ca-gregory-t-en-us',
        'en-u-ca-gregory-t-en',
        'en-u-ca-gregory',
        'en-u-ca',
        'en',
        'en-GB',
    ]);
});

it('enumerates a long valid private-use fallback chain in decreasing specificity without duplicates', function () {
    $locale = new Locale('en-x' . str_repeat('-abcdefgh', 300));
    $fallback = new LocaleFallback(new Locale('en-x-abcdefgh'), new Locale('en'));
    $expectedParts = 299;
    foreach ($fallback->resolve($locale) as $candidate) {
        $expected = $expectedParts === 0 ? 'en' : 'en-x' . str_repeat('-abcdefgh', $expectedParts);
        expect($candidate->tag)->toBe($expected);
        --$expectedParts;
    }
    expect($expectedParts)->toBe(-1);
});

it('preserves exact duplicate detection when locale history switches storage', function () {
    $prefix = 'en-x' . str_repeat('-abcdefgh', 27);
    $short = (new Locale($prefix . '-abcdefg'))->tag;
    $long = (new Locale($prefix . '-abcdefgh'))->tag;
    $other = (new Locale($prefix . '-abcdefgi'))->tag;
    expect(strlen($short))->toBe(255)->and(strlen($long))->toBe(256);

    $history = [];
    expect(LocaleHistory::add($history, $short))->toBeTrue()
        ->and($history)->toBeArray()
        ->and(LocaleHistory::add($history, $short))->toBeFalse()
        ->and(LocaleHistory::add($history, $long))->toBeTrue()
        ->and($history)->toBeInstanceOf(LocaleHistory::class)
        ->and(LocaleHistory::add($history, $short))->toBeFalse()
        ->and(LocaleHistory::add($history, $other))->toBeTrue()
        ->and(LocaleHistory::add($history, $long))->toBeFalse()
        ->and(LocaleHistory::add($history, $other))->toBeFalse();
});

it('keeps a 255-byte tag in the short set after compact storage is allocated', function () {
    $prefix = 'en-x' . str_repeat('-abcdefgh', 27);
    $history = [];
    $long = (new Locale($prefix . '-abcdefgh'))->tag;
    $short = (new Locale($prefix . '-abcdefg'))->tag;

    expect(LocaleHistory::add($history, $long))->toBeTrue()
        ->and(LocaleHistory::add($history, $short))->toBeTrue()
        ->and(LocaleHistory::add($history, $short))->toBeFalse();
    expect((new ReflectionProperty(LocaleHistory::class, 'short'))->getValue($history))->toBe([$short => true]);
});
