<?php

declare(strict_types=1);

namespace Componenta\I18n\Internal;

use Componenta\I18n\CatalogueException;

/** @internal Checks member names only after native JSON syntax validation. */
final class JsonMemberGuard
{
    /**
     * PHP's decoder discards duplicate members before returning the object.
     * Inspect the original validated text without reimplementing JSON grammar
     * or decoding values. Member identity uses the native string decoder.
     *
     * @throws CatalogueException
     */
    public static function assertUnique(string $json): void
    {
        $objects = [];
        $length = strlen($json);
        $cursor = 0;
        while ($cursor < $length) {
            $cursor += strcspn($json, '"{}', $cursor);
            if ($cursor >= $length) {
                break;
            }
            $token = $json[$cursor++];
            if ($token === '{') {
                $objects[] = [];
                continue;
            }
            if ($token === '}') {
                array_pop($objects);
                continue;
            }

            $start = $cursor - 1;
            while (true) {
                $cursor += strcspn($json, '"\\', $cursor);
                if ($json[$cursor] === '"') {
                    ++$cursor;
                    break;
                }
                $cursor += 2;
            }
            $next = $cursor + strspn($json, " \t\r\n", $cursor);
            if (($json[$next] ?? null) !== ':') {
                continue;
            }

            /** @var string $member A validated JSON string literal. */
            $member = json_decode(substr($json, $start, $cursor - $start), true, 2, JSON_THROW_ON_ERROR);
            $object = count($objects) - 1;
            if (isset($objects[$object][$member])) {
                throw new CatalogueException('Duplicate JSON catalogue member: ' . $member);
            }
            $objects[$object][$member] = true;
        }
    }
}
