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

    /**
     * Every project of the server, for the administration of the modules: the
     * ones the administrator cannot see, or which have to be updated, too.
     *
     * @return list<array{label: string, projects: list<array{id: string, title: string}>}>
     *                                                                                      the projects by repository, with their id (repository/project) and their title,
     *                                                                                      empty when the administrator cannot see the project
     */
    public static function all(): array
    {
        $list = array();
        foreach (\lizmap::getRepositoryList() as $key) {
            $repository = \lizmap::getRepository($key);
            if (!$repository || !is_dir((string) $repository->getPath())) {
                continue;
            }
            $titles = array();
            foreach ($repository->getProjectsMainData() as $project) {
                $titles[$project->getId()] = strip_tags((string) $project->getTitle());
            }
            $projects = array();
            foreach (scandir($repository->getPath()) ?: array() as $file) {
                $name = substr($file, 0, -4);
                if (substr($file, -4) !== '.qgs' || !is_file($repository->getPath().$file.'.cfg') || !ModulesConfig::isProject($key.'/'.$name)) {
                    continue;
                }
                $projects[] = array('id' => $key.'/'.$name, 'title' => $titles[$name] ?? '');
            }
            if ($projects) {
                $list[] = array('label' => (string) $repository->getLabel(), 'projects' => $projects);
            }
        }

        return $list;
    }
}
