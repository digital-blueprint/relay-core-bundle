<?php

declare(strict_types=1);

namespace Dbp\Relay\CoreBundle\HealthCheck;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;

final class HealthCheckController
{
    public function __construct(private readonly UriSigner $signer)
    {
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $headers = ['Cache-Control' => 'no-store'];
        if (!$this->signer->checkRequest($request)) {
            return new JsonResponse(
                ['status' => 'error', 'error' => 'Invalid or expired health check URL'],
                Response::HTTP_FORBIDDEN,
                $headers
            );
        }

        return new JsonResponse(
            ['status' => 'ok', 'error' => null, 'id' => $id],
            Response::HTTP_OK,
            $headers
        );
    }
}
