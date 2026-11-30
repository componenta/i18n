<?php

declare(strict_types=1);

namespace Componenta\I18n;

use Componenta\I18n\Internal\CataloguePath;
use Componenta\I18n\Internal\MessageMap;

final readonly class JsonMessageLoader implements MessageLoaderInterface
{
    private CataloguePath $path;

    public function __construct(string $directory)
    {
        $this->path = new CataloguePath($directory);
    }

    public function load(Locale $locale, string $domain): ?array
    {
        $file = $this->path->resolve($locale, $domain, 'json');
        if ($file === null) {
            return null;
        }
        $contents = @file_get_contents($file);
        if ($contents === false) {
            throw new CatalogueException('Failed to read JSON catalogue.');
        }
        try {
            $data = json_decode($contents, false, 128, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new CatalogueException('Invalid JSON catalogue.', previous: $error);
        }
        if (!$data instanceof \stdClass) {
            throw new CatalogueException('JSON catalogue root must be an object.');
        }
        return MessageMap::flatten(self::map($data));
    }

    /** @return array<array-key, mixed> */
    private static function map(\stdClass $object): array
    {
        $result = [];
        foreach (get_object_vars($object) as $key => $value) {
            if (is_array($value)) {
                throw new CatalogueException('JSON catalogue arrays are not supported; use an object.');
            }
            $result[$key] = $value instanceof \stdClass ? self::map($value) : $value;
        }
        return $result;
    }
}
