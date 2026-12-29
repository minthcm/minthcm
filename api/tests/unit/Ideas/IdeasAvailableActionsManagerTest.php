<?php

namespace MintHCM\Tests\Unit\Ideas;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 4) . '/legacy/modules/Ideas/IdeasAvailableActionsManager.php';

/**
 * Replaces the users table lookup with an in-memory reports_to map.
 */
final class TestableIdeasAvailableActionsManager extends \IdeasAvailableActionsManager
{
    public array $reports_to = [];

    protected function getReportsToId($user_id)
    {
        return $this->reports_to[$user_id] ?? null;
    }
}

final class IdeasAvailableActionsManagerTest extends TestCase
{
    private const AUTHOR = 'author-id';
    private const DECISION_MAKER = 'decision-maker-id';
    private const SUPERIOR = 'superior-id';
    private const TOP_SUPERIOR = 'top-superior-id';
    private const STRANGER = 'stranger-id';

    private mixed $previous_user;

    protected function setUp(): void
    {
        $this->previous_user = $GLOBALS['current_user'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['current_user'] = $this->previous_user;
    }

    public static function decidableStatuses(): array
    {
        return [['new'], ['in_progress']];
    }

    public static function closedStatuses(): array
    {
        return [['accepted'], ['rejected'], ['suspended']];
    }

    /**
     * Regression #197075: the decision maker had no Accept / Reject action.
     */
    #[DataProvider('decidableStatuses')]
    public function testDecisionMakerGetsAllActions(string $status): void
    {
        $actions = $this->actionsFor(self::DECISION_MAKER, $status);

        self::assertSame(['accept' => true, 'reject' => true, 'forward' => true], $actions);
    }

    #[DataProvider('decidableStatuses')]
    public function testDirectSuperiorOfAuthorGetsAllActions(string $status): void
    {
        $actions = $this->actionsFor(self::SUPERIOR, $status);

        self::assertSame(['accept' => true, 'reject' => true, 'forward' => true], $actions);
    }

    public function testHigherSuperiorOfAuthorGetsAllActions(): void
    {
        $actions = $this->actionsFor(self::TOP_SUPERIOR, 'new');

        self::assertSame(['accept' => true, 'reject' => true, 'forward' => true], $actions);
    }

    public function testStrangerGetsNoActions(): void
    {
        $actions = $this->actionsFor(self::STRANGER, 'new');

        self::assertSame(['accept' => false, 'reject' => false, 'forward' => false], $actions);
    }

    public function testAuthorIsNotTheirOwnSuperior(): void
    {
        $actions = $this->actionsFor(self::AUTHOR, 'new');

        self::assertSame(['accept' => false, 'reject' => false, 'forward' => false], $actions);
    }

    #[DataProvider('closedStatuses')]
    public function testClosedStatusBlocksActions(string $status): void
    {
        $actions = $this->actionsFor(self::DECISION_MAKER, $status);

        self::assertSame(['accept' => false, 'reject' => false, 'forward' => false], $actions);
    }

    public function testForwardIsAvailableWhenIdeaHasNoDecisionMaker(): void
    {
        $actions = $this->actionsFor(self::STRANGER, 'new', '');

        self::assertSame(['accept' => false, 'reject' => false, 'forward' => true], $actions);
    }

    public function testCyclicReportsToChainTerminates(): void
    {
        $manager = $this->manager(self::STRANGER, 'new', self::DECISION_MAKER, [
            self::AUTHOR => self::SUPERIOR,
            self::SUPERIOR => self::AUTHOR,
        ]);

        self::assertSame(['accept' => false, 'reject' => false, 'forward' => false], $manager->getAvailableActions());
    }

    private function actionsFor(string $user_id, string $status, string $decision_maker = self::DECISION_MAKER): array
    {
        return $this->manager($user_id, $status, $decision_maker, [
            self::AUTHOR => self::SUPERIOR,
            self::SUPERIOR => self::TOP_SUPERIOR,
        ])->getAvailableActions();
    }

    private function manager(
        string $user_id,
        string $status,
        string $decision_maker,
        array $reports_to
    ): TestableIdeasAvailableActionsManager {
        $GLOBALS['current_user'] = (object) ['id' => $user_id];
        $idea = (object) [
            'status' => $status,
            'user_id' => $decision_maker,
            'assigned_user_id' => self::AUTHOR,
        ];
        $manager = new TestableIdeasAvailableActionsManager($idea);
        $manager->reports_to = $reports_to;
        return $manager;
    }
}
