<?php

namespace MintHCM\Modules\Ideas\api\controllers;

use MintHCM\Data\BeanFactory;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpBadRequestException;
use Slim\Exception\HttpForbiddenException;
use Slim\Exception\HttpInternalServerErrorException;
use Slim\Psr7\Response;

/**
 * Shared flow of the Ideas decision actions: validate the request, load the idea, check
 * with Ideas::isActionAvailable() (IdeasAvailableActionsManager) that the current user may run
 * the action, apply it, save.
 */
abstract class IdeaActionController
{
    /**
     * Key of the action in IdeasAvailableActionsManager::getAvailableActions().
     */
    abstract protected function getActionKey(): string;

    /**
     * Changes the idea; called only when the action is allowed.
     *
     * $idea is the MintBean proxy of the legacy Ideas bean returned by BeanFactory::getBean().
     * Its legacy methods are reached through MintBean::__call, which a native type cannot
     * describe, so the parameter is left untyped like the bean in other module controllers.
     */
    abstract protected function applyAction(Request $request, $idea): void;

    /**
     * Label key returned to the client on success.
     */
    abstract protected function getSuccessMessage(): string;

    public function __invoke(Request $request, Response $response): Response
    {
        $response = $response->withHeader('Content-type', 'application/json');
        $this->validateRequest($request);

        $id = $request->getAttribute('id');
        $idea = BeanFactory::getBean('Ideas', $id);
        if (empty($idea->id) || $idea->id !== $id) {
            throw new HttpBadRequestException($request, 'Idea could not be found.');
        }

        if (!$idea->ACLAccess('view') || !$this->isActionAvailable($idea)) {
            throw new HttpForbiddenException($request, 'Not authorized to perform this action on the idea.');
        }

        $this->applyAction($request, $idea);
        if (empty($idea->save())) {
            throw new HttpInternalServerErrorException($request, 'Idea could not be saved.');
        }

        $response->getBody()->write(json_encode([
            'success' => true,
            'message' => $this->getSuccessMessage(),
            'action' => 'reload',
        ]));
        return $response;
    }

    protected function validateRequest(Request $request): void
    {
        $this->requireAttribute($request, 'id');
    }

    protected function requireAttribute(Request $request, string $name): void
    {
        $value = $request->getAttribute($name);
        if (!is_string($value) || $value === '') {
            throw new HttpBadRequestException($request, "Parameter \"{$name}\" is missing or empty.");
        }
    }

    /**
     * $idea: the MintBean proxy of the legacy Ideas bean (see applyAction()).
     */
    protected function isActionAvailable($idea): bool
    {
        // Ideas::isActionAvailable() runs IdeasAvailableActionsManager — the same rule that fills can_*.
        return $idea->isActionAvailable($this->getActionKey()) === true;
    }
}
