<?php

namespace MintHCM\Api\Controllers;

use Doctrine\ORM\EntityManagerInterface;
use MintHCM\Data\BeanFactory;
use MintHCM\Lib\Security\CyclicRecordsAccess;
use MintHCM\Lib\Security\CyclicRecordsAccessDeniedException;
use MintHCM\Utils\CustomLoader;
use MintHCM\Utils\CyclicRecordsSaver;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpBadRequestException;
use Slim\Exception\HttpForbiddenException;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Response;

class CyclicRecordsController
{
    public function __construct(protected EntityManagerInterface $entityManager)
    {
    }

    /**
     * Loads the record the request points at and checks the current user's access to it.
     * The bean ACL is the only authorization here — the route itself only requires a logged-in user.
     * The exceptions are turned into 404 / 403 responses by the API error handler.
     *
     * @param string $acl 'view' or 'edit'
     * @throws HttpNotFoundException when the record does not exist
     * @throws HttpForbiddenException without the given ACL right
     */
    protected function loadAuthorizedBean(Request $request, string $acl)
    {
        return $this->authorize($request, $this->loadBean($request), $acl);
    }

    /**
     * Like loadAuthorizedBean(), but only for modules with cyclic records.
     *
     * @throws HttpBadRequestException when the record's module has no cyclic records
     */
    protected function loadAuthorizedCyclicBean(Request $request, string $acl)
    {
        $bean = $this->loadBean($request);
        if (!$this->supportsCyclicRecords($bean)) {
            throw new HttpBadRequestException($request, 'Module does not support cyclic records');
        }
        return $this->authorize($request, $bean, $acl);
    }

    /**
     * @throws HttpNotFoundException when the record does not exist
     */
    protected function loadBean(Request $request)
    {
        $bean = BeanFactory::getBean((string) $request->getAttribute('module'), (string) $request->getAttribute('id'));
        if (empty($bean->id)) {
            throw new HttpNotFoundException($request, 'Record not found');
        }
        return $bean;
    }

    /**
     * @throws HttpForbiddenException without the given ACL right
     */
    protected function authorize(Request $request, $bean, string $acl)
    {
        if (true !== $bean->ACLAccess($acl)) {
            throw new HttpForbiddenException($request, 'Access denied');
        }
        return $bean;
    }

    protected function supportsCyclicRecords($bean): bool
    {
        return CustomLoader::getObject(CyclicRecordsAccess::class)->supportsCyclicRecords($bean);
    }

    public function recordCanBeRepeated(Request $request, Response $response, array $args): Response
    {
        $bean = $this->loadAuthorizedBean($request, 'view');
        if (!$this->supportsCyclicRecords($bean)) {
            $body = ['canEdit' => false, 'isCyclicRecord' => false, 'hasCyclicRecords' => false];
        } else {
            $CRS = new CyclicRecordsSaver($bean, $this->entityManager);
            $isCyclicRecord = $CRS->isCyclicRecord();
            $hasCyclicRecords = $CRS->hasCyclicRecords();
            $body = [
                'canEdit' => !$isCyclicRecord && !$hasCyclicRecords,
                'isCyclicRecord' => $isCyclicRecord,
                'hasCyclicRecords' => $hasCyclicRecords,
            ];
        }

        $response->getBody()->write(json_encode($body));
        return $response->withStatus(200);
    }

    /**
     * Return the full list of cyclic records that would be created for a given
     * parent record, without actually creating any.  The response contains the
     * exact {date_start, date_end} pairs so the frontend can split them into
     * chunks and POST them back via createCyclicRecordsBatch().
     */
    public function planCyclicRecords(Request $request, Response $response, array $args): Response
    {
        $bean = $this->loadAuthorizedCyclicBean($request, 'view');

        $CRS = new CyclicRecordsSaver($bean, $this->entityManager);
        try {
            $records = $CRS->plan();
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
            return $response->withStatus(422);
        }

        $response->getBody()->write(json_encode([
            'records'     => $records,
            'total'       => count($records),
            'related_ids' => $CRS->getRelatedIds(),
        ]));
        return $response->withStatus(200);
    }

    /**
     * Create a batch of cyclic records from a list of pre-calculated
     * {date_start, date_end} pairs.  Called repeatedly by the frontend
     * in chunks of ~10 records while the progress bar is displayed.
     */
    public function createCyclicRecordsBatch(Request $request, Response $response, array $args): Response
    {
        $bean = $this->loadAuthorizedCyclicBean($request, 'edit');

        $records = $request->getAttribute('records') ?? [];

        if (!is_array($records) || empty($records)) {
            $response->getBody()->write(json_encode(['error' => 'No records provided']));
            return $response->withStatus(422);
        }

        $related_ids = $request->getAttribute('related_ids') ?? [];

        $CRS = new CyclicRecordsSaver($bean, $this->entityManager);
        $created = $CRS->createFromPlan($records, $related_ids);

        $response->getBody()->write(json_encode(['created' => $created]));
        return $response->withStatus(200);
    }

    /**
     * Return the IDs of all existing cyclic children of a given parent record
     * so the frontend can split them into chunks and POST them back via
     * updateCyclicRecordsBatch().
     */
    public function planCyclicRecordsUpdate(Request $request, Response $response, array $args): Response
    {
        $bean = $this->loadAuthorizedCyclicBean($request, 'view');

        $CRS = new CyclicRecordsSaver($bean, $this->entityManager);
        $ids = $CRS->planUpdate();

        $response->getBody()->write(json_encode([
            'ids' => $ids,
            'total' => count($ids),
        ]));
        return $response->withStatus(200);
    }

    /**
     * Propagate the current state of the parent bean onto a batch of cyclic
     * children identified by their IDs.  Called repeatedly by the frontend
     * in chunks while the progress bar is displayed.
     */
    public function updateCyclicRecordsBatch(Request $request, Response $response, array $args): Response
    {
        $bean = $this->loadAuthorizedCyclicBean($request, 'edit');

        $ids = $request->getAttribute('ids') ?? [];

        if (!is_array($ids) || empty($ids)) {
            $response->getBody()->write(json_encode(['error' => 'No ids provided']));
            return $response->withStatus(422);
        }

        $CRS = new CyclicRecordsSaver($bean, $this->entityManager);
        try {
            $updated = $CRS->updateFromPlan($ids);
        } catch (CyclicRecordsAccessDeniedException $e) {
            // Whole batch rejected before any write; the denied ids are not echoed back.
            $response->getBody()->write(json_encode(['error' => 'Access denied']));
            return $response->withStatus(403);
        }

        $response->getBody()->write(json_encode(['updated' => $updated]));
        return $response->withStatus(200);
    }
}
