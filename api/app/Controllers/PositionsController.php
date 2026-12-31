<?php

namespace MintHCM\Api\Controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response;
use Doctrine\ORM\EntityManagerInterface;

class PositionsController
{
    protected EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    public function getCompetencies(Request $request, Response $response, array $args): Response
    {
        return $this->getRelatedData($request, $response, 'getCompetencies');
    }

    public function getResponsibilities(Request $request, Response $response, array $args): Response
    {
        return $this->getRelatedData($request, $response, 'getResponsibilities');
    }

    protected function getRelatedData(Request $request, Response $response, string $repository_method): Response
    {
        $module = $request->getAttribute('module');
        $recordId = $request->getAttribute('record_id');
        $response = $response->withHeader('Content-type', 'application/json');

        $entity_class = "MintHCM\\Api\\Entities\\$module";
        $repository = class_exists($entity_class) ? $this->entityManager->getRepository($entity_class) : null;
        if (!$repository || !method_exists($repository, $repository_method)) {
            return $response->withStatus(400);
        }

        $record = $repository->find($recordId);
        if (empty($record)) {
            return $response->withStatus(404);
        }
        if (!$record->hasAccess('view')) {
            return $response->withStatus(403);
        }

        $response = $response->withStatus(200);
        $response->getBody()->write(json_encode($repository->$repository_method($recordId)));
        return $response;
    }
}
