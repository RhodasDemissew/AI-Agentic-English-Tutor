<?php
namespace mod_aienglishlesson\local;
defined('MOODLE_INTERNAL') || die();

/** Escape lesson text before passing it through Moodle's enabled filters. */
class math {
    public static function render(string $text, \context $context): string {
        return format_text(s($text), FORMAT_HTML, ['context' => $context, 'noclean' => true]);
    }
}
