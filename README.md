# Componenta I18n

Explicit-locale translation for PHP 8.5+. Inspired by [Bermuda Polyglot](https://github.com/bermudaphp/polyglot), with a new API.

The core has no HTTP, container or global locale dependencies. Use a shared translator with a fixed default and pass the request locale explicitly.

```php
$translator = new Componenta\I18n\Translator(
    new Componenta\I18n\ArrayMessageCatalogue([
        'en' => ['messages' => ['welcome' => 'Hello, {name}!']],
    ]),
    new Componenta\I18n\SimpleMessageFormatter(),
    new Componenta\I18n\Locale('en'),
);
echo $translator->translate('welcome', ['name' => 'Anna']);
```

Locale accepts well-formed BCP 47 tags (case normalization, not registry validation or alias canonicalization). Fallback uses RFC 4647-style truncation, then explicitly configured defaults. The formatter receives the locale of the message found, not necessarily the requested locale. Missing messages return the complete ID by default; pass StrictMissingTranslationHandler to throw instead.

SimpleMessageFormatter performs a single pass over named/positional placeholders. Missing parameters throw FormattingException. IcuMessageFormatter requires ext-intl and delegates plural, select and formatting rules to native ICU; it never silently changes grammars. Output is plain text, not HTML-escaped.

CompositeMessageCatalogue searches each catalogue in priority order per message, not per entire resource.

Development: composer install; composer test; composer analyse. No backward-compatibility guarantee with Bermuda.

## File catalogues

JsonMessageLoader and PhpMessageLoader read locale/domain.json or locale/domain.php under an existing root. Use canonical BCP 47 directory names such as en-US. Nested dictionaries flatten to dot-separated IDs; duplicate flattened keys and non-string leaves fail. PHP files are executable and must be trusted. Keep catalogue roots deployment-controlled and immutable during reads; path checks do not defend against concurrent malicious filesystem rewrites.

Wrap a loader in LoaderMessageCatalogue to use it with Translator. CompositeMessageLoader merges resources in priority order. MemoizingMessageLoader has a bounded per-instance LRU (including misses); invalidate or clear on catalogue updates. Psr16MessageLoader caches only found resources and uses a source/deployment-specific namespace; invalidation affects a single key, never the whole shared cache. PSR cache exceptions are wrapped in CatalogueException, and false cache writes do not prevent a successful translation.
