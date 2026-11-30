<?php

declare(strict_types=1);

use Componenta\I18n\{IcuMessageBuilder, IcuMessageFormatter, FormattingException, Locale};

it('builds deterministic reusable nested ICU patterns', function () {
    $plural = IcuMessageBuilder::plural('count', ['one'=>'# item','other'=>'# items']);
    $pattern = IcuMessageBuilder::select('role', ['admin'=>$plural,'other'=>'Hidden']);

    expect($pattern)->toBe('{role, select, admin{{count, plural, one{# item} other{# items}}} other{Hidden}}');
});

it('validates and formats nested select and plural with native ICU', function () {
    $pattern = IcuMessageBuilder::select('role', [
        'admin'=>IcuMessageBuilder::plural('count', ['=0'=>'No items','one'=>'# item','other'=>'# items']),
        'other'=>'Hidden',
    ]);
    $formatter = new IcuMessageFormatter();
    $locale = new Locale('en');
    $formatter->validate($pattern, $locale);

    expect($formatter->format($pattern,['role'=>'admin','count'=>0],$locale))->toBe('No items')
        ->and($formatter->format($pattern,['role'=>'admin','count'=>3],$locale))->toBe('3 items')
        ->and($formatter->format($pattern,['role'=>'member','count'=>3],$locale))->toBe('Hidden');
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('supports exact selectors, offsets and ordinals without substituting counts at build time', function () {
    $plural = IcuMessageBuilder::plural('count', ['=1'=>'Only you','one'=>'You and # other','other'=>'You and # others'], offset: 1);
    $ordinal = IcuMessageBuilder::ordinal('n', ['one'=>'#st','two'=>'#nd','few'=>'#rd','other'=>'#th']);
    $locale = new Locale('en');
    $formatter = new IcuMessageFormatter();

    expect($formatter->format($plural,['count'=>1],$locale))->toBe('Only you')
        ->and($formatter->format($plural,['count'=>3],$locale))->toBe('You and 2 others')
        ->and($formatter->format($ordinal,['n'=>22],$locale))->toBe('22nd')
        ->and($formatter->format($ordinal,['n'=>11],$locale))->toBe('11th');
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('rejects invalid builder inputs rather than silently generating invalid syntax', function (Closure $build) {
    expect($build)->toThrow(FormattingException::class);
})->with([
    fn()=>IcuMessageBuilder::select('bad,name',['other'=>'X']),
    fn()=>IcuMessageBuilder::select('name',['admin'=>'A']),
    fn()=>IcuMessageBuilder::select('name',['other'=>42]),
    fn()=>IcuMessageBuilder::select('name',['a{b'=>'A','other'=>'X']),
    fn()=>IcuMessageBuilder::plural('count',['invalid'=>'A','other'=>'X']),
    fn()=>IcuMessageBuilder::plural('count',['other'=>'X'],-1),
    fn()=>IcuMessageBuilder::plural('count',['=1'=>'A','=1.0'=>'B','other'=>'X']),
]);


it('preserves distinct exact plural selectors and all CLDR cardinal categories', function () {
    $cases = [
        '=1'=>'Exact one', '=2'=>'Exact two', '=10'=>'Exact ten', '=-1'=>'Negative one',
        'zero'=>'Zero', 'one'=>'One', 'two'=>'Two', 'few'=>'Few', 'many'=>'Many', 'other'=>'Other',
    ];

    expect(IcuMessageBuilder::plural('count', $cases))
        ->toBe('{count, plural, =1{Exact one} =2{Exact two} =10{Exact ten} =-1{Negative one} zero{Zero} one{One} two{Two} few{Few} many{Many} other{Other}}');
});

it('rejects equivalent exact selectors including signed zero', function (array $cases) {
    expect(fn()=>IcuMessageBuilder::plural('n', $cases + ['other'=>'Other']))->toThrow(FormattingException::class);
})->with([
    [['=0'=>'A','=-0'=>'B']],
    [['=0.0'=>'A','=-0.00'=>'B']],
    [['=10'=>'A','=10.00'=>'B']],
    [['=-2'=>'A','=-2.0'=>'B']],
]);

it('preserves integer select keys as selector identifiers', function () {
    expect(IcuMessageBuilder::select('code', [0=>'Zero', 1=>'One', 'other'=>'Other']))
        ->toBe('{code, select, 0{Zero} 1{One} other{Other}}');
});


it('keeps a zero selector distinct from positive and negative one', function () {
    expect(IcuMessageBuilder::plural('n', ['=0'=>'Zero','=1'=>'One','=-1'=>'Negative one','other'=>'Other']))
        ->toBe('{n, plural, =0{Zero} =1{One} =-1{Negative one} other{Other}}');
});

it('rejects exact selectors outside finite double range', function () {
    expect(fn()=>IcuMessageBuilder::plural('n', ['=' . str_repeat('9',400)=>'Too large','other'=>'Other']))
        ->toThrow(FormattingException::class);
});

it('builds a syntactically complete offset expression', function () {
    $pattern = IcuMessageBuilder::plural('n',['=1'=>'Only you','one'=>'One guest','other'=>'# guests'],offset:1);
    expect($pattern)->toBe('{n, plural, offset:1 =1{Only you} one{One guest} other{# guests}}');
});


it('rejects two exact plural selectors that are indistinguishable at ICU double precision', function () {
    expect(fn()=>IcuMessageBuilder::plural('n',[
        '=9007199254740992'=>'first',
        '=9007199254740993'=>'second',
        'other'=>'other',
    ]))->toThrow(FormattingException::class);
});


it('enforces the native ICU positional argument boundary for every builder', function (string $method) {
    $cases = ['other'=>'Other'];
    expect(IcuMessageBuilder::$method('32767', $cases))
        ->toStartWith('{32767, ');
    foreach (['32768', '99999999999999999999999999999999999'] as $argument) {
        expect(fn()=>IcuMessageBuilder::$method($argument, $cases))
            ->toThrow(FormattingException::class, 'Invalid ICU argument identifier.');
    }
})->with(['select','plural','ordinal']);

it('accepts native ICU identifier lengths at the boundary and rejects longer identifiers', function () {
    $maximum = str_repeat('a', 65535);
    $oversized = $maximum . 'a';

    expect(IcuMessageBuilder::select($maximum, ['other'=>'Other']))
        ->toBe('{' . $maximum . ', select, other{Other}}')
        ->and(IcuMessageBuilder::select('name', [$maximum=>'Value','other'=>'Other']))
        ->toBe('{name, select, ' . $maximum . '{Value} other{Other}}');

    expect(fn()=>IcuMessageBuilder::select($oversized, ['other'=>'Other']))
        ->toThrow(FormattingException::class,'Invalid ICU argument identifier.');
    expect(fn()=>IcuMessageBuilder::select('name', [$oversized=>'Value','other'=>'Other']))
        ->toThrow(FormattingException::class,'Invalid ICU select selector.');
});

it('limits the complete decimal literal of an exact selector, including its sign', function (string $sign) {
    $number = $sign . '0.' . str_repeat('0', 124 - strlen($sign)) . '1';
    $oversized = $number . '1';
    expect(strlen($number))->toBe(127);
    expect(IcuMessageBuilder::plural('n', ['='.$number=>'Value','other'=>'Other']))
        ->toBe('{n, plural, =' . $number . '{Value} other{Other}}');
    expect(fn()=>IcuMessageBuilder::plural('n', ['='.$oversized=>'Value','other'=>'Other']))
        ->toThrow(FormattingException::class,'Invalid ICU plural selector.');
})->with(['','-']);

it('compiles generated patterns at the native identifier and numeric literal limits', function () {
    $formatter = new IcuMessageFormatter(0);
    $locale = new Locale('en');
    $identifier = str_repeat('a', 65535);
    $number = '0.' . str_repeat('0', 124) . '1';

    foreach ([
        IcuMessageBuilder::plural('32767',['other'=>'#']),
        IcuMessageBuilder::select($identifier,['other'=>'Other']),
        IcuMessageBuilder::select('n',[$identifier=>'Value','other'=>'Other']),
        IcuMessageBuilder::plural('n',['='.$number=>'Value','other'=>'Other']),
    ] as $pattern) {
        $formatter->validate($pattern,$locale);
    }

    expect($formatter->format(IcuMessageBuilder::select('0',['yes'=>'Yes','other'=>'Other']), [0=>'yes'],$locale))
        ->toBe('Yes');
})->skip(!extension_loaded('intl'), 'Requires native ICU');
