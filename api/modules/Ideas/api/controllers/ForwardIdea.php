<?php

namespace MintHCM\Modules\Ideas\api\controllers;

use MintHCM\Data\BeanFactory;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpBadRequestException;

/**
 * Hands the idea over to another decision maker. Ideas::postSave() adds the new decision
 * maker's private group and sends the notification.
 */
class ForwardIdea extends IdeaActionController
{
    protected function getActionKey(): string
    {
        return 'forward';
    }

    protected function validateRequest(Request $request): void
    {
        parent::validateRequest($request);
        $this->requireAttribute($request, 'user_id');
    }

    protected function applyAction(Request $request, $idea): void
    {
        $user_id = $request->getAttribute('user_id');
        $user = BeanFactory::getBean('Users', $user_id);
        if (empty($user->id) || $user->id !== $user_id) {
            throw new HttpBadRequestException($request, 'User could not be found.');
        }
        $idea->setDecisionMaker($user_id);
    }

    protected function getSuccessMessage(): string
    {
        return 'LBL_FORWARD_IDEA_SUCCESS';
    }
}
