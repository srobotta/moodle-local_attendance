<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_attendance;

use local_attendance\utils\utils;

/**
 * Interface for creating modules in a course. If you need to crreate specific modules,
 * that are notsupported by this plugin, you may implement this interface in your own class.
 * See README.md for more information.
 *
 * @package     local_attendance
 * @copyright   2025 Stephan Robotta <stephan.robotta@bfh.ch>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class modcreate implements modcreate_interface {
    /**
     * The course where the module will be created.
     * @var \stdClass
     */
    protected \stdClass $course;

    /**
     * The current csv row as an associative array.
     * @var array|null
     */
    protected ?array $row = null;

    /**
     * The module info object after creation.
     * @var \stdClass
     */
    protected \stdClass $moduleinfo;

    /**
     * Flag whether the course where the module is created new in this import
     * or an existing course is used.
     * @var bool
     */
    protected bool $isnewcourse = false;

    /**
     * Use an existing course where the activity will be created.
     * Also, you may change course settings here.
     * @param \stdClass $course
     * @return modcreate_interface
     */
    public function use_course(\stdClass $course): modcreate_interface {
        global $COURSE;
        $this->course = $course;
        // At least completion needs this to be set to the current course where activities are created in.
        $COURSE = $course;
        return $this;
    }

    /**
     * Set the current CSV row data.
     * @param array $row
     * @return modcreate_interface
     */
    public function set_row(array $row): modcreate_interface {
        $this->row = $row;
        return $this;
    }

    /**
     * Create a new activity in the course.
     * The parameter contains the associative array from the import file.
     * @param array $data
     * @return modcreate_interface
     */
    public function create(array $data): modcreate_interface {
        global $CFG, $COURSE, $PAGE;

        // Which module to add? Any inherited class must change the module content to have no underscore so
        // that a base module can be created, before doing any specific actions.
        $modname = clean_param($data['module'], PARAM_PLUGIN);
        unset($data['module']);
        // Include the course lib to have the course related functions available.
        require_once($CFG->dirroot . '/course/modlib.php');
        // At which section and position do we have to insert the new module.
        [$sectionnum, $beforemodule] = $this->get_insert_position($data);
        // Prepare the data for the new module.
        [$mod, $context, $cw, $cm, $modinfodata] = prepare_new_moduleinfo_data($this->course, $modname, $sectionnum);
        $modinfodata->add = $modname;
        $modinfodata->modulename = $modname;
        if (!empty($beforemodule)) {
            $modinfodata->beforemod = $beforemodule;
        }
        // Prepare the form in order to get default values for the module, also validation can be done here.
        $modmoodleform = "$CFG->dirroot/mod/{$modname}/mod_form.php";
        if (file_exists($modmoodleform)) {
            require_once($modmoodleform);
        } else {
            throw new \moodle_exception('noformdesc');
        }
        // Load the module form with the data that can be set and apply defaults.
        $mformclassname = "\\mod_{$modname}_mod_form";
        // Building a module edit form initialises the theme and output the first time it happens.
        // When that occurs, moodle_page::initialise_theme_and_output() resets the global $COURSE to
        // the site course (because no page course was set in this non-web context). The form's
        // standard_coursemodule_elements() reads the global $COURSE to look up the section, so it
        // would then operate on the wrong (site) course and fail to find the section. Trigger the
        // theme initialisation up front and restore our course afterwards, so the form is built with
        // the correct global $COURSE.
        if ($PAGE->get_where_theme_was_initialised() === null) {
            $PAGE->initialise_theme_and_output();
            $COURSE = $this->course;
        }
        // Build the form once to read its defaults and merge in the import data.
        $mform = new $mformclassname($modinfodata, $cw->section, $cm, $this->course);
        $mform->set_data($modinfodata);
        $formdata = utils::merge_data($mform, $data);
        // Setup some required fields that are not in the form.
        $formdata->modulename = $modname;
        $formdata->visible = 1;
        $formdata->instance = 0;
        // Thow an error if there is no module name given.
        if (empty($formdata->name)) {
            throw new \moodle_exception('ex_modnamemempty', 'local_attendance');
        }
        // The availability hidden field is populated by JavaScript in a real browser submission
        // and therefore has no value in this non-web import context. Normalise it to an empty
        // string ("no availability restriction") so that add_moduleinfo() does not choke on a
        // null value.
        if (property_exists($formdata, 'availabilityconditionsjson') && empty($formdata->availabilityconditionsjson)) {
            $formdata->availabilityconditionsjson = '';
        }
        // Validate all given values based on the form definition. We run only the per-element
        // rules registered with addRule(). For mod forms the meaningful field validation
        // (name/externalurl required, maxlength, ...) lives in those rules.
        //
        // The rules read their values from the submitted data, so simulate a form submission
        // with mock_submit() and rebuild the form. mock_submit() overwrites the $_POST and
        // $_FILES superglobals, which outside of phpunit may hold data from the real request,
        // so keep a copy and restore it once validation is done.
        $origpost = $_POST;
        $origfiles = $_FILES;
        try {
            $mformclassname::mock_submit((array)$formdata);
            $mform = new $mformclassname($modinfodata, $cw->section, $cm, $this->course);
            $mform->set_data($modinfodata);
            $htmlform = $this->get_quickform($mform);
            // Only the per-element rules (addRule) must run here. Form-level rules added via
            // addFormRule() assume a genuine browser submission and would choke on the flattened
            // import data, so drop them for the duration of the validation call.
            $formrules = $htmlform->_formRules;
            $htmlform->_formRules = [];
            try {
                $htmlform->validate();
            } finally {
                $htmlform->_formRules = $formrules;
            }
            $errors = $htmlform->_errors;
        } finally {
            $_POST = $origpost;
            $_FILES = $origfiles;
        }
        if (!empty($errors)) {
            $first = array_key_first($errors);
            $value = $formdata->{$first} ?? '';
            if (is_array($value)) {
                // Editor and other compound fields carry their value under the 'text' key.
                $value = $value['text'] ?? reset($value);
            }
            throw new \moodle_exception(
                'ex_invalidvalue',
                'local_attendance',
                '',
                ['value' => $value, 'column' => $first]
            );
        }
        can_add_moduleinfo($this->course, $modname, $sectionnum);
        $this->moduleinfo = add_moduleinfo($formdata, $this->course, $mform);
        return $this;
    }

    /**
     * Get the underlying MoodleQuickForm instance that is wrapped by a moodleform. The
     * property is protected, so it is read via reflection (same approach as
     * \local_attendance\utils\generic_form).
     * @param \moodleform $mform
     * @return \MoodleQuickForm
     */
    protected function get_quickform(\moodleform $mform): \MoodleQuickForm {
        $property = (new \ReflectionClass($mform))->getProperty('_form');
        return $property->getValue($mform);
    }

    /**
     * Get information from the csv where to insert the new module. It can be positioned
     * by a sectionid, sectionnum (natural accending section number in course) or by
     * a module (identified by cmid or url).
     * The returned array contains [section position, optional course module object]
     * @param array $data
     * @return array
     * @throws \moodle_exception
     */
    public function get_insert_position(array &$data): array {
        // At which section in the course to add the module? Default is 0 (General).
        // In the csv we start counting sections at 1, so we need to subtract 1.
        $sectionnum = 0;
        $sectionpos = null;
        if (\array_key_exists('sectionid', $data)) {
            $sectionnum = get_fast_modinfo($this->course)
                ->get_section_info_by_id($data['sectionid'], MUST_EXIST)
                ->sectionnum;
            unset($data['sectionid']);
        } else if (\array_key_exists('section', $data)) {
            $sectionnum = (int)$data['section'];
            if ($sectionnum < 0) {
                // Just in case someone puts section 0 in the csv or the field is empty.
                $sectionnum = 0;
            }
            unset($data['section']);
        } else if (\array_key_exists('beforemodule', $data) || \array_key_exists('aftermodule', $data)) {
            $urlorcmid = \array_key_exists('aftermodule', $data) ? $data['aftermodule'] : $data['beforemodule'];
            $info = utils::get_section_info($urlorcmid);
            if (!$info || $info->course != $this->course->id) {
                throw new \moodle_exception('ex_invalidcm', 'local_attendance');
            }
            $sectionnum = $info->section;
            $sectionpos = $info->position;
            if (\array_key_exists('aftermodule', $data)) {
                unset($data['aftermodule']);
                $sectionpos += 1;
            } else {
                unset($data['beforemodule']);
            }
        }
        if (\array_key_exists('section_pos', $data)) {
            $sectionpos = $data['section_pos'];
            unset($data['section_pos']);
        }
        // In the CSV section_pos was set directly or derived from beforemodule or aftermodule.
        if ($sectionpos !== null) {
            // Section position is accepted to define a position within a section.
            $modules = \course_modinfo::get_array_of_activities($this->course);
            $poscounter = 0;
            foreach ($modules as $mod) {
                if ($mod->section == $sectionnum) {
                    $poscounter++;
                    if ($poscounter >= $sectionpos) {
                        $beforemodule = $mod->cm;
                        break;
                    }
                }
            }
        }
        return [$sectionnum, $beforemodule ?? null];
    }

    /**
     * Get the text from a specific key in the current row, and determine if it is plain or HTML format.
     * @param string $key
     * @param string $default
     * @return array with 'text' and 'format' keys
     */
    public function get_text_and_format(string $key, string $default = ''): array {
        $value = $this->row[$key] ?? $default;
        return utils::get_text_and_format($value);
    }

    /**
     * Get the URL to the created module.
     * @return string
     */
    public function get_url(): string {
        return (new \moodle_url('/mod/' . $this->get_entity_name() . '/view.php', ['id' => $this->get_cm_id()]))->out();
    }

    /**
     * Get the display name of the created module.
     */
    public function get_name(): string {
        return $this->moduleinfo->name;
    }

    /**
     * Get the instance ID of the created module.
     */
    public function get_cm_id(): int {
        return (int)$this->moduleinfo->coursemodule;
    }

    /**
     * Get the instance ID of the created module.
     * @return int
     */
    public function get_id(): int {
        return (int)$this->moduleinfo->instance;
    }

    /**
     * Get the technical module name of the created module.
     * @return string
     */
    public function get_entity_name(): string {
        return $this->moduleinfo->modulename;
    }

    /**
     * Get additional info about the created module for the log.
     * The returned string should be something like a JSON object or key=value pairs.
     * @return string
     */
    public function get_additional_data(): string {
        return ''; // No additional data by default.
    }

    /**
     * Set the flag whether the course is created during the import.
     * @param bool $flag
     * @return modcreate_interface
     */
    public function set_is_new_course(bool $flag): modcreate_interface {
        $this->isnewcourse = $flag;
        return $this;
    }

    /**
     * Get the flag whether the module is created in a new or existing course
     * during this import.
     * @return bool
     */
    public function get_is_new_course(): bool {
        return $this->isnewcourse;
    }
}
