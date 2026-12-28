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

namespace local_attendance\mod;

/**
 * Test fixture class that intentionally does NOT implement modcreate_interface.
 *
 * It lives in the \local_attendance\mod namespace so that the module value
 * "local_attendance_noninterface" resolves to this class name in
 * \local_attendance\import_handler::create_module(). Because the file is not
 * placed under classes/mod/, it is not discoverable by the autoloader and must
 * be required explicitly from the test before use.
 *
 * @package     local_attendance
 * @copyright   2026 Stephan Robotta <stephan.robotta@bfh.ch>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class noninterface {
}
