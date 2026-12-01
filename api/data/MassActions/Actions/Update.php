<?php

namespace MintHCM\Data\MassActions\Actions;

use MintHCM\Data\MassActions\MassAction;
use MintHCM\Lib\Security\ApiFieldAccessPolicy;
use MintHCM\Lib\Security\RelatedRecordAccess;
use MintHCM\Utils\CustomLoader;

class Update extends MassAction
{
    const ICON = 'mdi-playlist-edit';
    const LABEL = 'LBL_UPDATE';
    protected $array_fields = [];

    public function execute()
    {
        $result = [
            'success' => false,
            'beans_access' => false,
        ];

        if (!$this->hasAccess()) {
            return $result;
        }

        $beans = $this->getBeans();
        $total = count($this->ids);
        $updated = 0;

        chdir('../legacy');

        $result['beans_access'] = true;
        foreach ($beans as $bean) {
            if (!$bean->ACLAccess('edit')) {
                continue;
            }
            $fields = $this->getWritableFields($bean);
            if (empty($fields)) {
                continue;
            }
            foreach ($fields as $field => $value) {
                $bean->$field = $value;
            }
            try {
                $save_result = $bean->save();
                if ($save_result) {
                    $updated++;
                }
            } catch (\Exception $e) {
                $GLOBALS['log']->error('MassUpdate: bean save failed for id=' . $bean->id . ': ' . $e->getMessage());
            }
        }
        chdir('../api');

        $result['success'] = true;
        $result['updated'] = $updated;
        $result['total'] = $total;
        return $result;
    }

    public function hasAccess()
    {
        chdir('../legacy');
        $has_access = \ACLController::checkAccess($this->module_name, 'massupdate', true);
        chdir('../api');
        return $has_access;
    }

    /**
     * Same field rules as the record update endpoint: fields hidden from the API by vardefs flags
     * and undefined keys are never written. Only fields flagged 'massupdate' in vardefs (the ones the
     * list view offers) are accepted — this also keeps 'id' and 'deleted' out, which would otherwise
     * redirect save() to another record. A change of a related-ACL id field (e.g. securitygroup_id)
     * requires edit access to the previous and the new related record.
     *
     * @param object $bean legacy SugarBean from getBeans()
     */
    protected function getWritableFields(object $bean): array
    {
        $policy = CustomLoader::getObject(ApiFieldAccessPolicy::class);
        $result = $policy->filterWritableRecordData($bean->field_defs ?? [], $this->array_fields);
        $mass_updatable = $policy->filterMassUpdatableFields($bean->field_defs ?? [], $result['allowed']);
        $not_mass_updatable = array_keys(array_diff_key($result['allowed'], $mass_updatable));
        $result['allowed'] = $mass_updatable;

        $related_acl_id_fields = $policy->getRelatedAclIdFields($bean->field_defs ?? []);
        $current_values = [];
        foreach (array_keys($related_acl_id_fields) as $id_field) {
            $current_values[$id_field] = $bean->$id_field ?? null;
        }
        $changes = CustomLoader::getObject(RelatedRecordAccess::class)
            ->filterRelatedAclIdChanges($related_acl_id_fields, $result['allowed'], $current_values);

        $rejected = array_merge($result['protected'], $not_mass_updatable, $changes['denied']);
        if (!empty($rejected)) {
            $GLOBALS['log']->security(
                'API mass update of protected fields ignored for ' . $this->module_name . ' record ' . $bean->id
                . ' by user ' . ($GLOBALS['current_user']->id ?? '') . ': ' . implode(', ', $rejected)
            );
        }
        return $changes['allowed'];
    }

    public function setArrayFields($array)
    {
        $this->array_fields = $array;
    }
}
