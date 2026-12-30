<?php
namespace IXR\Client;

use IXR\Message\Error;
use IXR\Message\Message;
use IXR\Request\Request;

/**
 * IXR_Client
 *
 * @package IXR
 * @since   1.5.0
 *
 */
class Client
{
    protected mixed $server;
    protected mixed $port;
    protected mixed $path;
    protected string $useragent;
    protected mixed $response;
    protected bool|Message $message = false;
    protected bool $debug = false;
    /** Connection timeout in seconds */
    protected int|false $timeout;
    /** Timeout for actual data transfer; in seconds */
    protected ?int $timeout_io = null;
    /** @var array<string, mixed> */
    protected array $headers = [];

    /**
     * Storage place for an error message
     */
    private ?Error $error = null;

    public function __construct(string $server, string|false $path = false, int $port = 80, int|false $timeout = 15, ?int $timeout_io = null)
    {
        if (!$path) {
            // Assume we have been given a URL instead
            $bits = parse_url($server);
            $this->server = $bits['host'];
            $this->port = $bits['port'] ?? $port;
            $this->path = $bits['path'] ?? '/';

            // Make absolutely sure we have a path
            if (!$this->path) {
                $this->path = '/';
            }

            if (!empty($bits['query'])) {
                $this->path .= '?' . $bits['query'];
            }
        } else {
            $this->server = $server;
            $this->path = $path;
            $this->port = $port;
        }
        $this->useragent = 'The Incutio XML-RPC PHP Library';
        $this->timeout = $timeout;
        $this->timeout_io = $timeout_io;
    }

    /**
     * Clear the previous response and error without changing the client configuration.
     * Custom transports that bypass parent::query() should call this before each request.
     */
    protected function resetQueryState(): void
    {
        $this->error = null;
        $this->message = false;
    }

    /** @return bool */
    public function query()
    {
        $this->resetQueryState();

        $args = func_get_args();
        $method = array_shift($args);
        $request = new Request($method, $args);
        $length = $request->getLength();
        $xml = $request->getXml();
        $lineBreak = "\r\n";
        $request = "POST {$this->path} HTTP/1.0$lineBreak";

        // Merged from WP #8145 - allow custom headers
        $this->headers['Host'] = $this->server;
        $this->headers['Content-Type'] = 'text/xml';
        $this->headers['User-Agent'] = $this->useragent;
        $this->headers['Content-Length'] = $length;

        foreach ($this->headers as $header => $value) {
            $request .= "{$header}: {$value}{$lineBreak}";
        }
        $request .= $lineBreak;

        $request .= $xml;

        // Now send the request
        if ($this->debug) {
            echo '<pre class="ixr_request">' . htmlspecialchars($request) . "\n</pre>\n\n";
        }

        if ($this->timeout) {
            try {
                $fp = fsockopen($this->server, $this->port, $errno, $errstr, $this->timeout);
            } catch (\Exception $e) {
                $fp = false;
            }
        } else {
            try {
                $fp = fsockopen($this->server, $this->port, $errno, $errstr);
            } catch (\Exception $e) {
                $fp = false;
            }
        }
        if (!$fp) {
            return $this->handleError(-32300, 'transport error - could not open socket');
        }
        if (null !== $this->timeout_io) {
            stream_set_timeout($fp, $this->timeout_io);
        }

        $offset = 0;
        $requestLength = strlen($request);
        while ($offset < $requestLength) {
            $written = fputs($fp, $offset === 0 ? $request : substr($request, $offset, 8192));
            if ($written === false || $written === 0) {
                fclose($fp);
                return $this->handleError(-32300, 'transport error - could not write request');
            }
            $offset += $written;
        }

        // Consume informational responses before checking the final status.
        $debugHeaders = '';
        do {
            $line = fgets($fp);
            if ($line === false
                || !preg_match('~^HTTP/[0-9]+(?:\.[0-9]+)?[ \t]+([0-9]{3})(?=[ \t\r\n])~', $line, $matches)) {
                fclose($fp);
                return $this->handleError(-32300, 'transport error - invalid HTTP status line');
            }
            $status = (int) $matches[1];
            $interim = $status >= 100 && $status < 200 && $status !== 101;
            if (!$interim && $status !== 200) {
                fclose($fp);
                return $this->handleError(-32300, 'transport error - HTTP status code was not 200');
            }
            do {
                if ($this->debug) {
                    $debugHeaders .= $line;
                }
                $line = fgets($fp);
                if ($line === false) {
                    fclose($fp);
                    return $this->handleError(-32300, 'transport error - incomplete HTTP headers');
                }
            } while ($line !== "\r\n" && $line !== "\n");
        } while ($interim);

        $contents = '';
        while (($line = fgets($fp, 4096)) !== false) {
            $contents .= $line;
        }
        $complete = feof($fp);
        fclose($fp);
        if (!$complete) {
            return $this->handleError(-32300, 'transport error - could not read response');
        }
        if ($this->debug) {
            echo '<pre class="ixr_response">' . htmlspecialchars($debugHeaders . "\r\n" . $contents) . "\n</pre>\n\n";
        }

        // Now parse what we've got back
        $message = new Message($contents);
        if (!$message->parse() || $message->messageType === 'methodCall'
            || \count($message->params) !== 1) {
            // XML error
            return $this->handleError(-32700, 'Parse error. Message not well formed');
        }

        $this->message = $message;

        // Is the message a fault?
        if ($this->message->messageType === 'fault') {
            return $this->handleError($this->message->faultCode, $this->message->faultString);
        }

        // Message must be OK
        return true;
    }

    public function getResponse()
    {
        // methodResponses can only have one param - return that
        return $this->message->params[0] ?? null;
    }

    public function isError(): bool
    {
        return $this->error !== null;
    }

    protected function handleError(int $errorCode, string $errorMessage): false
    {
        $this->error = new Error($errorCode, $errorMessage);

        return false;
    }

    public function getError(): ?Error
    {
        return $this->error;
    }

    public function getErrorCode(): ?int
    {
        return $this->error?->code;
    }

    public function getErrorMessage(): ?string
    {
        return $this->error?->message;
    }


    /**
     * Gets the current timeout set for data transfer
     */
    public function getTimeoutIo(): ?int
    {
        return $this->timeout_io;
    }

    /**
     * Sets the timeout for data transfer
     */
    public function setTimeoutIo(int $timeout_io): void
    {
        $this->timeout_io = $timeout_io;
    }
}
