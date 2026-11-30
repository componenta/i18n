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

Locale accepts well-formed BCP 47 tags (case normalization, not registry validation or alias canonicalization). PHP serialization preserves the normalized tag, and deserialization validates the payload again. This does not make PHP unserialize safe for untrusted data. Fallback uses RFC 4647-style truncation, then explicitly configured defaults. The formatter receives the locale of the message found, not necessarily the requested locale. Missing messages return the complete ID by default; pass StrictMissingTranslationHandler to throw instead.

SimpleMessageFormatter performs a single pass over named/positional placeholders. Missing parameters throw FormattingException. IcuMessageFormatter requires ext-intl and delegates plural, select and formatting rules to native ICU; it never silently changes grammars. Both built-in formatters report argument-conversion exceptions as FormattingException, retaining the original exception as its cause. Output is plain text, not HTML-escaped.

CompositeMessageCatalogue searches each catalogue in priority order per message, not per entire resource.

Development: composer install; composer test; composer analyse. CI runs PHP 8.5 with and without ext-intl on Linux and adds a Windows job with ext-intl. Symbolic-link tests require filesystem support and the corresponding privileges; unavailable operations are reported as skipped. `composer coverage`, `composer mutate`, and `composer bench` measure test coverage, mutation resistance, and performance. The test suite includes deterministic differential matching scenarios and a coarse long-running ICU memory bound. No backward-compatibility guarantee with Bermuda.

## File catalogues

JsonMessageLoader and PhpMessageLoader read locale/domain.json or locale/domain.php under an existing root. Use case-normalized BCP 47 directory names such as en-US. File loaders require a nonempty accessible root and reject locale directory components over 255 bytes. This filesystem restriction does not constrain the Locale value itself. Nested dictionaries flatten to dot-separated IDs, including numeric identifiers. Up to 64 nested map levels below the root are supported; duplicate flattened keys and non-string leaves fail. Repeated JSON object member names are rejected, including names made identical by JSON escapes. Native PHP JSON decoding remains responsible for syntax and value decoding (RFC 8259 §4). PHP files are executable and must be trusted. Keep catalogue roots deployment-controlled and immutable during each read; path checks do not defend against concurrent malicious filesystem rewrites. File loaders refresh PHP's process-local stat and realpath caches before resolving a resource, including intermediate symlinks, so deployment changes between uncached reads are observed. On Windows, path resolution repeats native canonicalization until stable (with at most 64 refinements after the initial native resolution); containment remains case-sensitive and fails closed if paths cannot be resolved consistently. This flushes PHP's filesystem metadata cache, not the PSR-16 cache. Filesystem metadata warnings (for example, an `open_basedir` restriction) become `CatalogueException` with the native warning retained as its cause, rather than being mistaken for a missing resource. The application's error handler is restored after the synchronous inspection. Use a memoizing loader or compiled catalogues for hot paths, and invalidate catalogue caches or change the deployment namespace when resources change.

Wrap a loader in LoaderMessageCatalogue to use it with Translator. CompositeMessageLoader merges resources in priority order. MemoizingMessageLoader has a bounded per-instance LRU (including misses), with a default capacity of 128; invalidate or clear on catalogue updates. In-flight loads can return their previously captured result to their own caller, but cannot repopulate the local cache after an invalidation or supersede the first successful publication of an overlapping group, even after that snapshot is evicted. A failed source call does not prevent another pending call from publishing its successful result. Pending bookkeeping is released when a group finishes or is invalidated. Invalidating one resource affects only that locale/domain pair, including its pending loads; other published or in-flight resources remain independent. Clearing the cache cancels publication by all pending groups. Psr16MessageLoader caches only found resources, with a default TTL of 3600 seconds, and uses a source/deployment-specific namespace; invalidation affects a single key, never the whole shared cache. PSR-16 itself provides no cross-process atomic read/load/write or invalidation guarantee; use a new deployment namespace when replacing resources concurrently. PSR cache exceptions are wrapped in CatalogueException, and false cache writes do not prevent a successful translation. Persistent cache keys use versioned package-specific framing; earlier development-version cache entries are not reused.

## Language negotiation

AcceptLanguageNegotiator accepts an ordered list of supported Locale values and negotiates a single value from a raw Accept-Language header. Malformed ranges are ignored; q=0 excludes a range, and more specific explicit ranges control overlapping matches. Explicit preferences take precedence over inferred fallback; wildcard may select an otherwise unmatched supported language. Explicit ranges use RFC 4647 basic filtering (so `en` can select `en-GB`). An inferred fallback uses exact lookup parents only (so `zh-Hant-TW` cannot silently select `zh-Hans`, and `de-CH` cannot infer `de-DE`). This is a documented hybrid HTTP policy, not the standalone RFC 4647 lookup algorithm. Equal weights preserve header order, then server order (exact first). Matching indexes the best explicitly listed prefix once per supported locale, avoiding a complete scan of supported locales for each preference. No acceptable match returns null; the application decides whether to return its default or an HTTP error. Fields larger than 8192 bytes or containing CR/LF return null.

This is a pure operation: it never reads superglobals, mutates a translator or emits headers. The HTTP integration should pass the resulting locale per request and set Content-Language and Vary when language affects the representation.

References: RFC 5646 (language tags), RFC 4647 (language ranges and lookup), RFC 9110 sections 12.4.2 and 12.5.4 (weights and Accept-Language).

Catalogue snapshots copy scalar entries even when PHP arrays contain explicit references. Cache invalidation is scoped to the requested catalogue; callers should use distinct namespaces for different tenants, sources and deployment revisions.

## ICU patterns

IcuMessageBuilder::select(), ::plural() and ::ordinal() produce strings from explicitly trusted ICU fragments, support nested patterns, and require an other branch. Argument and selector identifiers are restricted to documented ASCII forms; arbitrary ICU patterns can still be supplied directly to IcuMessageFormatter. Exact numeric plural selectors use the native ICU double-precision comparison model. Nonfinite selectors and distinct decimal spellings that map to the same double are rejected; the builder does not provide arbitrary-precision plural matching. The builder does not interpolate untrusted text into ICU syntax. Pass user data as formatting parameters.

IcuMessageFormatter::validate() compiles a pattern without argument values. Formatting delegates plural, ordinal, select, date and number semantics to the installed ICU. Missing argument behavior is native ICU behavior (unlike the strict SimpleMessageFormatter). The bounded compiled-pattern cache defaults to 64 entries; pass zero to disable. The key includes locale, timezone and complete pattern, and active formatters are not shared across reentrant calls. Only scalar/null argument calls participate in caching. Object and other non-scalar arguments are formatted by a fresh native instance because argument conversion may execute user code and change the timezone before ICU uses it. Native ICU may impose additional length and syntax restrictions on locale identifiers; these are reported as formatting failures, including native compilation failures. The formatter does not change global intl error settings and supports both values of the `intl.use_exceptions` option. The deprecated `intl.error_level` setting is not needed. Native ICU controls date/time semantics, including the limitations of nested date formats.

## Deployment compilation

CatalogueCompiler materializes selected locales and domains into a deterministic plain PHP array for ArrayMessageCatalogue. Persist the array using the application's deployment pipeline. The compiler deliberately does not scan directories, write files, or register services. Validate ICU patterns separately with IcuMessageFormatter::validate() before publishing the compiled resource.
