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

namespace block_ai_chat\form;

use block_ai_chat\local\code_execution\config as code_execution_config;

/**
 * Tests for the chat options form.
 *
 * @package    block_ai_chat
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(options_form::class)]
final class options_form_test extends \advanced_testcase {
    /**
     * Tests that the code execution option of the chat instance is stored and returned as state update.
     */
    public function test_process_dynamic_submission_code_execution(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablecodeexecution', 1, 'block_ai_chat');
        $course = $this->getDataGenerator()->create_course();
        $block = $this->getDataGenerator()->create_block(
            'ai_chat',
            ['parentcontextid' => \core\context\course::instance($course->id)->id]
        );
        $context = \core\context\block::instance($block->id);
        $conditions = ['contextid' => $context->id, 'name' => code_execution_config::OPTION_NAME];

        foreach (['0' => false, '1' => true] as $value => $expected) {
            $submitdata = options_form::mock_ajax_submit([
                'contextid' => $context->id,
                'component' => 'block_ai_chat',
                'historycontextmax' => 5,
                code_execution_config::OPTION_NAME => $value,
            ]);
            $form = new options_form(null, null, 'post', '', null, true, $submitdata, true);
            $form->set_data_for_dynamic_submission();
            $this->assertTrue($form->is_validated());
            $updates = $form->process_dynamic_submission();

            $this->assertSame((string) $value, $DB->get_field('block_ai_chat_options', 'value', $conditions));
            $this->assertSame($expected, $updates[0]['fields']['codeExecutionEnabled']);
        }
        $this->assertSame(1, $DB->count_records('block_ai_chat_options', $conditions));
    }
}
