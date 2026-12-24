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

use local_attendance\form\cli as form_cli;

/**
 * Unit tests for importing complete CSV fixtures through the local_attendance\csv_import class.
 *
 * @package    local_attendance
 * @copyright  2026 Stephan Robotta <stephan.robotta@bfh.ch>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class importcsv_test extends \advanced_testcase {
    /**
     * Set up the test environment.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        // Completion is needed for the completion criteria and the course completion badge.
        set_config('enablecompletion', 1);
    }

    /**
     * Helper that runs the import of a fixture file through the csv_import class
     * using the CLI form implementation.
     *
     * @param string $fixture The fixture file name located in the tests/fixtures directory.
     * @param string $delimiter The CSV delimiter used in the fixture.
     * @return csv_import The csv_import instance after the import has run.
     */
    protected function import_fixture(string $fixture, string $delimiter = csv_import::DELIMITER_SEMICOLON): csv_import {
        global $CFG;
        $csvfile = $CFG->dirroot . '/local/attendance/tests/fixtures/' . $fixture;
        $form = new form_cli($csvfile, [], null, $delimiter);
        $handler = new import_handler((object)[
            'suffix' => $form->get_course_suffix(),
            'files' => $form->get_content_files(),
        ]);
        $import = new csv_import($handler, $form);
        $import->import_csv_file();
        return $import;
    }

    /**
     * Test importing the ISO-8859-1 encoded course_attendance_iso_enc.csv fixture.
     *
     * The fixture creates a new course based on an existing source course (referenced
     * by its shortname), adds a course completion badge and four attendance quiz
     * modules. It also exercises the encoding conversion as the file is stored in
     * ISO-8859-1 and contains German umlauts.
     *
     * @covers \local_attendance\csv_import::import_csv_file()
     */
    public function test_import_course_attendance_iso_enc(): void {
        global $DB;

        // The fixture references the source course by its shortname "testcourse".
        $sourcecourse = $this->getDataGenerator()->create_course([
            'shortname' => 'testcourse',
            'fullname' => 'Grundlagen Recht',
            'enablecompletion' => 1,
            'initsections' => 1,
        ], [
            'createsections' => true,
        ]);

        $import = $this->import_fixture('course_attendance_iso_enc.csv');

        // The import should have completed without any error.
        $this->assertFalse($import->has_error(), implode("\n", $import->get_log(true)));

        // A new course derived from the source course should have been created.
        $newcourse = $DB->get_record_select(
            'course',
            $DB->sql_like('shortname', '?'),
            ['testcourse-%'],
            '*',
            MUST_EXIST
        );
        $this->assertNotEquals($sourcecourse->id, $newcourse->id);
        $this->assertStringStartsWith('Grundlagen Recht', $newcourse->fullname);

        // The first section should have been named (umlaut decoded from ISO-8859-1 to UTF-8).
        $sections = get_fast_modinfo($newcourse)->get_section_info_all();
        $this->assertEquals('Termine für Anwesenheit', $sections[0]->name);

        // Two course completion criteria (date and grade) should have been added.
        $completion = new \completion_info($newcourse);
        $this->assertCount(2, $completion->get_criteria());

        // The four attendance quiz modules should have been created in the new course.
        $quizzes = $DB->get_records('quiz', ['course' => $newcourse->id], 'timeopen ASC');
        $this->assertCount(4, $quizzes);
        foreach ($quizzes as $quiz) {
            $this->assertStringStartsWith('Anwesenheitsnachweis', $quiz->name);
            // The passwordrule "de" produces a non empty password.
            $this->assertNotEmpty($quiz->password);
        }

        // The course completion badge should have been created in the new course.
        $badges = $DB->get_records('badge', ['courseid' => $newcourse->id]);
        $this->assertCount(1, $badges);
        $badge = reset($badges);
        $this->assertEquals('Anwesenheitsbestätigung', $badge->name);

        // A URL module linking to the new course should have been added to the source course.
        $urlmodule = $DB->get_record('url', ['course' => $sourcecourse->id]);
        $this->assertNotFalse($urlmodule);
        $this->assertStringContainsString((string)$newcourse->id, $urlmodule->externalurl);
    }
}
