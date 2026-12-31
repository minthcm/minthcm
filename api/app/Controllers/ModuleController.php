<?php

/**
 *
 * SugarCRM Community Edition is a customer relationship management program developed by
 * SugarCRM, Inc. Copyright (C) 2004-2013 SugarCRM Inc.
 *
 * SuiteCRM is an extension to SugarCRM Community Edition developed by SalesAgility Ltd.
 * Copyright (C) 2011 - 2018 SalesAgility Ltd.
 *
 * MintHCM is a Human Capital Management software based on SuiteCRM developed by MintHCM, 
 * Copyright (C) 2018-2024 MintHCM
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SUGARCRM, SUGARCRM DISCLAIMS THE WARRANTY
 * OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License along with
 * this program; if not, see http://www.gnu.org/licenses or write to the Free
 * Software Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA
 * 02110-1301 USA.
 *
 * You can contact SugarCRM, Inc. headquarters at 10050 North Wolfe Road,
 * SW2-130, Cupertino, CA 95014, USA. or at email address contact@sugarcrm.com.
 *
 * The interactive user interfaces in modified source and object code versions
 * of this program must display Appropriate Legal Notices, as required under
 * Section 5 of the GNU Affero General Public License version 3.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License version 3,
 * these Appropriate Legal Notices must retain the display of the "Powered by SugarCRM" 
 * logo and "Supercharged by SuiteCRM" logo and "Reinvented by MintHCM" logo. 
 * If the display of the logos is not reasonably feasible for technical reasons, the 
 * Appropriate Legal Notices must display the words "Powered by SugarCRM" and 
 * "Supercharged by SuiteCRM" and "Reinvented by MintHCM".
 */

namespace MintHCM\Api\Controllers;

use BeanFactory as LegacyBeanFactory;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use MintHCM\Data\BeanFactory as MintBeanFactory;
use MintHCM\Data\ORM\Doctrine\MintEntity\MintEntity;
use MintHCM\Data\ORM\Doctrine\MintRepository\MintEntityRepository;
use MintHCM\Lib\DuplicateDetection\Service\DuplicateDetectionService;
use MintHCM\Lib\MintLogic\MintLogic;
use MintHCM\Lib\Security\ApiFieldAccessPolicy;
use MintHCM\Lib\Security\RelatedRecordAccess;
use MintHCM\Utils\CustomLoader;
use MintHCM\Utils\CyclicRecordsSaver;
use MintHCM\Utils\LegacyConnector;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response;
use Slim\Routing\RouteContext;

class ModuleController
{
    protected EntityManagerInterface $entity_manager;
    protected DuplicateDetectionService $duplicate_detection_service;
    protected ?ApiFieldAccessPolicy $field_access_policy = null;
    protected ?RelatedRecordAccess $related_record_access = null;

    public function __construct(EntityManagerInterface $entityManager, DuplicateDetectionService $duplicate_detection_service)
    {
        $this->entity_manager = $entityManager;
        $this->duplicate_detection_service = $duplicate_detection_service;

        global $app_list_strings;
        if (!$app_list_strings) {
            $app_list_strings = return_app_list_strings_language(get_current_language());
        }
    }

    public function detail(Request $request, Response $response, array $args): Response
    {
        $response = $response->withHeader('Content-type', 'application/json');
        $data = ['message' => 'detail'];
        $response->getBody()->write(json_encode($data));
        return $response;
    }

    function list(Request $request, Response $response, array $args): Response
    {
        $response = $response->withHeader('Content-type', 'application/json');
        $data = ['message' => 'list'];
        $response->getBody()->write(json_encode($data));
        return $response;
    }

    public function create(Request $request, Response $response, array $args): Response
    {
        $response = $response->withHeader('Content-type', 'application/json');
        $module = $this->getModuleFromRoute($request);
        $links = $request->getAttribute("links") ?? [];
        $record_data = $request->getAttribute("record_data") ?: [];

        /** @var MintEntityRepository */
        $repository = $this->entity_manager->getRepository($module);

        /** @var MintEntity */
        $entity = $repository->getNewEntity();
        if (empty($entity)) {
            return $response->withStatus(404);
        }
        if (!$entity->hasAccess('edit')) {
            return $response->withStatus(403);
        }

        $record_data = $this->filterWritableRecordData($entity, $record_data);
        $class_metadata = $this->entity_manager->getClassMetadata(get_class($entity));
        foreach ($record_data as $field_name => $value) {
            if ($value === null) {
                continue;
            }
            if ($class_metadata->hasAssociation($field_name)) {
                continue;
            }
            $entity->$field_name = $value;
        }

        $duplicate_response = $this->checkForDuplicates($request, $module, $record_data, $response);
        if ($duplicate_response !== null) {
            return $duplicate_response;
        }

        $this->entity_manager->persist($entity);

        $repository->save($entity, false);
        $this->handleRelateFieldsFromRecordData($entity, $record_data);
        $this->handleLinks($entity, $links);

        $has_repeat = !empty($record_data['repeat_type']) && '' != $record_data['repeat_type'];

        $this->entity_manager->flush();

        if (empty($entity) || !$entity->getId()) {
            return $response->withStatus(500);
        }

        $response_data = $this->mergeRecordData($entity);
        if ($has_repeat) {
            $response_data['pending_cyclic_records'] = true;
        }

        $response = $response->withStatus(201);
        $response->getBody()->write(json_encode($response_data));
        return $response;
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $response = $response->withHeader('Content-type', 'application/json');
        $module = $this->getModuleFromRoute($request);

        $record_id = $request->getAttribute("id");
        $record_data = $request->getAttribute("record_data") ?: [];
        $files = $request->getAttribute("files") ?? [];
        $links = $request->getAttribute("links") ?? [];

        /** @var MintEntityRepository */
        $entity_repository = $this->entity_manager->getRepository($module);

        /** @var MintEntity */
        $entity = !empty($record_id) ? $entity_repository->find($record_id) : $entity_repository->getNewEntity();

        if (empty($entity) || ($entity->getId() !== $record_id)) {
            return $response->withStatus(404);
        }

        if (!$entity->hasAccess('edit')) {
            return $response->withStatus(403);
        }

        $record_data = $this->filterWritableRecordData($entity, $record_data);
        $class_metadata = $this->entity_manager->getClassMetadata(get_class($entity));
        foreach ($record_data as $field_name => $value) {
            if ($value === null) {
                continue;
            }
            if ($class_metadata->hasAssociation($field_name)) {
                continue;
            }
            $entity->$field_name = empty($value) ? null : $value;
        }

        $validationResult = (new MintLogic($entity->getMintBean()))->validateBean();
        if (!$validationResult['isValid']) {
            $response = $response->withStatus(422);
            $response->getBody()->write(json_encode($validationResult));
            return $response;
        }

        $duplicate_response = $this->checkForDuplicates($request, $module, $record_data, $response);
        if ($duplicate_response !== null) {
            return $duplicate_response;
        }

        $this->entity_manager->persist($entity);

        $this->handleFiles($entity, $files);
        $entity_repository->save($entity, false);
        $this->handleRelateFieldsFromRecordData($entity, $record_data);
        $this->handleLinks($entity, $links);

        $has_repeat = !empty($record_data['repeat_type']) && '' != $record_data['repeat_type'];

        $this->entity_manager->flush();

        if (!empty($record_id) && $entity->getId() !== $record_id) {
            return $response->withStatus(500);
        }

        $response_data = $this->mergeRecordData($entity);
        if ($has_repeat) {
            $response_data['pending_cyclic_records'] = true;
        }

        $response = $response->withStatus(200);
        $response->getBody()->write(json_encode($response_data));
        return $response;
    }

    public function getRecord(Request $request, Response $response, array $args): Response
    {
        $response = $response->withHeader('Content-type', 'application/json');
        $module = $this->getModuleFromRoute($request);
        $record_id = $request->getAttribute("id");
        $policy = $this->getFieldAccessPolicy();

        /** @var MintEntityRepository */
        $entity_repository = $this->entity_manager->getRepository($module);

        /** @var MintEntity */
        $entity = !empty($record_id) ? $entity_repository->find($record_id) : $entity_repository->getNewEntity();
        if (!$entity || $entity->getId() !== $record_id) {
            return $response->withStatus(404);
        }
        if (!$entity->hasAccess('view')) {
            return $response->withStatus(403);
        }
        $links = $request->getAttribute("links");
        $relation_list = [];
        $parent_bean = !empty($links) ? MintBeanFactory::getBean($module, $record_id) : null;
        foreach($links as $link){
            if($parent_bean->load_relationship($link)){
                $related_beans = $parent_bean->$link->getBeans();
                foreach($related_beans as $record){
                    if (!$record->ACLAccess('view')) {
                        continue;
                    }
                    $record->fill_in_additional_detail_fields();
                    $relation_list[$link][$record->id] = [
                        'id' => $record->id,
                        'module' => $record->module_name,
                        'attributes' => $policy->filterReadableAttributes($record->field_defs, $record->toArray(), $policy->isCurrentUserAdmin()),
                        'acl_access' => [
                            'edit' => $record->ACLAccess('edit'),
                            'delete' => $record->ACLAccess('delete'),
                            'view' => true,
                        ],
                    ];
                }
            }
        }

        $record_data = !empty($entity) && $entity->id === $record_id ? $this->mergeRecordData($entity, $relation_list) : null;
        $bean = MintBeanFactory::getBean($module, $record_id);
        $class_metadata = $this->entity_manager->getClassMetadata(get_class($entity));
        foreach ($bean->field_defs as $field => $defs) {
            if (!$policy->isFieldReadable($defs, $policy->isCurrentUserAdmin())) {
                continue;
            }
            // Fields mapped as Doctrine associations (ManyToOne/JoinColumn without a separate @Column)
            // are not serialized as scalars by getSerialized() — fetch them from the legacy bean instead.
            // Non-db, non-link fields (e.g. relate/computed) are absent from the entity entirely.
            // Only scalar associations (ManyToOne/OneToOne) are included — Collection types (ManyToMany/OneToMany)
            // must not be fetched from the legacy bean as null, as they cannot be safely written back during update.
            $isScalarAssociation = $class_metadata->hasAssociation($field)
                && in_array($class_metadata->getAssociationMapping($field)['type'], [
                    \Doctrine\ORM\Mapping\ClassMetadata::MANY_TO_ONE,
                    \Doctrine\ORM\Mapping\ClassMetadata::ONE_TO_ONE,
                ]);
            if (
                $isScalarAssociation
                || (
                    ($defs['source'] ?? '') === 'non-db'
                    && ($defs['type'] ?? '') !== 'link'
                    && ($defs['name'] ?? '') !== 'email1'
                )
            ) {
                $record_data['attributes'][$field] = $bean->$field;
            }
        }
        $response->getBody()->write(json_encode($record_data));
        return $response;
    }

    public function getRecordLogic(Request $request, Response $response, array $args): Response
    {
        $module = $this->getModuleFromRoute($request);
        $record_id = $request->getAttribute("id");
        $attributes = $request->getAttribute("attributes");
        $triggerFields = $request->getAttribute("triggerFields");

        /** @var MintEntityRepository */
        $repository = $this->entity_manager->getRepository($module);

        /** @var MintEntity */
        $entity = !empty($record_id) ? $repository->find($record_id) : $repository->getNewEntity();

        if (empty($entity)) {
            return $response->withStatus(404);
        }

        $required_access = !empty($record_id) ? 'view' : 'edit';
        if (!$entity->hasAccess($required_access)) {
            return $response->withStatus(403);
        }

        $mint_bean = $entity->getMintBean();
        foreach ($attributes as $field => $value) {
            if (isset($mint_bean->field_defs[$field]) && ($mint_bean->field_defs[$field]['type'] ?? '') !== 'link') {
                $mint_bean->{$field} = $value;
            }
        }
        $result = !empty($triggerFields)
            ? (new MintLogic($mint_bean))->getChanged($triggerFields)
            : (new MintLogic($mint_bean))->getInitial();
        $response->getBody()->write(json_encode($result));
        return $response;
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        $module = $this->getModuleFromRoute($request);
        $id = $request->getAttribute('id');

        /** @var MintEntityRepository */
        $repository = $this->entity_manager->getRepository($module);

        /** @var MintEntity */
        $entity = $repository->find($id);
        if (empty($entity) || $entity->getId() !== $id) {
            return $response->withStatus(404);
        }
        if (!$entity->hasAccess('delete')) {
            return $response->withStatus(403);
        }

        if (!$repository->delete($entity, true)) {
            $response = $response->withStatus(500);
            return $response;
        }

        $response = $response->withStatus(200);
        return $response;
    }

    public function subpanelRecords(Request $request, Response $response, array $args): Response
    {
        //TODO add relationship management in Entity to get subpanel list with acls
        $module = $this->getModuleFromRoute($request);
        $id = $request->getAttribute('id');
        $policy = $this->getFieldAccessPolicy();
        chdir('../legacy/');
        $focus = LegacyBeanFactory::getBean($module, $id);
        if (empty($focus->id)) {
            $response = $response->withStatus(404);
            return $response;
        }
        if (!$focus->ACLAccess('view')) {
            return $response->withStatus(403);
        }
        $related_name = $request->getAttribute('relation_name');
        $page = $request->getQueryParams()['page'] ?? 0;
        $records_per_page = $request->getQueryParams()['paginate_by'] ?? -1;
        $_REQUEST['sort_order'] = !empty($request->getAttribute('sortOrder')) ? $request->getAttribute('sortOrder') : 'asc';
        $_REQUEST['subpanel_sort_by'] = !empty($request->getAttribute('sortBy')) ? $request->getAttribute('sortBy') : 'id';
        require_once 'include/SubPanel/SubPanelDefinitions.php';
        $spd = new \SubPanelDefinitions($focus, $module);
        if (isset($spd->layout_defs['subpanel_setup'][$related_name])) {

            $target_module = $spd->layout_defs['subpanel_setup'][$related_name]['module'];
            $target_bean = LegacyBeanFactory::getBean($target_module);
            if (!$target_bean || !$target_bean->ACLAccess('list')) {
                return $response->withStatus(403);
            }

            require_once 'include/ListView/ListViewSubPanel.php';
            $list_view = new \ListViewSubPanel();
            $subpanel_def = $spd->load_subpanel($related_name);
            $data = $list_view->process_dynamic_listview($module, $focus, $subpanel_def, true, $page, $records_per_page);
            $list = $data['list'];
            chdir('../api/');
            $response = $response->withStatus(200);
            $return_list = [];
            foreach ($list as $record_id => $record) {
                $record->fill_in_additional_detail_fields();
                $return_list[$record_id] = [
                    'id' => $record->id,
                    'module' => $record->module_name,
                    'attributes' => $policy->filterReadableAttributes($record->field_defs, $record->toArray(), $policy->isCurrentUserAdmin()),
                    'acl_access' => [
                        'edit' => $record->ACLAccess('edit'),
                        'delete' => $record->ACLAccess('delete'),
                        'view' => $record->ACLAccess('view'),
                    ],
                ];
            }
            $return_list['total'] = $data['row_count'];
            $return_list['page'] = (int) $page;
            $response->getBody()->write(json_encode($return_list));
            return $response;
        }
        chdir('../api/');
        $response = $response->withStatus(404);
        return $response;
    }

    public function link(Request $request, Response $response, array $args): Response
    {
        //TODO add relationship management in Entity
        $module = $this->getModuleFromRoute($request);
        $id = $request->getAttribute('id');
        $link_name = $request->getAttribute('link_name');

        chdir('../legacy/');
        $focus = LegacyBeanFactory::getBean($module, $id);
        if (empty($focus->id)) {
            $response = $response->withStatus(404);
            return $response;
        }
        if (!$focus->ACLAccess('edit')) {
            $response = $response->withStatus(403);
            return $response;
        }
        $ids = $request->getAttribute('ids');

        if (!$focus->load_relationship($link_name) || empty($ids)) {
            $response = $response->withStatus(400);
            return $response;
        }
        if (!empty($this->getDeniedRelatedIds($focus, $link_name, (array) $ids))) {
            chdir('../api/');
            return $response->withStatus(403);
        }
        $errors = [];
        foreach ($ids as $related_id) {
            $result = $focus->$link_name->add($related_id);
            if (!$result) {
                $errors[] = 'Failed to link ' . $related_id . ' to ' . $focus->id . ' via ' . $link_name;
            }
        }

        chdir('../api/');

        if (!empty($errors)) {
            $response = $response->withStatus(400);
            $response->getBody()->write(json_encode(['errors' => $errors]));
            return $response;
        }

        $response = $response->withStatus(200);
        return $response;
    }

    public function unlink(Request $request, Response $response, array $args): Response
    {
        $module = $this->getModuleFromRoute($request);
        $id = $request->getAttribute('id');
        $link_name = $request->getAttribute('link_name');

        chdir('../legacy/');
        $focus = LegacyBeanFactory::getBean($module, $id);
        if (empty($focus->id)) {
            $response = $response->withStatus(404);
            return $response;
        }
        if (!$focus->ACLAccess('edit')) {
            $response = $response->withStatus(403);
            return $response;
        }
        $ids = $request->getAttribute('ids');

        if (!$focus->load_relationship($link_name) || empty($ids)) {
            $response = $response->withStatus(400);
            return $response;
        }
        if (!empty($this->getDeniedRelatedIds($focus, $link_name, (array) $ids))) {
            chdir('../api/');
            return $response->withStatus(403);
        }
        $errors = [];
        foreach ($ids as $related_id) {
            $result = $focus->$link_name->delete($id, $related_id);
            if (!$result) {
                $errors[] = 'Failed to unlink ' . $related_id . ' from ' . $focus->id . ' via ' . $link_name;
            }
        }

        chdir('../api/');

        if (!empty($errors)) {
            $response = $response->withStatus(400);
            $response->getBody()->write(json_encode(['errors' => $errors]));
            return $response;
        }

        $response = $response->withStatus(200);
        return $response;
    }

    protected function getFieldAccessPolicy(): ApiFieldAccessPolicy
    {
        return $this->field_access_policy ??= CustomLoader::getObject(ApiFieldAccessPolicy::class);
    }

    protected function getRelatedRecordAccess(): RelatedRecordAccess
    {
        return $this->related_record_access ??= CustomLoader::getObject(RelatedRecordAccess::class);
    }

    /**
     * Drops record_data keys the API must not write: fields hidden by vardefs flags
     * ('sensitive' / 'api-visible' => false, e.g. Users.is_admin), keys without a field
     * definition and changes of related-ACL id fields (e.g. securitygroup_id) the user may not make.
     * Dropped silently — the frontend sends back every attribute it received.
     */
    protected function filterWritableRecordData(MintEntity $entity, array $record_data): array
    {
        $field_defs = $entity->getMintBean(false)->field_defs ?? [];
        $policy = $this->getFieldAccessPolicy();
        $result = $policy->filterWritableRecordData($field_defs, $record_data);

        $related_acl_id_fields = $policy->getRelatedAclIdFields($field_defs);
        $current_values = [];
        foreach (array_keys($related_acl_id_fields) as $id_field) {
            $current_values[$id_field] = $entity->$id_field;
        }
        $changes = $this->getRelatedRecordAccess()->filterRelatedAclIdChanges($related_acl_id_fields, $result['allowed'], $current_values);

        $context = $entity->getModuleName() . ' record ' . ($entity->getId() ?: '(new)')
            . ' by user ' . ($GLOBALS['current_user']->id ?? '');
        // Administrators read permission fields and the frontend sends them back unchanged on every
        // save — only an attempt to change a value is a security event.
        $changed_protected = array_filter(
            $result['protected'],
            fn(string $field_name): bool => $this->normalizeForComparison($record_data[$field_name] ?? null)
                !== $this->normalizeForComparison($entity->$field_name ?? null)
        );
        $protected = array_merge($changed_protected, $changes['denied']);
        if (!empty($protected)) {
            $GLOBALS['log']->security('API write of protected fields ignored for ' . $context . ': ' . implode(', ', $protected));
        }
        $unchanged_protected = array_diff($result['protected'], $changed_protected);
        if (!empty($unchanged_protected)) {
            $GLOBALS['log']->debug('API write of unchanged protected fields ignored for ' . $context . ': ' . implode(', ', $unchanged_protected));
        }
        if (!empty($result['unknown'])) {
            $GLOBALS['log']->debug('API write of undefined fields ignored for ' . $context . ': ' . implode(', ', $result['unknown']));
        }

        return $changes['allowed'];
    }

    /**
     * Compares a sent value with the stored one regardless of representation (true / 1 / '1').
     */
    protected function normalizeForComparison($value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        return is_scalar($value) ? (string) $value : (null === $value ? '' : json_encode($value));
    }

    /**
     * For links flagged 'api-related-acl' in vardefs (e.g. Users.aclroles, Employees.SecurityGroups),
     * edit access to the record being changed is not enough — the user must also be able to edit
     * the related record, the same rule legacy applies when the change is made from the other side.
     * Returns the related ids the current user may not link / unlink. The relationship must be loaded.
     */
    protected function getDeniedRelatedIds($bean, string $link_name, array $related_ids): array
    {
        if (!$this->getFieldAccessPolicy()->requiresRelatedAcl($bean->field_defs[$link_name] ?? [])) {
            return [];
        }

        $denied_ids = $this->getRelatedRecordAccess()->getDeniedIds($bean->$link_name->getRelatedModuleName(), $related_ids);

        if (!empty($denied_ids)) {
            $GLOBALS['log']->security(
                "API change of relationship {$link_name} denied for {$bean->module_name} record {$bean->id}"
                . ' by user ' . ($GLOBALS['current_user']->id ?? '') . ': ' . implode(', ', $denied_ids)
            );
        }

        return $denied_ids;
    }

    protected function getModuleFromRoute(Request $request): ?string
    {
        $routeContext = RouteContext::fromRequest($request);
        $route = $routeContext->getRoute();
        return $route->getArguments()['module'] ?? null;
    }

    protected function mergeRecordData(MintEntity $entity, $related_records = []): array
    {
        return [
            'id' => $entity->getId(),
            'module' => $entity->getModuleName(),
            'attributes' => $entity->getSerialized(),
            'acl_access' => [
                'edit' => $entity->hasAccess('edit'),
                'delete' => $entity->hasAccess('delete'),
                'view' => $entity->hasAccess('view'),
                'admin' => $entity->hasAccess('admin'),
            ],
            'logic' => (new MintLogic($entity->getMintBean()))->getInitial(),
            'related_records' => $related_records
        ];
    }
    protected function handleFiles(MintEntity $mint_entity, array | null $files = []): void
    {
        if (empty($files)) {
            return;
        }

        global $sugar_config;

        $bean = $mint_entity->getMintBean();
        if (empty($bean->id)) {
            return;
        }

        $upload_dir = $sugar_config['upload_dir'] ?? 'upload/';
        foreach ($files as $field_name => $base64) {
            $field_type = $bean->field_defs[$field_name]['type'] ?? '';
            if (!in_array($field_type, ['file', 'image'])) {
                continue;
            }

            $file_name = 'image' === $field_type ? $bean->id . "_{$field_name}" : $bean->id;
            $file_name = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $file_name); // Sanitize file name

            if (empty($base64)) {
                unlink($upload_dir . $file_name);
                continue;
            }

            $base64_prefix = '';
            if (strpos($base64, 'data:') === 0) {
                $base64_prefix = substr($base64, 0, strpos($base64, ';base64,') + 8);
            }
            $base64_decoded = base64_decode(str_replace($base64_prefix, '', $base64), true);

            if (
                $field_type === 'image' 
                && $base64_decoded !== false
                && in_array($bean->module_name, ['Employees', 'Users'])
            ) {
                $base64_decoded = resizeImage($base64_decoded, 240, 240);
            }

            $tmp_file = tmpfile();
            fwrite($tmp_file, $base64_decoded);
            $tmp_file_path = stream_get_meta_data($tmp_file)['uri'];
            $_FILES[$field_name] = [
                'name' => $file_name,
                'type' => 'application/octet-stream',
                'tmp_name' => $tmp_file_path,
                'error' => 0,
                'size' => strlen($base64_decoded),
            ];
            $_FILES['filename_file'] = $file_name;
            $file = new LegacyConnector('File', 'include/SugarObjects/templates/file/File.php', [$field_name]);
            $file = populateFromPost('', $file);
            $upload_file = new LegacyConnector('UploadFile', 'include/upload_file.php', [$field_name]);
            $upload_file->set_is_http_upload(false);
            $move = false;
            if (isset($_FILES[$field_name]) && $upload_file->confirm_upload()) {
                $file->filename = $upload_file->get_stored_file_name();
                $file->file_mime_type = $upload_file->mime_type;
                $file->file_ext = $upload_file->file_ext;
                $move = true;
            }
            $file->save();
            if ($move) {
                $parent_id = $bean->id;
                $upload_file->final_move($parent_id);
            }
            fclose($tmp_file);
        }
    }

    protected function handleRelateFieldsFromRecordData(MintEntity $entity, array $record_data): void
    {
        $bean = $entity->getMintBean(false);
        if (empty($bean) || empty($bean->field_defs)) {
            return;
        }

        // Map: id_name => relate field def, for relate fields with save: true
        $relate_fields_by_id_name = $this->getFieldAccessPolicy()->getSaveRelateFields($bean->field_defs);

        $synthesized_links = [];
        foreach ($record_data as $field_name => $value) {
            if (!isset($relate_fields_by_id_name[$field_name])) {
                continue;
            }

            $link_name = $relate_fields_by_id_name[$field_name]['link'];

            // Get current related IDs via legacy relationship to handle one-to-one replace
            $existing_ids = [];
            if ($bean->load_relationship($link_name)) {
                $existing_ids = array_values($bean->$link_name->get() ?? []);
            }

            $link_ops = [];
            if (!empty($value)) {
                // Remove existing entries that differ from the new value (one-to-one replace)
                $ids_to_remove = array_values(array_filter($existing_ids, fn($id) => $id !== $value));
                if (!empty($ids_to_remove)) {
                    $link_ops['beansToRemove'] = $ids_to_remove;
                }
                if (!in_array($value, $existing_ids, true)) {
                    $link_ops['beansToAdd'] = [$value => []];
                }
            } else {
                // Clearing: remove all existing entries
                if (!empty($existing_ids)) {
                    $link_ops['beansToRemove'] = $existing_ids;
                }
            }

            if (!empty($link_ops)) {
                $synthesized_links[$link_name] = $link_ops;
            }
        }

        if (!empty($synthesized_links)) {
            $this->handleLinks($entity, $synthesized_links);
        }
    }

    protected function handleLinks(MintEntity $mint_entity, array $links = []): void
    {
        if (empty($links)) {
            return;
        }

        $bean = $mint_entity->getMintBean();
        foreach ($links as $link_name => $link_data) {
            if (empty($link_data)) {
                continue;
            }
            if (!$bean->load_relationship($link_name)) {
                $GLOBALS['log']->error("Failed to load relationship {$link_name} for module {$bean->module_name} and record {$bean->id}");
                continue;
            }
            if (!empty($link_data['beansToAdd']) && is_array($link_data['beansToAdd'])) {
                $denied_ids = $this->getDeniedRelatedIds($bean, $link_name, array_keys($link_data['beansToAdd']));
                foreach ($link_data['beansToAdd'] as $related_id => $related_bean) {
                    if (in_array((string) $related_id, $denied_ids, true)) {
                        continue;
                    }
                    $additionalValues = $related_bean['additionalValues'] ?? [];
                    $bean->$link_name->add($related_id, $additionalValues);
                }
            }
            if (!empty($link_data['beansToRemove']) && is_array($link_data['beansToRemove'])) {
                $denied_ids = $this->getDeniedRelatedIds($bean, $link_name, $link_data['beansToRemove']);
                foreach ($link_data['beansToRemove'] as $related_id) {
                    if (in_array((string) $related_id, $denied_ids, true)) {
                        continue;
                    }
                    $bean->$link_name->delete($bean->id, $related_id);
                }
            }
        }
    }

    public function getChecklistItems(Request $request, Response $response, array $args): Response
    {
        $module = $this->getModuleFromRoute($request);
        $id = $request->getAttribute('id');
        $focus = MintBeanFactory::getBean($module, $id);
        if (empty($focus->id)) {
            $response = $response->withStatus(404);
            return $response;
        }
        if (!$focus->ACLAccess('view')) {
            return $response->withStatus(403);
        }
        $response = $response->withHeader('Content-type', 'application/json');
        if (isset($focus->checklist) && !empty($focus->checklist)) {
            if (!array($focus->checklist)) {
                $checklistRaw = html_entity_decode($focus->checklist, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $data = json_decode($checklistRaw, true);
            } else {
                $data = $focus->checklist;
            }
            $response->getBody()->write($data);
            return $response;
        }
        $data = [];
        $response->getBody()->write(json_encode($data));
        return $response;
    }

    protected function handleCyclicalRecords(MintEntity $mint_entity)
    {
        (new CyclicRecordsSaver($mint_entity->getMintBean(), $this->entity_manager))->run();
    }

    protected function checkForDuplicates(Request $request, string $module, array $record_data, Response $response): ?Response
    {
        $force_save = $request->getAttribute("force_save") ?? false;
        if (
            $force_save
            || !$this->duplicate_detection_service->shouldProcessModule($module)
        ) {
            return null;
        }

        $response = $this->handleDuplicates($module, $record_data, $response);
        $status_code = $response->getStatusCode();
        if ($status_code < 200 || $status_code >= 300) {
            return $response;
        }

        return null;
    }

    protected function handleDuplicates(string $module, array $record_data, Response $response): Response
    {
        try {
            $duplicates = $this->duplicate_detection_service->getDuplicates($module, $record_data);
            if (!empty($duplicates)) {
                $response = $response->withStatus(409)->withHeader('Content-Type', 'application/json');
                $response->getBody()->write(json_encode([
                    'duplicates_info' => [
                        'records' => $duplicates,
                        'count' => count($duplicates)
                    ],
                ]));
                return $response;
            }
        } catch (Exception $e) {
            $GLOBALS['log']->fatal($e->getMessage());
            return $response->withStatus(500);
        }
        return $response;
    }
}
