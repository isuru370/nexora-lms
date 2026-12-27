<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Plain text typed by staff, shown safely: escaped, new lines kept,
 * web links made clickable (opening in a new tab).
 */
class RichText
{
    public static function render(?string $text): HtmlString
    {
        $safe = e((string) $text);

        $linked = preg_replace_callback('~\bhttps?://[^\s<]+~i', function (array $m) {
            $url = rtrim($m[0], '.,;:!?)');
            $tail = substr($m[0], strlen($url));

            return '<a href="'.$url.'" target="_blank" rel="noopener nofollow" class="font-medium text-accent-700 underline underline-offset-2">'.$url.'</a>'.$tail;
        }, $safe);

        return new HtmlString(nl2br((string) $linked, false));
    }
}
