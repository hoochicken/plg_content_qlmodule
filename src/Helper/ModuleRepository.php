<?php

/**
 * @package        plg_content_qlmodule
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Hoochicken\Plugin\Content\Qlmodule\Helper;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Loads a site module by id with the same visibility rules Joomla applies to module positions:
 * published, publish up/down, enabled module extension, access level, language.
 * The menu assignment is ignored on purpose (that is the point of the plugin).
 */
class ModuleRepository
{
    private DatabaseInterface $db;

    public function __construct(DatabaseInterface $db)
    {
        $this->db = $db;
    }

    /**
     * @param int[]         $viewLevels  authorised view levels of the current user
     * @param string[]|null $languages   allowed languages (e.g. ['de-DE', '*']), null = no language filter
     */
    public function findVisible(int $id, array $viewLevels, string $now, ?array $languages = null): ?object
    {
        if ($id <= 0 || [] === $viewLevels) {
            return null;
        }

        $db = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['m.id', 'm.title', 'm.module', 'm.position', 'm.content', 'm.showtitle', 'm.params']))
            ->from($db->quoteName('#__modules', 'm'))
            ->join(
                'INNER',
                $db->quoteName('#__extensions', 'e'),
                $db->quoteName('e.element') . ' = ' . $db->quoteName('m.module')
                . ' AND ' . $db->quoteName('e.client_id') . ' = ' . $db->quoteName('m.client_id')
            )
            ->where([
                $db->quoteName('m.id') . ' = :id',
                $db->quoteName('m.published') . ' = 1',
                $db->quoteName('m.client_id') . ' = 0',
                $db->quoteName('e.enabled') . ' = 1',
            ])
            ->whereIn($db->quoteName('m.access'), array_map('intval', $viewLevels))
            ->extendWhere('AND', [$db->quoteName('m.publish_up') . ' IS NULL', $db->quoteName('m.publish_up') . ' <= :publishUp'], 'OR')
            ->extendWhere('AND', [$db->quoteName('m.publish_down') . ' IS NULL', $db->quoteName('m.publish_down') . ' >= :publishDown'], 'OR')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':publishUp', $now)
            ->bind(':publishDown', $now);

        if (null !== $languages) {
            $query->whereIn($db->quoteName('m.language'), $languages, ParameterType::STRING);
        }

        $db->setQuery($query);
        $module = $db->loadObject();
        if (!\is_object($module)) {
            return null;
        }

        // the fields ModuleHelper::getModuleList() adds
        $module->name = substr((string) $module->module, 4);
        $module->style = null;
        $module->position = strtolower((string) $module->position);
        $module->menuid = 0;

        return $module;
    }
}
