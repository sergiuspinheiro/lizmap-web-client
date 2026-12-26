<?php

use Lizmap\App\ModulesConfig;

/**
 * The groups of users who can be allowed to use a module: the public groups,
 * and the ones already chosen which do not exist any more. Without them,
 * saving the form would open the module to everybody.
 */
class listModuleGroupDatasource implements jIFormsDatasource
{
    protected $formId;

    /** @var array<string, string> */
    protected $data = array();

    public function __construct($id)
    {
        $this->formId = $id;
        foreach (jAcl2DbUserGroup::getGroupList() as $group) {
            if ($group->grouptype != jAcl2DbUserGroup::GROUPTYPE_PRIVATE && $group->id_aclgrp !== '__anonymous') {
                $this->data[$group->id_aclgrp] = $group->name;
            }
        }
        $config = new ModulesConfig();
        foreach (ModulesConfig::MODULES as $module) {
            foreach ($config->allowed($module)['groups'] as $group) {
                $this->data += array($group => jLocale::get('admin~modules.groups.removed', array($group)));
            }
        }
    }

    public function getData($form)
    {
        return $this->data;
    }

    public function getLabel($key)
    {
        return $this->data[$key] ?? '';
    }
}
