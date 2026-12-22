<?php

use Grip\PakketdienstQls\AuthenticationException;
use Grip\PakketdienstQls\Client;
use Grip\PakketdienstQls\TokenProvider;
use Grip\PakketdienstQls\TokenStorage;
use PHPUnit\Framework\TestCase;

class ClientTest extends TestCase
{

    public function testBasicAuthStillWorks()
    {
        $client = new FakeClient('user', 'pass');
        $client->responses = [[200, '{"data":[]}']];

        $this->assertSame(['data' => []], $client->get('companies'));
        $this->assertSame('Basic ' . base64_encode('user:pass'), $client->requests[0]['authorization']);
    }

    public function testAccessKeyIsExchangedForReusedToken()
    {
        $provider = $this->createProvider([[200, self::tokenResponse('t1', 1800)]]);
        $client = FakeClient::createWithTokenProvider($provider);
        $client->responses = [[200, '{"id":1}'], [200, '{"id":2}']];

        $client->get('one');
        $this->assertSame(['id' => 2], $client->post('two', ['a' => 'b']));

        $this->assertSame(['Bearer t1', 'Bearer t1'], array_column($client->requests, 'authorization'));
        $this->assertSame('{"a":"b"}', $client->requests[1]['content']);
        $this->assertCount(1, $provider->requests);
        $this->assertSame(
            ['grant_type' => 'client_credentials', 'client_id' => 'id', 'client_secret' => 'secret'],
            json_decode($provider->requests[0], true)
        );
    }

    public function testExpiredTokenIsRenewed()
    {
        $provider = $this->createProvider([
            [200, self::tokenResponse('t1', 30)], // within the expiry margin
            [200, self::tokenResponse('t2', 1800)]
        ]);

        $this->assertSame('t1', $provider->getAccessToken());
        $this->assertSame('t2', $provider->getAccessToken());
        $this->assertSame('t2', $provider->getAccessToken());
    }

    public function testTokenIsSharedUsingStorage()
    {
        $storage = new MemoryTokenStorage();
        $this->createProvider([[200, self::tokenResponse('t1', 1800)]], $storage)->getAccessToken();

        $second = $this->createProvider([], $storage);
        $this->assertSame('t1', $second->getAccessToken());
        $this->assertCount(0, $second->requests);
    }

    public function testRejectedTokenIsRenewedOnce()
    {
        $provider = $this->createProvider([
            [200, self::tokenResponse('t1', 1800)],
            [200, self::tokenResponse('t2', 1800)]
        ]);
        $client = FakeClient::createWithTokenProvider($provider);
        $client->responses = [[401, ''], [200, '{"id":1}']];

        $this->assertSame(['id' => 1], $client->get('one'));
        $this->assertSame(['Bearer t1', 'Bearer t2'], array_column($client->requests, 'authorization'));
    }

    public function testPersistentRejectionThrows()
    {
        $provider = $this->createProvider([
            [200, self::tokenResponse('t1', 1800)],
            [200, self::tokenResponse('t2', 1800)]
        ]);
        $client = FakeClient::createWithTokenProvider($provider);
        $client->responses = [[401, ''], [401, '']];

        $this->expectException(AuthenticationException::class);
        $client->get('one');
    }

    public function testInvalidAccessKeyThrowsWithoutLeakingTheResponse()
    {
        $provider = $this->createProvider([[401, '{"error":"secret"}']]);

        try {
            $provider->getAccessToken();
            $this->fail('Expected an AuthenticationException');
        } catch (AuthenticationException $e) {
            $this->assertStringContainsString('401', $e->getMessage());
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }
    }

    private static function tokenResponse($accessToken, $expiresIn)
    {
        return json_encode([
            'data' => ['token_type' => 'Bearer', 'access_token' => $accessToken, 'expires_in' => $expiresIn],
            'errors' => [],
            'meta' => []
        ]);
    }

    private function createProvider(array $responses, $storage = null)
    {
        $provider = new FakeTokenProvider('id', 'secret', $storage);
        $provider->responses = $responses;
        return $provider;
    }
}

class FakeClient extends Client
{
    public $responses = [];
    public $requests = [];

    protected function sendRequest($method, $endpoint, $authorization, $content = null)
    {
        $this->requests[] = compact('method', 'endpoint', 'authorization', 'content');
        return array_shift($this->responses);
    }
}

class FakeTokenProvider extends TokenProvider
{
    public $responses = [];
    public $requests = [];

    protected function sendTokenRequest($body)
    {
        $this->requests[] = $body;
        return array_shift($this->responses);
    }
}

class MemoryTokenStorage implements TokenStorage
{
    private $tokenData;

    public function load()
    {
        return $this->tokenData;
    }

    public function save(array $tokenData)
    {
        $this->tokenData = $tokenData;
    }
}
