<?php

/**
 * @package        plg_content_qlmodule
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Hoochicken\Plugin\Content\Qlmodule\Tests\Unit\Helper;

use Hoochicken\Plugin\Content\Qlmodule\Helper\TagParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TagParser::class)]
final class TagParserTest extends TestCase
{
    /** @var list<array<string, mixed>> attributes passed to the render callback */
    private array $calls = [];

    private function replace(string $text): string
    {
        return (new TagParser())->replace($text, function (array $attributes): string {
            $this->calls[] = $attributes;
            return '<div class="module">' . TagParser::getModuleId($attributes) . '</div>';
        });
    }

    public function testTextWithoutTagIsUnchanged(): void
    {
        $this->assertSame('<p>Lorem {loadposition x}</p>', $this->replace('<p>Lorem {loadposition x}</p>'));
        $this->assertSame([], $this->calls);
    }

    /** @return array<string, array{string, string}> */
    public static function tags(): array
    {
        return [
            'self closing' => ['A {qlmodule qlmoduleId="12" /} B', 'A <div class="module">12</div> B'],
            'without slash' => ['A {qlmodule qlmoduleId="12"} B', 'A <div class="module">12</div> B'],
            'alone in paragraph: no stray <p>' => ['<p>A</p><p>{qlmodule qlmoduleId="12" /}</p><p>B</p>', '<p>A</p><div class="module">12</div><p>B</p>'],
            'paragraph with nbsp' => ['<p>&nbsp;{qlmodule qlmoduleId="12" /}&nbsp;</p>', '<div class="module">12</div>'],
            'inside text of a paragraph' => ['<p>A {qlmodule qlmoduleId="12" /} B</p>', '<p>A <div class="module">12</div> B</p>'],
            'two tags' => ['{qlmodule qlmoduleId="1" /}{qlmodule qlmoduleId="2" /}', '<div class="module">1</div><div class="module">2</div>'],
            'editor encoded quotes' => ['{qlmodule qlmoduleId=&quot;7&quot; /}', '<div class="module">7</div>'],
        ];
    }

    #[DataProvider('tags')]
    public function testReplace(string $input, string $expected): void
    {
        $this->assertSame($expected, $this->replace($input));
    }

    public function testValuesMayContainBraces(): void
    {
        // with the old regex the tag ended at the first "}" inside the JSON value
        $html = $this->replace('{qlmodule qlmoduleId="5" codeParams="{\'numContactId\':\'13\',\'strClass\':\'one_third\'}" /} after');

        $this->assertSame('<div class="module">5</div> after', $html);
        $this->assertSame("{'numContactId':'13','strClass':'one_third'}", $this->calls[0]['codeParams']);
    }

    public function testParseAttributes(): void
    {
        $attributes = (new TagParser())->parseAttributes(' qlmoduleId="12" user="2" text="line1~~line2" list="JSON[\'a\',\'b\']" obj="JSON{\'x\':\'1\'}" broken="JSON[" empty=""');

        $this->assertSame('12', $attributes['qlmoduleId']);
        $this->assertSame('2', $attributes['user']);
        $this->assertSame("line1\nline2", $attributes['text']);
        $this->assertSame(['a', 'b'], $attributes['list']);
        $this->assertEquals((object) ['x' => '1'], $attributes['obj']);
        $this->assertSame('JSON[', $attributes['broken'], 'invalid JSON stays a string');
        $this->assertSame('', $attributes['empty']);
    }

    public function testJsonOnlyAsPrefix(): void
    {
        // the old check used str_contains() and cut 4 chars off any value containing "JSON"
        $this->assertSame('MyJSONField', (new TagParser())->parseAttributes('a="MyJSONField"')['a']);
    }

    /** @return array<string, array{array<string, mixed>, int}> */
    public static function moduleIds(): array
    {
        return [
            'numeric string' => [['qlmoduleId' => '12'], 12],
            'missing' => [[], 0],
            'text' => [['qlmoduleId' => 'abc'], 0],
            'negative' => [['qlmoduleId' => '-3'], -3],
        ];
    }

    #[DataProvider('moduleIds')]
    public function testGetModuleId(array $attributes, int $expected): void
    {
        $this->assertSame($expected, TagParser::getModuleId($attributes));
    }
}
