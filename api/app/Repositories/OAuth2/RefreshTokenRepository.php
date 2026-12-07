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
 * Copyright (C) 2018-2023 MintHCM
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

namespace MintHCM\Api\Repositories\OAuth2;

use Doctrine\ORM\EntityManagerInterface;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use MintHCM\Api\Entities\OAuth2\MintToken;
use MintHCM\Api\Entities\OAuth2\RefreshToken;

class RefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    protected $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    /**
     * @inheritdoc
     */
    public function getNewRefreshToken()
    {
        return new RefreshToken();
    }

    /**
     * @inheritdoc
     *
     * @throws \InvalidArgumentException When access token is not found.
     */
    public function persistNewRefreshToken(RefreshTokenEntityInterface $refresh_token)
    {
        $mint_token_repository = $this->entityManager->getRepository(MintToken::class);

        /** @var MintToken */
        $token = $mint_token_repository->findOneBy(['access_token' => $refresh_token->getAccessToken()->getIdentifier()]);

        if ($token === null) {
            throw new \InvalidArgumentException('Access token is not found for this client');
        }

        $token->setDataFromRefreshToken($refresh_token);
        $this->entityManager->persist($token);
        $this->entityManager->flush();
    }

    /**
     * @inheritdoc
     */
    public function revokeRefreshToken($tokenId)
    {
        $mint_token_repository = $this->entityManager->getRepository(MintToken::class);

        /** @var MintToken */
        $token = $mint_token_repository->findOneBy(['refresh_token' => $tokenId]);

        // Access and refresh token share one MintToken row. RefreshTokenGrant calls revokeAccessToken()
        // first, which soft-deletes that row, so the soft_delete filter hides it here. A token that is
        // not found is already revoked - revoking it again is a no-op (throwing broke every token refresh).
        if ($token === null) {
            return;
        }

        $token->token_is_revoked = true;
        $token->deleted = true;
        $this->entityManager->persist($token);
        $this->entityManager->flush();
    }

    /**
     * @inheritdoc
     */
    public function isRefreshTokenRevoked($tokenId)
    {
        $mint_token_repository = $this->entityManager->getRepository(MintToken::class);
        
        /** @var MintToken */
        $token = $mint_token_repository->findOneBy(['refresh_token' => $tokenId]);


        if ($token === null) {
            return true;
        }

        return $token->token_is_revoked === true || new \DateTime() > $token->refresh_token_expires;
    }
}