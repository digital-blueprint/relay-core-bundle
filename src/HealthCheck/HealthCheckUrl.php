<?php

declare(strict_types=1);

namespace Dbp\Relay\CoreBundle\HealthCheck;

use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class HealthCheckUrl
{
    public function __construct(
        private readonly UrlGeneratorInterface $router,
        private readonly UriSigner $signer,
        private readonly string $defaultUri,
    ) {
    }

    public function generate(string $id): string
    {
        $parts = parse_url($this->defaultUri);
        if (!isset($parts['host']) || !\in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            throw new \LogicException('Set framework.router.default_uri to the public API URL.');
        }

        // Symfony normally generates literal slashes in route parameters. Pass the encoded ID to preserve %2F.
        $url = $this->router->generate('dbp_relay_core_health', [
            'id' => rawurlencode($id),
        ], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->signer->sign($url, new \DateInterval('PT1M'));
    }
}
