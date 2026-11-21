<?php

/**
 * @package        plg_content_qlmodule
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Hoochicken\Plugin\Content\Qlmodule\Extension;

use Hoochicken\Plugin\Content\Qlmodule\Helper\ModuleRepository;
use Hoochicken\Plugin\Content\Qlmodule\Helper\TagParser;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Content plugin "qlmodule": {qlmodule qlmoduleId="12" someParam="value" /} renders site module 12
 * inside the text, with someParam overriding the module's own parameter.
 */
final class Qlmodule extends CMSPlugin implements SubscriberInterface, DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    /** a module may contain tags itself; stop before running in circles */
    public const MAX_DEPTH = 5;

    /** module types that are never rendered through the tag */
    public const EXCLUDED_MODULES = ['mod_qlmodule'];

    protected $autoloadLanguage = true;

    /** @var int[] ids of the modules currently being rendered (nesting) */
    private array $stack = [];

    private ?ModuleRepository $repository = null;

    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepare' => 'onContentPrepare',
        ];
    }

    public function setRepository(ModuleRepository $repository): void
    {
        $this->repository = $repository;
    }

    public function onContentPrepare(ContentPrepareEvent $event): void
    {
        $item = $event->getItem();
        if (!isset($item->text) || !\is_string($item->text) || !TagParser::hasTags($item->text)) {
            return;
        }

        $parser = new TagParser();

        // modules must not end up in the search index or the API output
        if ('com_finder.indexer' === $event->getContext() || $this->getApplication()->isClient('api')) {
            $item->text = $parser->replace($item->text, static fn(): string => '');
            return;
        }

        $item->text = $parser->replace($item->text, fn(array $attributes): string => $this->render($attributes));
    }

    /**
     * @param array<string, mixed> $attributes tag attributes; all but qlmoduleId override module params
     */
    public function render(array $attributes): string
    {
        $id = TagParser::getModuleId($attributes);
        if ($id <= 0) {
            $this->notify(\sprintf(Text::_('PLG_CONTENT_QLMODULE_NOTPROPERID'), (string) ($attributes[TagParser::ID_ATTRIBUTE] ?? '')));
            return '';
        }
        if (\in_array($id, $this->stack, true) || \count($this->stack) >= self::MAX_DEPTH) {
            $this->notify(\sprintf(Text::_('PLG_CONTENT_QLMODULE_RECURSION'), $id));
            return '';
        }

        $module = $this->findModule($id);
        if (null === $module || \in_array($module->module, self::EXCLUDED_MODULES, true)) {
            $this->notify(\sprintf(Text::_('PLG_CONTENT_QLMODULE_IDNOTFOUND'), $id));
            return '';
        }

        unset($attributes[TagParser::ID_ATTRIBUTE]);
        $params = new Registry($module->params);
        $params->loadArray($attributes);
        $module->params = $params->toString();

        $this->stack[] = $id;
        try {
            return $this->renderModule($module);
        } finally {
            array_pop($this->stack);
        }
    }

    private function findModule(int $id): ?object
    {
        $app = $this->getApplication();
        $languages = $app->isClient('site') && method_exists($app, 'getLanguageFilter') && $app->getLanguageFilter()
            ? [$app->getLanguage()->getTag(), '*']
            : null;

        return $this->getRepository()->findVisible(
            $id,
            $app->getIdentity()?->getAuthorisedViewLevels() ?? [1],
            gmdate('Y-m-d H:i:s'), // module dates are stored in UTC
            $languages
        );
    }

    private function renderModule(object $module): string
    {
        $document = $this->getApplication()->getDocument();
        if (!$document instanceof HtmlDocument) {
            return '';
        }

        return (string) $document->loadRenderer('module')->render($module, ['style' => 'none']);
    }

    private function getRepository(): ModuleRepository
    {
        return $this->repository ??= new ModuleRepository($this->getDatabase());
    }

    /**
     * Problems with a tag are only shown to users who can manage modules, not to visitors.
     */
    private function notify(string $message): void
    {
        $user = $this->getApplication()->getIdentity();
        if ($user && $user->authorise('core.manage', 'com_modules')) {
            $this->getApplication()->enqueueMessage('qlmodule: ' . $message, 'warning');
        }
    }
}
