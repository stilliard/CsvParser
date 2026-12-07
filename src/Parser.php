<?php

namespace CsvParser;

use CsvParser\Middleware\StringReaderMiddlewareInterface;
use CsvParser\Middleware\StringWriterMiddlewareInterface;

class Parser
{
    // UTF-8 byte order mark
    const BOM = "\xEF\xBB\xBF";

    public string $fieldDelimiter = ',';
    public string $fieldEnclosure = '"';
    public string $lineDelimiter = "\n";

    // Start written output with a UTF-8 BOM, so Excel opens it as UTF-8 rather than Windows-1252.
    // Readers always strip a leading BOM, regardless of this setting.
    public bool $bom = false;

    // Column headings to use when the input has no header row; the first line is then read as data.
    // Leave null to read headings from the first line.
    public ?array $headings = null;

    // Middleware stacks
    public array $middleware = [];

    public function __construct(?string $fieldDelimiter = null, ?string $fieldEnclosure = null, ?string $lineDelimiter = null)
    {
        if (! is_null($fieldDelimiter)) {
            $this->fieldDelimiter = $fieldDelimiter;
        }
        if (! is_null($fieldEnclosure)) {
            $this->fieldEnclosure = $fieldEnclosure;
        }
        if (! is_null($lineDelimiter)) {
            $this->lineDelimiter = $lineDelimiter;
        }
    }

    /* Readers */

    public function fromString($string)
    {
        return Reader\StringReader::read($this, $string);
    }

    public function fromArray($array)
    {
        return Reader\ArrayReader::read($this, $array);
    }

    public function fromFile($file)
    {
        return Reader\FileReader::read($this, $file);
    }

    public function fromStream($file)
    {
        return Reader\StreamReader::read($this, $file);
    }

    protected static function instanceFromOptions(?array $options = null)
    {
        $options = $options ?? [];
        $parser = new static(
            $options['fieldDelimiter'] ?? null,
            $options['fieldEnclosure'] ?? null,
            $options['lineDelimiter'] ?? null
        );
        $parser->bom = $options['bom'] ?? false;
        $parser->headings = $options['headings'] ?? null;
        return $parser;
    }

    /* Writers */

    public function toString(Csv $csv)
    {
        return Writer\StringWriter::write($this, $csv);
    }

    public function toArray(Csv $csv)
    {
        return Writer\ArrayWriter::write($this, $csv);
    }

    public function toFile(Csv $csv, $filename)
    {
        return Writer\FileWriter::write($this, $csv, $filename);
    }

    /* Special writers */

    public function toChunks(Csv $csv, $size=1000)
    {
        return Writer\ChunksWriter::write($this, $csv, $size);
    }

    public function toStream($resource, $keys, $callback)
    {
        return Writer\StreamWriter::write($this, $resource, $keys, $callback);
    }

    public static function stripBom(string $string): string
    {
        return strncmp($string, self::BOM, 3) === 0 ? substr($string, 3) : $string;
    }

    /* Static helpers */

    public static function stream($file, ?array $options = null)
    {
        $parser = static::instanceFromOptions($options);
        return $parser->fromStream($file);
    }

    public static function write($data, $filename, ?array $options = null)
    {
        $parser = static::instanceFromOptions($options);
        return $parser->toFile(new Csv($data), $filename);
    }

    public static function writeStream($resource, $keys, $callback, ?array $options = null)
    {
        $parser = static::instanceFromOptions($options);
        return $parser->toStream($resource, $keys, $callback);
    }

    // Middleware
    public function addMiddleware(...$middleware)
    {
        foreach ($middleware as $m) {
            $this->middleware[] = $m;
        }
    }

    public function getMiddlewareByType(string $interface): array
    {
        $filtered = [];
        foreach ($this->middleware as $middleware) {
            if ($middleware instanceof $interface) {
                $filtered[] = $middleware;
            }
        }
        return $filtered;
    }

    // Generic middleware application methods
    protected function applyMiddleware(?array $data, array $headings, string $interfaceClass, string $method): ?array
    {
        if (empty($data)) {
            return $data;
        }

        $middlewares = $this->getMiddlewareByType($interfaceClass);
        foreach ($data as $index => $row) {
            foreach ($middlewares as $middleware) {
                $row = $middleware->$method($row, [
                    'index' => $index,
                    'headings' => $headings,
                ]);
            }
            $data[$index] = $row;
        }
        return $data;
    }

    protected function applyMiddlewareToRow(array $row, int $index, array $headings, string $interfaceClass, string $method): array
    {
        $middlewares = $this->getMiddlewareByType($interfaceClass);
        foreach ($middlewares as $middleware) {
            $row = $middleware->$method($row, [
                'index' => $index,
                'headings' => $headings,
            ]);
        }
        return $row;
    }

    // String reader and writer middleware convenience methods
    public function applyStringReaderMiddleware(?array $data, array $headings): ?array
    {
        return $this->applyMiddleware($data, $headings, StringReaderMiddlewareInterface::class, 'read');
    }

    public function applyStringWriterMiddleware(?array $data, array $headings): ?array
    {
        return $this->applyMiddleware($data, $headings, StringWriterMiddlewareInterface::class, 'write');
    }

    public function applyStringReaderMiddlewareToRow(array $row, int $index, array $headings): array
    {
        return $this->applyMiddlewareToRow($row, $index, $headings, StringReaderMiddlewareInterface::class, 'read');
    }

    public function applyStringWriterMiddlewareToRow(array $row, int $index, array $headings): array
    {
        return $this->applyMiddlewareToRow($row, $index, $headings, StringWriterMiddlewareInterface::class, 'write');
    }
}
