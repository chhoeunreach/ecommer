<?php

namespace App\Utility;

use ZipArchive;

class ZipUtility
{
    /**
     * Extract a zip only if every entry stays inside $destination.
     *
     * ZipArchive::extractTo() does not stop entries such as "../x.php"
     * (Zip Slip); a payload like that was used to drop a web shell into
     * public/uploads. If any entry is unsafe, nothing is extracted.
     *
     * Set $denyScripts for destinations under the web root (uploads), so a
     * zip cannot place executable server-side files there.
     */
    public static function safeExtract(ZipArchive $zip, string $destination, bool $denyScripts = false): bool
    {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);

            if (!self::isSafeEntry($name, $denyScripts)) {
                report(new \RuntimeException('Rejected unsafe zip entry: ' . $name));
                return false;
            }
        }

        return $zip->extractTo($destination);
    }

    public static function isSafeEntry($name, bool $denyScripts = false): bool
    {
        if (!is_string($name) || $name === '' || str_contains($name, "\0")) {
            return false;
        }

        $normalized = str_replace('\\', '/', $name);

        // Absolute paths and Windows drive letters.
        if (str_starts_with($normalized, '/') || preg_match('/^[A-Za-z]:/', $normalized)) {
            return false;
        }

        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '..') {
                return false;
            }
        }

        if ($denyScripts && preg_match('/\.(php\d*|phtml|phar|pht|phps|cgi|pl|py|sh|htaccess)$/i', $normalized)) {
            return false;
        }

        if ($denyScripts && preg_match('/(^|\/)\.htaccess$/i', $normalized)) {
            return false;
        }

        return true;
    }
}
