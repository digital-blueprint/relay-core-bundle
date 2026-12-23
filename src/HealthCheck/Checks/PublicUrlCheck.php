<?php

declare(strict_types=1);

namespace Dbp\Relay\CoreBundle\HealthCheck\Checks;

use Dbp\Relay\CoreBundle\HealthCheck\CheckInterface;
use Dbp\Relay\CoreBundle\HealthCheck\CheckOptions;
use Dbp\Relay\CoreBundle\HealthCheck\CheckResult;
use Dbp\Relay\CoreBundle\HealthCheck\HealthCheckUrl;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class PublicUrlCheck implements CheckInterface
{
    public function __construct(
        private readonly HealthCheckUrl $url,
        private readonly HttpClientInterface $client,
        private readonly ?string $connectTo = null,
    ) {
    }

    public function getName(): string
    {
        return 'core.public_url';
    }

    public function check(CheckOptions $options): array
    {
        return [
            $this->checkEndpoint($options, 'health-probe', 'Check if the public API URL is reachable'),
            $this->checkEndpoint($options, 'health/probe', 'Check if the public API preserves encoded slashes'),
        ];
    }

    private function checkEndpoint(CheckOptions $options, string $id, string $description): CheckResult
    {
        $result = new CheckResult($description);
        if (!$options->isPublicInstance) {
            $result->set(CheckResult::STATUS_SKIPPED, 'Enable with --include-public');

            return $result;
        }

        try {
            $url = $this->url->generate($id);
        } catch (\LogicException $exception) {
            $result->set(CheckResult::STATUS_FAILURE, $exception->getMessage());

            return $result;
        }

        $requestOptions = [
            'headers' => ['Accept' => 'application/json'],
            'timeout' => 5,
            'max_duration' => 5,
            'max_redirects' => 0,
        ];
        if ($this->connectTo !== null && $this->connectTo !== '') {
            if (!preg_match('/\A(?:[a-z0-9_.-]+|\[[a-f0-9:.]+\]):([0-9]{1,5})\z/i', $this->connectTo, $matches)
                || (int) $matches[1] < 1 || (int) $matches[1] > 65535) {
                $result->set(CheckResult::STATUS_FAILURE, 'Set public_url_connect_to to a host:port pair');

                return $result;
            }
            if (!\defined('CURLOPT_CONNECT_TO')) {
                $result->set(CheckResult::STATUS_FAILURE, 'public_url_connect_to requires the PHP cURL extension');

                return $result;
            }
            // Empty source host and port match this request without changing its signed URL or Host header.
            $requestOptions['extra']['curl'][\CURLOPT_CONNECT_TO] = ['::'.$this->connectTo];
            $requestOptions['no_proxy'] = '*';
        }

        try {
            $response = $this->client->request('GET', $url, $requestOptions);
            $status = $response->getStatusCode();
            if ($status !== Response::HTTP_OK) {
                $result->set(CheckResult::STATUS_FAILURE, sprintf('Expected HTTP 200, got HTTP %d', $status));

                return $result;
            }

            $payload = $response->toArray(false);
        } catch (TransportExceptionInterface) {
            $result->set(CheckResult::STATUS_FAILURE, 'Could not reach the public health endpoint');

            return $result;
        } catch (DecodingExceptionInterface) {
            $result->set(CheckResult::STATUS_FAILURE, 'The public health endpoint did not return a JSON object');

            return $result;
        }

        if (($payload['status'] ?? null) !== 'ok' || !\array_key_exists('error', $payload)
            || $payload['error'] !== null || ($payload['id'] ?? null) !== $id) {
            $result->set(CheckResult::STATUS_FAILURE, 'Unexpected response from the public health endpoint');
        } else {
            $result->set(CheckResult::STATUS_SUCCESS);
        }

        return $result;
    }
}
