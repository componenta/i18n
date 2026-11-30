<?php

declare(strict_types=1);

use Componenta\I18n\{AcceptLanguageNegotiator, Locale};

it('negotiates a supported language deterministically', function (string $header, array $supported, ?string $expected) {
    $negotiator = new AcceptLanguageNegotiator(...array_map(static fn(string $tag): Locale => new Locale($tag), $supported));

    expect($negotiator->negotiate($header)?->tag)->toBe($expected);
})->with([
    'weighted' => ['da, en-GB;q=0.8, en;q=0.7', ['en-US','en-GB'], 'en-GB'],
    'exact before prefix' => ['en', ['en-US','en'], 'en'],
    'case insensitive' => ['ZH-hANT-tW', ['zh-Hans-CN','zh-Hant-TW'], 'zh-Hant-TW'],
    'script fallback' => ['zh-Hant-TW', ['zh-Hans','zh-Hant'], 'zh-Hant'],
    'language fallback' => ['fr-CA, en;q=0.7', ['en','fr'], 'fr'],
    'three letter language' => ['fil-PH', ['fi','fil'], 'fil'],
    'zero exclusion' => ['en;q=0', ['en'], null],
    'specific exclusion' => ['en;q=1, en-US;q=0', ['en-US','en-GB'], 'en-GB'],
    'specific inclusion' => ['en;q=0, en-GB;q=1', ['en-US','en-GB'], 'en-GB'],
    'wildcard exclusion' => ['*;q=0, fr;q=1', ['en','fr'], 'fr'],
    'wildcard cannot bypass exclusion' => ['*;q=1, en;q=0', ['en','fr'], 'fr'],
    'wildcard cannot bypass specific quality' => ['*;q=1, en;q=0.1', ['en','fr'], 'fr'],
    'explicit lower quality beats inferred fallback' => ['fr-CA;q=1, fr;q=0.1, en;q=0.8', ['fr','en'], 'en'],
    'same quality uses client order' => ['fr, en', ['en','fr'], 'fr'],
    'same range uses server order' => ['en', ['en-GB','en-US'], 'en-GB'],
    'malformed weight' => ['fr;q=1.1, en;q=0.8', ['fr','en'], 'en'],
    'too many decimal places' => ['fr;q=0.9999, en', ['fr','en'], 'en'],
    'invalid range ignored' => ['en_US, fr;q=0.500', ['en-US','fr'], 'fr'],
    'optional whitespace' => ["en ;\tQ=1.000, fr", ['en','fr'], 'en'],
    'duplicate exclusion' => ['en;q=1,en;q=0,*;q=0.5', ['en','fr'], 'fr'],
    'empty header' => ['', ['en'], null],
    'unknown language' => ['ja', ['en'], null],
    'no supported languages' => ['*', [], null],
    'wildcard chooses server order' => ['*', ['de','en'], 'de'],
    'line break invalid' => ["en\r\n,fr", ['en','fr'], null],
    'oversized field' => [str_repeat('en,', 3000), ['en'], null],
]);
