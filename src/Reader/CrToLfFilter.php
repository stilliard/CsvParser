<?php

namespace CsvParser\Reader;

/**
 * Stream filter that converts CR line endings to LF, so fgetcsv() can read
 * CR-only (classic Mac) files without the deprecated auto_detect_line_endings ini setting.
 * CRs inside quoted fields are left alone; pass the field enclosure as the filter params.
 * Only appended to CR-only streams, so CRLF files are never touched.
 */
class CrToLfFilter extends \php_user_filter
{
    const NAME = 'csvparser.cr_to_lf';

    // quote state carries across buckets, as a quoted field can span them
    private bool $inQuotes = false;

    public static function register(): void
    {
        if (! in_array(self::NAME, stream_get_filters(), true)) {
            stream_filter_register(self::NAME, self::class);
        }
    }

    public function filter($in, $out, &$consumed, $closing): int
    {
        while ($bucket = stream_bucket_make_writeable($in)) {
            $bucket->data = $this->convert($bucket->data);
            $consumed += $bucket->datalen;
            stream_bucket_append($out, $bucket);
        }
        return PSFS_PASS_ON;
    }

    private function convert(string $data): string
    {
        $enclosure = (string) $this->params;
        if ($enclosure === '') {
            return str_replace("\r", "\n", $data);
        }
        // split on the enclosure: each one toggles quote state ("" escapes toggle twice, so cancel out)
        $parts = explode($enclosure, $data);
        foreach ($parts as $i => $part) {
            if ($i > 0) {
                $this->inQuotes = ! $this->inQuotes;
            }
            if (! $this->inQuotes) {
                $parts[$i] = str_replace("\r", "\n", $part);
            }
        }
        return implode($enclosure, $parts);
    }
}
