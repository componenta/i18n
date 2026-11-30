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
