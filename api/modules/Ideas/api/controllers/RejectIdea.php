<?php

namespace MintHCM\Modules\Ideas\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;

class RejectIdea extends IdeaActionController
{
    protected function getActionKey(): string
    {
        return 'reject';
    }

    protected function applyAction(Request $request, $idea): void
    {
        $idea->setDecisionStatus('rejected');
    }

    protected function getSuccessMessage(): string
    {
        return 'LBL_REJECT_IDEA_SUCCESS';
    }
}
