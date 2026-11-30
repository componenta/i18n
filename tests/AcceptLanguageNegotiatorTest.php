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
    'never infer a sibling script' => ['zh-Hant-TW', ['zh-Hans'], null],
    'never infer a sibling region' => ['de-CH', ['de-DE'], null],
    'prefer exact parent over sibling' => ['zh-Hant-TW', ['zh-Hans','zh'], 'zh'],
    'explicit broad range still allows descendants' => ['zh-Hant-TW, zh;q=0.8', ['zh-Hans'], 'zh-Hans'],
    'explicit descendant is acceptable under basic filtering' => ['de-CH', ['de-CH-1996'], 'de-CH-1996'],
    'do not infer a more specific parent descendant' => ['de-CH-1901', ['de-CH-1996'], null],
    'fallback does not override parent exclusion' => ['en-US, en;q=0', ['en'], null],
    'fallback respects wildcard exclusion' => ['en-US, *;q=0', ['en'], null],
    'extensions truncate to exact parent' => ['zh-Hant-CN-x-private1-private2', ['zh-Hant-CN','zh-Hant'], 'zh-Hant-CN'],
    'private use has no implicit language fallback' => ['x-example', ['en'], null],
    'no supported languages' => ['*', [], null],
    'wildcard chooses server order' => ['*', ['de','en'], 'de'],
    'line break invalid' => ["en\r\n,fr", ['en','fr'], null],
    'zero range must not stop later positive preferences' => ['en;q=0, fr;q=0.8, de;q=0.7', ['fr','de'], 'fr'],
    'unmatched wildcard must not stop lower explicit preference' => ['*, fr;q=0.9', ['fr'], 'fr'],
    'fractional quality padding' => ['en;q=0.099, fr;q=0.1', ['en','fr'], 'fr'],
    'highest explicit quality is strictly greater than 0.999' => ['fr;q=0.999, en;q=1', ['fr','en'], 'en'],
    'quality with an empty fractional part' => ['en;q=0., fr;q=1.', ['en','fr'], 'fr'],
    'duplicate low preference must survive a later higher weight' => ['fr;q=0.1, fr;q=1, en;q=0.8', ['fr','en'], 'en'],
    'duplicate identical preferences are stable' => ['fr;q=0.5, en;q=0.5, FR;q=0.5', ['en','fr'], 'fr'],
    'exact header length limit is accepted' => ['en' . str_repeat(' ', 8190), ['en'], 'en'],
    'one byte beyond header limit is rejected' => ['en' . str_repeat(' ', 8191), ['en'], null],
    'standalone carriage return' => ["en\r", ['en'], null],
    'standalone line feed' => ["en\n", ['en'], null],
    'oversized field' => [str_repeat('en,', 3000), ['en'], null],
]);


it('preserves client and server preference order across a large set of supported tags', function () {
    $supported = [];
    for ($i = 0; $i < 300; ++$i) {
        $supported[] = new Locale(sprintf('en-x-l%03d',$i));
    }
    $supported[] = new Locale('fr');
    $negotiator = new AcceptLanguageNegotiator(...$supported);
    $unavailable = implode(', ', array_map(static fn(int $i): string => sprintf('zz-x-l%03d',$i), range(0,299)));

    expect($negotiator->negotiate($unavailable . ', fr;q=0.9, en;q=0.8')?->tag)->toBe('fr')
        ->and($negotiator->negotiate($unavailable . ', en;q=0.9, en-x-l000;q=0, fr;q=0.8')?->tag)->toBe('en-x-l001')
        ->and($negotiator->negotiate('en;q=0, *;q=0.5')?->tag)->toBe('fr')
        ->and($negotiator->negotiate('en-x-l299, en;q=0.9')?->tag)->toBe('en-x-l299');
});


it('agrees with exhaustive preference matching for generated valid headers', function () {
    // Deliberately simple oracle: match each supported tag against every
    // explicit range, then consider exact, prefix and inferred parents.
    $match = static function (string $tag, string $range): bool {
        return $tag === $range || str_starts_with($tag,$range . '-');
    };
    $oracle = static function (array $tags, array $preferences) use ($match): ?string {
        $weights = [];
        foreach ($preferences as [$range,$weight]) {
            $weights[$range] = min($weights[$range] ?? 1000,$weight);
        }
        arsort($weights,SORT_NUMERIC);
        $controlling = [];
        foreach ($tags as $tag) {
            $best = null;
            foreach ($weights as $range=>$weight) {
                if ($range !== '*' && $match($tag,$range) && ($best === null || strlen($range) > strlen($best))) {
                    $best = $range;
                }
            }
            $controlling[$tag] = $best;
        }
        foreach ($weights as $range=>$weight) {
            if ($weight === 0) {
                continue;
            }
            if ($range === '*') {
                foreach ($tags as $tag) {
                    if ($controlling[$tag] === null) {
                        return $tag;
                    }
                }
                continue;
            }
            if (in_array($range,$tags,true)) {
                return $range;
            }
            foreach ($tags as $tag) {
                if ($controlling[$tag] === $range) {
                    return $tag;
                }
            }
            // Generated preferences use language, script and region tags only.
            $parent = $range;
            while (($separator = strrpos($parent,'-')) !== false) {
                $parent = substr($parent,0,$separator);
                if (in_array($parent,$tags,true) && $controlling[$parent] === null && ($weights['*'] ?? 1000) > 0) {
                    return $parent;
                }
            }
        }
        return null;
    };

    $pool = ['en','en-gb','en-us','fr','fr-ca','de','de-ch','zh','zh-hant','zh-hant-tw','zh-hans','zh-hans-cn'];
    $ranges = [...$pool,'en-au','fr-fr','de-at','zh-hant-hk','ja','*'];
    $weights = [0,1,10,100,500,900,999,1000];
    $random = new Random\Randomizer(new Random\Engine\Mt19937(4647));
    for ($i=0; $i<128; ++$i) {
        $tags = array_slice($random->shuffleArray($pool),0,$random->getInt(0,count($pool)));
        $preferences = [];
        $members = [];
        for ($j=0,$n=$random->getInt(0,10); $j<$n; ++$j) {
            $range = $ranges[$random->getInt(0,count($ranges)-1)];
            $weight = $weights[$random->getInt(0,count($weights)-1)];
            $preferences[] = [$range,$weight];
            $members[] = $range . ';q=' . sprintf('%d.%03d',intdiv($weight,1000),$weight%1000);
        }
        $negotiator = new AcceptLanguageNegotiator(...array_map(static fn(string $tag):Locale=>new Locale($tag),$tags));
        $header = implode(', ',$members);
        $actual = $negotiator->negotiate($header);
        expect($actual === null ? null : strtolower($actual->tag))->toBe($oracle($tags,$preferences), "header: $header");
    }
});


it('matches only complete subtags when a supported tag exceeds the header length', function (string $header, string $supportedTag, bool $matches) {
    $supported = new Locale($supportedTag);
    $negotiator = new AcceptLanguageNegotiator($supported);

    expect($negotiator->negotiate($header))->toBe($matches ? $supported : null);
})->with([
    ['en','en-US',true],
    ['e','en-US',false],
    ['en-U','en-US',false],
    ['en-x-abc','en-x-abcdef',false],
    ['en-x-abc','en-x-abc-def',true],
    ['abc','abcdef',false],
    ['en-x','en-x-private',true],
    ['*','en-x-private',true],
]);

it('preserves preference ordering and exclusions for supported tags much longer than an HTTP header', function () {
    $long = new Locale('en-x' . str_repeat('-abcdefgh', 3000));
    $french = new Locale('fr');
    $negotiator = new AcceptLanguageNegotiator($long, $french);

    expect($negotiator->negotiate('en, fr;q=0.8'))->toBe($long)
        ->and($negotiator->negotiate('en-x-abcdefgh'))->toBe($long)
        ->and($negotiator->negotiate('en;q=0, *'))->toBe($french)
        ->and($negotiator->negotiate('en-x-abcdef;q=0, fr;q=0.5'))->toBe($french)
        ->and($negotiator->negotiate(''))->toBeNull()
        ->and($negotiator->negotiate('en_US'))->toBeNull();
});


it('keeps grandfathered and private-use lookup boundaries distinct', function (string $header, array $tags, ?string $expected) {
    $negotiator = new AcceptLanguageNegotiator(...array_map(static fn(string $tag):Locale=>new Locale($tag),$tags));
    expect($negotiator->negotiate($header)?->tag)->toBe($expected);
})->with([
    ['i-klingon-extra',['i-klingon','en'],'i-klingon'],
    ['i-klingon',['en'],null],
    ['x-private-extra',['x-private','en'],'x-private'],
    ['en-x-a-b-c',['en-x-a','en'],'en-x-a'],
    ['en-u-ca-gregory-t-en-us',['en-u-ca-gregory-t-en','en-u-ca-gregory','en'],'en-u-ca-gregory-t-en'],
]);
