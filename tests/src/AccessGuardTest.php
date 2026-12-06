<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Module\ucoreleasetest\AccessGuard;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class AccessGuardTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     * @param array<string, string> $server
     */
    private function check(array $config, string $ip, array $server = []): ?Response
    {
        $request = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => $ip] + $server);

        return (new AccessGuard(Configuration::loadFromArray($config)))->check($request);
    }


    public function testWithoutTheOptionEveryoneIsAllowed(): void
    {
        $this->assertNull($this->check([], '203.0.113.9'));
    }


    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function allowed(): iterable
    {
        yield 'ipv4 in range' => [['10.0.0.0/8'], '10.1.2.3'];
        yield 'ipv4 single address' => [['192.0.2.7'], '192.0.2.7'];
        yield 'one of several ranges' => [['10.0.0.0/8', '192.168.0.0/16'], '192.168.4.4'];
        yield 'ipv6 in range' => [['2001:db8::/32'], '2001:db8:abcd::1'];
        yield 'ipv6 loopback' => [['::1'], '::1'];
    }


    /**
     * @param list<string> $ranges
     */
    #[DataProvider('allowed')]
    public function testAnAddressInARangeIsAllowed(array $ranges, string $ip): void
    {
        $this->assertNull($this->check(['allowed.ips' => $ranges], $ip));
    }


    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function denied(): iterable
    {
        yield 'ipv4 outside' => [['10.0.0.0/8'], '11.0.0.1'];
        yield 'ipv6 outside' => [['2001:db8::/32'], '2001:db9::1'];
        yield 'ipv6 against ipv4 ranges' => [['10.0.0.0/8'], '2001:db8::1'];
        yield 'invalid range matches nothing' => [['not-a-range'], '10.0.0.1'];
    }


    /**
     * @param list<string> $ranges
     */
    #[DataProvider('denied')]
    public function testAnAddressOutsideTheRangesGets403WithoutDetails(array $ranges, string $ip): void
    {
        $response = $this->check(['allowed.ips' => $ranges], $ip);

        $this->assertNotNull($response);
        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        $this->assertStringNotContainsString('10.0.0.0', (string) $response->getContent());
        $this->assertStringNotContainsString($ip, (string) $response->getContent());
    }


    public function testForwardedHeadersCountOnlyFromATrustedProxy(): void
    {
        $server = ['HTTP_X_FORWARDED_FOR' => '10.1.1.1'];
        $config = ['allowed.ips' => ['10.0.0.0/8']];

        $this->assertNotNull($this->check($config, '203.0.113.9', $server));

        Request::setTrustedProxies(['203.0.113.9'], Request::HEADER_X_FORWARDED_FOR);
        try {
            $this->assertNull($this->check($config, '203.0.113.9', $server));
        } finally {
            Request::setTrustedProxies([], 0);
        }
    }


    public function testEveryRouteOfTheModuleIsGuarded(): void
    {
        $routes = (string) file_get_contents(__DIR__ . '/../../routing/routes/routes.yml');
        preg_match_all('/_controller: \'([^\']+)::/', $routes, $matches);

        $this->assertNotSame([], $matches[1]);
        foreach ($matches[1] as $class) {
            $relative = substr($class, strlen('SimpleSAML\Module\ucoreleasetest\\'));
            $file = __DIR__ . '/../../src/' . str_replace('\\', '/', $relative) . '.php';
            $this->assertStringContainsString('AccessGuard', (string) file_get_contents($file), $class);
        }
    }
}
