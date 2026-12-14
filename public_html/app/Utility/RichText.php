<?php

namespace App\Utility;

class RichText
{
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
