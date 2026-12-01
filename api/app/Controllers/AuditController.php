<?php

namespace MintHCM\Api\Controllers;

use MintHCM\Lib\Audit\AuditEntryMapper;
use MintHCM\Lib\Audit\AuditLogService;
use MintHCM\Lib\Audit\AuditQuery;
use MintHCM\Lib\Audit\AuditRelatedNameResolver;
use MintHCM\Utils\CustomLoader;
use MintHCM\Utils\LegacyConnector;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response;
use Slim\Routing\RouteContext;

/**
 * Change log (audit) of a single record, paginated and sorted on the server.
 * Access mirrors the legacy "View Change Log" link: the user needs view access
 * to the record and the module must have auditing enabled.
 */
class AuditController
{
    public function getAuditLog(Request $request, Response $response, array $args): Response
    {
        $module = $this->getModuleFromRoute($request);
        $recordId = (string) $request->getAttribute('id');

        global $sugar_config;
        $defaultPaginateBy = (int) ($sugar_config['list_max_entries_per_subpanel'] ?? AuditQuery::DEFAULT_PAGINATE_BY);
        $query = AuditQuery::fromParams($request->getQueryParams(), $defaultPaginateBy);

        /** @var AuditLogService $service */
        $service = CustomLoader::getObject(AuditLogService::class);
        /** @var AuditEntryMapper $mapper */
        $mapper = CustomLoader::getObject(AuditEntryMapper::class);
        /** @var AuditRelatedNameResolver $resolver */
        $resolver = CustomLoader::getObject(AuditRelatedNameResolver::class);

        chdir('../legacy');
        try {
            $bean = LegacyConnector::callFunction('BeanFactory::getBean', $module, $recordId);
            if (empty($bean) || empty($bean->id)) {
                return $response->withStatus(404);
            }
            if (!$bean->ACLAccess('view')) {
                return $response->withStatus(403);
            }
            if (!$bean->is_AuditEnabled()) {
                return $response->withStatus(400);
            }

            $auditTable = $bean->get_audit_table_name();
            $fieldDefs = $bean->field_defs ?? [];
            $unknownUserLabel = LegacyConnector::callFunction('translate', 'LBL_UNKNOWN', 'Users');
            $translateLabel = static function (string $fieldName, array $def) use ($module): string {
                $vname = $def['vname'] ?? '';
                return $vname !== '' ? (string) LegacyConnector::callFunction('translate', $vname, $module) : '';
            };
            // Sorting by the "Field" column follows the labels the user sees, not the technical names.
            $fieldNameOrder = $query->sortBy === 'field_name'
                ? $mapper->getFieldNamesOrderedByLabel($fieldDefs, $translateLabel)
                : [];
        } finally {
            chdir('../api');
        }

        $result = $service->fetch($auditTable, $recordId, $query, $fieldNameOrder);

        chdir('../legacy');
        try {
            $items = array_map(
                fn(array $row) => $mapper->map($row, $fieldDefs, $translateLabel, (string) $unknownUserLabel),
                $result['rows']
            );
        } finally {
            chdir('../api');
        }

        $relatedModuleMap = $mapper->getRelatedModuleMap($fieldDefs);
        $names = $resolver->resolve($mapper->collectLookups($items, $relatedModuleMap));
        $items = $mapper->applyNames($items, $relatedModuleMap, $names);

        $response->getBody()->write(json_encode([
            'items' => $items,
            'total' => $result['total'],
            'page' => $query->page,
            'paginate_by' => $query->paginateBy,
        ]));
        return $response->withHeader('Content-type', 'application/json')->withStatus(200);
    }

    protected function getModuleFromRoute(Request $request): ?string
    {
        $route = RouteContext::fromRequest($request)->getRoute();
        return explode('/', $route->getPattern())[1] ?? null;
    }
}
