<?php
declare(strict_types=1);

use Componenta\I18n\{ArrayMessageCatalogue, CompositeMessageCatalogue, Locale, LocaleFallback, MessageFormatterInterface, Translator, SimpleMessageFormatter, StrictMissingTranslationHandler, TranslationNotFoundException, FormattingException};

it('uses the locale of the actual message and keeps calls independent', function () {
    $catalogue = new ArrayMessageCatalogue([
        'en' => ['messages' => ['hello'=>'Hi {name}', 'empty'=>'']],
        'fr' => ['messages' => ['hello'=>'Salut {name}']],
        'en-GB' => ['messages' => ['other'=>'Other']],
    ]);
    $formatter = new class implements MessageFormatterInterface {
        public function format(string $message, array $parameters, Locale $locale): string {
            return $locale->tag . ':' . (new SimpleMessageFormatter())->format($message, $parameters, $locale);
        }
    };
    $translator = new Translator($catalogue, $formatter, new Locale('en'), new LocaleFallback(new Locale('en')));
    expect($translator->translate('hello', ['name'=>'A'], new Locale('fr-CA')))->toBe('fr:Salut A')
        ->and($translator->translate('hello', ['name'=>'B']))->toBe('en:Hi B')
        ->and($translator->translate('empty', locale: new Locale('fr')))->toBe('en:')
        ->and($translator->translate('unknown.key'))->toBe('unknown.key');
});

it('supports per-key overrides and treats empty messages as present', function () {
    $locale = new Locale('en');
    $catalogue = new CompositeMessageCatalogue(
        new ArrayMessageCatalogue(['en'=>['messages'=>['a'=>'']]]),
        new ArrayMessageCatalogue(['en'=>['messages'=>['a'=>'base','b'=>'base']]]),
    );
    expect($catalogue->find('a',$locale,'messages'))->toBe('')
        ->and($catalogue->find('b',$locale,'messages'))->toBe('base')
        ->and($catalogue->find('c',$locale,'messages'))->toBeNull();
});

it('captures array entries by value rather than retaining references', function () {
    $value = 'before';
    $catalogue = new ArrayMessageCatalogue(['en'=>['messages'=>['a'=>&$value]]]);
    $value = 'after';
    expect($catalogue->find('a',new Locale('en'),'messages'))->toBe('before');
});

it('supports strict missing translation failures', function () {
    $translator = new Translator(new ArrayMessageCatalogue([]), new SimpleMessageFormatter(), new Locale('en'), missing: new StrictMissingTranslationHandler());
    expect(fn()=>$translator->translate('unknown'))->toThrow(TranslationNotFoundException::class);
});

it('does not recursively substitute injected parameters or conceal missing parameters', function () {
    $formatter = new SimpleMessageFormatter();
    $locale = new Locale('en');
    expect($formatter->format('{name} {0}', ['name'=>'{0}',0=>'done'], $locale))->toBe('{0} done');
    expect(fn()=>$formatter->format('{absent}',[], $locale))->toThrow(FormattingException::class);
});


it('rejects invalid catalogue data instead of deferring failures until translation', function (array $messages) {
    expect(fn()=>new ArrayMessageCatalogue($messages))->toThrow(\Componenta\I18n\CatalogueException::class);
})->with([
    [[12 => ['messages'=>['a'=>'A']]]],
    [['en'=>false]],
    [['en'=>['messages'=>true]]],
    [['en'=>['messages'=>['a'=>42]]]],
    [['en'=>['messages'=>['a'=>'A']], 'EN'=>['messages'=>['a'=>'B']]]],
]);


it('does not repeat lookups when an external fallback resolver emits duplicate locales', function () {
    $locale = new Locale('en-US');
    $parent = new Locale('en');
    $fallback = new class($locale, $parent) implements \Componenta\I18n\LocaleFallbackInterface {
        public function __construct(private Locale $locale, private Locale $parent) {}
        public function resolve(Locale $locale): iterable {
            yield $this->locale;
            yield $this->parent;
            yield $this->parent;
        }
    };
    $catalogue = $this->createMock(\Componenta\I18n\MessageCatalogueInterface::class);
    $catalogue->expects($this->exactly(2))->method('find')->willReturn(null);
    $translator = new Translator($catalogue, new SimpleMessageFormatter(), $locale, $fallback);

    expect($translator->translate('missing'))->toBe('missing');
});

it('does not fall back when a catalogue fails rather than reporting absence', function () {
    $cause = new \Componenta\I18n\CatalogueException('Unreadable catalogue');
    $catalogue = $this->createMock(\Componenta\I18n\MessageCatalogueInterface::class);
    $catalogue->expects($this->once())->method('find')->willThrowException($cause);
    $translator = new Translator($catalogue, new SimpleMessageFormatter(), new Locale('en-US'));

    try {
        $translator->translate('id');
        test()->fail('Expected catalogue failure');
    } catch (\Componenta\I18n\CatalogueException $error) {
        expect($error)->toBe($cause);
    }
});

it('does not fall back when a present translation cannot be formatted', function () {
    $catalogue = new ArrayMessageCatalogue([
        'en-US'=>['messages'=>['id'=>'Hello {name}']],
        'en'=>['messages'=>['id'=>'Hello']],
    ]);
    $translator = new Translator($catalogue, new SimpleMessageFormatter(), new Locale('en-US'));

    expect(fn()=>$translator->translate('id'))->toThrow(FormattingException::class);
});

it('rejects non-stringable parameter values rather than coercing them', function (mixed $value) {
    expect(fn()=>(new SimpleMessageFormatter())->format('{x}', ['x'=>$value], new Locale('en')))->toThrow(FormattingException::class);
})->with([[['x']], [new stdClass()]]);

it('distinguishes present falsy parameter values from missing ones', function () {
    expect((new SimpleMessageFormatter())->format('{n}:{empty}:{false}:{null}', ['n'=>0,'empty'=>'','false'=>false,'null'=>null], new Locale('en')))->toBe('0:::');
});


it('includes the missing translation identity in a structured exception', function () {
    $locale = new Locale('fr-CA');
    $translator = new Translator(new ArrayMessageCatalogue([]), new SimpleMessageFormatter(), $locale, missing: new StrictMissingTranslationHandler());
    try {
        $translator->translate('profile.name', domain: 'account');
        test()->fail('Expected missing translation');
    } catch (TranslationNotFoundException $error) {
        expect($error->id)->toBe('profile.name')
            ->and($error->locale)->toBe($locale)
            ->and($error->domain)->toBe('account')
            ->and($error->getMessage())->toContain('profile.name','fr-CA','account');
    }
});

it('supports Stringable objects as values in simple message formatting', function () {
    $value = new class implements Stringable {
        public function __toString(): string { return 'Ada'; }
    };
    expect((new SimpleMessageFormatter())->format('Hello, {name}!', ['name'=>$value], new Locale('en')))->toBe('Hello, Ada!');
});

it('identifies the offending parameter in simple formatter diagnostics', function () {
    $formatter = new SimpleMessageFormatter();
    $locale = new Locale('en');
    expect(fn()=>$formatter->format('{customer}', [], $locale))->toThrow(FormattingException::class, 'Missing message parameter: customer');
    expect(fn()=>$formatter->format('{customer}', ['customer'=>[]], $locale))->toThrow(FormattingException::class, 'Unsupported message parameter: customer');
});


it('wraps a failing Stringable conversion in a domain formatting exception', function () {
    $cause = new LogicException('The value cannot be rendered');
    $value = new class($cause) implements Stringable {
        public function __construct(private readonly Throwable $cause) {}
        public function __toString(): string { throw $this->cause; }
    };
    $formatter = new SimpleMessageFormatter();
    $locale = new Locale('en');

    try {
        $formatter->format('Hello {name}', ['name'=>$value], $locale);
        test()->fail('Expected a formatting exception');
    } catch (FormattingException $error) {
        expect($error->getPrevious())->toBe($cause)
            ->and($error->getMessage())->toBe('Cannot convert message parameter: name');
    }
    expect($formatter->format('Hello {name}', ['name'=>'Ada'], $locale))->toBe('Hello Ada');
});


it('does not evaluate a fallback strategy when the requested translation exists', function () {
    $fallback = new class implements \Componenta\I18n\LocaleFallbackInterface {
        public function resolve(Locale $locale): iterable {
            throw new LogicException('Fallback must not be evaluated');
        }
    };
    $catalogue = new ArrayMessageCatalogue(['en'=>['messages'=>['id'=>'Found']]]);
    $translator = new Translator($catalogue, new SimpleMessageFormatter(), new Locale('en'), $fallback);

    expect($translator->translate('id'))->toBe('Found');
});

it('stops consuming a lazy fallback strategy as soon as a translation is found', function () {
    $fallback = new class implements \Componenta\I18n\LocaleFallbackInterface {
        public function resolve(Locale $locale): iterable {
            yield new Locale('fr');
            throw new LogicException('An unused fallback must not be evaluated');
        }
    };
    $catalogue = new ArrayMessageCatalogue(['fr'=>['messages'=>['id'=>'Trouvé']]]);
    $translator = new Translator($catalogue, new SimpleMessageFormatter(), new Locale('fr-CA'), $fallback);

    expect($translator->translate('id'))->toBe('Trouvé');
});

it('preserves the original failure when a lazy fallback strategy cannot continue', function () {
    $cause = new \Componenta\I18n\CatalogueException('Fallback data unavailable');
    $fallback = new class($cause) implements \Componenta\I18n\LocaleFallbackInterface {
        public function __construct(private readonly Throwable $cause) {}
        public function resolve(Locale $locale): iterable {
            yield new Locale('fr');
            throw $this->cause;
        }
    };
    $translator = new Translator(new ArrayMessageCatalogue([]), new SimpleMessageFormatter(), new Locale('fr-CA'), $fallback);

    try {
        $translator->translate('id');
        test()->fail('Expected the fallback failure');
    } catch (\Componenta\I18n\CatalogueException $error) {
        expect($error)->toBe($cause);
    }
});


it('reports an exhausted PCRE execution budget without returning a partial message', function () {
    $locale = new Locale('en');
    $formatter = new SimpleMessageFormatter();
    $previous = ini_get('pcre.backtrack_limit');
    if ($previous === false || ini_set('pcre.backtrack_limit', '0') === false) {
        $this->markTestSkipped('Cannot change the PCRE execution budget');
    }

    $failure = null;
    try {
        try {
            $formatter->format('Hello {name}', ['name'=>'Ada'], $locale);
        } catch (FormattingException $error) {
            $failure = $error;
        }
    } finally {
        ini_set('pcre.backtrack_limit', $previous);
    }

    // Do not invoke the test framework while its own regex budget is zero.
    expect($failure)->toBeInstanceOf(FormattingException::class)
        ->and($formatter->format('Hello {name}', ['name'=>'Ada'], $locale))->toBe('Hello Ada');
});


it('rejects an invalid fallback value before it can be mistaken for a previously visited locale', function (mixed $candidate) {
    $fallback = new class($candidate) implements \Componenta\I18n\LocaleFallbackInterface {
        public function __construct(private readonly mixed $candidate) {}
        public function resolve(Locale $locale): iterable
        {
            yield $this->candidate;
            yield new Locale('fr');
        }
    };
    $catalogue = $this->createMock(\Componenta\I18n\MessageCatalogueInterface::class);
    $catalogue->expects($this->once())->method('find')->willReturn(null);
    $translator = new Translator($catalogue, new SimpleMessageFormatter(), new Locale('en'), $fallback);

    expect(fn()=>$translator->translate('id'))
        ->toThrow(\Componenta\I18n\InvalidLocaleException::class,'Fallback must yield Locale values.');
})->with([
    'scalar'=>['fr'],
    'null'=>[null],
    'object imitating requested locale'=>[(object)['tag'=>'en']],
    'object imitating another locale'=>[(object)['tag'=>'fr']],
]);
