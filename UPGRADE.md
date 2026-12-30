# Upgrading from php-ixr 1.8.x to 2.0

## Check your environment

Version 2 requires PHP 8.4 or later and the XML extension (`ext-xml`). If you use
`IXR\Client\ClientSSL`, enable `ext-curl` as well. Stay on the 1.8.x series if you
still support PHP 8.3 or earlier.

Run these commands in your application, then run your integration tests.

```sh
composer require "kissifrot/php-ixr:^2.0"
composer check-platform-reqs
```

If you extend IXR classes, [review your overrides](#check-subclass-compatibility)
before deploying. PHP checks method and property compatibility when it loads a class.

## Review calls to IXR

Many methods now declare parameter types. Passing an incompatible value can
raise a `TypeError`, especially in files that enable `strict_types`.

- Pass integer ports and timeouts to clients. When passing a complete URL, omit
  the path argument or pass `false`.
- Pass an array of arguments to `IXR\Request\Request`. Use `[]` for a method
  with no arguments. The high-level client still accepts individual arguments
  through `$client->query('page.get', 'start')`.
- Pass a Unix timestamp as an integer or a date string to `IXR\DataType\Date`.
- For automatic type detection in `IXR\DataType\Value`, omit the second argument
  or pass `null`. An empty type string now makes `getXml()` return `false`.
- IXR encodes PHP lists as XML-RPC arrays and other PHP arrays as structs.
  Keys such as `'00'` and `'01'` now survive serialization as member names.
  Use `array_values($items)` if you want to send only the values as a list.

### Named arguments

Update these PHP argument names if you use named arguments. Positional calls
and XML-RPC method names are unaffected by the renames.

| Method | 1.8.x | 2.0 |
| --- | --- | --- |
| `Server::call()`, `ClassServer::call()`, `IntrospectionServer::call()` | `methodname` | `methodName` |
| `Server::multiCall()` | `methodcalls` | `methodCalls` |
| `Message::tagOpen()` | `attr` | `attributes` |

### Client connections

When a URL omits the port, the client now uses the constructor's port argument.
This defaults to **443 for `ClientSSL`** and 80 for `Client` and `ClientMulticall`.
In 1.8.x, a URL without a port always selected port 80. If your endpoint uses a
nonstandard port, include it in the URL, for example `https://example.org:8443/rpc`.

`ClientSSL::setCertificate()` and `setCACertificate()` now check that the PHP
process can read the certificate, private key and CA files. An unreadable file
raises `IXR\Exception\ClientException` during configuration.

`ClientSSL::getTimeOut()` returns `false` when no connection timeout was set.
Use a strict comparison to distinguish that default from an explicit `0`.

## Update message and error handling

- `Client::getErrorCode()` and `Client::getErrorMessage()` now return `null`
  without a warning when the client has no recorded error.
- A parsed call with no parameters now has `$message->params === []`. Update
  callbacks and overrides that previously checked for `null`. Direct calls to
  `IntrospectionServer::call()` still accept `null` for no arguments, as in 1.8.x.
- The server returns fault `-32600` if a request is missing the `methodName` element.
- `IXR\Message\Error::$code` and parsed `Message::$faultCode` now contain integers.
  Compare against `403` instead of `'403'`. Use numeric codes when creating faults.
- Check `parse()` before reading `messageType`. Read `faultCode` and `faultString`
  only for faults. Accessing an uninitialized typed property raises a PHP `Error`.

```php
$message = new \IXR\Message\Message($xml);
if (!$message->parse()) {
    throw new \RuntimeException('Invalid XML-RPC message');
}
if ($message->messageType === 'fault') {
    throw new \RuntimeException($message->faultString, $message->faultCode);
}
```

## Check subclass compatibility

An override must accept every argument type allowed by its parent and provide
a compatible return type. For example, an untyped `setCallbacks()` override
from 1.8.x needs a `void` return type in 2.0.

```diff
- public function setCallbacks()
+ public function setCallbacks(): void
  {
      parent::setCallbacks();
      $this->callbacks['page.get'] = 'this:getPage';
  }
```

Check these common extension points against the parent declarations.

| Parent | Methods to review |
| --- | --- |
| [Server](src/Server/Server.php) | `setCallbacks(): void`, `hasMethod(string $method): bool`, `listMethods(mixed $args): array`, `getCapabilities(mixed $args): array`, `multiCall(array $methodCalls): array` |
| [ClassServer](src/Server/ClassServer.php) and [IntrospectionServer](src/Server/IntrospectionServer.php) | `call(string $methodName, mixed $args): mixed` |
| [Client](src/Client/Client.php) | `handleError(int $errorCode, string $errorMessage): false`, `getErrorCode(): ?int`, `getErrorMessage(): ?string`, `isError(): bool` |
| [ClientSSL](src/Client/ClientSSL.php) | `getTimeOut(): int\|false` |
| [ClientSSL](src/Client/ClientSSL.php) and [ClientMulticall](src/Client/ClientMulticall.php) | `query(): bool` |

The base `Client::query()` and `Server::serve()`, `Server::call()` and
`Server::output()` still omit native return types. Existing overrides of
these methods can keep their untyped signatures.

If you redeclare inherited properties, remove redundant declarations or match
the parent's type exactly. For example, change `protected $headers = [];` to
`protected array $headers = [];` in a client subclass. Check server properties
such as `$callbacks` and `$capabilities` as well.
