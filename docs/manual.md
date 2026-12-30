# IXR 1.8 manual

[Getting started](README.md) · [Class reference](reference.md) · [Clients](#clients) · [Servers](#servers) ·
[Data types](#data-types) · [Multicall](#multicall) ·
[Introspection](#introspection) · [Working with XML](#working-with-xml)

The examples assume Composer's `vendor/autoload.php` has been loaded.
The HTTP examples use the [local dictionary](README.md).

## Requests and responses

An XML-RPC request names a method and supplies an ordered list of parameters.
A successful response carries one value. Return a struct to group named
fields or a list to return several items in order. A fault carries an integer
code and a message. The HTTP status alone cannot tell you whether the
method succeeded.

IXR handles [type conversion](#data-types) and exposes protocol extensions
for [batch requests](#multicall) and [method discovery](#introspection).
See the [XML-RPC specification](https://xmlrpc.com/spec.md) for wire formats.

## Clients

Choose the transport when you create the client. Passing an HTTPS URL to
`Client` does not enable TLS. Use `ClientSSL` with the cURL extension for HTTPS.

```php
$client = new IXR\Client\ClientSSL('example.org', '/rpc', 443, 5);
$client->setTimeoutIo(15);
```

Replace the host and path with your endpoint. `ClientSSL` uses port 443
by default. A port in the URL takes precedence over the constructor port.

Releases up to 1.8.14 used port 80 for URLs
without a port, even with `ClientSSL`. If your HTTPS service listens on port
80, specify `https://example.org:80/rpc` explicitly. For code that must also
run on earlier releases, include `:443` or pass the host and path separately.

Both timeouts are in seconds.
The constructor's `timeout` limits connection setup. For `ClientSSL`,
`setTimeoutIo()` limits the entire cURL operation, including connection setup.
For the HTTP socket client it sets the stream timeout.

Use `setCACertificate($caFile)` for a custom CA bundle and
`setCertificate($certificateFile, $keyFile, $keyPhrase)` if the server
requires a client certificate. Missing certificate or key files raise
`IXR\Exception\ClientException` during configuration. The setters check
that the files exist. Make sure the PHP process can also read them.

### Results and faults

Pass each parameter separately, for example `$client->query('math.add', 2, 3)`.
Passing `[2, 3]` sends one array parameter. Call `query('system.listMethods')`
without additional arguments to discover the methods on an IXR server.

On success, read `getResponse()`. On failure, inspect `getErrorCode()` and
`getErrorMessage()` or the `IXR\Message\Error` returned by `getError()`.

| Code | Meaning in IXR |
| --- | --- |
| -32300 | Transport failure, such as a non-200 HTTP status |
| -32700 | XML parsing failed |
| -32600 | Invalid XML-RPC request |
| -32601 | Unknown method |
| -32602 | Invalid parameters |

The clients use the final HTTP status code. A 200 response can have a
custom reason phrase and headers such as `Link` containing angle brackets.
A non-200 final status returns transport error -32300 even if the body
contains the text `200 OK`. The HTTP socket client skips interim responses
such as `100 Continue` before reading the final status.

The built-in clients expect a single result or an XML-RPC fault. A returned
`methodCall`, a reply with zero or multiple results, an incomplete fault or
an unparseable date makes `query()` return `false` with code -32700.
`getResponse()` then returns `null`. A valid fault remains available through
`getResponse()`, including any extra fields sent by the service.

An empty `<value/>` represents an empty string. Like `false`, `0` and an
empty array, it is a valid result. Untyped strings retain whitespace.

A service can define its own codes, such as 1001 in the dictionary.
Since 1.8.9, each query clears the previous result and error.
See [reusing a client](../README.md#reusing-a-client) for fault responses
and custom transports.

### Debugging

These two constructors target the same HTTP endpoint.

```php
$byUrl = new IXR\Client\Client('http://127.0.0.1:8080/rpc.php');
$byHost = new IXR\Client\Client('127.0.0.1', '/rpc.php', 8080);
```

The old examples set a public debug flag. In 1.8.x the flag is protected.
For local diagnostics, enable it in a subclass.

```php
class TraceClient extends IXR\Client\Client
{
    protected $debug = true;
}

$trace = new TraceClient('http://127.0.0.1:8080/rpc.php');
$trace->query('dictionary.lookup', 'XML');
```

The trace prints HTML with the outgoing request and incoming response.
Use test data because the trace can include headers and private parameters.
See [Python diagnostics](examples.md#inspect-the-service-from-python) for
an independent way to inspect the exchange.

## Servers

`IXR\Server\Server` accepts a map of public names to PHP callbacks. Each
callback receives **one PHP argument**. For an XML request with no
parameters, the base server passes `null` and `IntrospectionServer` passes
`[]`. Both pass the value itself for one parameter and a list for two or more. A single
list parameter and several scalar parameters can therefore look identical
inside the callback.

Return a PHP value for success or an `IXR\Message\Error` for a fault.
To delay handling the request, use `new IXR\Server\Server($callbacks, false, true)`
and call `serve()` when ready. Calling `serve()` without an XML string reads
the POST body. Other HTTP methods raise `IXR\Exception\ServerException`.

All standard servers register `system.listMethods`, `system.getCapabilities`
and `system.multicall`. The first two report method names and supported
protocol extensions.

### Exposing object methods

To group methods under a prefix, replace the final `new Server(...)` line in
`public/rpc.php` with the following code. Keep the existing `lookup()` function.

```php
class Dictionary
{
    public function find($term)
    {
        return lookup($term);
    }
}

$server = new IXR\Server\ClassServer('.', true);
$server->registerObject(new Dictionary(), [['find', 'lookup']], 'dictionary');
$server->serve();
```

The pair maps PHP's `find` to the public name `dictionary.lookup`. Use
`['find']` as the method list to expose it as `dictionary.find` instead.
The second constructor argument delays dispatch until after registration.

Like the base server, `ClassServer` passes `null` to the handler for an XML
request without parameters. An explicit empty parameter list in a batch
passes through as `[]`. In 1.8.10, zero-argument XML requests to `ClassServer`
trigger a `TypeError` on PHP 8 before the handler runs.

### Subclassing Server

Alternatively, define handlers on the server itself. Replace the final
`new Server(...)` line in the original dictionary with the following code.
The `this:` prefix directs IXR to a method on the current server instance.

```php
class DictionaryServer extends Server
{
    public function __construct()
    {
        parent::__construct(['dictionary.lookup' => 'this:find']);
    }

    public function find($term)
    {
        return lookup($term);
    }
}

new DictionaryServer();
```

For a subclass that also publishes signatures, see the
[interactive dictionary](examples.md).

## Data types

IXR applies these conversions recursively to parameters and return values.

| PHP value sent | XML-RPC type | PHP value received |
| --- | --- | --- |
| `bool` | `boolean` | `bool` |
| `int` | `int` (also reads `i4`) | `int` |
| `float` | `double` | `float` |
| `string` | `string` | `string` |
| List, including `[]` | `array` | List |
| Other array or ordinary object's public properties | `struct` | Associative array |
| `IXR\DataType\Date` | `dateTime.iso8601` | `IXR\DataType\Date` |
| `IXR\DataType\Base64` | `base64` | Decoded binary string |

A list has consecutive integer keys starting at zero. In 1.8.x, IXR compares
keys loosely with the expected index. Numeric strings such as `'00'` and
`'01'` can be mistaken for list indexes. Use descriptive member names or
cast the array to an object to force a struct. Use `array_values()`
to discard keys or `(object) []` to send an empty struct. Avoid `null`
because IXR has no dedicated XML-RPC null type.

```php
$record = [
    'created' => new IXR\DataType\Date('2026-01-15T12:00:00Z'),
    'bytes' => new IXR\DataType\Base64("\x00\xff"),
];
echo (new IXR\DataType\Value($record))->getXml();
```

Pass raw bytes to `Base64` exactly once. `Date` also accepts a Unix timestamp.
Use `getIso()` or `getTimestamp()` to read a received date.

## Multicall

Use `ClientMulticall` to send several calls in one HTTP request. Run this
against the original dictionary server.

```php
$batch = new IXR\Client\ClientMulticall('http://127.0.0.1:8080/rpc.php');
$batch->addCall('dictionary.lookup', 'RPC');
$batch->addCall('dictionary.lookup', 'XYZ');

if (!$batch->query()) {
    throw new RuntimeException($batch->getErrorMessage());
}

foreach ($batch->getResponse() as $item) {
    if (isset($item['faultCode'])) {
        echo $item['faultCode'], ': ', $item['faultString'], PHP_EOL;
    } else {
        echo $item[0], PHP_EOL;
    }
}
```

The outer call succeeds even though the second lookup fails. Results follow
request order. Each success is wrapped in a one-element list. Each fault is
a struct. Create a fresh client for a new batch because `query()` retains
the queue.

All three servers expect one list argument for `system.multicall`. An empty
list is valid. Omitting the list, passing a scalar or supplying several
arguments returns fault -32602 for the whole request. Within a valid list,
an invalid entry returns -32602, an unknown or unavailable method returns
-32601 and a nested `system.multicall` returns -32600. Later calls still run.

For HTTPS, call `system.multicall` directly on a `ClientSSL` instance with one
list parameter. Each entry has the form
`['methodName' => 'dictionary.lookup', 'params' => ['RPC']]`.

## Introspection

As another alternative to the original server, replace only the final
`new Server(...)` line in `public/rpc.php` with this block.

```php
$server = new IXR\Server\IntrospectionServer();
$server->addCallback(
    'dictionary.lookup',
    'lookup',
    ['string', 'string'],
    'Expand a computing abbreviation.'
);
$server->serve();
```

The first signature entry describes the return value. Each remaining entry
describes one parameter. Before dispatch, the server checks the number and
types of arguments. A mismatch returns -32602 without calling the handler.

IXR decodes both `array` and `struct` as PHP arrays. A struct with member
names `0` and `1` can look exactly like a list after decoding. Both signatures
therefore accept any PHP array and reject scalars. Validate keys, contents
and return values in your own code.

`system.multicall` still requires a list of calls and a positional `params`
list for each call. To pass an associative array as one argument, use
`'params' => [['id' => 42]]`.

Call `system.methodHelp` with `dictionary.lookup` to retrieve the description.
An unknown method returns fault -32601.
Call `system.methodSignature` with the same name to get **sample values**
in signature order. For example, an `int` entry produces `42`.

Since 1.8.10, `IntrospectionServer` registers `system.multicall` with the
signature `['array', 'array']`. The server checks each call against its own
signature. A parameter mismatch produces a fault for that entry and the
remaining calls still run. On earlier 1.8 releases, use the base server for the
[batch example](#multicall) because the introspection signature is missing.

## Working with XML

For a custom transport or an offline test, build and parse a request directly.
`Request` takes the complete list of parameters as its second argument.

```php
$request = new IXR\Request\Request('dictionary.lookup', ['XML']);
$message = new IXR\Message\Message($request->getXml());

if ($message->parse() && $message->messageType === 'methodCall') {
    echo $message->methodName, ' ', $message->params[0], PHP_EOL;
}
```

`getLength()` returns the request size in bytes. When parsing a reply, check
for `methodResponse` before reading `params[0]`. For a `fault`, read
`faultCode` and `faultString` instead.
