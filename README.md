# A PHP client for QLS Pakketdienst

This library provides a PHP client API for QLS Pakketdienst.

# Installing

The library can be installed using Composer:

```sh
$ composer require grip/pakketdienstqls
```

# Usage
Creating a client instance and get available products

```php
$client = \Grip\PakketdienstQls\Client::createWithAccessKey($clientId, $clientSecret);

// determine available products and product combinations
var_dump($client->getProductsByCompanyId($companyId));
```

## Authentication

Create an access key (client ID + client secret) in my.qls.nl: Profile > API access.
The client exchanges it for an access token, which is valid for a limited time, and
renews that token when needed. An `AuthenticationException` is thrown if QLS does
not accept the access key.

By default a token is only reused by the same client instance. Pass an
implementation of `TokenStorage` to share it between processes:

```php
$client = \Grip\PakketdienstQls\Client::createWithAccessKey($clientId, $clientSecret, $tokenStorage);
```

Basic auth (`new \Grip\PakketdienstQls\Client($username, $password)`) still works,
but QLS ends support for it on February 1st 2027.

## Examples

Creating a shipment

```php
$shipment = new \Grip\PakketdienstQls\Model\Shipment();

$receiver = new \Grip\PakketdienstQls\Model\Contact();
$receiver->setName('John Doe');
$receiver->setStreet('Main Street');
$receiver->setHouseNumber('123');
$receiver->setPostalCode('1234AB');
$receiver->setLocality('Amsterdam');
$receiver->setCountry('NL');

$shipment->setReceiverContact($receiver);
$shipment->setProductId($productId);
$shipment->setProductCombinationId($productCombinationId);
$shipment->setWeight(1000); // weight in grams
$shipment->setReference('Order #12345');

// store shipment and get PDF label url
$createdShipment = $client->createShipment($companyId, $shipment);
echo $createdShipment->getLabelPdfUrl();
```

Retrieving a shipment to determine its shipment status

```php
$shipment = $client->getShipmentById($companyId, $shipmentId);
// determine shipment status
$status = $shipment->getStatus();
echo $status;
```

Find pickup location points near a postal code

```php
// get service points near a postal code
$productId = 81; // PostNL Pakje Servicepunt
$servicePoints = $client->getServicePointsByProduct($companyId, $productId, 'NL', '2245AD');
var_dump($servicePoints);
```

Find companies to work with

```php
$pageId = 1;
do {
    $companies = $client->getCompanies($pageId);
    foreach ($companies as $company) {
        var_dump($company);
    }
    $page++;
} while ($companies);
```

Get registered webhooks for a company
```php
$webhooks = $client->getWebhooks($companyId);
var_dump($webhooks);
```

Determine webhook types and register a new webhook
```php
$webhookTypes = $client->getWebhookTypes($companyId);
var_dump($webhookTypes);
$client->createWebhook($companyId, 'https://example.com/webhook', $webhookType);
```

# History

v1.2.0

- added support for access keys (OAuth client credentials) using Client::createWithAccessKey()

v1.1.0

- ObjectTranscoder now parses Dimensions and ProductCombination when parsing Shipment data

v1.0.0
- initial release