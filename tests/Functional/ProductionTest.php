<?php

namespace Fluxor\Tests\Functional;

use Fluxor\Core\Http\Fetch;

class ProductionTest extends HttpTestCase
{
    public function testRenderedCsrfFieldValidates(): void
    {
        $form = $this->request('GET', '/csrf');
        $cookie = 'Cookie: ' . \explode(';', $form['headers']['set-cookie'])[0];
        $this->assertSame(1, \preg_match('/name="([^"]+)" value="([^"]+)"/', $form['body'], $m));

        $post = fn(string $body) => \json_decode($this->request('POST', '/csrf', [$cookie], $body)['body'], true);

        $this->assertSame(['valid' => true], $post("{$m[1]}={$m[2]}"));
        $this->assertSame(['valid' => true], $post("csrf_token={$m[2]}"));
        $this->assertSame(['valid' => false], $post("{$m[1]}=wrong"));
        $this->assertSame(['valid' => false], $post("{$m[1]}[]={$m[2]}"));
        $this->assertSame(['valid' => false], $post(''));
    }

    public function testHandlerExceptionIsLoggedButNotExposed(): void
    {
        $response = $this->request('GET', '/boom');

        $this->assertSame(500, $response['status']);
        $this->assertStringNotContainsString('boom-marker', $response['body']);
        $this->assertStringContainsString('boom-marker', self::errorLog());
    }

    public function testAbortRendersEscapedErrorPage(): void
    {
        $response = $this->request('GET', '/abort');

        $this->assertSame(400, $response['status']);
        $this->assertStringStartsWith('text/html', $response['headers']['content-type']);
        $this->assertStringContainsString('bad &lt;script&gt;', $response['body']);
        $this->assertStringNotContainsString('<script>', $response['body']);
    }

    public function testScalarJsonBodyIsIgnored(): void
    {
        $response = $this->request('POST', '/echo', ['Content-Type: application/json'], '5');

        $this->assertSame(200, $response['status']);
        $this->assertSame([], \json_decode($response['body'], true)['json']);
    }

    public function testFetchSendsArrayBodyAsJson(): void
    {
        $data = Fetch::post(self::$base . '/echo', ['a' => 1])->getJson();

        $this->assertSame(['type' => 'application/json', 'json' => ['a' => 1]], $data);
    }

    public function testAllowlistEchoesOnlyTheMatchingOrigin(): void
    {
        $response = $this->request('GET', '/open', ['Origin: https://two.example']);

        $this->assertSame('https://two.example', $response['headers']['access-control-allow-origin']);
        $this->assertSame('Origin', $response['headers']['vary']);
        $this->assertSame(403, $this->request('GET', '/open', ['Origin: https://evil.example'])['status']);
    }

    public function testSameOriginPostIsNotTreatedAsCors(): void
    {
        $response = $this->request('POST', '/open', ['Origin: ' . self::$base]);

        $this->assertSame('posted', $response['body']);
        $this->assertArrayNotHasKey('access-control-allow-origin', $response['headers']);
    }

    public function testRouteCorsPolicyIsEnforced(): void
    {
        $allowed = $this->request('GET', '/restricted', ['Origin: https://only.example']);
        $this->assertSame('restricted', $allowed['body']);
        $this->assertSame('https://only.example', $allowed['headers']['access-control-allow-origin']);

        // Allowed globally, but not by this route.
        $denied = $this->request('GET', '/restricted', ['Origin: https://one.example']);
        $this->assertSame(403, $denied['status']);
        $this->assertStringNotContainsString('restricted', $denied['body']);
    }

    public function testRouteCorsPolicyAppliesToPreflight(): void
    {
        $preflight = fn(string $path, string $origin) => $this->request('OPTIONS', $path, [
            "Origin: {$origin}",
            'Access-Control-Request-Method: GET',
        ]);

        $allowed = $preflight('/restricted', 'https://only.example');
        $this->assertSame(204, $allowed['status']);
        $this->assertSame('GET', $allowed['headers']['access-control-allow-methods']);
        $this->assertSame(403, $preflight('/restricted', 'https://one.example')['status']);
        $this->assertSame(204, $preflight('/open', 'https://one.example')['status']);
    }

    public function testDownloadEscapesTheFileName(): void
    {
        $response = $this->request('GET', '/download');

        $this->assertSame("content\n", $response['body']);
        $this->assertSame(
            "attachment; filename=\"a__ x=_relat_rio.txt\"; filename*=UTF-8''" . \rawurlencode('a"_ x="relatório.txt'),
            $response['headers']['content-disposition']
        );
        $this->assertSame(404, $this->request('GET', '/download-missing')['status']);
    }

    public function testJsonEncodingProblemsAreNotSilent(): void
    {
        $invalid = $this->request('GET', '/json-invalid-utf8');
        $this->assertSame(200, $invalid['status']);
        $this->assertSame(['name' => "a\u{FFFD}"], \json_decode($invalid['body'], true));

        $this->assertSame(500, $this->request('GET', '/json-unencodable')['status']);
    }
}
