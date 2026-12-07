<?php

namespace CsvParser\Writer;

use CsvParser\Utils;

class StringWriter implements WriterInterface
{
    public static function write(\CsvParser\Parser $parser, \CsvParser\Csv $csv)
    {
        $data = $csv->getData();

        if ($data && !empty($data)) {
            $firstLine = current($data);
            $headers = [];
            $output = [];

            $e = $parser->fieldEnclosure;
            $formatLine = function (array $line) use ($parser, $e) {
                return implode($parser->fieldDelimiter, array_map(function ($value) use ($e) {
                    // cast so nulls write as empty fields without a PHP 8.1+ deprecation
                    return $e . str_replace($e, $e.$e, (string) $value) . $e;
                }, $line));
            };

            // only write header if the first line is an associative array
            if (Utils::isAssoc($firstLine)) {
                $headers = array_keys($firstLine);
                $output[] = $formatLine($headers);
            }

            $data = $parser->applyStringWriterMiddleware($data, $headers);

            foreach ($data as $line) {
                $output[] = $formatLine($line);
            }

            return ($parser->bom ? \CsvParser\Parser::BOM : '') . implode($parser->lineDelimiter, $output);
        } else {
            return '';
        }
    }
}
