<?php
namespace IXR\Message;


use IXR\DataType\Date;

class Message
{
    public string $message;
    public string $messageType;  // methodCall / methodResponse / fault
    public int|string $faultCode;
    public string $faultString;
    public ?string $methodName = null;
    public array $params = [];

    // Current variable stacks
    private array $containerStack = [];   // The stack used to keep track of the current array/struct
    private array $containerTypeStack = []; // Stack keeping track of if things are structs or array
    private array $structNameStack = [];  // A stack as well
    private string $currentTagContents = '';
    private bool $invalidValue = false;
    private bool $untypedValue = false;
    // The XML parser
    private \XMLParser $parser;

    public function __construct(string $message)
    {
        $this->message = $message;
    }

    public function parse(): bool
    {
        // first remove the XML declaration
        // merged from WP #10698 - this method avoids the RAM usage of preg_replace on very large messages
        $header = preg_replace('/<\?xml.*?\?' . '>/s', '', substr($this->message, 0, 100), 1);
        $this->message = trim(substr_replace($this->message, $header, 0, 100));
        if ('' === $this->message) {
            return false;
        }

        // Then remove the DOCTYPE
        $header = preg_replace('/^<!DOCTYPE[^>]*+>/i', '', substr($this->message, 0, 200), 1);
        $this->message = trim(substr_replace($this->message, $header, 0, 200));
        if ('' === $this->message) {
            return false;
        }

        // Check that the root tag is valid
        $root_tag = substr($this->message, 0, strcspn(substr($this->message, 0, 20), "> \t\r\n"));
        if ('<!DOCTYPE' === strtoupper($root_tag)) {
            return false;
        }
        if (!\in_array($root_tag, ['<methodCall', '<methodResponse', '<fault'])) {
            return false;
        }

        // Bail if there are too many elements to parse
        $element_limit = 30000;
        if (2 * $element_limit < substr_count($this->message, '<')) {
            return false;
        }

        $this->parser = xml_parser_create();
        // Set XML parser to take the case of tags in to account
        xml_parser_set_option($this->parser, XML_OPTION_CASE_FOLDING, false);
        // Set XML parser callback functions
        xml_set_element_handler($this->parser, [$this, 'tagOpen'], [$this, 'tagClose']);
        xml_set_character_data_handler($this->parser, [$this, 'cdata']);
        $chunk_size = 262144; // 256Kb, parse in chunks to avoid the RAM usage on very large messages
        $final = false;
        do {
            if (strlen($this->message) <= $chunk_size) {
                $final = true;
            }
            $part = substr($this->message, 0, $chunk_size);
            $this->message = substr($this->message, $chunk_size);
            $parsed = xml_parse($this->parser, $part, $final);
        } while ($parsed && !$this->invalidValue && !$final);
        unset($this->parser);

        if (!$parsed || $this->invalidValue) {
            return false;
        }

        if ($this->messageType === 'fault') {
            if (!isset($this->params[0]) || \count($this->params) !== 1 || !\is_array($this->params[0])) {
                return false;
            }
            $fault = $this->params[0];
            if (!isset($fault['faultCode'], $fault['faultString']) || !\is_string($fault['faultString'])) {
                return false;
            }
            $code = $fault['faultCode'];
            if (!\is_int($code) && !(\is_string($code) && preg_match('/^[+-]?[0-9]+$/D', trim($code)))) {
                return false;
            }
            $this->faultCode = (int) $code;
            $this->faultString = $fault['faultString'];
        }
        return true;
    }

    /**
     * Opening tag handler
     */
    public function tagOpen(\XMLParser $parser, string $tag, array $attributes): void
    {
        $this->currentTagContents = '';
        $this->untypedValue = $tag === 'value';
        switch ($tag) {
            case 'methodCall':
            case 'methodResponse':
            case 'fault':
                $this->messageType = $tag;
                break;
            /* Deal with stacks of arrays and structs */
            case 'data':    // data is to all intents and purposes more interesting than array
                $this->containerTypeStack[] = 'array';
                $this->containerStack[] = [];
                break;
            case 'member':
                $this->structNameStack[] = null;
                break;
            case 'struct':
                $this->containerTypeStack[] = 'struct';
                $this->containerStack[] = [];
                break;
        }
    }

    /**
     * Character Data handler
     */
    public function cdata(\XMLParser $parser, string $cdata): void
    {
        $this->currentTagContents .= $cdata;
    }

    /**
     * Closing tag handler
     */
    public function tagClose(\XMLParser $parser, string $tag): void
    {
        $value = null;
        $valueFlag = false;
        switch ($tag) {
            case 'int':
            case 'i4':
                $value = (int)trim($this->currentTagContents);
                $valueFlag = true;
                break;
            case 'double':
                $value = (float)trim($this->currentTagContents);
                $valueFlag = true;
                break;
            case 'string':
                $value = (string)($this->currentTagContents);
                $valueFlag = true;
                break;
            case 'dateTime.iso8601':
                $date = trim($this->currentTagContents);
                if ($date === '') {
                    $this->invalidValue = true;
                    break;
                }
                try {
                    $value = new Date($date);
                } catch (\Exception) {
                    $this->invalidValue = true;
                    break;
                }
                $valueFlag = true;
                break;
            case 'value':
                // A value without a type tag is a string, even when empty.
                if ($this->untypedValue) {
                    $value = $this->currentTagContents;
                    $valueFlag = true;
                }
                break;
            case 'boolean':
                $value = (bool)trim($this->currentTagContents);
                $valueFlag = true;
                break;
            case 'base64':
                $value = base64_decode($this->currentTagContents);
                $valueFlag = true;
                break;
            /* Deal with stacks of arrays and structs */
            case 'data':
            case 'struct':
                $value = array_pop($this->containerStack);
                array_pop($this->containerTypeStack);
                $valueFlag = true;
                break;
            case 'member':
                array_pop($this->structNameStack);
                break;
            case 'name':
                if (!$this->structNameStack) {
                    $this->invalidValue = true;
                    break;
                }
                $this->structNameStack[\count($this->structNameStack) - 1] = trim($this->currentTagContents);
                break;
            case 'methodName':
                $this->methodName = trim($this->currentTagContents);
                break;
        }

        if ($valueFlag) {
            $containerDepth = \count($this->containerStack);
            if ($containerDepth > 0) {
                // Add value to struct or array
                if ($this->containerTypeStack[\count($this->containerTypeStack) - 1] === 'struct') {
                    $index = \count($this->structNameStack) - 1;
                    if (!isset($this->structNameStack[$index])) {
                        $this->invalidValue = true;
                        return;
                    }
                    $this->containerStack[$containerDepth - 1][$this->structNameStack[$index]] = $value;
                } else {
                    // Add to array
                    $this->containerStack[$containerDepth - 1][] = $value;
                }
            } else {
                // Just add as a parameter
                $this->params[] = $value;
            }
        }
        $this->untypedValue = false;
        $this->currentTagContents = '';
    }
}
