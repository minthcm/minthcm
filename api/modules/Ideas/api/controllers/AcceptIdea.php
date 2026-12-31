<?php

namespace MintHCM\Modules\Ideas\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;

class AcceptIdea extends IdeaActionController
{
    protected function getActionKey(): string
    {
        return 'accept';
    }

    protected function applyAction(Request $request, $idea): void
    {
        $idea->setDecisionStatus('accepted');
    }

    protected function getSuccessMessage(): string
    {
        return 'LBL_ACCEPT_IDEA_SUCCESS';
    }
}
