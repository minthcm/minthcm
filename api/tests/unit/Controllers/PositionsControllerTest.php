<?php

namespace MintHCM\Tests\Unit\Controllers;

use Doctrine\ORM\EntityManagerInterface;
use MintHCM\Api\Controllers\PositionsController;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class PositionsControllerTest extends TestCase
{
    private const RECORD_ID = 'record-1';

    public function testRejectsUnsupportedModuleWith400(): void
    {
        $response = $this->call('getCompetencies', 'NonExistingModule', $this->createMock(EntityManagerInterface::class));

        self::assertSame(400, $response->getStatusCode());
    }

    public function testRejectsEntityWithoutRepositoryMethodWith400(): void
    {
        $repository = new class {
            public function find($id)
            {
                return null;
            }
        };

        $response = $this->call('getCompetencies', 'Users', $this->entityManagerReturning($repository));

        self::assertSame(400, $response->getStatusCode());
    }

    public function testReturns404WhenRecordDoesNotExist(): void
    {
        $response = $this->call('getCompetencies', 'Positions', $this->entityManagerReturning($this->repository(null)));

        self::assertSame(404, $response->getStatusCode());
    }

    public function testReturns403WhenUserCannotViewRecord(): void
    {
        $repository = $this->repository($this->record(false));

        $response = $this->call('getResponsibilities', 'Positions', $this->entityManagerReturning($repository));

        self::assertSame(403, $response->getStatusCode());
        self::assertFalse($repository->queried);
    }

    public function testReturnsDataWhenUserCanViewRecord(): void
    {
        $repository = $this->repository($this->record(true));

        $response = $this->call('getCompetencies', 'Positions', $this->entityManagerReturning($repository));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([['id' => 'c1']], json_decode((string) $response->getBody(), true));
        self::assertTrue($repository->queried);
    }

    private function call(string $action, string $module, EntityManagerInterface $entity_manager): Response
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/')
            ->withAttribute('module', $module)
            ->withAttribute('record_id', self::RECORD_ID);

        return (new PositionsController($entity_manager))->$action($request, new Response(), []);
    }

    private function entityManagerReturning(object $repository): EntityManagerInterface
    {
        $entity_manager = $this->createMock(EntityManagerInterface::class);
        $entity_manager->method('getRepository')->willReturn($repository);
        return $entity_manager;
    }

    private function record(bool $can_view): object
    {
        return new class ($can_view) {
            public function __construct(private bool $can_view)
            {
            }

            public function hasAccess(string $view): bool
            {
                return 'view' === $view && $this->can_view;
            }
        };
    }

    private function repository(?object $record): object
    {
        return new class ($record) {
            public bool $queried = false;

            public function __construct(private ?object $record)
            {
            }

            public function find($id): ?object
            {
                return $this->record;
            }

            public function getCompetencies($id): array
            {
                $this->queried = true;
                return [['id' => 'c1']];
            }

            public function getResponsibilities($id): array
            {
                $this->queried = true;
                return [['id' => 'r1']];
            }
        };
    }
}
