<?php

namespace Light\Server;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class SecurityHeadersMiddleware implements MiddlewareInterface
{
    private const DEFAULT_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-XSS-Protection' => '0',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
    ];

    // Explicit registration retains the original framing and content restrictions.
    private const STRICT_HEADERS = [
        'X-Frame-Options' => 'DENY',
        'Content-Security-Policy' => "default-src 'self'",
    ] + self::DEFAULT_HEADERS;

    /** @param array<string, string> $headers */
    public function __construct(private readonly array $headers = self::STRICT_HEADERS)
    {
    }

    public static function serverDefaults(): self
    {
        return new self(self::DEFAULT_HEADERS);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        foreach ($this->headers as $name => $value) {
            if (!$response->hasHeader($name)) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response;
    }
}
