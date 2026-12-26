<?php

/**
 * The maps the current user can choose for an optional module.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

use Lizmap\Project\Project;

class ModuleProjects
{
    /**
     * A project, if the current user can see it and if the module is enabled for it.
     *
     * Whether the user can use the module is checked by the pages: the links sent to the
     * authors, and the command line, work without it.
     *
     * @param string $module     a module of ModulesConfig
     * @param string $repository
     * @param string $projectKey
     *
     * @return null|Project
     */
    public static function get($module, $repository, $projectKey)
    {
        if (!(new ModulesConfig())->isEnabledIn($module, $repository, $projectKey)) {
            return null;
        }

        try {
            $project = \lizmap::getProject($repository.'~'.$projectKey);
        } catch (\Exception $e) {
            return null;
        }
        if (!$project || !$project->checkAcl() || $project->needsUpdateError() || $project->getBooleanOption('hideProject')) {
            return null;
        }

        return $project;
    }

    /**
     * The maps the current user can see.
     *
     * @return array<string, string> the title by repository/project
     */
    public static function titles(): array
    {
        $maps = array();
        foreach (\lizmap::getRepositoryList() as $key) {
            if (!\jAcl2::check('lizmap.repositories.view', $key)) {
                continue;
            }
            $repository = \lizmap::getRepository($key);
            foreach ($repository->getProjectsMainData() as $project) {
                if ($project->getAcl() && !$project->getHidden() && !$project->needsUpdateError()) {
                    $maps[$key.'/'.$project->getId()] = $repository->getLabel().' › '
                        .strip_tags((string) $project->getTitle()).' ('.$project->getId().')';
                }
            }
        }

        return $maps;
    }
}
