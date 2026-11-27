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
 * Tests of opening a quiz to listed students only.
 *
 * @package    local_extsync
 * @copyright  2026 Arigun Jamsran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_extsync\external::restrict_quiz
 */
final class restrict_quiz_test extends \advanced_testcase {
    /** @var \stdClass course */
    private $course;

    /** @var \stdClass quiz created by a teacher */
    private $quiz;

    /**
     * Course with a teacher's quiz and a teacher acting as the web service account.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
    }

    /**
     * Call the function the way the web service layer does.
     *
     * @param \stdClass[] $users students
     * @return array
     */
    private function restrict(array $users): array {
        $rows = array_values(array_map(fn($u) => ['idnumber' => $u->idnumber, 'username' => '', 'email' => ''], $users));
        $result = external::restrict_quiz($this->course->id, $this->quiz->cmid, 'Round 2', $rows, count($rows));
        return external_api::clean_returnvalue(external::restrict_quiz_returns(), $result);
    }

    /**
     * The quiz's access tree.
     *
     * @return \stdClass
     */
    private function tree(): \stdClass {
        global $DB;
        return json_decode($DB->get_field('course_modules', 'availability', ['id' => $this->quiz->cmid]));
    }

    public function test_enrols_groups_and_restricts(): void {
        $in = $this->getDataGenerator()->create_user(['idnumber' => 'A1']);
        $out = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['idnumber' => 'B1']);

        $result = $this->restrict([$in]);

        $this->assertSame(1, $result['enrolled']);
        $this->assertTrue($result['restricted']);
        $this->assertTrue(is_enrolled(\context_course::instance($this->course->id), $in));
        $this->assertTrue(groups_is_member($result['groupid'], $in->id));
        $this->assertFalse(groups_is_member($result['groupid'], $out->id));
        $this->assertEquals([(object)['type' => 'group', 'id' => $result['groupid']]], $this->tree()->c);

        // The other student cannot reach the quiz, the listed one can.
        $cm = get_fast_modinfo($this->course, $out->id)->get_cm($this->quiz->cmid);
        $this->assertFalse($cm->uservisible);
        $cm = get_fast_modinfo($this->course, $in->id)->get_cm($this->quiz->cmid);
        $this->assertTrue($cm->uservisible);
    }

    public function test_second_call_replaces_members_and_keeps_one_condition(): void {
        $first = $this->getDataGenerator()->create_user(['idnumber' => 'A1']);
        $second = $this->getDataGenerator()->create_user(['idnumber' => 'A2']);
        $this->restrict([$first]);

        $result = $this->restrict([$second]);

        $this->assertFalse($result['restricted']);
        $this->assertFalse(groups_is_member($result['groupid'], $first->id));
        $this->assertTrue(groups_is_member($result['groupid'], $second->id));
        $this->assertCount(1, $this->tree()->c);
        // Leaving the group never unenrols.
        $this->assertTrue(is_enrolled(\context_course::instance($this->course->id), $first));
    }

    public function test_teacher_restrictions_are_kept(): void {
        global $DB;
        $own = '{"op":"|","show":true,"c":[{"type":"date","d":">=","t":1}]}';
        $DB->set_field('course_modules', 'availability', $own, ['id' => $this->quiz->cmid]);
        rebuild_course_cache($this->course->id, true);

        $result = $this->restrict([$this->getDataGenerator()->create_user(['idnumber' => 'A1'])]);

        $tree = $this->tree();
        $this->assertSame('&', $tree->op);
        $this->assertSame('|', $tree->c[0]->op);
        $this->assertEquals((object)['type' => 'group', 'id' => $result['groupid']], $tree->c[1]);
        $this->assertSame([true, false], $tree->showc);
    }

    public function test_empty_list_is_refused(): void {
        $this->expectException(\moodle_exception::class);
        external::restrict_quiz($this->course->id, $this->quiz->cmid, 'Round 2', [], 0);
    }
}
