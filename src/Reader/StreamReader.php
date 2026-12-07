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
            $seekable = stream_get_meta_data($handle)['seekable'];
            if ($seekable) {
                // skip a UTF-8 BOM (Excel adds one) before parsing, or fgetcsv returns a quoted first heading with literal quotes
                $start = fread($handle, 3) === Parser::BOM ? 3 : 0;

                // fgetcsv only splits on LF, so read CR-only (classic Mac) files through a CR -> LF filter
                fseek($handle, $start);
                $crOnly = self::hasCrOnlyLineEndings($handle, $parser->fieldEnclosure);
                fseek($handle, $start);
                if ($crOnly) {
                    CrToLfFilter::register();
                    stream_filter_append($handle, CrToLfFilter::NAME, STREAM_FILTER_READ, $parser->fieldEnclosure);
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
                // non-seekable stream with supplied headings: a BOM is still on the first data field
                if ($index === 0 && ! $seekable && $parser->headings !== null) {
                    $row[0] = Parser::stripBom((string) $row[0]);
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

    /**
     * Whether the first line ending outside a quoted field is a lone CR (not CRLF).
     * Reads in chunks until one is found, so long first rows and quoted CRs/LFs are handled.
     */
    private static function hasCrOnlyLineEndings($handle, string $enclosure): bool
    {
        $inQuotes = false;
        while (($chunk = fread($handle, 8192)) !== false && $chunk !== '') {
            $parts = $enclosure === '' ? [$chunk] : explode($enclosure, $chunk);
            $last = count($parts) - 1;
            foreach ($parts as $i => $part) {
                // each enclosure char toggles quote state ("" escapes toggle twice, so cancel out)
                if ($i > 0) {
                    $inQuotes = ! $inQuotes;
                }
                if ($inQuotes) {
                    continue;
                }
                $cr = strpos($part, "\r");
                $lf = strpos($part, "\n");
                if ($lf !== false && ($cr === false || $lf < $cr)) {
                    return false;
                }
                if ($cr !== false) {
                    if (isset($part[$cr + 1])) {
                        return $part[$cr + 1] !== "\n";
                    }
                    // CR ends this part: the next char is an enclosure, or the start of the next chunk
                    return $i < $last || fread($handle, 1) !== "\n";
                }
            }
        }
        return false;
    }
}
