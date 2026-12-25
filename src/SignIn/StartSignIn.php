<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The route the sign-in button leads to, `GET /sso/login`.
 *
 * The button needs the route's name and path before the sign-in itself is
 * built (UAMS-Web/aether-sso#8, which waits on the protocol decision), so for
 * now the route answers 404 while single sign-on is off and 503 while it is
 * on. UAMS-Web/aether-sso#8 replaces this handler and keeps the name and path.
 */
final class StartSignIn
{
    /**
     * Answer a request to start a sign-in.
     *
     * @throws NotFoundHttpException While single sign-on is off.
     * @throws HttpException While single sign-on is on, since no sign-in can start yet.
     */
    public function __invoke(): never
    {
        abort_unless(config('aether-sso.enabled') === true, 404);

        abort(503, 'Single sign-on is not configured yet.');
    }
}
