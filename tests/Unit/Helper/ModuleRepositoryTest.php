<?php

/**
 * @package        plg_content_qlmodule
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Hoochicken\Plugin\Content\Qlmodule\Tests\Unit\Helper;

use Hoochicken\Plugin\Content\Qlmodule\Helper\ModuleRepository;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Mysqli\MysqliQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModuleRepository::class)]
final class ModuleRepositoryTest extends TestCase
{
    private ?MysqliQuery $query = null;

    private function repository(mixed $row): ModuleRepository
    {
        $db = $this->createStub(DatabaseInterface::class);
        $db->method('quoteName')->willReturnCallback(fn($name) => \is_array($name)
            ? array_map(fn($n) => "`$n`", $name)
            : "`$name`");
        $db->method('getQuery')->willReturnCallback(fn() => $this->query = new MysqliQuery());
        $db->method('setQuery')->willReturnSelf();
        $db->method('loadObject')->willReturn($row);

        return new ModuleRepository($db);
    }

    private function sql(): string
    {
        return preg_replace('/\s+/', ' ', (string) $this->query);
    }

    public function testFindVisibleAppliesJoomlaVisibilityRules(): void
    {
        $module = $this->repository((object) [
            'id' => 12, 'title' => 'T', 'module' => 'mod_custom', 'position' => 'Sidebar', 'content' => 'x', 'showtitle' => 1, 'params' => '{}',
        ])->findVisible(12, [1, 5], '2026-11-21 10:00:00', ['de-DE', '*']);

        $sql = $this->sql();
        $this->assertStringContainsString('`m.id` = :id', $sql);
        $this->assertStringContainsString('`m.published` = 1', $sql);
        $this->assertStringContainsString('`m.client_id` = 0', $sql, 'administrator modules must not be rendered on the site');
        $this->assertStringContainsString('`e.enabled` = 1', $sql);
        $this->assertStringContainsString('`m.access` IN (', $sql);
        $this->assertStringContainsString('`m.publish_up` IS NULL OR `m.publish_up` <= :publishUp', $sql);
        $this->assertStringContainsString('`m.publish_down` IS NULL OR `m.publish_down` >= :publishDown', $sql);
        $this->assertStringContainsString('`m.language` IN (', $sql);
        $this->assertStringNotContainsString('menuid', $sql, 'menu assignment is ignored on purpose');

        $bound = array_map(fn($b) => $b->value, $this->query->getBounded());
        $this->assertSame(12, $bound[':id']);
        $this->assertSame('2026-11-21 10:00:00', $bound[':publishUp']);
        $this->assertSame([1, 5, 'de-DE', '*'], array_values(array_filter($bound, fn($k) => str_starts_with($k, ':preparedArray'), ARRAY_FILTER_USE_KEY)));

        $this->assertSame('custom', $module->name);
        $this->assertSame('sidebar', $module->position);
        $this->assertNull($module->style);
    }

    public function testNoLanguageFilterWithoutMultilanguage(): void
    {
        $this->repository((object) ['module' => 'mod_custom', 'position' => ''])->findVisible(12, [1], '2026-11-21 10:00:00');

        $this->assertStringNotContainsString('language', $this->sql());
    }

    public function testNotFoundReturnsNull(): void
    {
        // the old code had return type stdClass here and died with a TypeError
        $this->assertNull($this->repository(null)->findVisible(12, [1], 'now'));
    }

    public function testInvalidInputRunsNoQuery(): void
    {
        $repository = $this->repository((object) ['module' => 'mod_custom', 'position' => '']);
        $this->assertNull($repository->findVisible(0, [1], 'now'));
        $this->assertNull($repository->findVisible(5, [], 'now'));
        $this->assertNull($this->query);
    }
}
