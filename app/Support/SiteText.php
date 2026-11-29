<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Finds every site_text('page.key', 'Original wording') call in the templates.
 *
 * The templates are the single list of what can be edited: adding a call to a
 * page is all it takes for the text to appear in the staff panel.
 */
final class SiteText
{
    /** @return array<string, array<string, string>> page => [key => original] */
    public static function pages(): array
    {
        static $pages = null;

        if ($pages !== null) {
            return $pages;
        }

        $pages = [];

        foreach (['site', 'components', 'auth', 'layouts'] as $folder) {
            foreach (File::allFiles(resource_path('views/'.$folder)) as $file) {
                preg_match_all("/site_text\\('([^']+)',\\s*'((?:[^'\\\\]|\\\\.)*)'\\)/", $file->getContents(), $found, PREG_SET_ORDER);

                foreach ($found as [, $key, $default]) {
                    $pages[explode('.', $key)[0]][$key] = stripslashes($default);
                }
            }
        }

        ksort($pages);

        return $pages;
    }
}
