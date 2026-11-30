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
        // Resolve a fresh root when constructing a loader in a long-lived process.
        clearstatcache(true);
        $root = realpath($directory);
        if ($root === false || !self::accessibleDirectory($root)) {
            throw new CatalogueException('Catalogue root must be an accessible existing directory.');
        }
        $this->root = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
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
        // A deployment may replace symlinks between calls. PHP's realpath cache
        // also retains intermediate links, so clearing only the final pathname
        // is insufficient. Do not reuse stale canonical paths for containment.
        clearstatcache(true);
        if (!self::accessibleDirectory($this->root)) {
            throw new CatalogueException('Catalogue root is no longer accessible.');
        }

        $directory = $this->root . $locale->tag;
        $file = $directory . DIRECTORY_SEPARATOR . $domain . '.' . $extension;
        // Check the parent too: a symlink to an external directory is not a miss.
        $parent = realpath($directory);
        if ($parent === false) {
            if (is_link($directory) || file_exists($directory)) {
                throw new CatalogueException('Invalid catalogue locale directory.');
            }
            return null;
        }
        if (!$this->inside($parent) || !self::accessibleDirectory($parent)) {
            throw new CatalogueException('Catalogue locale directory is inaccessible or outside the root.');
        }
        $resolved = realpath($file);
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
