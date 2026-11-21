<?php

/**
 * @package        plg_content_qlmodule
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Hoochicken\Plugin\Content\Qlmodule\Helper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Finds {qlmodule qlmoduleId="12" someParam="value" /} tags and parses their attributes.
 *
 * - values may contain "}" (e.g. JSON), quotes may be " or &quot; (editors)
 * - "~~" in a value becomes a line break
 * - JSON['a','b'] / JSON{'a':'b'} becomes an array / object (single quotes allowed)
 */
final class TagParser
{
    public const TAG_NAME = 'qlmodule';
    public const ID_ATTRIBUTE = 'qlmoduleId';

    /** one attribute: name="value" or name=&quot;value&quot; */
    private const ATTRIBUTE = '([\w.-]+)\s*=\s*(?:"([^"]*)"|&quot;(.*?)&quot;)';

    public static function hasTags(string $text): bool
    {
        return str_contains($text, '{' . self::TAG_NAME);
    }

    /**
     * Regex matching a complete tag, optionally wrapped alone in a paragraph.
     * Group 1: the attribute string.
     */
    public static function tagPattern(): string
    {
        $attributes = '((?:\s+' . self::ATTRIBUTE . ')*)';
        $tag = '\{' . self::TAG_NAME . $attributes . '\s*/?\}';
        $space = '(?:\s|&nbsp;)*';

        return '~(?:<p>' . $space . $tag . $space . '</p>|' . $tag . ')~s';
    }

    /**
     * Replaces every tag with the result of $render(array $attributes).
     *
     * @param callable(array<string, mixed>): string $render
     */
    public function replace(string $text, callable $render): string
    {
        if (!self::hasTags($text)) {
            return $text;
        }

        return (string) preg_replace_callback(
            self::tagPattern(),
            // group 1 = attributes of a tag inside <p>, group 5 = attributes of a bare tag
            fn(array $match): string => $render($this->parseAttributes(($match[1] ?? '') !== '' ? $match[1] : ($match[5] ?? ''))),
            $text
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function parseAttributes(string $str): array
    {
        preg_match_all('~' . self::ATTRIBUTE . '~s', $str, $matches, PREG_SET_ORDER);

        $attributes = [];
        foreach ($matches as $match) {
            $value = ($match[2] ?? '') !== '' ? $match[2] : html_entity_decode($match[3] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $attributes[$match[1]] = $this->parseValue($value);
        }

        return $attributes;
    }

    public static function getModuleId(array $attributes): int
    {
        $id = $attributes[self::ID_ATTRIBUTE] ?? 0;

        return is_numeric($id) ? (int) $id : 0;
    }

    private function parseValue(string $value): mixed
    {
        if (str_starts_with($value, 'JSON')) {
            $decoded = json_decode(str_replace("'", '"', substr($value, 4)));
            if (null !== $decoded) {
                return $decoded;
            }
        }

        return str_replace('~~', "\n", $value);
    }
}
