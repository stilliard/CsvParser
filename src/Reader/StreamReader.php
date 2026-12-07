<?php

namespace CsvParser\Reader;

use Exception;
use CsvParser\Parser;

class StreamReader implements ReaderInterface
{
    public static function read(Parser $parser, $file)
    {
        $handle = fopen($file, 'r');
        if ($handle === false) {
            throw new Exception("Could not open file: $file");
        }
        // skip a UTF-8 BOM (Excel adds one) before parsing, or fgetcsv returns a quoted first heading with literal quotes
        if (stream_get_meta_data($handle)['seekable'] && fread($handle, 3) !== Parser::BOM) {
            rewind($handle);
        }

        // escape char passed explicitly as PHP 8.4+ deprecates omitting it; "\\" is the long-standing default
        $headings = fgetcsv($handle, 0, $parser->fieldDelimiter, $parser->fieldEnclosure, "\\");

        // fallback for non-seekable streams, works for unquoted headings only
        if ($headings && isset($headings[0])) {
            $headings[0] = Parser::stripBom($headings[0]);
        }

        $index = 0;
        while (($row = fgetcsv($handle, 0, $parser->fieldDelimiter, $parser->fieldEnclosure, "\\")) !== false) {
            // skip blank lines, and pad short rows / drop extra fields (matching StringReader)
            if ($row === [null]) {
                continue;
            }
            if (count($row) !== count($headings)) {
                $row = array_slice(array_pad($row, count($headings), ''), 0, count($headings));
            }
            $combined = array_combine($headings, $row);
            $combined = $parser->applyStringReaderMiddlewareToRow($combined, $index, $headings);
            yield $combined;
            $index++;
        }
    }
}
