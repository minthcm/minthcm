<?php

namespace MintHCM\Tests\Unit\Controllers;

use MintHCM\Modules\Ideas\api\controllers\AcceptIdea;
use MintHCM\Modules\Ideas\api\controllers\ForwardIdea;
use MintHCM\Modules\Ideas\api\controllers\IdeaActionController;
use MintHCM\Modules\Ideas\api\controllers\RejectIdea;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpBadRequestException;
use Slim\Psr7\Response;

final class IdeaActionControllersTest extends TestCase
{
    // NOTE: permission checks (IdeasAvailableActionsManager) and the happy path need
    // BeanFactory::getBean(), i.e. the real legacy bootstrap with a database, which
    // tests/bootstrap.php does not provide. The manager itself is covered by
    // tests/unit/Ideas/IdeasAvailableActionsManagerTest.php.

    public static function controllers(): array
    {
        return [
            'accept' => [new AcceptIdea()],
            'reject' => [new RejectIdea()],
            'forward' => [new ForwardIdea()],
        ];
    }

    #[DataProvider('controllers')]
    public function testThrowsBadRequestWhenIdIsMissing(IdeaActionController $controller): void
    {
        $this->expectException(HttpBadRequestException::class);
        $controller($this->request(['user_id' => 'user-guid']), new Response());
    }

    #[DataProvider('controllers')]
    public function testThrowsBadRequestWhenIdIsEmptyString(IdeaActionController $controller): void
    {
        $this->expectException(HttpBadRequestException::class);
        $controller($this->request(['id' => '', 'user_id' => 'user-guid']), new Response());
    }

    public function testForwardThrowsBadRequestWhenUserIdIsMissing(): void
    {
        $this->expectException(HttpBadRequestException::class);
        $this->expectExceptionMessage('user_id');
        (new ForwardIdea())($this->request(['id' => 'idea-guid']), new Response());
    }

    public function testForwardThrowsBadRequestWhenUserIdIsEmptyString(): void
    {
        $this->expectException(HttpBadRequestException::class);
        $this->expectExceptionMessage('user_id');
        (new ForwardIdea())($this->request(['id' => 'idea-guid', 'user_id' => '']), new Response());
    }

    private function request(array $attributes): ServerRequestInterface
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getAttribute')->willReturnCallback(
            static fn (string $name) => $attributes[$name] ?? null
        );
        return $request;
    }
}
