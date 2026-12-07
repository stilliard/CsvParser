<?php

namespace CsvParser\Reader;

use CsvParser\Parser;

/**
 * Stream read filter that drops a leading UTF-8 BOM before fgetcsv() sees it,
 * so a quoted first field parses correctly. Unlike seeking past the BOM,
 * this also works on non-seekable streams such as php://stdin.
 */
class StripBomFilter extends \php_user_filter
{
    const NAME = 'csvparser.strip_bom';

    private bool $first = true;

    public static function register(): void
    {
        if (! in_array(self::NAME, stream_get_filters(), true)) {
            stream_filter_register(self::NAME, self::class);
        }
    }

    public function filter($in, $out, &$consumed, $closing): int
    {
        while ($bucket = stream_bucket_make_writeable($in)) {
            $consumed += $bucket->datalen;
            if ($this->first) {
                $this->first = false;
                $bucket->data = Parser::stripBom($bucket->data);
            }
            stream_bucket_append($out, $bucket);
        }
        return PSFS_PASS_ON;
    }
}
