# Class reference for IXR 2.0

[Getting started](README.md) · [Manual](manual.md) · [Original manual index](https://web.archive.org/web/20160112084921/http://scripts.incutio.com/xmlrpc/manual.php)

The archived index lists ten class names without individual links. This
reference maps those names to the current API and includes the other four
classes in this release. A dash means the class was absent from that index.

| Original name | Current class | Source |
| --- | --- | --- |
| `IXR_Client` | [`IXR\Client\Client`](#client) | [Client.php](../src/Client/Client.php) |
| — | [`IXR\Client\ClientSSL`](#clientssl) | [ClientSSL.php](../src/Client/ClientSSL.php) |
| `IXR_ClientMulticall` | [`IXR\Client\ClientMulticall`](#clientmulticall) | [ClientMulticall.php](../src/Client/ClientMulticall.php) |
| `IXR_Server` | [`IXR\Server\Server`](#server) | [Server.php](../src/Server/Server.php) |
| — | [`IXR\Server\ClassServer`](#classserver) | [ClassServer.php](../src/Server/ClassServer.php) |
| `IXR_IntrospectionServer` | [`IXR\Server\IntrospectionServer`](#introspectionserver) | [IntrospectionServer.php](../src/Server/IntrospectionServer.php) |
| `IXR_Error` | [`IXR\Message\Error`](#error) | [Error.php](../src/Message/Error.php) |
| `IXR_Message` | [`IXR\Message\Message`](#message) | [Message.php](../src/Message/Message.php) |
| `IXR_Request` | [`IXR\Request\Request`](#request) | [Request.php](../src/Request/Request.php) |
| `IXR_Value` | [`IXR\DataType\Value`](#value) | [Value.php](../src/DataType/Value.php) |
| `IXR_Date` | [`IXR\DataType\Date`](#date) | [Date.php](../src/DataType/Date.php) |
| `IXR_Base64` | [`IXR\DataType\Base64`](#base64) | [Base64.php](../src/DataType/Base64.php) |
| — | [`IXR\Exception\ClientException`](#clientexception) | [ClientException.php](../src/Exception/ClientException.php) |
| — | [`IXR\Exception\ServerException`](#serverexception) | [ServerException.php](../src/Exception/ServerException.php) |

Each section lists public members declared by that class. Follow the parent
link for inherited methods. Signatures show declared PHP types. Some methods
read extra positional arguments at runtime, as described below.

## Client

`IXR\Client\Client`

```text
__construct(string $server, string|false $path = false, int $port = 80, int|false $timeout = 15, ?int $timeout_io = null)
query()
getResponse()
isError(): bool
getError(): ?Error
getErrorCode(): ?int
getErrorMessage(): ?string
getTimeoutIo(): ?int
setTimeoutIo(int $timeout_io): void
```

Use a URL or separate host, path and port arguments for plain HTTP.
`query('dictionary.lookup', 'XML')` sends a method name and zero or more
positional parameters. It returns a boolean. Read `getResponse()` on success,
even if the value is `false`. A parsed fault leaves its struct available
through the same accessor. Before a call or after a transport or parse
failure, the response is `null`.

`isError()` reports whether the last call failed. The three error accessors
return the [Error](#error), its integer code and its message respectively,
or `null` when no error is recorded. `timeout` limits connection setup in
seconds. `getTimeoutIo()` and `setTimeoutIo()` access the stream timeout
in seconds. See [debugging](manual.md#debugging) and
[custom transports](../README.md#custom-transports).

## ClientSSL

`IXR\Client\ClientSSL`

```text
__construct(string $server, string|false $path = false, int $port = 443, int|false $timeout = false, ?int $timeout_io = null)
setCertificate(string $certificateFile, string $keyFile, string $keyPhrase = ''): void
setCACertificate(string $caFile): void
setTimeOut(int $newTimeOut): void
getTimeOut(): int|false
query(): bool
```

Extends [Client](#client) with HTTPS via cURL. Pass the same positional
arguments to `query()`. The connection timeout defaults to `false`, leaving
cURL's default in effect. The inherited I/O timeout limits total request time.
`setCACertificate()` supplies a CA file for server verification.
`setCertificate()` sets a client certificate, private key and optional
passphrase. Both can throw [ClientException](#clientexception).

## ClientMulticall

`IXR\Client\ClientMulticall`

```text
__construct(string $server, string|false $path = false, int $port = 80)
addCall(): void
query(): bool
```

Extends [Client](#client). Use `addCall($method, ...$params)` once per
operation and `query()` with no arguments to send the queue. A successful
batch can contain individual faults. The queue survives the request.
See [reading batch results](manual.md#multicall).

## Server

`IXR\Server\Server`

```text
__construct(array|false $callbacks = false, string|false $data = false, bool $wait = false)
serve(string|false $data = false)
error(int|Error $error, ?string $message = null): void
output(string $xml)
getCapabilities(mixed $args): array
setCallbacks(): void
listMethods(mixed $args): array
multiCall(array $methodCalls): array
```

Map RPC names to callbacks. The constructor registers the system methods
through `setCallbacks()` and calls `serve($data)` unless `wait` is true.
Pass a non-empty XML string to process it directly or omit it to read the
HTTP POST body. The latter can raise [ServerException](#serverexception).

`listMethods([])` returns public names and `getCapabilities([])` returns
extension metadata. `multiCall()` accepts a list of structs with `methodName`
and `params` keys. Each result is a one-element list or a fault struct.

`output()` adds the XML declaration, sends HTTP headers and XML, then exits.
`error()` does the same for an [Error](#error) or a numeric code with an optional
message. Omitting the message sends an empty fault string.
Return an `Error` from a callback to let a batch continue.
Subclasses can override the protected `call()` dispatcher, `hasMethod()`
lookup and `setCapabilities()` initialization.

## ClassServer

`IXR\Server\ClassServer`

```text
__construct(string $delim = '.', bool $wait = false)
addMethod($rpcName, $functionName): void
registerObject($object, $methods, $prefix = null): void
call(string $methodName, mixed $args): mixed
```

Extends [Server](#server). Use `wait: true` to register handlers before
`serve()`. `addMethod()` maps a public name to a function name.
`registerObject()` exposes only the listed methods, optionally renamed,
under a prefix that defaults to the object's class name. `delim` separates
the prefix and method. For local dispatch, pass a parameter list to `call()`.
Use `[]` to match an XML request without parameters. A direct call with
`null` or a scalar passes that value unchanged to the handler.
See [object registration](manual.md#exposing-object-methods).

## IntrospectionServer

`IXR\Server\IntrospectionServer`

```text
__construct()
addCallback(string $method, string|callable $callback, array $args, string $help): void
call(string $methodName, mixed $args): mixed
methodSignature($method): Error|array
methodHelp($method)
```

Extends [Server](#server). Register methods with `addCallback()` and
then explicitly call `serve()`. The `$args` signature lists the result
first, then each parameter. `call()` checks arity and recognized input
types and returns the callback result or an [Error](#error).

`methodHelp()` retrieves the registered text. `methodSignature()` returns
sample values for `string`, `int`, `i4`, `double`, `boolean`, `dateTime.iso8601`,
`base64`, `array` and `struct`. Both the argument checker and `methodSignature()`
accept `float` as an alias for `double` and `date` for `dateTime.iso8601`.
An unknown method produces fault -32601 from either introspection method.
See [introspection](manual.md#introspection) for batch validation and the
2.0.2 limitation.

## Error

`IXR\Message\Error`

```text
int $code
string $message
__construct(int|string $code, string $message)
getXml(): string
```

Return this object to signal an XML-RPC fault. It stores the code as an
integer and escapes the message for XML. `getXml()` builds a complete
`methodResponse` fault element. For example, `new IXR\Message\Error(1001, 'Unknown term')`
is the [dictionary](README.md) fault. PHP's built-in `Error` is a different class.

## Message

`IXR\Message\Message`

```text
string $message
string $messageType
int|string $faultCode
string $faultString
?string $methodName = null
array $params = []
__construct(string $message)
parse(): bool
tagOpen(\XMLParser $parser, string $tag, array $attributes): void
cdata(\XMLParser $parser, string $cdata): void
tagClose(\XMLParser $parser, string $tag): void
```

Create one parser per document. `parse()` consumes the `$message` buffer.
Check its boolean result before reading the other fields. For `methodCall`,
read `$methodName` and `$params`. For `methodResponse`, read `$params[0]`.
Only read `$faultCode` and `$faultString` when `$messageType` is `fault`.
The XML extension calls `tagOpen()`, `cdata()` and `tagClose()` during parsing.
See [parsing a request](manual.md#working-with-xml).

## Request

`IXR\Request\Request`

```text
__construct(string $method, array $args)
getLength(): int
getXml(): string
```

Supply a method name and a list of arguments, including `[]` for a call
without parameters. `getXml()` returns the XML document with its declaration.
`getLength()` counts bytes for the HTTP content length. To send one list
as a parameter, nest it inside the argument list, for example `[[1, 2]]`.

## Value

`IXR\DataType\Value`

```text
__construct(mixed $data, ?string $type = null)
calculateType(): string
getXml(): false|string
isStruct(array $array): bool
```

`calculateType()` implements the [conversion table](manual.md#data-types).
`isStruct()` is true for arrays that fail `array_is_list()`. Use the default
`null` for automatic detection. Explicit types are `boolean`, `int`, `double`,
`string`, `array`, `struct`, `date` and `base64`. The last two expect their
respective wrapper objects. `getXml()` returns the typed fragment without
the surrounding `<value>`, or `false` for an unknown type.
For example, `(new IXR\DataType\Value([], 'struct'))->getXml()` encodes an
empty struct.

## Date

`IXR\DataType\Date`

```text
__construct(int|string $time)
getIso(): string
getXml(): string
getTimestamp(): int
```

Numeric input denotes Unix seconds and uses PHP's default time zone for
display. Other strings are parsed by `DateTime` with UTC as the fallback
zone. Invalid strings can throw `DateMalformedStringException`.
`getIso()` returns an ATOM timestamp with offset, `getTimestamp()` returns
Unix seconds and `getXml()` wraps the formatted date in `dateTime.iso8601`.

## Base64

`IXR\DataType\Base64`

```text
__construct(mixed $data)
getXml(): string
```

Pass a raw binary string. `getXml()` encodes it and includes the `base64`
element. Incoming values are decoded to strings, so wrap them again when
returning binary data. See the [binary and date example](manual.md#data-types).

## ClientException

`IXR\Exception\ClientException`

Extends PHP's `Exception`. Catch this around certificate configuration
when a certificate, CA file or key is missing or unreadable.
Use [Client](#client) error accessors for failed queries.

## ServerException

`IXR\Exception\ServerException`

Extends PHP's `Exception`. The HTTP handler throws it for a non-POST
request when reading the request body. Handle it at the endpoint boundary.
For application faults inside callbacks, return an [Error](#error).
