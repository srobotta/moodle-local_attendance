# Changelog moodle-local_attendance

## 5.3-r3
- Do not change settings of existing courses when adding quizzes for attendance tracking.
- Fix several issues reported by MDLShield.
- Extend the risk bit mask to outline the possibilities of changes that an import may have.
- No double encoding of strings when UTF-8 is already in use.
- Fix permission check when testing that a module can be created.
- Improved handling of input values when a badge is created.

## 5.3-r2

- Several improvements to capabilities check.
- New capability `local/attendance:import` that better reflects the plugins functionality.

## 5.3-r1

- Add support for Moodle 5.3, add CI for this version.
- Fix issue when file was uploaded with special chars that are in Windows or ISO
encoding but not UTF-8.
- Skip empty lines that only contain the CSV delimiter (happens on some Excel exports)

## 5.2-r4

- Add new course column `selfenrolment` that allows to enable or disable the
self enrolment in the attendance course. With meta enrolment set and the self
enrolment enabled by default, with this setting, the self enrolment can be prevended
in the attendance course.

## 5.2-r3

- New parameters `aftermodule` and `beforemodule` for creating an activity
at a certain position in the course.
- Fix the handling of data so that page and url activity can be imported
without errors.
- Font Awesome True Type Font file is on a different location in 5.3.
- Update Moodle CI with latest required DB versions (mainly for upcoming 5.3).
- Because of MDL-75067 behat tests with two file uploads work now in core, so
the special testcase with the workaround has been removed in this plugin.

## 5.2-r2

- Implemented changes that were required during the review process.

## 5.2-r1

First official release after being more or less feature and test complete
of the basic use case creating attendance courses via CSV upload.