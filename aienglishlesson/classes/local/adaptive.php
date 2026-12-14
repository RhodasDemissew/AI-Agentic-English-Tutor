<?php
namespace mod_aienglishlesson\local;
defined('MOODLE_INTERNAL') || die();

/** Tolerant assembly for new lessons. Published legacy versions never use this path. */
class adaptive {
    public const TEACHING = ['concepts', 'explanation', 'workedexample', 'investigation', 'case_study',
        'demonstration', 'guided_practice', 'reading', 'listening', 'speaking', 'writing'];

    public static function plan(array $raw, string $override, bool $sourcewarning): array {
        $suggested = is_string($raw['subject'] ?? null) ? subjects::canonical(math::plain($raw['subject'])) : '';
        $subject = $override !== '' ? subjects::canonical($override) : ($suggested !== '' ? $suggested : 'General studies');
        if (strlen($subject) > 100) { $subject = 'General studies'; }
        $names = subjects::PRESETS[$subject] ?? ($raw['strands'] ?? null);
        if (!is_array($names) || !array_is_list($names)) { $names = []; }
        $names = array_values(array_filter(array_map(static function($name) {
            return is_string($name) ? math::plain($name) : '';
        }, $names), static function($name) {
            return $name !== '' && strlen($name) <= 100;
        }));
        $names = array_slice(array_values(array_unique($names)), 0, 6);
        if (!$names) { $names = ['Understanding', 'Application', 'Communication']; }
        $strands = [];
        foreach ($names as $i => $name) {
            $strands[] = ['id' => subjects::strand_id($i), 'name' => $name,
                'rubric' => 'Award credit for accurate ' . mb_strtolower($name) . ' using evidence and reasoning appropriate to the task.',
                'practical' => subjects::is_practical($name)];
        }
        $teaching = [];
        foreach (is_array($raw['teaching'] ?? null) ? $raw['teaching'] : [] as $item) {
            if (is_array($item) && in_array($item['kind'] ?? null, self::TEACHING, true) &&
                    is_string($item['title'] ?? null) && trim($item['title']) !== '') {
                $title = mb_strcut(math::plain($item['title']), 0, 255);
                if ($title !== '') { $teaching[] = ['kind' => $item['kind'], 'title' => $title]; }
            }
            if (count($teaching) === 6) { break; }
        }
        if (!$teaching) { $teaching[] = ['kind' => 'explanation', 'title' => 'Core ideas']; }
        $outline = array_merge([['kind' => 'objectives', 'title' => 'Learning objectives']], $teaching);
        foreach ($strands as $strand) {
            $outline[] = ['kind' => 'assessment', 'title' => $strand['name'], 'strand' => $strand['id']];
        }
        $outline[] = ['kind' => 'recap', 'title' => 'Recap'];
        foreach ($outline as $i => &$item) { $item['slot'] = 'slot' . $i; }
        unset($item);
        return ['subject' => $subject, 'strands' => $strands, 'outline' => $outline,
            'formula_warning' => $sourcewarning || !empty($raw['formula_warning'])];
    }

    /** Keep every independently valid section, using stable slots rather than response order. */
    public static function collect(array $plan, array $existing, array $raw): array {
        $outline = $plan['outline'];
        $bystrand = [];
        foreach ($plan['strands'] as $strand) { $bystrand[$strand['id']] = $strand['name']; }
        foreach (is_array($raw['sections'] ?? null) ? $raw['sections'] : [] as $section) {
            if (!is_array($section)) { continue; }
            $kind = $section['kind'] ?? null;
            if (!in_array($kind, array_merge(self::TEACHING, ['objectives', 'assessment', 'recap']), true)) { continue; }
            $slot = null;
            if ($kind === 'assessment') {
                $strand = $section['strand'] ?? '';
                if (!isset($bystrand[$strand])) {
                    foreach ($bystrand as $id => $name) {
                        if (mb_strtolower(math::plain((string)($section['title'] ?? ''))) === mb_strtolower($name)) {
                            $strand = $id; break;
                        }
                    }
                }
                if (!isset($bystrand[$strand])) { continue; }
                foreach ($outline as $entry) {
                    if (($entry['strand'] ?? '') === $strand) { $slot = $entry['slot']; break; }
                }
            } else {
                foreach ($outline as $entry) {
                    if (($entry['slot'] ?? '') === ($section['slot'] ?? '') && $entry['kind'] === $kind) {
                        $slot = $entry['slot']; break;
                    }
                }
                if ($slot === null) {
                    foreach ($outline as $entry) {
                        if ($entry['kind'] === $kind && !isset($existing[$entry['slot']]) &&
                                mb_strtolower($entry['title']) ===
                                mb_strtolower(math::plain((string)($section['title'] ?? '')))) {
                            $slot = $entry['slot']; break;
                        }
                    }
                }
                if ($slot === null && in_array($kind, self::TEACHING, true)) {
                    foreach ($outline as $entry) {
                        if ($entry['kind'] === $kind && !isset($existing[$entry['slot']])) {
                            $slot = $entry['slot']; break;
                        }
                    }
                }
                if ($slot === null && in_array($kind, self::TEACHING, true)) {
                    $duplicate = false;
                    foreach ($existing as $saved) {
                        if ($saved['kind'] === $kind && mb_strtolower(trim($saved['title'])) ===
                                mb_strtolower(math::plain((string)($section['title'] ?? '')))) {
                            $duplicate = true; break;
                        }
                    }
                    if ($duplicate) { continue; }
                    $slot = 'extra' . count($existing);
                }
            }
            if ($slot === null || isset($existing[$slot]) || count($existing) >= 20) { continue; }
            $clean = array_intersect_key($section, array_flip(['kind', 'title', 'body', 'example', 'practice',
                'answer', 'feedback', 'hint', 'simpler', 'extraexample', 'audioscript', 'origin', 'cards']));
            foreach (['title', 'body'] as $field) {
                if (!is_string($clean[$field] ?? null) || trim($clean[$field]) === '') { continue 2; }
            }
            foreach (['example', 'practice', 'answer', 'feedback', 'hint', 'simpler', 'extraexample', 'audioscript'] as $field) {
                if (!is_string($clean[$field] ?? null)) { $clean[$field] = ''; }
            }
            foreach (['title', 'body', 'example', 'practice', 'answer', 'feedback', 'hint', 'simpler',
                    'extraexample', 'audioscript'] as $field) {
                $clean[$field] = math::plain($clean[$field]);
            }
            if ($clean['title'] === '' || $clean['body'] === '') { continue; }
            $clean['origin'] = in_array($clean['origin'] ?? null, ['source', 'generated', 'mixed'], true) ?
                $clean['origin'] : 'generated';
            $clean['cards'] = [];
            foreach (is_array($section['cards'] ?? null) ? $section['cards'] : [] as $card) {
                if (is_array($card) && is_string($card['term'] ?? null) && trim($card['term']) !== '' &&
                        is_string($card['meaning'] ?? null) && trim($card['meaning']) !== '') {
                    $example = is_string($card['example'] ?? null) && trim($card['example']) !== '' ?
                        $card['example'] : $card['term'];
                    if (strlen($card['term']) <= 1000 && strlen($card['meaning']) <= 1000 &&
                            strlen($example) <= 1000 && !str_contains($card['term'] . $card['meaning'] . $example, "\0")) {
                        $clean['cards'][] = ['term' => math::plain($card['term']),
                            'meaning' => math::plain($card['meaning']), 'example' => math::plain($example)];
                    }
                }
                if (count($clean['cards']) === 20) { break; }
            }
            $clean['strand'] = $kind === 'assessment' ? $strand : '';
            if ($kind === 'assessment' && (trim($clean['practice']) === '' || trim($clean['answer']) === '')) { continue; }
            if ($kind === 'listening' && trim($clean['audioscript']) === '') { continue; }
            $valid = true;
            foreach (lesson::SECTION_LIMITS as $field => $limit) {
                if (strlen($clean[$field]) > $limit || str_contains($clean[$field], "\0")) { $valid = false; break; }
            }
            if (!$valid) { continue; }
            $existing[$slot] = $clean;
        }
        return $existing;
    }

    public static function missing(array $plan, array $sections): array {
        return array_values(array_filter($plan['outline'], static function($entry) use ($sections) {
            return !isset($sections[$entry['slot']]);
        }));
    }

    public static function assemble(\stdClass $activity, array $partial): array {
        $plan = $partial['plan'];
        $map = $partial['sectionmap'] ?? [];
        $teaching = []; $assessed = []; $objectives = []; $recap = [];
        foreach ($plan['outline'] as $entry) {
            $section = $map[$entry['slot']] ?? null;
            if (!$section) { continue; }
            if ($section['kind'] === 'assessment') { $assessed[] = $section; }
            else if ($section['kind'] === 'objectives') { $objectives[] = $section; }
            else if ($section['kind'] === 'recap') { $recap[] = $section; }
            else { $teaching[] = $section; }
        }
        foreach ($map as $slot => $section) {
            if (str_starts_with((string)$slot, 'extra')) { $teaching[] = $section; }
        }
        if (!$teaching) { throw new provider_error('lessonteaching', true); }
        if (!$assessed) { throw new provider_error('lessonassessment', true); }
        $strands = [];
        foreach ($plan['strands'] as $strand) {
            foreach ($assessed as &$section) {
                if ($section['strand'] === $strand['id']) {
                    $newid = subjects::strand_id(count($strands));
                    $section['strand'] = $newid;
                    $strand['id'] = $newid;
                    $strands[] = $strand;
                    break;
                }
            }
            unset($section);
        }
        $data = ['schema_version' => 2, 'title' => $activity->name, 'subject' => $plan['subject'],
            'strands' => $strands, 'sections' => array_merge($objectives, $teaching, $assessed, $recap),
            'readable' => true, 'formula_warning' => $plan['formula_warning']];
        if (!empty($partial['quiz'])) { $data['quiz'] = $partial['quiz']; }
        return lesson::validate(json_encode($data, JSON_UNESCAPED_UNICODE));
    }
}
