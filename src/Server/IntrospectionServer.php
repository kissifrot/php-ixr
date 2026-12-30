<?php
namespace IXR\Server;

use IXR\DataType\Base64;
use IXR\DataType\Date;
use IXR\Message\Error;

/**
 * IXR_IntrospectionServer
 *
 * @package IXR
 * @since 1.5.0
 */
class IntrospectionServer extends Server
{

    private array $signatures = [];
    private array $help = [];

    public function __construct()
    {
        $this->setCallbacks();
        $this->setCapabilities();
        $this->capabilities['introspection'] = [
            'specUrl' => 'http://xmlrpc.usefulinc.com/doc/reserved.html',
            'specVersion' => 1
        ];
        $this->addCallback(
            'system.methodSignature',
            'this:methodSignature',
            ['array', 'string'],
            'Returns an array describing the return type and required parameters of a method'
        );
        $this->addCallback(
            'system.getCapabilities',
            'this:getCapabilities',
            ['struct'],
            'Returns a struct describing the XML-RPC specifications supported by this server'
        );
        $this->addCallback(
            'system.listMethods',
            'this:listMethods',
            ['array'],
            'Returns an array of available methods on this server'
        );
        $this->addCallback(
            'system.multicall',
            'this:multiCall',
            ['array', 'array'],
            'Runs a list of method calls and returns their results or faults in order'
        );
        $this->addCallback(
            'system.methodHelp',
            'this:methodHelp',
            ['string', 'string'],
            'Returns a documentation string for the specified method'
        );
    }

    public function addCallback(string $method, string|callable $callback, array $args, string $help): void
    {
        $this->callbacks[$method] = $callback;
        $this->signatures[$method] = \array_values($args);
        $this->help[$method] = $help;
    }

    /**
     * @param array<mixed>|mixed|null $args
     * @return Error|mixed
     */
    #[\Override]
    public function call(string $methodName, mixed $args): mixed
    {
        // Treat null as an empty parameter list for direct callers.
        if ($args === null) {
            $args = [];
        } elseif (!is_array($args)) {
            $args = [$args];
        }

        // Over-rides default call method, adds signature check
        if (!$this->hasMethod($methodName)) {
            return new Error(-32601,
                \sprintf('server error. requested method "%s" not specified.', $methodName));
        }

        // The first entry, when present, describes the return value.
        $signature = $this->signatures[$methodName];
        if (\count($args) !== max(0, \count($signature) - 1)) {
            return new Error(-32602, 'server error. wrong number of method parameters');
        }

        $position = 1;
        foreach ($args as $arg) {
            $valid = match ($signature[$position++]) {
                'array' => \is_array($arg) && \array_is_list($arg),
                'struct' => \is_array($arg) && (!$arg || !\array_is_list($arg)),
                'int', 'i4' => \is_int($arg),
                'base64', 'string' => \is_string($arg),
                'boolean' => \is_bool($arg),
                'float', 'double' => \is_float($arg),
                'date', 'dateTime.iso8601' => $arg instanceof Date,
                default => true,
            };
            if (!$valid) {
                return new Error(-32602, 'server error. invalid method parameters');
            }
        }

        return parent::call($methodName, $args);
    }

    public function methodSignature($method): Error|array
    {
        if (!$this->hasMethod($method)) {
            return new Error(-32601, \sprintf('server error. requested method "%s" not specified.', $method));
        }
        // We should be returning an array of types
        $types = $this->signatures[$method];
        $return = [];
        foreach ($types as $type) {
            switch ($type) {
                case 'string':
                    $return[] = 'string';
                    break;
                case 'int':
                case 'i4':
                    $return[] = 42;
                    break;
                case 'float':
                case 'double':
                    $return[] = 3.1415;
                    break;
                case 'date':
                case 'dateTime.iso8601':
                    $return[] = new Date(time());
                    break;
                case 'boolean':
                    $return[] = true;
                    break;
                case 'base64':
                    $return[] = new Base64('base64');
                    break;
                case 'array':
                    $return[] = ['array'];
                    break;
                case 'struct':
                    $return[] = ['struct' => 'struct'];
                    break;
            }
        }
        return $return;
    }

    public function methodHelp($method)
    {
        if (!$this->hasMethod($method)) {
            return new Error(-32601, \sprintf('server error. requested method "%s" not specified.', $method));
        }
        return $this->help[$method];
    }
}
