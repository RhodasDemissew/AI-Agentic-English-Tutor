<?php
namespace mod_aienglishlesson\local;
defined('MOODLE_INTERNAL') || die();

/** Subject strands are stored in each version so later changes do not rewrite grades. */
class subjects {
    public const PRESETS = [
        'Mathematics' => ['Conceptual understanding', 'Procedural fluency', 'Problem-solving/application', 'Mathematical reasoning', 'Communication/representation'],
        'Science' => ['Scientific knowledge', 'Inquiry/investigation', 'Data & evidence', 'Modeling/explanation', 'Argumentation/communication', 'Lab collaboration/safety'],
        'Social studies' => ['Content knowledge', 'Source inquiry', 'Analysis/interpretation', 'Evidence-based argument', 'Civic discussion/participation', 'Perspective/context'],
        'History' => ['Historical knowledge', 'Source analysis', 'Causation/context', 'Chronological thinking', 'Evidence-based argument'],
        'Geography' => ['Spatial thinking', 'Map/data literacy', 'Place/region analysis', 'Human–environment interaction', 'Communication'],
        'Arts' => ['Creating', 'Performing/presenting', 'Responding', 'Connecting', 'Technique/skill'],
        'English' => ['Reading', 'Listening', 'Speaking', 'Writing'],
    ];

    public static function canonical(string $subject): string {
        foreach (self::PRESETS as $name => $strands) {
            if (mb_strtolower(trim($subject)) === mb_strtolower($name)) { return $name; }
        }
        return trim($subject);
    }

    public static function strand_id(int $index): string {
        return 'strand' . ($index + 1);
    }

    public static function is_practical(string $name): bool {
        return preg_match('/\b(lab|safety|participation|collaboration|performing|presenting|performance|fieldwork|practical)\b/iu', $name) === 1;
    }

    public static function label(array $content, string $id): string {
        foreach ($content['strands'] ?? [] as $strand) {
            if ($strand['id'] === $id) { return $strand['name']; }
        }
        return $id;
    }
}
