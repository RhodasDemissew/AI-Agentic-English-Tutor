<?php
namespace mod_aienglishlesson;
defined('MOODLE_INTERNAL') || die();

final class progress_test extends \advanced_testcase {
    private function content(bool $games = true): array {
        $content = ['sections' => [
            ['kind' => 'reading'], ['kind' => 'listening'], ['kind' => 'speaking'], ['kind' => 'writing'],
        ], 'quiz' => []];
        if ($games) { $content['activities'] = [['kind' => 'match']]; }
        return $content;
    }

    private function submitted(): array {
        return array_fill_keys(\mod_aienglishlesson\local\assessment::SKILLS, ['score' => null, 'approved' => false]);
    }

    public function test_missing_skills_and_sections_are_listed_even_with_a_grade(): void {
        $scores = $this->submitted();
        unset($scores['listening'], $scores['speaking']);
        $result = \mod_aienglishlesson\local\progress::build($this->content(), [0, 1, 3], $scores, 80.0, 90.0, 85.0);
        $this->assertFalse($result['sectionscomplete']);
        $this->assertFalse($result['assessmentscomplete']);
        $this->assertFalse($result['complete']);
        $this->assertSame([
            ['area' => 'section', 'section' => 2],
            ['area' => 'listening', 'section' => 1],
            ['area' => 'speaking', 'section' => 2],
        ], $result['missing']);
    }

    public function test_missing_quiz_and_games_prevent_completion(): void {
        $result = \mod_aienglishlesson\local\progress::build($this->content(), [0, 1, 2, 3],
            $this->submitted(), null, null, null);
        $this->assertTrue($result['sectionscomplete']);
        $this->assertFalse($result['assessmentscomplete']);
        $this->assertFalse($result['complete']);
        $this->assertSame([['area' => 'games', 'section' => null], ['area' => 'quiz', 'section' => null]], $result['missing']);
    }

    public function test_all_sections_and_quiz_cannot_hide_a_missing_skill(): void {
        $scores = $this->submitted();
        unset($scores['writing']);
        $result = \mod_aienglishlesson\local\progress::build($this->content(false), [0, 1, 2, 3],
            $scores, 80.0, null, null);
        $this->assertTrue($result['sectionscomplete']);
        $this->assertFalse($result['assessmentscomplete']);
        $this->assertFalse($result['complete']);
        $this->assertSame([['area' => 'writing', 'section' => 3]], $result['missing']);
    }

    public function test_submitted_work_is_complete_while_grading_is_pending(): void {
        $result = \mod_aienglishlesson\local\progress::build($this->content(false), [0, 1, 2, 3],
            $this->submitted(), 70.0, null, null);
        $this->assertTrue($result['sectionscomplete']);
        $this->assertTrue($result['assessmentscomplete']);
        $this->assertTrue($result['complete']);
        $this->assertTrue($result['gradingpending']);
        $this->assertSame([], $result['missing']);
        $this->assertSame([], $result['focus']);
    }

    public function test_new_unscored_submission_keeps_grading_pending_despite_an_older_grade(): void {
        $scores = $this->submitted();
        $scores['reading']['score'] = 80;
        $scores['listening']['score'] = 80;
        $scores['speaking']['score'] = 80;
        $result = \mod_aienglishlesson\local\progress::build($this->content(false), [0, 1, 2, 3],
            $scores, 70.0, null, 75.0);
        $this->assertTrue($result['complete']);
        $this->assertTrue($result['gradingpending']);
    }

    public function test_scored_work_has_a_final_grade_and_no_pending_status(): void {
        $scores = array_fill_keys(\mod_aienglishlesson\local\assessment::SKILLS,
            ['score' => 80, 'approved' => true]);
        $result = \mod_aienglishlesson\local\progress::build($this->content(), [0, 1, 2, 3],
            $scores, 75.0, 85.0, 80.0);
        $this->assertTrue($result['complete']);
        $this->assertFalse($result['gradingpending']);
        $this->assertSame([], $result['missing']);
    }
}
