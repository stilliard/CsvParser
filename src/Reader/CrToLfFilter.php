<?php

namespace CsvParser\Reader;

/**
 * Stream filter that converts CR line endings to LF, so fgetcsv() can read
 * CR-only (classic Mac) files without the deprecated auto_detect_line_endings ini setting.
 * Only appended to streams with no LF, so CRLF files are never touched.
 */
class CrToLfFilter extends \php_user_filter
{
    const NAME = 'csvparser.cr_to_lf';

    public static function register(): void
    {
        if (! in_array(self::NAME, stream_get_filters(), true)) {
            stream_filter_register(self::NAME, self::class);
        }
    }

    public function filter($in, $out, &$consumed, $closing): int
    {
        while ($bucket = stream_bucket_make_writeable($in)) {
            $bucket->data = str_replace("\r", "\n", $bucket->data);
            $consumed += $bucket->datalen;
            stream_bucket_append($out, $bucket);
        }
        return PSFS_PASS_ON;
    }
}
