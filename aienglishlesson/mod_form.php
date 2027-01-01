<?php
defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/course/moodleform_mod.php');
class mod_aienglishlesson_mod_form extends moodleform_mod {
    public function definition() {
        global $PAGE;
        $mform = $this->_form;
        $name = get_string('modulename', 'aienglishlesson');
        $PAGE->requires->js_call_amd('mod_aienglishlesson/modedit', 'init', [[
            'generatedheading' => get_string('addinganew', 'moodle', $name),
            'name' => $name,
        ]]);
        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => 64, 'maxlength' => 255]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $this->standard_intro_elements();
        $mform->addElement('filemanager', 'sourcepdf', get_string('sourcepdf', 'aienglishlesson'), null,
            ['subdirs' => 0, 'maxfiles' => 5, 'accepted_types' => \mod_aienglishlesson\local\source_files::extensions()]);
        $bands = ['adult' => 'Adult', 'KG' => 'KG'];
        for ($i = 1; $i <= 12; $i++) { $bands['G' . $i] = 'Grade ' . $i; }
        $mform->addElement('select', 'gradeband', get_string('gradeband', 'aienglishlesson'), $bands);
        $mform->addElement('text', 'subjectoverride', get_string('subjectchoice', 'aienglishlesson'),
            ['size' => 40, 'maxlength' => 100, 'list' => 'aiel-subject-options']);
        $mform->setType('subjectoverride', PARAM_TEXT);
        $mform->addHelpButton('subjectoverride', 'subjectchoice', 'aienglishlesson');
        $options = '';
        foreach (array_keys(\mod_aienglishlesson\local\subjects::PRESETS) as $subject) {
            $options .= html_writer::empty_tag('option', ['value' => $subject]);
        }
        $mform->addElement('html', html_writer::tag('datalist', $options, ['id' => 'aiel-subject-options']));
        foreach (['topic', 'pagerange', 'duration'] as $field) {
            $mform->addElement('text', $field, get_string($field, 'aienglishlesson'));
            $mform->setType($field, $field === 'duration' ? PARAM_INT : PARAM_TEXT);
        }
        $mform->setDefault('duration', 60);
        $mform->addElement('textarea', 'instructions', get_string('instructions', 'aienglishlesson'), ['rows' => 4, 'cols' => 70]);
        $mform->setType('instructions', PARAM_TEXT);
        $mform->addElement('header', 'quizsettings', get_string('quiz', 'aienglishlesson'));
        $limits = [0 => get_string('unlimited')];
        for ($i = 1; $i <= \mod_aienglishlesson\local\quiz::MAX_LIMIT; $i++) { $limits[$i] = $i; }
        $mform->addElement('select', 'quizmaxattempts', get_string('quizattempts', 'aienglishlesson'), $limits);
        $mform->setDefault('quizmaxattempts', 0);
        $mform->addHelpButton('quizmaxattempts', 'quizattempts', 'aienglishlesson');
        $mform->addElement('select', 'quizrevealfinal', get_string('quizreveal', 'aienglishlesson'), [
            0 => get_string('quizrevealevery', 'aienglishlesson'), 1 => get_string('quizreveallast', 'aienglishlesson')]);
        $mform->setDefault('quizrevealfinal', 0);
        $mform->addHelpButton('quizrevealfinal', 'quizreveal', 'aienglishlesson');
        $mform->hideIf('quizrevealfinal', 'quizmaxattempts', 'eq', 0);
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }
    public function data_preprocessing(&$defaults) {
        $draft = file_get_submitted_draft_itemid('sourcepdf');
        file_prepare_draft_area($draft, $this->context->id, 'mod_aienglishlesson', 'source', 0, ['subdirs' => 0, 'maxfiles' => 5]);
        $defaults['sourcepdf'] = $draft;
    }
    public function validation($data, $files) {
        global $USER;
        $errors = parent::validation($data, $files);
        foreach (['name', 'topic'] as $field) {
            if (\core_text::strlen($data[$field]) > 255) { $errors[$field] = get_string('maximumchars', '', 255); }
        }
        if ($data['duration'] < 5 || $data['duration'] > 180) { $errors['duration'] = get_string('durationerror', 'aienglishlesson'); }
        if ($data['pagerange'] && !preg_match('/^[1-9][0-9]{0,3}(-[1-9][0-9]{0,3})?$/D', $data['pagerange'])) {
            $errors['pagerange'] = get_string('rangeerror', 'aienglishlesson');
        }
        if ($data['pagerange']) {
            $actual = get_file_storage()->get_area_files(\context_user::instance($USER->id)->id,
                'user', 'draft', (int)($data['sourcepdf'] ?? 0), 'id', false);
            if (count($actual) !== 1 || strtolower(pathinfo(reset($actual)->get_filename(), PATHINFO_EXTENSION)) !== 'pdf') {
                $errors['pagerange'] = get_string('rangeonlypdf', 'aienglishlesson');
            }
        }
        if (strlen($data['instructions']) > 4000) { $errors['instructions'] = get_string('toolong', 'aienglishlesson'); }
        if (core_text::strlen(trim($data['subjectoverride'] ?? '')) > 100) {
            $errors['subjectoverride'] = get_string('maximumchars', '', 100);
        }
        return $errors;
    }
}
