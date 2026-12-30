# Incutio XML-RPC library (IXR)

[![PHP CI](https://github.com/kissifrot/php-ixr/actions/workflows/ci.yml/badge.svg?branch=1.x)](https://github.com/kissifrot/php-ixr/actions/workflows/ci.yml?query=branch%3A1.x)

**Note**: _This is a fork of the original Incutio XML-RPC library (IXR) SVN repo hosted on <https://code.google.com/p/php-ixr/>_

All credits go to Incutio.

[Getting started](docs/README.md) · [IXR 1.8 manual](docs/manual.md) · [Class reference](docs/reference.md) · [Examples](docs/examples.md)

## Introduction

The Incutio XML-RPC library (IXR) is designed primarily for ease of use. It incorporates both client and server classes, and is designed to hide as much of the workings of XML-RPC from the user as possible. A key feature of the library is automatic type conversion from PHP types to XML-RPC types and vice versa. This should enable developers to write web services with very little knowledge of the underlying XML-RPC standard.

Don't however be fooled by its simple surface. The library includes a wide variety of additional XML-RPC specifications and has all the features required for serious web service implementations.

## Background / History

The original XML-RPC library was developed back in 2002 and updated through 2010 by Incutio for a number of projects the company was working on at the time. It has become fairly dated but is still used extensively by a wide range of commercial and open-source projects.

## Installation

IXR 1.8 requires PHP 5.4 or later and the XML extension. Enable cURL as well
for HTTPS with `ClientSSL`.

```sh
composer require "kissifrot/php-ixr:^1.8.10"
```

Try the [local dictionary service](docs/README.md) to make your first call.
The [manual](docs/manual.md) covers HTTPS, faults, data types, multicall and
server introspection. The [original Incutio site](https://web.archive.org/web/20160115201135/http://scripts.incutio.com/xmlrpc/)
is available for historical reference.

If your application runs on PHP 8.4 or later, see the [2.0 documentation](https://github.com/kissifrot/php-ixr/tree/2.0.3/docs)
and [upgrade guide](https://github.com/kissifrot/php-ixr/blob/2.0.3/UPGRADE.md).

## Reusing a client

Since 1.8.9, each call to `query()` clears the previous error and response. Connection settings,
headers, certificates and queued multicall requests are preserved.

Check the return value of `query()` to determine whether the call succeeded.
A successful XML-RPC method can itself return `false`.

```php
if ($client->query('page.exists', 'start')) {
    $exists = $client->getResponse();
} else {
    $error = $client->getError();
}
```

After a successful call, `isError()` returns `false` and the error accessors
return `null`. Before the first call, after a transport failure or when XML
parsing fails, `getResponse()` returns `null`. A parsed XML-RPC fault remains
available through `getResponse()` as an array with `faultCode` and `faultString`.

### Custom transports

If your subclass overrides `query()` without calling `parent::query()`, call
the protected method `$this->resetQueryState()` at the start of each request,
before any early return. Parse the response into a local `IXR\Message\Message`
and assign it to `$this->message` only after `parse()` succeeds and the
message contains a [single result or a fault](docs/manual.md#results-and-faults).
Use `$this->handleError($code, $message)` to record failures and return `false`.

## Continuous integration

GitHub Actions runs Composer validation, a dependency audit and PHPUnit on
PHP 8.3, 8.4, 8.5 and 8.6. The 1.x package still declares PHP 5.4 as its
minimum. Older versions outside this matrix are untested in CI.
Each job uses the latest available patch for its PHP series.
