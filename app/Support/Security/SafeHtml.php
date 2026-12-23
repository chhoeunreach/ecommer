<?php

namespace App\Support\Security;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Strips scripts, event handlers and dangerous URLs from user-written HTML
 * (support tickets, replies) while keeping basic formatting.
 */
class SafeHtml
{
    private static ?HTMLPurifier $purifier = null;

    public static function clean(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        return self::purifier()->purify($html);
    }

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier === null) {
            $config = HTMLPurifier_Config::createDefault();
            $cache = storage_path('framework/cache/htmlpurifier');
            if (! is_dir($cache)) {
                @mkdir($cache, 0775, true);
            }
            $config->set('Cache.SerializerPath', is_writable($cache) ? $cache : null);
            $config->set('HTML.Allowed', 'p,br,b,strong,i,em,u,s,ul,ol,li,a[href|title],span,div,blockquote,pre,code,h1,h2,h3,h4,h5,h6,table,thead,tbody,tr,th,td,img[src|alt|width|height]');
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
            $config->set('HTML.TargetBlank', true);
            $config->set('HTML.Nofollow', true);
            self::$purifier = new HTMLPurifier($config);
        }

        return self::$purifier;
    }
}
