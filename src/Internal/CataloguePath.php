<?php

declare(strict_types=1);

namespace Componenta\I18n\Internal;

use Componenta\I18n\{CatalogueException, Locale};

/** @internal */
final readonly class CataloguePath
{
    private string $root;

    public function __construct(string $directory)
    {
        if ($directory === '' || str_contains($directory, "\0")) {
            throw new CatalogueException('Catalogue root must be a nonempty filesystem path.');
        }
        $this->root = self::inspect(static function () use ($directory): string {
            // Resolve a fresh root when constructing a loader in a long-lived process.
            clearstatcache(true);
            $root = self::canonicalPath($directory);
            if ($root === false || !self::accessibleDirectory($root)) {
                throw new CatalogueException('Catalogue root must be an accessible existing directory.');
            }
            return rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        });
    }

    public function resolve(Locale $locale, string $domain, string $extension): ?string
    {
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,127}\z/D', $domain) !== 1
            || str_contains($domain, '..')) {
            throw new CatalogueException('Invalid file catalogue domain.');
        }

        // A valid language tag can exceed filesystem component limits. That
        // is a configuration error here, not an absent translation.
        if (strlen($locale->tag) > 255) {
            throw new CatalogueException('Locale tag is too long for a file catalogue.');
        }
        return self::inspect(fn(): ?string => $this->resolveFile($locale, $domain, $extension));
    }

    private function resolveFile(Locale $locale, string $domain, string $extension): ?string
    {
        // A deployment may replace symlinks between calls. PHP's realpath cache
        // also retains intermediate links, so clearing only the final pathname
        // is insufficient. Do not reuse stale canonical paths for containment.
        clearstatcache(true);
        if (!self::accessibleDirectory($this->root)) {
            throw new CatalogueException('Catalogue root is no longer accessible.');
        }

        $directory = $this->root . $locale->tag;
        // Check the parent too: a symlink to an external directory is not a miss.
        $parent = self::canonicalPath($directory);
        if ($parent === false) {
            if (is_link($directory) || file_exists($directory)) {
                throw new CatalogueException('Invalid catalogue locale directory.');
            }
            return null;
        }
        if (!$this->inside($parent) || !self::accessibleDirectory($parent)) {
            throw new CatalogueException('Catalogue locale directory is inaccessible or outside the root.');
        }
        $file = $parent . DIRECTORY_SEPARATOR . $domain . '.' . $extension;
        $resolved = self::canonicalPath($file);
        if ($resolved === false) {
            if (is_link($file) || file_exists($file)) {
                throw new CatalogueException('Invalid catalogue file.');
            }
            return null;
        }
        if (!$this->inside($resolved) || !is_file($resolved) || !is_readable($resolved)) {
            throw new CatalogueException('Catalogue file is inaccessible or outside the root.');
        }
        return $resolved;
    }

    /**
     * Native metadata operations can report access failures as warnings and false.
     * Keep these failures distinct from ordinary absent resources.
     *
     * @template T
     * @param \Closure(): T $operation
     * @return T
     */
    private static function inspect(\Closure $operation): mixed
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new CatalogueException('Cannot inspect catalogue filesystem.', previous: new \ErrorException($message, 0, $severity, $file, $line));
        }, E_WARNING);
        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Windows realpath may resolve only one level of directory links.
     * Resolve each resulting path again until the native result is stable.
     * Do not use a case-insensitive prefix comparison: Windows can also
     * host case-sensitive directories.
     */
    private static function canonicalPath(string $path): string|false
    {
        $resolved = realpath($path);
        if ($resolved === false || PHP_OS_FAMILY !== 'Windows') {
            return $resolved;
        }

        for ($i = 0; $i < 64; ++$i) {
            $resolved = str_replace('/', DIRECTORY_SEPARATOR, $resolved);
            // PHP can cache a partially resolved Windows pathname.
            clearstatcache(true);
            $next = realpath($resolved);
            if ($next === false) {
                throw new CatalogueException('Cannot fully resolve catalogue filesystem path.');
            }
            $next = str_replace('/', DIRECTORY_SEPARATOR, $next);
            if ($next === $resolved) {
                return $next;
            }
            $resolved = $next;
        }

        throw new CatalogueException('Catalogue filesystem path resolution did not converge.');
    }

    private static function accessibleDirectory(string $path): bool
    {
        return is_dir($path) && is_readable($path)
            && (PHP_OS_FAMILY === 'Windows' || is_executable($path));
    }

    private function inside(string $path): bool
    {
        return str_starts_with($path, $this->root);
    }
}
