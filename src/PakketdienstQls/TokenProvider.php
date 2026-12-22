<?php

namespace Grip\PakketdienstQls;

/**
 * Obtains access tokens for a client ID + client secret (OAuth client credentials).
 */
class TokenProvider
{

    const TOKEN_URI = 'https://api.qls.nl/2026-1/auth/token';

    /**
     * Number of seconds before the actual expiry at which a token is renewed
     */
    const EXPIRY_MARGIN = 60;

    /**
     * @var string
     */
    private $clientId;

    /**
     * @var string
     */
    private $clientSecret;

    /**
     * @var TokenStorage|null
     */
    private $storage;

    /**
     * @var array|null
     */
    private $tokenData;

    /**
     * @param string $clientId
     * @param string $clientSecret
     * @param TokenStorage|null $storage if omitted, a token is only reused by this instance
     */
    public function __construct($clientId, $clientSecret, $storage = null)
    {
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->storage = $storage;
    }

    /**
     * @param bool $forceRefresh request a new token, even if the current one has not expired
     * @return string
     * @throws AuthenticationException
     */
    public function getAccessToken($forceRefresh = false)
    {
        if (!$forceRefresh) {

            if ($this->isValid($this->tokenData)) {
                return $this->tokenData['access_token'];
            }

            $storedData = $this->storage ? $this->storage->load() : null;

            if ($this->isValid($storedData)) {
                $this->tokenData = $storedData;
                return $storedData['access_token'];
            }
        }

        $this->tokenData = $this->requestToken();

        if ($this->storage) {
            $this->storage->save($this->tokenData);
        }

        return $this->tokenData['access_token'];
    }

    /**
     * @param mixed $tokenData
     * @return bool
     */
    private function isValid($tokenData)
    {
        return is_array($tokenData)
            && !empty($tokenData['access_token'])
            && isset($tokenData['expires'])
            && $tokenData['expires'] - self::EXPIRY_MARGIN > time();
    }

    /**
     * @return array
     * @throws AuthenticationException
     */
    private function requestToken()
    {
        $now = time();

        list($statusCode, $body) = $this->sendTokenRequest(json_encode([
            'grant_type' => 'client_credentials',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret
        ]));

        // the token is wrapped in a 'data' element, next to 'errors' and 'meta'
        $res = $body ? json_decode($body, true) : null;
        $data = isset($res['data']) ? $res['data'] : null;

        if ($statusCode < 200 || $statusCode > 299 || !is_array($data) || empty($data['access_token'])) {

            // do not include the response body, it might contain credentials
            throw new AuthenticationException('Could not obtain a QLS access token (HTTP status ' . ($statusCode ?: 'none') . ')');
        }

        return [
            'access_token' => $data['access_token'],
            // without a known lifetime, the token is not reused beyond the current call
            'expires' => $now + (isset($data['expires_in']) ? (int)$data['expires_in'] : 0)
        ];
    }

    /**
     * @param string $body
     * @return array HTTP status code (0 if there is no response) and response body
     */
    protected function sendTokenRequest($body)
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Accept: application/json\r\nContent-Type: application/json",
                'content' => $body,
                'ignore_errors' => true,
                'follow_location' => 0,
                'timeout' => 15
            ]
        ]);

        $http_response_header = null;

        $responseBody = file_get_contents(static::TOKEN_URI, false, $context);

        $statusCode = $http_response_header ? (int)explode(' ', $http_response_header[0])[1] : 0;

        return [$statusCode, $responseBody];
    }
}
