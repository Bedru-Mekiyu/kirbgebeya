<?php

namespace App\Utility;

class RichText
{
    private static ?\HTMLPurifier $purifier = null;

    /**
     * Descriptions: keeps formatting, pictures, links, tables and YouTube or Vimeo videos; removes
     * scripts, event attributes and other embedded pages, whoever wrote them.
     */
    public static function clean($html): ?string
    {
        if ($html === null || strpos((string) $html, '<') === false) {
            return $html;
        }

        return self::purifier()->purify((string) $html);
    }

    private static function purifier(): \HTMLPurifier
    {
        if (!self::$purifier) {
            $config = \HTMLPurifier_Config::createDefault();
            $folder = storage_path('framework/cache/purifier');
            if (is_dir($folder) || @mkdir($folder, 0775, true) || is_dir($folder)) {
                $config->set('Cache.SerializerPath', $folder);
            } else {
                $config->set('Cache.DefinitionImpl', null);
            }
            $config->set('Attr.AllowedFrameTargets', ['_blank']);
            // the editor stores pasted pictures inside the text
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true, 'data' => true]);
            $config->set('HTML.SafeIframe', true);
            $config->set('URI.SafeIframeRegexp', '%^(https?:)?//(www\.youtube(-nocookie)?\.com/embed/|player\.vimeo\.com/video/)%');
            self::$purifier = new \HTMLPurifier($config);
        }

        return self::$purifier;
    }

    private const TAGS = 'p|br|b|strong|i|em|u|ul|ol|li|h[1-6]|blockquote|div|span';

    /**
     * Editor text for display. What staff wrote is shown as it is; anyone else keeps the basic
     * formatting only: every tag loses its attributes and nothing else stays markup.
     */
    public static function show($html, $author = null): string
    {
        if ($author && in_array($author->user_type, ['admin', 'staff'])) {
            return (string) $html;
        }

        $text = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', (string) $html);
        $text = preg_replace('#<(/?)(' . self::TAGS . ')\b[^<>]*>#i', '<$1$2>', $text);
        $text = strip_tags($text, '<p><br><b><strong><i><em><u><ul><ol><li><h1><h2><h3><h4><h5><h6><blockquote><div><span>');
        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8', false);

        return preg_replace('#&lt;(/?(?:' . self::TAGS . '))&gt;#i', '<$1>', $text);
    }
}
