<?php

/**
 *
 * SugarCRM Community Edition is a customer relationship management program developed by
 * SugarCRM, Inc. Copyright (C) 2004-2013 SugarCRM Inc.
 *
 * SuiteCRM is an extension to SugarCRM Community Edition developed by SalesAgility Ltd.
 * Copyright (C) 2011 - 2018 SalesAgility Ltd.
 *
 * MintHCM is a Human Capital Management software based on SuiteCRM developed by MintHCM,
 * Copyright (C) 2018-2024 MintHCM
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SUGARCRM, SUGARCRM DISCLAIMS THE WARRANTY
 * OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License along with
 * this program; if not, see http://www.gnu.org/licenses or write to the Free
 * Software Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA
 * 02110-1301 USA.
 *
 * You can contact SugarCRM, Inc. headquarters at 10050 North Wolfe Road,
 * SW2-130, Cupertino, CA 95014, USA. or at email address contact@sugarcrm.com.
 *
 * The interactive user interfaces in modified source and object code versions
 * of this program must display Appropriate Legal Notices, as required under
 * Section 5 of the GNU Affero General Public License version 3.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License version 3,
 * these Appropriate Legal Notices must retain the display of the "Powered by SugarCRM"
 * logo and "Supercharged by SuiteCRM" logo and "Reinvented by MintHCM" logo.
 * If the display of the logos is not reasonably feasible for technical reasons, the
 * Appropriate Legal Notices must display the words "Powered by SugarCRM" and
 * "Supercharged by SuiteCRM" and "Reinvented by MintHCM".
 */

namespace MintHCM\Api\Controllers;

use Doctrine\ORM\EntityManagerInterface;
use MintHCM\Api\Entities\Reactions;
use MintHCM\Api\Repositories\ReactionRepository;
use MintHCM\Data\BeanFactory;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response;
use Throwable;

class ReactionsController
{
    protected EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    public function get(Request $request, Response $response, array $args): Response
    {
        $response = $response->withHeader('Content-type', 'application/json');
        $parent_id = $request->getAttribute('parent_id');
        $parent_type = $request->getAttribute('parent_type');

        $parent = BeanFactory::getBean($parent_type, $parent_id);
        if (empty($parent->id)) {
            $response = $response->withStatus(404);
            return $response;
        }
        if (!$this->canReactToParent($parent)) {
            $response = $response->withStatus(403);
            return $response;
        }

        /** @var ReactionRepository */
        $repository = $this->entityManager->getRepository(Reactions::class);
        $reactions = $repository->getParentReactions($parent_type, $parent_id);

        $result = array_map(fn(Reactions $reaction) => [
            'type' => $reaction->reaction_type,
            'user' => $reaction->assigned_user_link ? [
                'id' => $reaction->assigned_user_link->id,
                'name' => $reaction->assigned_user_link->getFullName(),
            ]
            : null,
        ], $reactions);

        $result = array_values(array_filter($result, fn($r) => $r['user'] !== null));

        $response->getBody()->write(json_encode($result));
        return $response;
    }

    public function react(Request $request, Response $response, array $args): Response
    {
        global $current_user;
        $response = $response->withHeader('Content-type', 'application/json');
        $parent_id = $request->getAttribute('parent_id');
        $parent_type = $request->getAttribute('parent_type');
        $reaction_type = $request->getAttribute('reaction_type');

        if (empty($reaction_type)) {
            $response = $response->withStatus(400);
            return $response;
        }

        $parent = BeanFactory::getBean($parent_type, $parent_id);
        if (empty($parent->id)) {
            $response = $response->withStatus(404);
            return $response;
        }
        if (!$this->canReactToParent($parent)) {
            $response = $response->withStatus(403);
            return $response;
        }

        /** @var ReactionRepository */
        $repository = $this->entityManager->getRepository(Reactions::class);
        /** @var Reactions */
        $entity = $repository->getUserReactionToParent($parent_type, $parent_id, $current_user->id);
        if (empty($entity)) {
            $entity = new Reactions();
        }

        if (!$entity->hasAccess('edit')) {
            $response = $response->withStatus(403);
            return $response;
        }

        $entity->assigned_user_id = $current_user->id;
        $entity->parent_type = $parent_type;
        $entity->parent_id = $parent_id;
        $entity->reaction_type = $reaction_type;
        $repository->save($entity, true);

        return $response;
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        global $current_user;
        $response = $response->withHeader('Content-type', 'application/json');
        $parent_id = $request->getAttribute('parent_id');
        $parent_type = $request->getAttribute('parent_type');

        /** @var ReactionRepository */
        $repository = $this->entityManager->getRepository(Reactions::class);

        /** @var Reactions */
        $entity = $repository->getUserReactionToParent($parent_type, $parent_id, $current_user->id);
        if (empty($entity)) {
            return $response;
        }

        if (!$entity->hasAccess('delete')) {
            $response = $response->withStatus(403);
            return $response;
        }

        try {
            $repository->delete($entity, true);
        } catch (Throwable $e) {
            $response = $response->withStatus(500);
            $response->getBody()->write(json_encode(['error' => 'Failed to delete reaction']));
            return $response;
        }

        return $response;
    }

    /**
     * A comment is only as visible as the record it is attached to, so for comments
     * access is checked on the commented record. Announced kudos are public (visible
     * to everyone on the wall), so reacting to them does not require view access
     * to the record itself.
     */
    protected function canReactToParent(object $parent): bool
    {
        if ('Comments' === $parent->module_name) {
            $parent = empty($parent->parent_type) || empty($parent->parent_id)
                ? null
                : BeanFactory::getBean($parent->parent_type, $parent->parent_id);
            if (empty($parent->id)) {
                return false;
            }
        }
        if ('Kudos' === $parent->module_name && !empty($parent->announced)) {
            return true;
        }
        return $parent->ACLAccess('view');
    }
}
