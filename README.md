# Incutio XML-RPC library (IXR)

**Note**: _This is a fork of the original Incutio XML-RPC library (IXR) SVN repo hosted on <https://code.google.com/p/php-ixr/>_

All credits go to Incutio.

**Docs and Homepage:** <http://scripts.incutio.com/xmlrpc/>

## Introduction

The Incutio XML-RPC library (IXR) is designed primarily for ease of use. It incorporates both client and server classes, and is designed to hide as much of the workings of XML-RPC from the user as possible. A key feature of the library is automatic type conversion from PHP types to XML-RPC types and vice versa. This should enable developers to write web services with very little knowledge of the underlying XML-RPC standard.

Don't however be fooled by its simple surface. The library includes a wide variety of additional XML-RPC specifications and has all the features required for serious web service implementations.

## Background / History

The original XML-RPC library was developed back in 2002 and updated through 2010 by Incutio for a number of projects the company was working on at the time. It has become fairly dated but is still used extensively by a wide range of commercial and open-source projects.
This fork maintains the library for modern PHP versions.

Version 2 requires PHP 8.4 or later and the XML extension. For earlier PHP versions, use the 1.x series. ClientSSL also requires the cURL extension.

Upgrading from 1.x? See the [2.0 upgrade guide](UPGRADE.md) for changes to client configuration, message handling and subclass signatures.

## Composer

A [Composer](http://getcomposer.org/) file has been added to this repository.

This package is published to [Packagist](https://packagist.org/), but if you don't want to use it simply add

    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/kissifrot/php-ixr"
        }
    ],

    "require": {
        "kissifrot/php-ixr": "^2.0"
    }

To your `composer.json` file

## Reusing a client

Each call to `query()` clears the previous error and response. Connection settings,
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
and assign it to `$this->message` only after `parse()` succeeds. Use
`$this->handleError($code, $message)` to record failures and return `false`.
