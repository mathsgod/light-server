<?php

declare(strict_types=1);

namespace Light\Tests\Server;

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use Light\Server;
use Light\Server\SecurityHeadersMiddleware;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class SecurityHeadersMiddlewareTest extends TestCase
{
    private function dispatch(Server $server, ResponseInterface $response): ResponseInterface
    {
        $router = $server->getRouter();
        $router->get('/headers', static fn () => $response);

        return $router->dispatch(new ServerRequest([], [], '/headers', 'GET'));
    }

    public function testDefaultHeadersExcludeCspAndHsts(): void
    {
        $response = $this->dispatch(new Server(), new Response());

        self::assertSame(['nosniff'], $response->getHeader('X-Content-Type-Options'));
        self::assertSame(['SAMEORIGIN'], $response->getHeader('X-Frame-Options'));
        self::assertSame(['0'], $response->getHeader('X-XSS-Protection'));
        self::assertSame(['strict-origin-when-cross-origin'], $response->getHeader('Referrer-Policy'));
        self::assertFalse($response->hasHeader('Content-Security-Policy'));
        self::assertFalse($response->hasHeader('Strict-Transport-Security'));
    }

    public function testDisablingHeadersLeavesResponseUnchanged(): void
    {
        $original = (new Response())->withHeader('X-Frame-Options', 'DENY');
        $response = $this->dispatch(new Server(securityHeaders: false), $original);

        self::assertSame($original->getHeaders(), $response->getHeaders());
    }

    public function testPageHeadersTakePrecedenceRegardlessOfCase(): void
    {
        $original = (new Response())->withHeader('referrer-policy', ['origin', 'no-referrer']);
        $response = $this->dispatch(new Server(), $original);

        self::assertSame(['origin', 'no-referrer'], $response->getHeader('Referrer-Policy'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
    }

    public function testExplicitRegistrationRetainsStricterPolicies(): void
    {
        $server = new Server();
        $server->getRouter()->middleware(new SecurityHeadersMiddleware());
        $response = $this->dispatch($server, new Response());

        self::assertSame(['DENY'], $response->getHeader('X-Frame-Options'));
        self::assertSame(["default-src 'self'"], $response->getHeader('Content-Security-Policy'));
    }

    public function testCustomPolicyPreservesPageHeadersAndOtherDefaults(): void
    {
        $server = new Server();
        $server->getRouter()->middleware(new SecurityHeadersMiddleware([
            'Strict-Transport-Security' => 'max-age=31536000',
            'Content-Security-Policy' => "default-src 'self'",
        ]));
        $response = $this->dispatch($server, (new Response())->withHeader('Content-Security-Policy', "default-src 'none'"));

        self::assertSame(["default-src 'none'"], $response->getHeader('Content-Security-Policy'));
        self::assertSame(['max-age=31536000'], $response->getHeader('Strict-Transport-Security'));
        self::assertSame(['SAMEORIGIN'], $response->getHeader('X-Frame-Options'));
    }
}
