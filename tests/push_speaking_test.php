<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_extsync;

use core_external\external_api;

/**
 * Speaking task push tests.
 *
 * @package    local_extsync
 * @copyright  2026 Arigun Jamsran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_extsync\external::push_speaking
 */
final class push_speaking_test extends \advanced_testcase {
    /**
     * A new task makes an audio-only assignment in a new section, and a second push updates it.
     */
    public function test_creates_audio_assignment_then_updates_it(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        $first = external_api::clean_returnvalue(external::push_speaking_returns(),
            external::push_speaking($course->id, 0, 'Unit 3', 0, 'Speaking task', 'Describe your town.', 50));
        $this->assertTrue($first['created']);
        $this->assertSame('Unit 3', $DB->get_field('course_sections', 'name', ['id' => $first['sectionid']]));

        $assign = $DB->get_record('assign', ['id' => $first['assignid']], '*', MUST_EXIST);
        $this->assertEquals(50, $assign->grade);
        $config = $DB->get_records_menu('assign_plugin_config',
            ['assignment' => $assign->id, 'subtype' => 'assignsubmission', 'plugin' => 'file'], '', 'name, value');
        $this->assertSame('1', $config['enabled']);
        $this->assertSame('audio', $config['filetypeslist']);
        $this->assertSame('1', $config['maxfilesubmissions']);

        $second = external_api::clean_returnvalue(external::push_speaking_returns(),
            external::push_speaking($course->id, $first['sectionid'], '', $first['assigncmid'], 'Speaking task 2', 'New task', 50));
        $this->assertFalse($second['created']);
        $this->assertSame($first['assigncmid'], $second['assigncmid']);
        $this->assertSame('Speaking task 2', $DB->get_field('assign', 'name', ['id' => $first['assignid']]));
    }
}
