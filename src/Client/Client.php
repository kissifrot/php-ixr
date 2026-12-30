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
    protected $server;
    protected $port;
    protected $path;
    protected $useragent;
    protected $response;
    /** @var bool|Message */
    protected $message = false;
    protected $debug = false;
    /** @var int Connection timeout in seconds */
    protected $timeout;
    /** @var null|int Timeout for actual data transfer; in seconds */
    protected $timeout_io = null;
    protected $headers = [];

    /**
     * @var null|Error
     *
     * Storage place for an error message
     */
    private $error = null;

    public function __construct($server, $path = false, $port = 80, $timeout = 15, $timeout_io = null)
    {
        if (!$path) {
            // Assume we have been given a URL instead
            $bits = parse_url($server);
            $this->server = $bits['host'];
            $this->port = isset($bits['port']) ? $bits['port'] : 80;
            $this->path = isset($bits['path']) ? $bits['path'] : '/';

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
    protected function resetQueryState()
    {
        $this->error = null;
        $this->message = false;
    }

    public function query()
    {
        $this->resetQueryState();

        $args = func_get_args();
        $method = array_shift($args);
        $request = new Request($method, $args);
        $length = $request->getLength();
        $xml = $request->getXml();
        $r = "\r\n";
        $request = "POST {$this->path} HTTP/1.0$r";

        // Merged from WP #8145 - allow custom headers
        $this->headers['Host'] = $this->server;
        $this->headers['Content-Type'] = 'text/xml';
        $this->headers['User-Agent'] = $this->useragent;
        $this->headers['Content-Length'] = $length;

        foreach ($this->headers as $header => $value) {
            $request .= "{$header}: {$value}{$r}";
        }
        $request .= $r;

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
            || !is_array($message->params) || count($message->params) !== 1) {
            // XML error
            return $this->handleError(-32700, 'Parse error. Message not well formed');
        }

        $this->message = $message;

        // Is the message a fault?
        if ($this->message->messageType == 'fault') {
            return $this->handleError($this->message->faultCode, $this->message->faultString);
        }

        // Message must be OK
        return true;
    }

    public function getResponse()
    {
        // methodResponses can only have one param - return that
        return isset($this->message->params[0]) ? $this->message->params[0] : null;
    }

    public function isError()
    {
        return (is_object($this->error));
    }

    protected function handleError($errorCode, $errorMessage)
    {
        $this->error = new Error($errorCode, $errorMessage);

        return false;
    }

    public function getError()
    {
        return $this->error;
    }

    public function getErrorCode()
    {
        return $this->error === null ? null : $this->error->code;
    }

    public function getErrorMessage()
    {
        return $this->error === null ? null : $this->error->message;
    }


    /**
     * Gets the current timeout set for data transfer
     * @return int|null
     */
    public function getTimeoutIo()
    {
        return $this->timeout_io;
    }

    /**
     * Sets the timeout for data transfer
     * @param int $timeout_io
     */
    public function setTimeoutIo($timeout_io)
    {
        $this->timeout_io = $timeout_io;
    }
}
