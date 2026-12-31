<?php

namespace MintHCM\Tests\Unit\Controllers {

    use Doctrine\ORM\EntityManagerInterface;
    use MintHCM\Api\Controllers\ModuleController;
    use MintHCM\Data\ORM\Doctrine\MintEntity\MintEntity;
    use MintHCM\Data\ORM\Doctrine\MintRepository\MintEntityRepository;
    use MintHCM\Lib\DuplicateDetection\Service\DuplicateDetectionService;
    use PHPUnit\Framework\MockObject\MockObject;
    use PHPUnit\Framework\TestCase;
    use Psr\Http\Message\ServerRequestInterface;
    use Slim\Psr7\Response;

    // NOTE: only the access-denied branches are covered here. The allowed branch builds
    // `new MintLogic($bean)`, which needs the legacy bootstrap that tests/bootstrap.php does not load.
    // It is covered by manual verification: .ai/tasks/195483/tests-to-verify.md (TC-5).
    final class ModuleControllerRecordLogicTest extends TestCase
    {
        private const RECORD_ID = '45c498f3-68c7-4130-9dc2-e1869507ede4';

        protected function setUp(): void
        {
            // ModuleController's constructor loads app_list_strings from legacy unless already set.
            $GLOBALS['app_list_strings'] = ['_' => []];
        }

        public function testExistingRecordWithoutViewAccessReturns403(): void
        {
            $entity = $this->deniedEntity();
            $repository = $this->createMock(MintEntityRepository::class);
            $repository->method('find')->with(self::RECORD_ID)->willReturn($entity);
            $repository->expects($this->never())->method('getNewEntity');

            $response = $this->controllerFor($repository)
                ->getRecordLogic($this->requestWithId(self::RECORD_ID), new Response(), []);

            self::assertSame(403, $response->getStatusCode());
        }

        public function testNewRecordWithoutEditAccessReturns403(): void
        {
            $entity = $this->deniedEntity();
            $repository = $this->createMock(MintEntityRepository::class);
            $repository->method('getNewEntity')->willReturn($entity);
            $repository->expects($this->never())->method('find');

            $response = $this->controllerFor($repository)
                ->getRecordLogic($this->requestWithId(null), new Response(), []);

            self::assertSame(403, $response->getStatusCode());
        }

        public function testExistingRecordChecksViewAccess(): void
        {
            $entity = $this->deniedEntity(['view']);
            $repository = $this->createMock(MintEntityRepository::class);
            $repository->method('find')->willReturn($entity);

            $this->controllerFor($repository)
                ->getRecordLogic($this->requestWithId(self::RECORD_ID), new Response(), []);
        }

        public function testNewRecordChecksEditAccess(): void
        {
            $entity = $this->deniedEntity(['edit']);
            $repository = $this->createMock(MintEntityRepository::class);
            $repository->method('getNewEntity')->willReturn($entity);

            $this->controllerFor($repository)
                ->getRecordLogic($this->requestWithId(null), new Response(), []);
        }

        /**
         * Entity that denies every access check and must never expose its bean.
         * When $expected_actions is given, asserts hasAccess() is called exactly with those actions.
         */
        private function deniedEntity(?array $expected_actions = null): MintEntity&MockObject
        {
            $entity = $this->createMock(MintEntity::class);
            $has_access = $expected_actions === null
                ? $entity->method('hasAccess')
                : $entity->expects($this->exactly(count($expected_actions)))->method('hasAccess')
                    ->with($this->callback(fn(string $action) => in_array($action, $expected_actions, true)));
            $has_access->willReturn(false);
            $entity->expects($this->never())->method('getMintBean');
            return $entity;
        }

        private function controllerFor(MintEntityRepository $repository): ModuleController
        {
            $entity_manager = $this->createMock(EntityManagerInterface::class);
            $entity_manager->method('getRepository')->with('Employees')->willReturn($repository);

            return new RecordLogicTestModuleController(
                $entity_manager,
                $this->createMock(DuplicateDetectionService::class)
            );
        }

        private function requestWithId(?string $id): ServerRequestInterface
        {
            $request = $this->createMock(ServerRequestInterface::class);
            $request->method('getAttribute')->willReturnMap([
                ['id', null, $id],
                ['attributes', null, ['certificate_id' => 'x']],
                ['triggerFields', null, ['certificate_id']],
            ]);
            return $request;
        }
    }

    // Route resolution (RouteContext) is not available in unit tests — the module is fixed instead.
    class RecordLogicTestModuleController extends ModuleController
    {
        protected function getModuleFromRoute(\Psr\Http\Message\ServerRequestInterface $request): ?string
        {
            return 'Employees';
        }
    }
}
