<?php

declare(strict_types=1);

use Componenta\I18n\{ArrayMessageCatalogue, CatalogueCompiler, CatalogueException, Locale, MessageLoaderInterface, SimpleMessageFormatter, Translator};

it('materializes selected resources in canonical order without changing translations', function () {
    $source = new class implements MessageLoaderInterface {
        public string $value = 'A';
        public function load(Locale $locale, string $domain): ?array {
            return match ([$locale->tag, $domain]) {
                ['en','messages'] => ['z'=>'Z','a'=>&$this->value],
                ['fr','messages'] => ['a'=>'Un'],
                ['fr','empty'] => [],
                default => null,
            };
        }
    };
    $domains = (static function (): iterable { yield 'messages'; yield 'empty'; yield 'messages'; })();
    $compiled = (new CatalogueCompiler($source))->compile([new Locale('fr'), new Locale('en'), new Locale('EN')], $domains);
    $source->value = 'modified';

    expect($compiled)->toBe([
        'en'=>['messages'=>['a'=>'A','z'=>'Z']],
        'fr'=>['empty'=>[],'messages'=>['a'=>'Un']],
    ]);
    $translator = new Translator(new ArrayMessageCatalogue($compiled), new SimpleMessageFormatter(), new Locale('en'));
    expect($translator->translate('a'))->toBe('A')
        ->and($translator->translate('a', locale: new Locale('fr')))->toBe('Un');
});

it('does not treat a failed catalogue as an absent one during compilation', function () {
    $loader = new class implements MessageLoaderInterface {
        public function load(Locale $locale, string $domain): ?array {
            if ($domain === 'broken') { throw new CatalogueException('Invalid resource'); }
            return ['a'=>'A'];
        }
    };
    expect(fn()=>(new CatalogueCompiler($loader))->compile([new Locale('en')], ['a','broken']))->toThrow(CatalogueException::class);
});


it('rejects invalid selection values before loading any resource', function (bool $invalidLocale, mixed $invalid, bool $emptyOtherSelection) {
    $source = $this->createMock(MessageLoaderInterface::class);
    $source->expects($this->never())->method('load');
    $compiler = new CatalogueCompiler($source);

    $locales = $invalidLocale ? [new Locale('en'), $invalid] : ($emptyOtherSelection ? [] : [new Locale('en')]);
    $domains = $invalidLocale ? ($emptyOtherSelection ? [] : ['messages']) : ['0', $invalid];
    // Use generators as well as arrays: the validation must not rely on
    // element types being enforced by an array or by the iterator.
    $localeStream = (static function () use ($locales): iterable { yield from $locales; })();
    $domainStream = (static function () use ($domains): iterable { yield from $domains; })();

    expect(fn()=>$compiler->compile($localeStream, $domainStream))
        ->toThrow($invalidLocale ? \Componenta\I18n\InvalidLocaleException::class : InvalidArgumentException::class,
            $invalidLocale ? 'Expected a Locale in the compilation selection.' : 'Expected a string catalogue domain.');
})->with([
    'string locale'=>[true,'fr',false],
    'null locale with no domains'=>[true,null,true],
    'duck-typed locale'=>[true,(object)['tag'=>'fr'],false],
    'integer domain'=>[false,42,false],
    'boolean domain with no locales'=>[false,true,true],
    'array domain'=>[false,['messages'],false],
]);

it('preserves numeric-looking domain names as distinct string selections', function () {
    $source = new class implements MessageLoaderInterface {
        public array $domains = [];
        public function load(Locale $locale, string $domain): ?array
        {
            $this->domains[] = $domain;
            return ['id'=>$domain];
        }
    };
    $compiler = new CatalogueCompiler($source);

    expect($compiler->compile([new Locale('en'),new Locale('EN')], ['01','0','01']))->toBe([
        'en'=>[0=>['id'=>'0'],'01'=>['id'=>'01']],
    ])->and($source->domains)->toBe(['0','01']);
});
