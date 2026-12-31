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

namespace MintHCM\Api\Middlewares\Auth;

use Doctrine\ORM\EntityManagerInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use MintHCM\Api\Controllers\AuthController;
use MintHCM\Api\Controllers\OAuth2\Controller;
use MintHCM\Api\Controllers\OAuth2\Server;
use MintHCM\Api\Entities\OAuth2\MintToken;
use MintHCM\Api\Middlewares\Middleware;
use MintHCM\Lib\Services\Auth\SessionTokenRevoker;
use MintHCM\Utils\CustomLoader;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Exception\HttpBadRequestException;
use Slim\Exception\HttpUnauthorizedException;
use Slim\Psr7\Response;
use SuiteCRM\Utility\SessionTimeout;

class AuthMiddleware extends Middleware
{
    public const BACKGROUND_REQUEST_HEADER = 'X-Mint-Background-Request';

    private const CONCURRENT_REFRESH_ATTEMPTS = 25;
    private const CONCURRENT_REFRESH_WAIT_MICROSECONDS = 200000;

    private ResourceServer $server;

    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        parent::__construct();

        $this->server = Server::getResourceServer($entityManager);
        $this->entityManager = $entityManager;
    }
    public function __invoke(Request $request, RequestHandler $handler): Response
    {
        [$runLogic, $optionalAuth] = $this->getAuthOptions($request);
        if ($runLogic || $optionalAuth) {
            $session_cookie_exists = !empty($_COOKIE['PHPSESSID']);
            if (!$session_cookie_exists) {
                $token_result = $this->runTokenValidation($request);
                if ($token_result instanceof Response) {
                    return $token_result;
                }
                $this->setCurrentUserGlobal($token_result);
            } else {
                $validate_legacy = $this->runLegacyAuthorization($request);
                if (!$validate_legacy && !$optionalAuth) {
                    throw new HttpUnauthorizedException($request);
                }
            }
        }
        if (str_contains($request->getRequestTarget(), "api/forget_password")) {
            $this->validateForgotPassword($request);
        }
        return $handler->handle($request);
    }

    protected function validateForgotPassword(Request $request)
    {
        $body = $request->getParsedBody() ?? [];
        $username = $body['username'] ?? '';
        $email = $body['email'] ?? '';
        if (empty(trim($username)) || empty(trim($email))) {
            throw new HttpBadRequestException($request, translate('LBL_MINT4_AUTH_FORGOT_PASSWORD_MISSING_CREDENTIALS_ERROR'));
        }
    }

    private function runTokenValidation(Request $request): Request | Response
    {
        global $mint_app;
        $response = $mint_app->getResponseFactory()->createResponse();
        try {
            $request = $this->server->validateAuthenticatedRequest($request);
        } catch (OAuthServerException $exception) {
            return $exception->generateHttpResponse($response);
            // @codeCoverageIgnoreStart
        } catch (\Exception $exception) {
            return (new OAuthServerException($exception->getMessage(), 0, 'unknown_error', 500))
                ->generateHttpResponse($response);
            // @codeCoverageIgnoreEnd
        }

        return $request;
    }

    private function runLegacyAuthorization(Request $request)
    {
        session_start();
        $token = $_SESSION['oauth_access_token'] ?? '';

        if (empty($token)) {
            $auth_controller = new AuthController($this->entityManager);
            if ($auth_controller->isSamlOAuthPending() && $auth_controller->finalizeSAMLAuth($request)) {
                return $this->runLegacyAuthorization($request);
            }
            if ($auth_controller->isOIDCOAuthPending() && $auth_controller->finalizeOIDCAuth($request)) {
                return $this->runLegacyAuthorization($request);
            }
            // An OIDC/SAML handshake in progress stores its CSRF state (oidc_state) or
            // request id (AuthNRequestID) in this session while the browser is away at the
            // IdP. The login page fires several parallel API calls; destroying the session
            // here would wipe that state and rotate the session id, so the IdP callback
            // would fail state validation and bounce the user back to login. Leave the
            // session intact and just report "unauthenticated" until the callback returns.
            if ($this->isExternalAuthHandshakeInProgress()) {
                $this->closeSessionIfOpen();
                return false;
            }
            session_destroy();
            return false;
        }

        $session_timeout = $this->getSessionTimeout();
        if ($session_timeout->isExpired($_SESSION, time())) {
            // the silent refresh below would otherwise keep the session alive forever
            CustomLoader::getObject(SessionTokenRevoker::class)->revoke($token);
            session_destroy();
            return false;
        }

        $request = $request->withHeader('authorization', 'Bearer ' . $token);
        $token_result = $this->runTokenValidation($request);
        $is_authorized = !($token_result instanceof Response);
        if (!$is_authorized) {
            $used_refresh_token = $_SESSION['oauth_refresh_token'] ?? '';
            $is_authorized = $this->refreshToken($request);
            if (!$is_authorized) {
                $concurrent_token = $this->waitForTokenRefreshedByConcurrentRequest($used_refresh_token);
                if ($concurrent_token !== '') {
                    $request = $request->withHeader('authorization', 'Bearer ' . $concurrent_token);
                    $token_result = $this->runTokenValidation($request);
                    $is_authorized = !($token_result instanceof Response);
                }
            }
        }
        if (!$is_authorized) {
            session_destroy();
            return false;
        }

        if ($token_result instanceof Request && $token_result->getAttribute('oauth_client_id') !== 'frontend') {
            session_destroy();
            return false;
        }

        chdir('../legacy/');
        require_once 'modules/Users/authentication/AuthenticationController.php';
        $sugar_auth = \AuthenticationController::getInstance();
        $authenticated = $sugar_auth->sessionAuthenticate();
        chdir('../api/');
        if ($authenticated) {
            global $api_client;
            $api_client = 'frontend';
            if (!$this->isBackgroundRequest($request)) {
                $session_timeout->touch($_SESSION, time());
            }
            // The activity marker above must be written before the session is closed. Endpoints that
            // must write to $_SESSION after this point (mass action Export/Merge, AuthController::logout())
            // call session_start() themselves to resume this same session before writing —
            // session_write_close() only releases the lock, it doesn't destroy data.
            $this->closeSessionIfOpen();
            return true;
        }

        return false;
    }

    /**
     * Releases the exclusive file-session lock as soon as auth is resolved, instead of
     * holding it for the rest of the request. The default PHP file session handler keeps
     * an exclusive lock on the session file until it is closed, which otherwise serializes
     * every concurrent request from the same user (e.g. the ~50 requests a RecordView fires
     * on load) on the server side even though the browser sends them in parallel.
     */
    private function closeSessionIfOpen(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /**
     * True while an external-identity-provider handshake (OIDC or SAML) is mid-flight:
     * the authorization request has been issued and its CSRF/correlation marker is held
     * in the session, but the IdP has not yet called back. During this window the session
     * must survive so the callback can validate against the stored marker.
     */
    private function isExternalAuthHandshakeInProgress(): bool
    {
        return !empty($_SESSION['oidc_state']) || !empty($_SESSION['AuthNRequestID']);
    }

    protected function getSessionTimeout(): SessionTimeout
    {
        return new SessionTimeout();
    }

    /**
     * Requests the frontend sends on its own (polling) carry this header and do not count as user
     * activity - otherwise an open browser tab would keep the session from ever going idle.
     */
    protected function isBackgroundRequest(Request $request): bool
    {
        return $request->getHeaderLine(self::BACKGROUND_REQUEST_HEADER) === '1';
    }

    private function refreshToken(Request $request): bool
    {
        global $mint_app;
        $response = $mint_app->getResponseFactory()->createResponse();

        $request_body = $request->getParsedBody();
        $request_body['grant_type'] = 'refresh_token';
        $request_body['client_id'] = 'frontend';
        $request_body['client_secret'] = $_SESSION['oauth_secrect'] ?? '';
        $request_body['refresh_token'] = $_SESSION['oauth_refresh_token'] ?? '';
        $request = $request->withParsedBody($request_body);
        $oauth_controller = new Controller($this->entityManager);

        $token_response = $oauth_controller->accessToken($request, $response, []);
        if ($token_response->getStatusCode() !== 200) {
            return false;
        }

        $token_body = $token_response->getBody();
        $token_data = json_decode($token_body, true);
        $_SESSION['oauth_access_token'] = $token_data['access_token'];
        $_SESSION['oauth_refresh_token'] = $token_data['refresh_token'];
        // Persist the rotated tokens right away, so that parallel requests of the same session
        // (other browser tabs) can pick them up.
        session_write_close();
        session_start();
        return true;
    }

    /**
     * With a non-locking session handler (e.g. Redis without session locking) parallel requests of one
     * session (browser tabs) all hold the same refresh token. Only the first refresh succeeds - the token
     * is rotated and the others get "Token has been revoked". Instead of destroying the session, re-read
     * it from storage and use the tokens stored by the request that won. session_abort() discards this
     * request's copy without writing it back, so it cannot overwrite the new tokens.
     *
     * @return string new access token or '' when no other request has rotated the tokens
     */
    private function waitForTokenRefreshedByConcurrentRequest(string $used_refresh_token): string
    {
        if ($used_refresh_token === '') {
            return '';
        }
        for ($attempt = 0; $attempt < self::CONCURRENT_REFRESH_ATTEMPTS; $attempt++) {
            if ($attempt > 0) {
                usleep(self::CONCURRENT_REFRESH_WAIT_MICROSECONDS);
            }
            session_abort();
            session_start();
            $current_refresh_token = $_SESSION['oauth_refresh_token'] ?? '';
            if ($current_refresh_token !== '' && $current_refresh_token !== $used_refresh_token) {
                return $_SESSION['oauth_access_token'] ?? '';
            }
        }
        return '';
    }

    private function setCurrentUserGlobal(Request $request): void
    {
        $mint_token_repository = $this->entityManager->getRepository(MintToken::class);
        /** @var MintToken */
        $mint_token = $mint_token_repository->findOneBy(['access_token' => $request->getAttribute('oauth_access_token_id')]);
        $user_id = $mint_token->assigned_user_id ?? '';

        global $current_user, $api_client;
        $api_client = $mint_token->client;
        chdir('../legacy/');
        $user = new \User();
        $user->retrieve($user_id);
        if (empty($user->id)) {
            chdir('../api/');
            throw new HttpUnauthorizedException($request, 'User not found');
        }
        $current_user = $user;
        chdir('../api/');
    }

    protected function getAuthOptions(Request $request): array
    {
        $route_data = $this->getRouteData($request);
        return [$route_data['options']['auth'] ?? true, $route_data['options']['optional_auth'] ?? false];
    }
}
