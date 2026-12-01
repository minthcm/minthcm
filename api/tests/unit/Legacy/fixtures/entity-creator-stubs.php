<?php

/**
 * Test doubles for EntityCreator / CustomEntityCreator / EntityCreatorManager — the runtime
 * collaborators of the legacy, non-PSR-4 EntityCreatorDataGenerator (see EntityCreatorDataGeneratorTest).
 * These are declared in the global namespace to match the real classes' namespace, and are only
 * ever loaded in the test process — the real classes are never required alongside these.
 *
 * EntityCreator::run() is a no-op recorder instead of the real Smarty template rendering /
 * entity file writing, so exercising EntityCreatorDataGenerator in a unit test never touches
 * the filesystem or requires a full Sugar bootstrap.
 */

class EntityCreatorManager
{
    public static array $dictionary = [];
    public static bool $errorShown = false;
}

class EntityCreator
{
    public const ENTITY_NAMESPACE = 'MintHCM\\Api\\Entities';
    public const REPOSITORY_FOLDER_PATH = 'MintHCM\\Api\\Repositories\\';

    /** @var string[] module names EntityCreator::run()/CustomEntityCreator::run() was invoked for */
    public static array $ranFor = [];

    protected string $moduleName;
    protected array $vardefs;

    public function __construct(string $moduleName, array $vardefs)
    {
        $this->moduleName = $moduleName;
        $this->vardefs = $vardefs;
    }

    public function run(): void
    {
        self::$ranFor[] = $this->moduleName;
    }
}

class CustomEntityCreator extends EntityCreator
{
    public function shouldGenerateCustomEntity(): bool
    {
        return false;
    }
}
