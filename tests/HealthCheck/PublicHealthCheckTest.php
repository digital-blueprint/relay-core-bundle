<?php

declare(strict_types=1);

namespace Dbp\Relay\CoreBundle\Tests\HealthCheck;

use Dbp\Relay\CoreBundle\HealthCheck\Checks\PublicUrlCheck;
use Dbp\Relay\CoreBundle\HealthCheck\HealthCheckCommand;
use Dbp\Relay\CoreBundle\HealthCheck\HealthCheckUrl;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;

class PublicHealthCheckTest extends WebTestCase
{
    private const PUBLIC_URL = 'https://relay.example.test';

    public function testPublicCheckOnlySendsRequestsWhenEnabled(): void
    {
        $browser = self::createClient();
        $requests = [];
        $client = new MockHttpClient(function (string $method, string $url) use ($browser, &$requests): MockResponse {
            $requests[] = parse_url($url, PHP_URL_PATH);
            $browser->request($method, $url);
            $response = $browser->getResponse();

            return new MockResponse((string) $response->getContent(), ['http_code' => $response->getStatusCode()]);
        });
        $command = (new Application($browser->getKernel()))->find('dbp:relay:core:check-health');
        self::assertInstanceOf(HealthCheckCommand::class, $command);
        $command->setChecks([new PublicUrlCheck($this->createHealthCheckUrl(), $client)]);
        $tester = new CommandTester($command);

        $this->assertSame(0, $tester->execute(['--only' => 'core.public_url']));
        $this->assertSame([], $requests);
        $this->assertSame(2, substr_count($tester->getDisplay(), 'SKIPPED'));

        $this->assertSame(0, $tester->execute(['--only' => 'core.public_url', '--include-public' => true]));
        $this->assertSame(['/_health/health-probe', '/_health/health%2Fprobe'], $requests);
        $this->assertSame(2, substr_count($tester->getDisplay(), 'SUCCESS'));
    }

    public function testEndpointRejectsUnsignedExpiredAndRewrittenUrls(): void
    {
        $browser = self::createClient();
        $url = $this->createHealthCheckUrl()->generate('health/probe');
        $browser->request('GET', self::PUBLIC_URL.'/_health/health-probe');
        self::assertResponseStatusCodeSame(403);

        $expiredUrl = $this->createSigner()->sign(self::PUBLIC_URL.'/_health/health-probe', time() - 1);
        $browser->request('GET', $expiredUrl);
        self::assertResponseStatusCodeSame(403);

        $browser->request('GET', str_replace('health%2Fprobe', 'health/probe', $url));
        self::assertResponseStatusCodeSame(403);
    }

    private function createHealthCheckUrl(): HealthCheckUrl
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $router->setContext(RequestContext::fromUri(self::PUBLIC_URL));

        return new HealthCheckUrl($router, $this->createSigner(), self::PUBLIC_URL);
    }

    private function createSigner(): UriSigner
    {
        return new UriSigner((string) self::getContainer()->getParameter('kernel.secret'));
    }
}
