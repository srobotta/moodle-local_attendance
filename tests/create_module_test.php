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

/**
 * Unit tests for the class instantiation logic in
 * \local_attendance\import_handler::create_module().
 *
 * These tests focus on how the handler turns the $data['module'] value into the
 * module creation class: the plain base class for a simple module name, the
 * namespaced \<plugin>\mod\<name> class for an underscored module name, and the
 * exceptions thrown when that resolved class does not exist or does not
 * implement modcreate_interface.
 *
 * @package    local_attendance
 * @copyright  2026 Stephan Robotta <stephan.robotta@bfh.ch>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class create_module_test extends \advanced_testcase {
    /**
     * The course where the modules are created in.
     * @var \stdClass
     */
    protected \stdClass $course;

    /**
     * Set up a course and an admin user for every test.
     */
    protected function setUp(): void {
        global $PAGE;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course([
            'shortname' => 'at-course',
            'fullname' => 'Test At Course',
            'summary' => 'DESC',
            'summaryformat' => FORMAT_MOODLE,
            'initsections' => 1,
        ], [
            'createsections' => true,
        ]);
        $PAGE->set_course($this->course);
    }

    /**
     * Build an import_handler that already has the test course loaded, so that
     * create_module() can be called directly.
     *
     * @return import_handler
     */
    protected function get_handler(): import_handler {
        $handler = new import_handler();
        $handler->use_course(['source_course_id' => $this->course->id]);
        return $handler;
    }

    /**
     * A module value without an underscore must be created with the plain
     * \local_attendance\modcreate base class.
     *
     * @covers \local_attendance\import_handler::create_module
     */
    public function test_create_module_uses_base_class_without_underscore(): void {
        $handler = $this->get_handler();
        $log = $handler->create_module([
            'module' => 'url',
            'name' => 'Link to example',
            'externalurl' => 'https://example.com',
        ]);

        // The base class is used and not any \local_attendance\mod specialisation.
        $this->assertInstanceOf(modcreate::class, $log);
        $this->assertNotInstanceOf(mod\quiz::class, $log);
        // And it actually created a url activity.
        $this->assertEquals('url', $log->get_entity_name());
        $this->assertEquals('Link to example', $log->get_name());
    }

    /**
     * An underscored module value must be resolved to the matching
     * \<first>_<second>\mod\<rest> class and that class instantiated.
     *
     * "local_attendance_quiz" resolves to \local_attendance\mod\quiz.
     *
     * @covers \local_attendance\import_handler::create_module
     */
    public function test_create_module_resolves_namespaced_class(): void {
        $handler = $this->get_handler();
        $course = $handler->create_course([
            'name' => 'New course for quiz',
            'source_course_short' => 'at-course',
            'enablecompletion' => 0,
            'format' => 'weeks',
        ]);
        $quiz = $handler->create_module([
            'module' => 'local_attendance_quiz',
            'name' => 'Day 1 Attendance',
            'timeopen' => '2026-01-06 10:30:00',
            'timeclose' => '2026-01-06 10:40:00',
        ]);

        // The specialised quiz class was instantiated, not the base class directly.
        $this->assertInstanceOf(mod\quiz::class, $quiz);
        $this->assertEquals('quiz', $quiz->get_entity_name());
        $this->assertEquals('Day 1 Attendance', $quiz->get_name());
        // The created course was modified to handle the attendance quiz correctly.
        $this->assertEquals('1', $course->enablecompletion);
        $this->assertEquals('topics', $course->format);
    }

    /**
     * Trigger exception when the source course has completion not enabled.
     *
     * @covers \local_attendance\mod\quiz
     */
    public function test_create_module_quiz_ex_nottoppics(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course([
            'shortname' => 'foo',
            'fullname' => 'Test Foo Course',
            'initsections' => 1,
            'format' => 'weeks',
        ]);
        $PAGE->set_course($course);

        $handler = new import_handler();
        $handler->use_course(['source_course_id' => $course->id]);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(
            get_string('ex_coursenottopics', 'local_attendance', $course->id)
        );
        $handler->create_module([
            'module' => 'local_attendance_quiz',
            'name' => 'Day 1 Attendance',
            'timeopen' => '2026-01-06 10:30:00',
            'timeclose' => '2026-01-06 10:40:00',
        ]);
    }

    /**
     * Trigger exception when the source course has completion not enabled.
     *
     * @covers \local_attendance\mod\quiz
     */
    public function test_create_module_quiz_ex_nocompletion(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course([
            'shortname' => 'foo',
            'fullname' => 'Test Foo Course',
            'initsections' => 1,
            'enablecompletion' => 0,
        ]);
        $PAGE->set_course($course);

        $handler = new import_handler();
        $handler->use_course(['source_course_id' => $course->id]);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(
            get_string('ex_coursenocompletion', 'local_attendance', $course->id)
        );
        $handler->create_module([
            'module' => 'local_attendance_quiz',
            'name' => 'Day 1 Attendance',
            'timeopen' => '2026-01-06 10:30:00',
            'timeclose' => '2026-01-06 10:40:00',
        ]);
    }

    /**
     * An underscored module value that resolves to a non-existing class must
     * throw ex_invalidmoduleclass naming the class that could not be found.
     *
     * @covers \local_attendance\import_handler::create_module
     */
    public function test_create_module_unknown_class_throws(): void {
        $handler = $this->get_handler();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(
            get_string('ex_invalidmoduleclass', 'local_attendance', 'local_attendance\\mod\\doesnotexist')
        );
        $handler->create_module([
            'module' => 'local_attendance_doesnotexist',
            'name' => 'Does not matter',
        ]);
    }

    /**
     * An underscored module value that resolves to an existing class which does
     * not implement modcreate_interface must throw ex_invalidimplements.
     *
     * The fixture class \local_attendance\mod\noninterface is required explicitly
     * because it is not discoverable by the autoloader.
     *
     * @covers \local_attendance\import_handler::create_module
     */
    public function test_create_module_class_not_implementing_interface_throws(): void {
        require_once(__DIR__ . '/fixtures/mod_noninterface.php');
        $handler = $this->get_handler();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(
            get_string('ex_invalidimplements', 'local_attendance', 'local_attendance\\mod\\noninterface')
        );
        $handler->create_module([
            'module' => 'local_attendance_noninterface',
            'name' => 'Does not matter',
        ]);
    }
}
