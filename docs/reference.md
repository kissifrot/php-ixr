# Class reference for IXR 1.8.10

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
link for inherited methods. The signatures match the untyped declarations in
1.8.10. Some methods read extra positional arguments at runtime.

## Client

`IXR\Client\Client`

```text
__construct($server, $path = false, $port = 80, $timeout = 15, $timeout_io = null)
query()
getResponse()
isError()
getError()
getErrorCode()
getErrorMessage()
getTimeoutIo()
setTimeoutIo($timeout_io)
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
__construct($server, $path = false, $port = 443, $timeout = false, $timeout_io = null)
setCertificate($certificateFile, $keyFile, $keyPhrase = '')
setCACertificate($caFile)
setTimeOut($newTimeOut)
getTimeOut()
query()
```

Extends [Client](#client) with HTTPS via cURL. Pass the same positional
arguments to `query()`. The default HTTPS port is 443. A port in the
URL overrides the constructor port. See [client configuration](manual.md#clients)
for compatibility with older 1.8 releases. The connection timeout defaults to `false`.
Use `setTimeOut()` and `getTimeOut()` to set and read it in seconds. The inherited I/O timeout limits total request time.
`setCACertificate()` supplies a CA file for server verification.
`setCertificate()` sets a client certificate, private key and optional
passphrase. Both can throw [ClientException](#clientexception).

## ClientMulticall

`IXR\Client\ClientMulticall`

```text
__construct($server, $path = false, $port = 80)
addCall()
query()
```

Extends [Client](#client). Use `addCall('dictionary.lookup', 'RPC')` once per
operation and `query()` with no arguments to send the queue. A successful
batch can contain individual faults. The queue survives the request.
See [reading batch results](manual.md#multicall).

## Server

`IXR\Server\Server`

```text
__construct($callbacks = false, $data = false, $wait = false)
serve($data = false)
error($error, $message = false)
output($xml)
getCapabilities($args)
setCallbacks()
listMethods($args)
multiCall($methodcalls)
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
__construct($delim = '.', $wait = false)
addMethod($rpcName, $functionName)
registerObject($object, $methods, $prefix = null)
call($methodname, $args)
```

Extends [Server](#server). Pass `true` as the second constructor argument to register handlers before
`serve()`. `addMethod()` maps a public name to a function name.
`registerObject()` exposes only the listed methods, optionally renamed,
under a prefix that defaults to the object's class name. `delim` separates
the prefix and method. For local dispatch, pass a parameter list to `call()`.
See [object registration](manual.md#exposing-object-methods).

## IntrospectionServer

`IXR\Server\IntrospectionServer`

```text
__construct()
addCallback($method, $callback, $args, $help)
call($methodname, $args)
methodSignature($method)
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
See [introspection](manual.md#introspection) for batch validation added in 1.8.10.

## Error

`IXR\Message\Error`

```text
$code
$message
__construct($code, $message)
getXml()
```

Return this object to signal an XML-RPC fault. Pass an integer code. IXR preserves
the supplied code and escapes the message for XML. `getXml()` builds a complete
`methodResponse` fault element. For example, `new IXR\Message\Error(1001, 'Unknown term')`
is the [dictionary](README.md) fault. On PHP 7 and later, use the IXR
namespace to distinguish it from PHP’s built-in `Error`.

## Message

`IXR\Message\Message`

```text
$message
$messageType
$faultCode
$faultString
$methodName
$params
__construct($message)
parse()
tagOpen($parser, $tag, $attr)
cdata($parser, $cdata)
tagClose($parser, $tag)
```

Create one parser per document. `parse()` consumes the `$message` buffer.
Check its boolean result before reading the other fields. For `methodCall`,
read `$methodName` and `$params`. A call without parameters leaves `$params`
as `null`. For `methodResponse`, read `$params[0]`.
Only read `$faultCode` and `$faultString` when `$messageType` is `fault`.
The XML extension calls `tagOpen()`, `cdata()` and `tagClose()` during parsing.
See [parsing a request](manual.md#working-with-xml).

## Request

`IXR\Request\Request`

```text
__construct($method, $args)
getLength()
getXml()
```

Supply a method name and a list of arguments, including `[]` for a call
without parameters. `getXml()` returns the XML document with its declaration.
`getLength()` counts bytes for the HTTP content length. To send one list
as a parameter, nest it inside the argument list, for example `[[1, 2]]`.

## Value

`IXR\DataType\Value`

```text
__construct($data, $type = null)
calculateType()
getXml()
isStruct($array)
```

`calculateType()` implements the [conversion table](manual.md#data-types).
`isStruct()` compares each key to its expected position starting at zero.
It uses loose comparison, so numeric string keys need care.
Omit `$type` for automatic detection. In 1.8.x any falsy type, including
an empty string, also triggers detection. Explicit types are `boolean`, `int`, `double`,
`string`, `array`, `struct`, `date` and `base64`. The last two expect their
respective wrapper objects. `getXml()` returns the typed fragment without
the surrounding `<value>`, or `false` for an unknown type.
For example, `(new IXR\DataType\Value([], 'struct'))->getXml()` encodes an
empty struct.

## Date

`IXR\DataType\Date`

```text
__construct($time)
getIso()
getXml()
getTimestamp()
```

Numeric input denotes Unix seconds and uses PHP's default time zone for
display. Other strings are parsed by `DateTime` with UTC as the fallback
zone. Catch `Exception` if the date string may be invalid.
`getIso()` returns an ATOM timestamp with offset, `getTimestamp()` returns
Unix seconds and `getXml()` wraps the formatted date in `dateTime.iso8601`.

## Base64

`IXR\DataType\Base64`

```text
__construct($data)
getXml()
```

Pass a raw binary string. `getXml()` encodes it and includes the `base64`
element. Incoming values are decoded to strings, so wrap them again when
returning binary data. See the [binary and date example](manual.md#data-types).

## ClientException

`IXR\Exception\ClientException`

Extends PHP's `Exception`. Catch this around certificate configuration
when a certificate, CA file or key is missing.
Use [Client](#client) error accessors for failed queries.

## ServerException

`IXR\Exception\ServerException`

Extends PHP's `Exception`. The HTTP handler throws it for a non-POST
request when reading the request body. Handle it at the endpoint boundary.
For application faults inside callbacks, return an [Error](#error).
