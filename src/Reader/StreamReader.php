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

        try {
            if (stream_get_meta_data($handle)['seekable']) {
                // skip a UTF-8 BOM (Excel adds one) before parsing, or fgetcsv returns a quoted first heading with literal quotes
                $start = fread($handle, 3) === Parser::BOM ? 3 : 0;

                // fgetcsv only splits on LF, so read CR-only (classic Mac) files through a CR -> LF filter
                fseek($handle, $start);
                $sample = fread($handle, 8192);
                fseek($handle, $start);
                if (strpos($sample, "\r") !== false && strpos($sample, "\n") === false) {
                    CrToLfFilter::register();
                    stream_filter_append($handle, CrToLfFilter::NAME, STREAM_FILTER_READ);
                }
            }

            if ($parser->headings !== null) {
                $headings = $parser->headings;
            } else {
                // escape char passed explicitly as PHP 8.4+ deprecates omitting it; "\\" is the long-standing default
                $headings = fgetcsv($handle, 0, $parser->fieldDelimiter, $parser->fieldEnclosure, "\\");
                if (! $headings) {
                    return;
                }

                // fallback for non-seekable streams, works for unquoted headings only
                $headings[0] = Parser::stripBom((string) $headings[0]);
            }
            $count = count($headings);

            $index = 0;
            while (($row = fgetcsv($handle, 0, $parser->fieldDelimiter, $parser->fieldEnclosure, "\\")) !== false) {
                // skip blank lines
                if ($row === [null]) {
                    continue;
                }
                // pad short rows and drop extra fields, matching StringReader
                if (count($row) !== $count) {
                    $row = array_slice(array_pad($row, $count, ''), 0, $count);
                }
                $combined = array_combine($headings, $row);
                $combined = $parser->applyStringReaderMiddlewareToRow($combined, $index, $headings);
                yield $combined;
                $index++;
            }
        } finally {
            fclose($handle);
        }
    }
}
