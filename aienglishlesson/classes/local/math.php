<?php
namespace mod_aienglishlesson\local;
defined('MOODLE_INTERNAL') || die();

/** Escape lesson text before passing it through Moodle's enabled filters. */
class math {
    /** Capitalize a displayed heading without rewriting stored lesson text. */
    public static function heading(string $text): string {
        $text = self::plain($text);
        return $text === '' ? '' : mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    /** Remove presentation-only Markdown without changing LaTeX source notation. */
    public static function plain(string $text): string {
        $parts = preg_split('/(\\\\\([\s\S]*?\\\\\)|\\\\\[[\s\S]*?\\\\\])/u', $text, -1,
            PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) { return $text; }
        foreach ($parts as $i => &$part) {
            if ($i % 2) { continue; }
            $part = preg_replace('/^[ \t]{0,3}#{1,6}[ \t]+/mu', '', $part);
            $part = preg_replace('/^[ \t]{0,3}[-*+][ \t]+/mu', '', $part);
            $part = preg_replace('/^[ \t]{0,3}>[ \t]*/mu', '', $part);
            $part = preg_replace('/\*\*([^*\r\n]+)\*\*|__([^_\r\n]+)__/u', '$1$2', $part);
            $part = preg_replace('/`([^`\r\n]+)`/u', '$1', $part);
        }
        unset($part);
        return trim(implode('', $parts));
    }

    public static function render(string $text, \context $context): string {
        $safe = '<span class="nolink">' . s(self::plain($text)) . '</span>';
        return format_text($safe, FORMAT_HTML, ['context' => $context, 'noclean' => true]);
    }
}
