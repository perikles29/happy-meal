<?php

declare(strict_types=1);

namespace App\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * JWT Authentication Middleware
 */
class AuthMiddleware implements MiddlewareInterface
{
    private array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $authHeader = $request->getHeader('Authorization')[0] ?? '';

        if (empty($authHeader) || !str_starts_with($authHeader, 'Bearer ')) {
            return $this->unauthorizedResponse('Token erforderlich');
        }

        $token = substr($authHeader, 7);

        try {
            $decoded = JWT::decode(
                $token,
                new Key($this->config['jwt']['secret'], $this->config['jwt']['algorithm'])
            );

            // Add user data to request
            $request = $request->withAttribute('user', (array) $decoded);
            $request = $request->withAttribute('user_id', $decoded->user_id ?? null);
            $request = $request->withAttribute('family_id', $decoded->family_id ?? null);

            return $handler->handle($request);
        } catch (\Exception $e) {
            return $this->unauthorizedResponse('Ungültiger Token');
        }
    }

    private function unauthorizedResponse(string $message): ResponseInterface
    {
        $response = new \Slim\Psr7\Response();
        $response->getBody()->write(json_encode([
            'success' => false,
            'error' => $message,
        ]));
        return $response
            ->withStatus(401)
            ->withHeader('Content-Type', 'application/json');
    }

    /**
     * Generate JWT token
     */
    public static function generateToken(array $payload, array $config): string
    {
        $payload['iat'] = time();
        $payload['exp'] = time() + $config['jwt']['expiry'];

        return JWT::encode($payload, $config['jwt']['secret'], $config['jwt']['algorithm']);
    }
}
