<?php

namespace Grip\PakketdienstQls;

use Grip\PakketdienstQls\Model\Company;
use Grip\PakketdienstQls\Model\Product;
use Grip\PakketdienstQls\Model\ServicePoint;
use Grip\PakketdienstQls\Model\Shipment;

class Client
{

    /**
     * @var string
     */
    const BASE_URI = 'https://api.pakketdienstqls.nl';

    private $username;

    private $password;

    /**
     * @var TokenProvider|null
     */
    private $tokenProvider;

    /**
     * Create a client that uses basic auth. QLS ends support for basic auth on
     * February 1st 2027, use createWithAccessKey() instead.
     *
     * @param string $username
     * @param string $password
     */
    public function __construct($username, $password)
    {
        $this->username = $username;
        $this->password = $password;
    }

    /**
     * Create a client that uses an access key (client ID + client secret).
     *
     * @param string $clientId
     * @param string $clientSecret
     * @param TokenStorage|null $tokenStorage keeps the access token between processes
     * @return static
     */
    public static function createWithAccessKey($clientId, $clientSecret, $tokenStorage = null)
    {
        return static::createWithTokenProvider(new TokenProvider($clientId, $clientSecret, $tokenStorage));
    }

    /**
     * @param TokenProvider $tokenProvider
     * @return static
     */
    public static function createWithTokenProvider(TokenProvider $tokenProvider)
    {
        $client = new static(null, null);
        $client->tokenProvider = $tokenProvider;

        return $client;
    }

    /**
     * @param string $method
     * @param string $endpoint
     * @param array $data
     * @return array|null
     * @throws AuthenticationException if an access key is used and it is not accepted
     */
    public function request($method, $endpoint, $data = [])
    {

        $method = strtoupper($method);
        $content = $method === 'POST' ? json_encode($data) : null;

        if ($this->tokenProvider) {

            $authorization = 'Bearer ' . $this->tokenProvider->getAccessToken();
            list($statusCode, $json) = $this->sendRequest($method, $endpoint, $authorization, $content);

            if ($statusCode === 401) {

                // the token might have been revoked before it expired: retry once with a new one
                $authorization = 'Bearer ' . $this->tokenProvider->getAccessToken(true);
                list($statusCode, $json) = $this->sendRequest($method, $endpoint, $authorization, $content);
            }

            if ($statusCode === 401) {
                throw new AuthenticationException('The QLS API did not accept the access token');
            }
        } else {

            $authorization = 'Basic ' . base64_encode("$this->username:$this->password");
            list(, $json) = $this->sendRequest($method, $endpoint, $authorization, $content);
        }

        $res = null;

        if ($json) {

            $res = json_decode($json, true);
        }

        return $res;
    }

    /**
     * @param string $method
     * @param string $endpoint
     * @param string $authorization
     * @param string|null $content
     * @return array HTTP status code (0 if there is no response) and response body
     */
    protected function sendRequest($method, $endpoint, $authorization, $content = null)
    {
        $headers = [];
        $headers[] = 'Authorization: ' . $authorization;
        $headers[] = 'Accept: application/json';
        $headers[] = 'Content-Type: application/json';

        $options = [
            'http' => [
                'header' => implode("\r\n", $headers),
                'method' => $method,
                'ignore_errors' => true
            ]
        ];

        if ($content !== null) {
            $options['http']['content'] = $content;
        }

        $context = stream_context_create($options);

        $http_response_header = null;

        $body = file_get_contents(static::BASE_URI . '/' . $endpoint, false, $context);

        $statusCode = $http_response_header ? (int)explode(' ', $http_response_header[0])[1] : 0;

        return [$statusCode, $body];
    }

    /**
     * Send a GET request.
     *
     * @param string $endpoint
     *
     * @return array
     */
    public function get($endpoint)
    {
        return $this->request('GET', $endpoint);
    }

    /**
     * Send a GET request.
     *
     * @param string $endpoint
     *
     * @return array
     */
    public function post($endpoint, $data)
    {
        return $this->request('POST', $endpoint, $data);
    }

    /**
     * Get companies.
     *
     * @param int $page = 1
     *
     * @return Company[]
     */
    public function getCompanies($page = 1)
    {
        $companies = [];

        $res = $this->get("companies?page=$page");

        if ($res) {

            $parser = new ObjectTranscoder();

            foreach ($res['data'] as $companyData) {

                $company = $parser->parseCompanyData($companyData);

                $companies[] = $company;
            }
        }

        return $companies;
    }

    /**
     * @param string $companyId
     * @return Company
     */
    public function getCompanyById($companyId)
    {
        $company = null;

        $res = $this->get("companies/$companyId");

        if ($res && isset($res['data'])) {

            $companyData = $res['data'];

            $parser = new ObjectTranscoder();

            $company = $parser->parseCompanyData($companyData);
        }

        return $company;
    }

    /**
     * Get brands by company id.
     * @param string $companyId
     * @return Brand[]
     */
    public function getBrandsByCompanyId($companyId)
    {

        $brands = [];

        $res = $this->get("companies/$companyId/brands");

        if ($res) {

            $parser = new ObjectTranscoder();

            foreach ($res['data'] as $brandData) {

                $brand = $parser->parseBrandData($brandData);

                $brands[] = $brand;
            }
        }

        return $brands;
    }

    /**
     * Get brand by id.
     * @param string $companyId
     * @param string $brandId
     * @return Brand
     */
    public function getBrandById($companyId, $brandId)
    {
        $brand = null;

        $res = $this->get("companies/$companyId/brands/$brandId");

        if ($res && isset($res['data'])) {

            $brandData = $res['data'];

            $parser = new ObjectTranscoder();

            $brand = $parser->parseBrandData($brandData);
        }

        return $brand;
    }

    /**
     * Get products.
     * @return Product[]
     */
    public function getProductsByCompanyId($companyId)
    {
        $products = [];

        $res = $this->get("companies/$companyId/products");

        if ($res && isset($res['data'])) {

            $parser = new ObjectTranscoder();

            foreach ($res['data'] as $productData) {

                $product = $parser->parseProductData($productData);

                $products[] = $product;
            }
        }

        return $products;
    }

    /**
     * Get service points for a postal code
     * @param string $companyId
     * @param string $country
     * @param string $postalCode
     * @return ServicePoint[]
     */
    public function getServicePoints($companyId, $country, $postalCode)
    {

        $servicePoints = [];

        $res = $this->get("companies/$companyId/service-points/$country/$postalCode");

        if ($res) {

            $parser = new ObjectTranscoder();

            foreach ($res['data'] as $servicePointData) {

                $servicePoint = $parser->parseServicePointData($servicePointData);

                $servicePoints[] = $servicePoint;
            }
        }

        return $servicePoints;
    }

    /**
     * Get service points for a specific product
     * @param string $companyId
     * @param int $productId
     * @param string $country
     * @param string $postalCode
     * @return ServicePoint[]
     */
    public function getServicePointsByProduct($companyId, $productId, $country, $postalCode)
    {

        $servicePoints = [];

        $endpoint = "companies/$companyId/products/$productId/service-points/$country/$postalCode";

        $res = $this->get($endpoint);

        if ($res) {

            $parser = new ObjectTranscoder();

            foreach ($res['data'] as $servicePointData) {

                $servicePoint = $parser->parseServicePointData($servicePointData);

                $servicePoints[] = $servicePoint;
            }
        }

        return $servicePoints;
    }

    /**
     * Create a shipment
     * @param string $companyId
     * @param Shipment $shipment
     * @return Shipment The created shipment
     * @throws \Exception If the response format is unexpected
     */
    public function createShipment($companyId, $shipment)
    {

        $createdShipment = null;

        $transcoder = new ObjectTranscoder();

        $shipmentData = $transcoder->getShipmentData($shipment);

        $res = $this->post("v2/companies/$companyId/shipments", $shipmentData);

        if ($res) {

            if (isset($res['data'])) {

                $createdShipment = $transcoder->parseShipmentData($res['data']);
            } else {
                // Handle the case where 'data' is not set in the response
                // This could be an error or a different structure than expected
                throw new \Exception("Unexpected response format: " . json_encode($res));
            }
        }

        return $createdShipment;
    }

    /**
     * Get a shipment by id
     * @param string $companyId
     * @param string $shipmentId
     * @param bool $returnShipmentLabel
     * @return Shipment
     */
    public function getShipmentById($companyId, $shipmentId, $returnShipmentLabel = false)
    {
        $shipment = null;

        $endpoint = "companies/$companyId/shipments/$shipmentId";

        if ($returnShipmentLabel) {
            $endpoint .= '?returnShipmentLabel=true';
        }

        $res = $this->get($endpoint);

        if ($res && isset($res['data'])) {

            $transcoder = new ObjectTranscoder();

            $shipment = $transcoder->parseShipmentData($res['data']);
        }

        return $shipment;
    }

    /**
     * Get a shipment by id
     * @param string $companyId
     * @return WebhookType[]
     */
    public function getWebhookTypes($companyId)
    {
        $webhookTypes = [];

        $endpoint = "v2/companies/$companyId/webhook-types";

        $res = $this->get($endpoint);

        if ($res && isset($res['data']) && is_array($res['data'])) {

            $transcoder = new ObjectTranscoder();

            foreach ($res['data'] as $data) {
                $webhookType = $transcoder->parseWebhookTypeData($data);

                if ($webhookType) {
                    $webhookTypes[] = $webhookType;
                }
            }
        }

        return $webhookTypes;
    }

    /**
     * Create a webhook
     * @param mixed $companyId
     * @param mixed $url
     * @param mixed $typeId
     * @return Webhook
     */
    public function createWebhook($companyId, $url, $typeId)
    {

        $createdWebhook = null;

        $transcoder = new ObjectTranscoder();

        $webhookData = [];
        $webhookData['url'] = $url;
        $webhookData['type_id'] = $typeId;

        $res = $this->post("v2/companies/$companyId/webhooks", $webhookData);

        if ($res) {

            if (isset($res['id'])) {

                $createdWebhook = $transcoder->parseWebhookData($res);
            }
        }

        return $createdWebhook;
    }

    /**
     * Get a shipment by id
     * @param string $companyId
     * @return WebhookType[]
     */
    public function getWebhooks($companyId)
    {
        $webhooks = [];

        $endpoint = "v2/companies/$companyId/webhooks";

        $res = $this->get($endpoint);

        if ($res && isset($res['data']) && is_array($res['data'])) {

            $transcoder = new ObjectTranscoder();

            foreach ($res['data'] as $data) {
                $webhook = $transcoder->parseWebhookData($data);

                if ($webhook) {
                    $webhooks[] = $webhook;
                }
            }
        }

        return $webhooks;
    }

    /**
     * Delete a webhook
     * @param string $companyId
     * @param string $webhookId
     * @return bool
     */
    public function deleteWebhook($companyId, $webhookId)
    {
        $res = $this->request('DELETE', "v2/companies/$companyId/webhooks/$webhookId");

        return $res;
    }
}
