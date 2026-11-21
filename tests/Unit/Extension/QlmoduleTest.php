<?php

/**
 * @package        plg_content_qlmodule
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Hoochicken\Plugin\Content\Qlmodule\Tests\Unit\Extension;

use Hoochicken\Plugin\Content\Qlmodule\Extension\Qlmodule;
use Hoochicken\Plugin\Content\Qlmodule\Helper\ModuleRepository;
use Hoochicken\Plugin\Content\Qlmodule\Helper\TagParser;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Document\RendererInterface;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(Qlmodule::class)]
#[UsesClass(TagParser::class)]
final class QlmoduleTest extends TestCase
{
    private CMSApplication&MockObject $app;
    private ModuleRepository&MockObject $repository;
    private User&MockObject $user;

    /** modules passed to the module renderer */
    private array $rendered = [];
    /** messages passed to enqueueMessage() */
    private array $messages = [];
    private string $client = 'site';
    private bool $canManage = false;
    /** module the stubbed renderer returns content for; may contain tags itself */
    private array $moduleContent = [];

    protected function setUp(): void
    {
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('getTag')->willReturn('de-DE');
        Factory::$language = $language;

        $this->user = $this->createMock(User::class);
        $this->user->method('getAuthorisedViewLevels')->willReturn([1, 5]);
        $this->user->method('authorise')->willReturnCallback(fn() => $this->canManage);

        $this->repository = $this->createMock(ModuleRepository::class);

        $this->app = $this->createMock(CMSApplication::class);
        $this->app->method('getIdentity')->willReturn($this->user);
        $this->app->method('getLanguage')->willReturn($language);
        $this->app->method('isClient')->willReturnCallback(fn(string $client) => $client === $this->client);
        $this->app->method('enqueueMessage')->willReturnCallback(function (string $msg) {
            $this->messages[] = $msg;
        });
    }

    private function plugin(): Qlmodule
    {
        $plugin = new Qlmodule(['name' => 'qlmodule', 'type' => 'content', 'params' => new Registry()]);
        $plugin->setApplication($this->app);
        $plugin->setRepository($this->repository);

        $renderer = $this->createStub(RendererInterface::class);
        $renderer->method('render')->willReturnCallback(function ($module) use ($plugin) {
            $this->rendered[] = clone $module;
            $content = $this->moduleContent[$module->id] ?? 'content ' . $module->id;
            // a module whose content contains tags again (e.g. mod_custom with "prepare content")
            $item = (object) ['text' => $content];
            $plugin->onContentPrepare($this->event($item));
            return '<div class="mod">' . $item->text . '</div>';
        });
        $document = $this->createStub(HtmlDocument::class);
        $document->method('loadRenderer')->willReturn($renderer);
        $this->app->method('getDocument')->willReturn($document);

        return $plugin;
    }

    private function event(object $item, string $context = 'com_content.article'): ContentPrepareEvent
    {
        return new ContentPrepareEvent('onContentPrepare', ['context' => $context, 'subject' => $item, 'params' => new Registry(), 'page' => 0]);
    }

    private function prepare(string $text, string $context = 'com_content.article'): string
    {
        $item = (object) ['text' => $text];
        $this->plugin()->onContentPrepare($this->event($item, $context));

        return $item->text;
    }

    private static function module(int $id, string $type = 'mod_custom', array $params = []): object
    {
        return (object) ['id' => $id, 'module' => $type, 'title' => 'M' . $id, 'params' => json_encode($params), 'name' => substr($type, 4)];
    }

    public function testSubscribesToContentPrepare(): void
    {
        $this->assertSame(['onContentPrepare' => 'onContentPrepare'], Qlmodule::getSubscribedEvents());
    }

    public function testRendersModuleWithOverriddenParams(): void
    {
        $this->repository->expects($this->once())->method('findVisible')
            ->with(12, [1, 5], $this->isType('string'), null)
            ->willReturn(self::module(12, 'mod_qlcontact', ['display_type' => 'category', 'category' => '3']));

        $text = $this->prepare('<p>{qlmodule qlmoduleId="12" category="7" /}</p>');

        $this->assertSame('<div class="mod">content 12</div>', $text);
        $params = json_decode($this->rendered[0]->params, true);
        $this->assertSame(['display_type' => 'category', 'category' => '7'], $params, 'qlmoduleId itself is not a module param');
    }

    public function testInvisibleModuleRendersNothingAndVisitorsGetNoMessage(): void
    {
        $this->repository->method('findVisible')->willReturn(null);

        $this->assertSame('A  B', $this->prepare('A {qlmodule qlmoduleId="99" /} B'));
        $this->assertSame([], $this->messages);
    }

    public function testManagersGetAMessage(): void
    {
        $this->canManage = true;
        $this->repository->method('findVisible')->willReturn(null);

        $this->prepare('{qlmodule qlmoduleId="99" /}{qlmodule qlmoduleId="abc" /}');

        $this->assertCount(2, $this->messages);
        $this->assertStringContainsString('PLG_CONTENT_QLMODULE_IDNOTFOUND', $this->messages[0]);
        $this->assertStringContainsString('PLG_CONTENT_QLMODULE_NOTPROPERID', $this->messages[1]);
    }

    public function testInvalidIdDoesNotQueryTheDatabase(): void
    {
        $this->repository->expects($this->never())->method('findVisible');

        $this->assertSame('', $this->prepare('{qlmodule qlmoduleId="abc" /}'));
    }

    public function testExcludedModuleType(): void
    {
        $this->repository->method('findVisible')->willReturn(self::module(3, 'mod_qlmodule'));

        $this->assertSame('', $this->prepare('{qlmodule qlmoduleId="3" /}'));
        $this->assertSame([], $this->rendered);
    }

    public function testModuleLoadingItselfStops(): void
    {
        $this->canManage = true;
        $this->repository->method('findVisible')->willReturnCallback(fn(int $id) => self::module($id));
        $this->moduleContent = [1 => 'one {qlmodule qlmoduleId="2" /}', 2 => 'two {qlmodule qlmoduleId="1" /}'];

        $text = $this->prepare('{qlmodule qlmoduleId="1" /}');

        $this->assertSame('<div class="mod">one <div class="mod">two </div></div>', $text);
        $this->assertCount(2, $this->rendered);
        $this->assertStringContainsString('PLG_CONTENT_QLMODULE_RECURSION', $this->messages[0]);
    }

    public function testSameModuleTwiceSideBySideIsFine(): void
    {
        $this->repository->method('findVisible')->willReturnCallback(fn(int $id) => self::module($id));

        $this->assertSame('<div class="mod">content 4</div><div class="mod">content 4</div>', $this->prepare('{qlmodule qlmoduleId="4" /}{qlmodule qlmoduleId="4" /}'));
    }

    public function testIndexerAndApiGetTagsRemoved(): void
    {
        $this->repository->expects($this->never())->method('findVisible');

        $this->assertSame('A  B', $this->prepare('A {qlmodule qlmoduleId="4" /} B', 'com_finder.indexer'));
        $this->client = 'api';
        $this->assertSame('A  B', $this->prepare('A {qlmodule qlmoduleId="4" /} B'));
    }

    public function testItemWithoutTextOrTagsIsIgnored(): void
    {
        $this->repository->expects($this->never())->method('findVisible');

        $this->assertSame('<p>plain</p>', $this->prepare('<p>plain</p>'));
        $item = (object) ['title' => 'x'];
        $this->plugin()->onContentPrepare($this->event($item));
        $this->assertObjectNotHasProperty('text', $item);
    }
}
