# Getting started with IXR 1.8

XML-RPC lets a client call a named method on another computer. The client sends
an HTTP POST containing the method name and parameters as XML. The server
runs a PHP callback and sends back a value or a fault. IXR handles the XML
in both directions.

This example runs both programs on your machine. You will build a small
dictionary and look up a term from PHP or Python.

## Install

In an empty directory with PHP 5.4 or later, the XML extension and a
compatible version of Composer, run

```sh
composer require "kissifrot/php-ixr:^1.8.10"
mkdir public
```

## Publish a method

Save this as `public/rpc.php`. Only the files in `public/` will be served.

```php
<?php
use IXR\Message\Error;
use IXR\Server\Server;

require dirname(__DIR__) . '/vendor/autoload.php';

function lookup($term)
{
    if (!is_string($term)) {
        return new Error(-32602, 'Expected one string');
    }

    $entries = [
        'RPC' => 'Remote procedure call',
        'XML' => 'Extensible Markup Language',
    ];

    return isset($entries[$term]) ? $entries[$term] : new Error(1001, 'Unknown term');
}

new Server(['dictionary.lookup' => 'lookup']);
```

The key is the public method name. The value identifies the PHP function
that handles it. By default, constructing a server processes the request,
writes the response and exits. Send no output before that point.

Start PHP's development server and leave it running.

```sh
php -S 127.0.0.1:8080 -t public
```

## Call it from PHP

Save this as `client.php` next to `composer.json`.

```php
<?php
use IXR\Client\Client;

require __DIR__ . '/vendor/autoload.php';

$client = new Client('http://127.0.0.1:8080/rpc.php');
$term = isset($argv[1]) ? $argv[1] : 'RPC';
if (!$client->query('dictionary.lookup', $term)) {
    fprintf(STDERR, "%d: %s\n", $client->getErrorCode(), $client->getErrorMessage());
    exit(1);
}

echo $client->getResponse(), PHP_EOL;
```

In a second terminal, run both commands from the project directory.

```sh
php client.php RPC
php client.php XYZ
```

The first prints `Remote procedure call`. The second prints
`1001: Unknown term` and exits with status 1. Check `query()` before
reading the result. A successful method can return `false`.

## Try another language

Use Python 3's standard library to inspect the same endpoint independently
of the PHP client.

```python
from xmlrpc.client import ServerProxy

with ServerProxy("http://127.0.0.1:8080/rpc.php") as server:
    print(server.system.listMethods())
    print(server.dictionary.lookup("XML"))
```

The method list includes `dictionary.lookup`. The second call prints
`Extensible Markup Language`.

## Next steps

- [Read the manual](manual.md) to batch lookups or add method descriptions.
- [Look up a class](reference.md) by its current or historical name.
- [Explore a service from Python](examples.md) and trace requests.
- [Explore IXR 2.0](https://github.com/kissifrot/php-ixr/tree/2.0.3/docs) or [upgrade from 1.x](https://github.com/kissifrot/php-ixr/blob/2.0.3/UPGRADE.md).
- [Return to the project README](../README.md).

## Origins

Simon Willison and Incutio developed the original IXR library. This guide
and manual revisit the topics of their [archived site](https://web.archive.org/web/20160115201135/http://scripts.incutio.com/xmlrpc/),
[beginner's guide](https://web.archive.org/web/20160126184328/http://scripts.incutio.com/xmlrpc/beginners.php)
and [manual](https://web.archive.org/web/20160112084921/http://scripts.incutio.com/xmlrpc/manual.php)
for the 1.8.10 API. The local dictionary takes inspiration from the
[Jargon File and FOLDOC demonstrations](https://web.archive.org/web/20160315075358/http://scripts.incutio.com/xmlrpc/services.php).

### Finding an archived topic

The table follows the original manual index. Examples use local data,
PHP 5.4+ and Python 3. Historical service names are documented separately
from the working examples.

| Archived chapter | Current documentation |
| --- | --- |
| [XML-RPC overview](https://web.archive.org/web/20150427095151/http://scripts.incutio.com/xmlrpc/xml-rpc-overview.php) | [Requests and responses](manual.md#requests-and-responses), [data types](manual.md#data-types) |
| [Library features](https://web.archive.org/web/20150427034144/http://scripts.incutio.com/xmlrpc/library-features.php) | [System methods](manual.md#servers), [fault codes](manual.md#results-and-faults) |
| [Basic client](https://web.archive.org/web/20151104063845/http://scripts.incutio.com/xmlrpc/basic-client-construction.php) | [First call](#call-it-from-php), [structured results](examples.md#follow-a-result-from-php), [debugging](manual.md#debugging) |
| [Basic server](https://web.archive.org/web/20151127011605/http://scripts.incutio.com/xmlrpc/basic-server-construction.php) | [Function callbacks](#publish-a-method), [subclasses](manual.md#subclassing-server), [dates and binary data](manual.md#data-types) |
| [Advanced client](https://web.archive.org/web/20160303015158/http://scripts.incutio.com/xmlrpc/advanced-client-construction.php) | [Multicall](manual.md#multicall) |
| [Advanced server](https://web.archive.org/web/20151104064438/http://scripts.incutio.com/xmlrpc/advanced-server-construction.php) | [Introspection](manual.md#introspection), [service subclass](examples.md#start-the-service) |
| Classes | [Class reference and name mapping](reference.md) |
| [Python tutorial](https://web.archive.org/web/20160303215351/http://scripts.incutio.com/xmlrpc/jargon-file-with-python.php) | [Discovery, search and debugging](examples.md#inspect-the-service-from-python), [historical services](examples.md#historical-services) |
