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

namespace block_ai_chat\local\code_execution;

/**
 * Tests for the availability and configuration of the code execution.
 *
 * @package    block_ai_chat
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(config::class)]
final class config_test extends \advanced_testcase {
    /**
     * Tests the site setting, the option of the chat instance and the capability.
     */
    public function test_is_available_and_enabled(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $context = \core\context\course::instance($course->id);
        $codeexecution = new config($context);
        $this->setUser($user);

        $this->assertFalse($codeexecution->is_available());
        $this->assertFalse($codeexecution->is_enabled());

        // Without a stored option of the chat instance code execution is available.
        set_config('enablecodeexecution', 1, 'block_ai_chat');
        $this->assertTrue($codeexecution->is_available());
        $this->assertTrue($codeexecution->is_enabled());

        $optionid = $DB->insert_record(
            'block_ai_chat_options',
            ['contextid' => $context->id, 'name' => config::OPTION_NAME, 'value' => '0']
        );
        $this->assertFalse($codeexecution->is_available());
        $this->assertFalse($codeexecution->is_enabled());
        // The option only affects its own chat instance.
        $othercontext = \core\context\course::instance($this->getDataGenerator()->create_course()->id);
        $this->assertTrue((new config($othercontext))->is_available());

        $DB->set_field('block_ai_chat_options', 'value', '1', ['id' => $optionid]);
        $this->assertTrue($codeexecution->is_enabled());

        $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $userrole = $DB->get_field('role', 'id', ['shortname' => 'user']);
        assign_capability('block/ai_chat:executecode', CAP_PROHIBIT, $studentrole, $context->id);
        assign_capability('block/ai_chat:executecode', CAP_PROHIBIT, $userrole, $context->id);
        $this->assertTrue($codeexecution->is_available());
        $this->assertFalse($codeexecution->is_enabled());
    }

    /**
     * Tests that the configured prompt is used and the default prompt is the fallback.
     */
    public function test_get_prompt(): void {
        $this->resetAfterTest();
        $codeexecution = new config(\core\context\system::instance());

        $this->assertSame(config::get_default_prompt(), $codeexecution->get_prompt());
        $this->assertStringContainsString('"' . config::LANGUAGE . '"', config::get_default_prompt());

        set_config('codeexecutionprompt', 'Custom prompt', 'block_ai_chat');
        $this->assertSame('Custom prompt', $codeexecution->get_prompt());
    }
}
