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

namespace block_ai_chat;

use block_ai_chat\local\persona;

/**
 * Test class for the manager class of block_ai_chat.
 *
 * @package    block_ai_chat
 * @copyright  2024 ISB Bayern
 * @author     Andreas Wagner
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(manager::class, 'convert_log_entry_to_messages')]
final class manager_test extends \advanced_testcase {
    /**
     * Ensures edit_persona updates the record and sanitizes the returned payload.
     *
     * @covers \block_ai_chat\manager::edit_persona
     */
    public function test_edit_persona(): void {
        global $DB, $USER;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $block = $this->getDataGenerator()->create_block('ai_chat', ['parentcontextid' => $coursecontext->id]);
        $blockcontext = \context_block::instance($block->id);

        $manager = new manager($blockcontext->id, 'block_ai_chat');
        $generator = $this->getDataGenerator()->get_plugin_generator('block_ai_chat');

        $persona = $generator->create_persona([
            'userid' => $USER->id,
            'name' => 'Original Persona',
            'prompt' => 'Original prompt',
            'userinfo' => 'Original info',
            'type' => persona::TYPE_USER,
        ]);

        $data = (object) [
            'id' => $persona->id,
            'userid' => $USER->id,
            'name' => 'Updated Persona',
            'prompt' => '<script>alert("prompt")</script>Updated prompt',
            'userinfo' => '<script>alert("info")</script>Updated info',
            'type' => persona::TYPE_TEMPLATE,
        ];

        $response = $manager->edit_persona($data, $USER->id);

        $this->assertSame(200, $response['code']);
        $this->assertCount(1, $response['content']);

        $updateentry = $response['content'][0];
        $this->assertSame('personas', $updateentry['name']);
        $this->assertSame('update', $updateentry['action']);

        $returnedpersona = json_decode($updateentry['fields']);
        $this->assertSame($data->name, $returnedpersona->name);
        $this->assertSame($data->userid, $returnedpersona->userid);
        $this->assertSame(persona::TYPE_TEMPLATE, (int) $returnedpersona->type);
        // Persona prompt will not be cleaned when saving. It will only be sanitized on output.
        $this->assertEquals($data->prompt, $returnedpersona->prompt);
        $this->assertStringNotContainsString('<script>', $returnedpersona->userinfo);

        $dbpersona = $DB->get_record('block_ai_chat_personas', ['id' => $persona->id], '*', MUST_EXIST);
        $this->assertSame($data->name, $dbpersona->name);
        $this->assertSame($data->prompt, $dbpersona->prompt);
        $this->assertSame(html_to_text($data->userinfo), $dbpersona->userinfo);
        $this->assertSame(persona::TYPE_TEMPLATE, (int) $dbpersona->type);
    }

    /**
     * Ensures edit_persona enforces its access checks.
     *
     * @covers \block_ai_chat\manager::edit_persona
     */
    public function test_edit_persona_access_checks(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $block = $this->getDataGenerator()->create_block('ai_chat', ['parentcontextid' => $coursecontext->id]);
        $blockcontext = \context_block::instance($block->id);

        $manager = new manager($blockcontext->id, 'block_ai_chat');
        $generator = $this->getDataGenerator()->get_plugin_generator('block_ai_chat');

        $userwithoutcap = $this->getDataGenerator()->create_user();

        $templatepersona = $generator->create_persona([
            'userid' => get_admin()->id,
            'name' => 'Template Persona',
            'prompt' => 'Template prompt',
            'userinfo' => 'Template info',
            'type' => persona::TYPE_TEMPLATE,
        ]);

        $templateupdate = (object) [
            'id' => $templatepersona->id,
            'userid' => $templatepersona->userid,
            'name' => 'Updated Template',
            'prompt' => 'Updated prompt',
            'userinfo' => 'Updated info',
            'type' => persona::TYPE_TEMPLATE,
        ];

        try {
            $manager->edit_persona($templateupdate, $userwithoutcap->id);
            $this->fail('Capability check should block access without permission.');
        } catch (\Throwable $e) {
            $this->assertInstanceOf(\required_capability_exception::class, $e);
        }

        $userwithcap = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role(['shortname' => 'aichatmanager', 'name' => 'AI Chat Manager']);
        $this->getDataGenerator()->role_assign($roleid, $userwithcap->id, $blockcontext->id);
        assign_capability('block/ai_chat:managepersonatemplates', CAP_ALLOW, $roleid, $blockcontext->id);

        try {
            $manager->edit_persona($templateupdate, $userwithcap->id);
        } catch (\Throwable $e) {
            $this->fail('User with capability "block/ai_chat:managepersonatemplates" should be allowed: ' . $e->getMessage());
        }

        $userpersona = $generator->create_persona([
            'userid' => $userwithcap->id,
            'name' => 'Owned Persona',
            'prompt' => 'Owned prompt',
            'userinfo' => 'Owned info',
            'type' => persona::TYPE_USER,
        ]);

        $conversionrequest = (object) [
            'id' => $userpersona->id,
            'userid' => $userwithcap->id,
            'name' => 'Owned Persona Updated',
            'prompt' => 'Updated owned prompt',
            'userinfo' => 'Updated owned info',
            'type' => persona::TYPE_TEMPLATE,
        ];

        try {
            $manager->edit_persona($conversionrequest, $userwithcap->id);
        } catch (\Throwable $e) {
            $this->fail('Unexpected exception: ' . $e->getMessage());
        }

        // Test: User without capability cannot convert personal persona to template.
        // In theory already covered before, because it's basically just the same as
        // editing a template, but for it's a separate use case, so we test it explicitly.
        $personalpersona = $generator->create_persona([
            'userid' => $userwithoutcap->id,
            'name' => 'Personal Persona',
            'prompt' => 'Personal prompt',
            'userinfo' => 'Personal info',
            'type' => persona::TYPE_USER,
        ]);

        $illegalconversion = (object) [
            'id' => $personalpersona->id,
            'userid' => $userwithoutcap->id,
            'name' => 'Converted Persona',
            'prompt' => 'Converted prompt',
            'userinfo' => 'Converted info',
            'type' => persona::TYPE_TEMPLATE,
        ];

        $exceptionthrown = false;
        try {
            $manager->edit_persona($illegalconversion, $userwithoutcap->id);
        } catch (\Throwable $e) {
            $exceptionthrown = true;
            $this->assertInstanceOf(\required_capability_exception::class, $e);
        }
        $this->assertTrue($exceptionthrown, 'User without capability should not be able to convert personal persona to template');
    }

    /**
     * Ensures edit_persona keeps the stored owner and ignores a submitted foreign user id.
     *
     * @covers \block_ai_chat\manager::edit_persona
     */
    public function test_edit_persona_keeps_owner(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $block = $this->getDataGenerator()->create_block(
            'ai_chat',
            ['parentcontextid' => \context_course::instance($course->id)->id]
        );
        $manager = new manager(\context_block::instance($block->id)->id, 'block_ai_chat');
        $owner = $this->getDataGenerator()->create_user();
        $victim = $this->getDataGenerator()->create_user();
        $persona = $this->getDataGenerator()->get_plugin_generator('block_ai_chat')->create_persona([
            'userid' => $owner->id,
            'name' => 'Owned Persona',
            'prompt' => 'Owned prompt',
            'userinfo' => 'Owned info',
            'type' => persona::TYPE_USER,
        ]);
        $this->setUser($owner);

        // Violation: a foreign user id in the submitted data must not transfer the persona.
        $manager->edit_persona((object) [
            'id' => $persona->id,
            'userid' => $victim->id,
            'name' => 'Planted Persona',
            'prompt' => 'Planted prompt',
            'userinfo' => 'Planted info',
            'type' => persona::TYPE_USER,
        ], $owner->id);
        $this->assertEquals($owner->id, $DB->get_field('block_ai_chat_personas', 'userid', ['id' => $persona->id]));

        // Verification: the owner's regular edit is still saved.
        $manager->edit_persona((object) [
            'id' => $persona->id,
            'name' => 'Renamed Persona',
            'prompt' => 'Renamed prompt',
            'userinfo' => 'Renamed info',
            'type' => persona::TYPE_USER,
        ], $owner->id);
        $record = $DB->get_record('block_ai_chat_personas', ['id' => $persona->id], '*', MUST_EXIST);
        $this->assertSame('Renamed Persona', $record->name);
        $this->assertEquals($owner->id, $record->userid);
    }

    /**
     * Test for retrieving the correct personas.
     *
     * @covers \block_ai_chat\manager::get_personas
     * @covers \block_ai_chat\local\persona::get_all_personas
     */
    public function test_get_personas(): void {
        global $DB;
        $this->resetAfterTest();
        // Delete global personas that have been installed to get a clean database before test.
        $DB->delete_records('block_ai_chat_personas');

        $user1 = $this->getDataGenerator()->create_user();
        $this->setUser($user1);
        $user2 = $this->getDataGenerator()->create_user();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);

        $block = $this->getDataGenerator()->create_block('ai_chat', ['parentcontextid' => $context->id]);
        $blockcontext = \context_block::instance($block->id);

        $manager = new manager($blockcontext->id, 'block_ai_chat');
        $generator = $this->getDataGenerator()->get_plugin_generator('block_ai_chat');

        $generator->create_persona([
            'userid' => $user1->id,
            'name' => 'User Persona',
            'prompt' => '<script>alert("prompt")</script>',
            'userinfo' => '<script>alert("userinfo")</script>',
            'type' => persona::TYPE_USER,
        ]);

        $selectedpersona = $generator->create_persona([
            'userid' => $user2->id,
            'name' => 'Selected Persona',
            'prompt' => 'Selected prompt',
            'userinfo' => 'Selected info',
            'type' => persona::TYPE_USER,
        ]);

        $templatepersona = $generator->create_persona([
            'userid' => get_admin()->id,
            'name' => 'Global Template',
            'prompt' => '<b>Template prompt</b>',
            'userinfo' => '<b>Template userinfo</b>',
            'type' => persona::TYPE_TEMPLATE,
        ]);

        $manager->select_persona($selectedpersona->id);

        $personas = $manager->get_personas($user1->id);

        $this->assertCount(3, $personas);
        $personaids = array_column($personas, 'id');
        $this->assertContains($selectedpersona->id, array_map('intval', $personaids));
        $this->assertContains($templatepersona->id, array_map('intval', $personaids));
        foreach ($personas as $personaentry) {
            $this->assertStringNotContainsString('<script>', $personaentry->prompt);
            $this->assertStringNotContainsString('<script>', $personaentry->userinfo);
        }

        // Test if the selected persona is not contained if there is no selected persona.
        $manager->select_persona(0);
        $personaswithoutselection = $manager->get_personas($user1->id);

        $this->assertCount(2, $personaswithoutselection);
        $personaids = array_column($personaswithoutselection, 'id');
        $this->assertContains($templatepersona->id, array_map('intval', $personaids));
        foreach ($personaswithoutselection as $personaentry) {
            $this->assertStringNotContainsString('<script>', $personaentry->prompt);
            $this->assertStringNotContainsString('<script>', $personaentry->userinfo);
        }
    }

    /**
     * Test the require_manage_persona method.
     *
     * @covers \block_ai_chat\manager::require_manage_persona
     */
    public function test_require_manage_persona(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        // Create test users.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $admin = get_admin();

        // Create a course and context.
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);

        // Create block instance.
        $block = $this->getDataGenerator()->create_block('ai_chat', ['parentcontextid' => $context->id]);
        $blockcontext = \context_block::instance($block->id);

        $manager = new manager($blockcontext->id, 'block_ai_chat');
        $generator = $this->getDataGenerator()->get_plugin_generator('block_ai_chat');

        // Test 1: Non-existent persona - should not throw exception.
        try {
            $manager->require_manage_persona(99999, $user1->id);
        } catch (\moodle_exception $e) {
            $this->fail('Non-existent persona should not throw exception: ' . $e->getMessage());
        }

        // Test 2: Admin can manage any user persona.
        $this->setUser($admin);
        $userpersona = $generator->create_persona([
            'userid' => $user1->id,
            'name' => 'Test User Persona',
            'type' => \block_ai_chat\local\persona::TYPE_USER,
        ]);
        try {
            $manager->require_manage_persona($userpersona->id, $admin->id);
        } catch (\moodle_exception $e) {
            $this->fail('Admin should be able to manage any user persona: ' . $e->getMessage());
        }

        // Test 3: User with capability can manage template personas.
        $templatepersona = $generator->create_persona([
            'userid' => $admin->id,
            'name' => 'Template Persona',
            'type' => \block_ai_chat\local\persona::TYPE_TEMPLATE,
        ]);
        $this->setUser($user1);

        // Give user the capability to manage template personas.
        $role = $DB->get_record('role', ['shortname' => 'editingteacher']);
        $this->getDataGenerator()->role_assign($role->id, $user1->id, $blockcontext->id);
        assign_capability('block/ai_chat:managepersonatemplates', CAP_ALLOW, $role->id, $blockcontext->id);

        try {
            $manager->require_manage_persona($templatepersona->id, $user1->id);
        } catch (\moodle_exception $e) {
            $this->fail('User with capability should be able to manage template personas: ' . $e->getMessage());
        }

        // Test 4: Owner can manage their own persona.
        $this->setUser($user1);
        $ownpersona = $generator->create_persona([
            'userid' => $user1->id,
            'name' => 'Own Persona',
            'type' => \block_ai_chat\local\persona::TYPE_USER,
        ]);
        try {
            $manager->require_manage_persona($ownpersona->id, $user1->id);
        } catch (\moodle_exception $e) {
            $this->fail('Owner should be able to manage their own persona: ' . $e->getMessage());
        }

        // Test 5: User without capability cannot manage template personas.
        $this->setUser($user2);
        $exceptionthrown = false;
        try {
            $manager->require_manage_persona($templatepersona->id, $user2->id);
        } catch (\moodle_exception $e) {
            $exceptionthrown = true;
            $this->assertStringContainsString('nopermissions', $e->errorcode);
        }
        $this->assertTrue($exceptionthrown, 'User without capability should not be able to manage template personas');

        // Test 6: User cannot manage another user's persona.
        $this->setUser($user2);
        $exceptionthrown = false;
        try {
            $manager->require_manage_persona($ownpersona->id, $user2->id);
        } catch (\moodle_exception $e) {
            $exceptionthrown = true;
            $this->assertStringContainsString(get_string('error_managepersonanotallowed', 'block_ai_chat'), $e->getMessage());
        }
        $this->assertTrue($exceptionthrown, 'User should not be able to manage another user\'s persona');
    }

    /**
     * Test the require_manage_persona method.
     *
     * @covers \block_ai_chat\manager::require_manage_persona
     */
    public function test_require_view_persona(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $admin = get_admin();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);

        $block = $this->getDataGenerator()->create_block('ai_chat', ['parentcontextid' => $context->id]);
        $blockcontext = \context_block::instance($block->id);

        $manager = new manager($blockcontext->id, 'block_ai_chat');
        $generator = $this->getDataGenerator()->get_plugin_generator('block_ai_chat');

        // Test 1: Non-existent persona - should not throw exception.
        try {
            $manager->require_view_persona(99999, $user1->id);
        } catch (\moodle_exception $e) {
            $this->fail('Non-existent persona should not throw exception: ' . $e->getMessage());
        }

        // Test 2: Admin can view any persona.
        $this->setUser($admin);
        $userpersona = $generator->create_persona([
            'userid' => $user1->id,
            'name' => 'Test User Persona',
            'type' => \block_ai_chat\local\persona::TYPE_USER,
        ]);
        try {
            $manager->require_view_persona($userpersona->id, $admin->id);
        } catch (\moodle_exception $e) {
            $this->fail('Admin should be able to view any persona: ' . $e->getMessage());
        }

        // Test 3: Template personas can be viewed by everyone.
        $templatepersona = $generator->create_persona([
            'userid' => $admin->id,
            'name' => 'Template Persona',
            'type' => \block_ai_chat\local\persona::TYPE_TEMPLATE,
        ]);
        $this->setUser($user1);
        try {
            $manager->require_view_persona($templatepersona->id, $user1->id);
        } catch (\moodle_exception $e) {
            $this->fail('Template persona should be viewable by any user: ' . $e->getMessage());
        }

        // Test 4: Owner can view their own persona.
        $this->setUser($user1);
        try {
            $manager->require_view_persona($userpersona->id, $user1->id);
        } catch (\moodle_exception $e) {
            $this->fail('Owner should be able to view their own persona: ' . $e->getMessage());
        }

        // Test 5: Selected persona in current context can be viewed.
        $otherpersona = $generator->create_persona([
            'userid' => $user2->id,
            'name' => 'Other User Persona',
            'type' => \block_ai_chat\local\persona::TYPE_USER,
        ]);
        $DB->insert_record('block_ai_chat_personas_selected', [
            'contextid' => $blockcontext->id,
            'personasid' => $otherpersona->id,
        ]);
        $this->setUser($user1);
        try {
            $manager->require_view_persona($otherpersona->id, $user1->id);
        } catch (\moodle_exception $e) {
            $this->fail('Selected persona in current context should be viewable: ' . $e->getMessage());
        }

        // Test 6: User cannot view another user's unselected persona.
        $this->setUser($user1);
        $restrictedpersona = $generator->create_persona([
            'userid' => $user2->id,
            'name' => 'Restricted Persona',
            'type' => \block_ai_chat\local\persona::TYPE_USER,
        ]);

        $exceptionthrown = false;
        try {
            $manager->require_view_persona($restrictedpersona->id, $user1->id);
        } catch (\moodle_exception $e) {
            $exceptionthrown = true;
            $this->assertStringContainsString(get_string('error_viewpersonanotallowed', 'block_ai_chat'), $e->getMessage());
        }
        $this->assertTrue($exceptionthrown, 'Exception should be thrown for unauthorized persona access');
    }

    /**
     * Tests the conversion of a log entry into the user and AI messages for the reactive UI.
     *
     * @covers \block_ai_chat\manager::convert_log_entry_to_messages
     */
    public function test_convert_log_entry_to_messages(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $block = $this->getDataGenerator()->create_block('ai_chat', ['parentcontextid' => $coursecontext->id]);
        $blockcontext = \context_block::instance($block->id);
        $manager = new manager($blockcontext->id, 'block_ai_chat');

        /** @var \local_ai_manager_generator $aimanagergenerator */
        $aimanagergenerator = $this->getDataGenerator()->get_plugin_generator('local_ai_manager');
        $logentry = $aimanagergenerator->create_request_log_entry([
            'purpose' => 'chat',
            'contextid' => $blockcontext->id,
            'itemid' => 42,
            'prompttext' => "<b>First line</b>\nSecond line",
            'promptcompletion' => 'Some **bold** AI answer',
        ]);

        $messages = $manager->convert_log_entry_to_messages($logentry);
        $this->assert_converted_messages($messages, $logentry, 'chat');

        // The user prompt is being treated as plain text: HTML is escaped, line breaks are kept.
        $usermessage = json_decode($messages[0]['fields']);
        $this->assertStringNotContainsString('<b>', $usermessage->content);
        $this->assertStringContainsString('&lt;b&gt;First line&lt;/b&gt;', $usermessage->content);
        $this->assertStringContainsString('<br', $usermessage->content);
        $this->assertStringContainsString('Second line', $usermessage->content);

        // The AI answer is being rendered from markdown to HTML.
        $aimessage = json_decode($messages[1]['fields']);
        $this->assertStringContainsString('<strong>bold</strong>', $aimessage->content);

        // Log entries of the agent purpose are being marked with message mode 'agent'.
        $agentlogentry = $aimanagergenerator->create_request_log_entry([
            'purpose' => 'agent',
            'contextid' => $blockcontext->id,
            'itemid' => 42,
            'prompttext' => 'Some agent prompt',
            'promptcompletion' => 'Some agent answer',
        ]);
        $messages = $manager->convert_log_entry_to_messages($agentlogentry);
        $this->assert_converted_messages($messages, $agentlogentry, 'agent');
        $this->assertStringContainsString('Some agent prompt', json_decode($messages[0]['fields'])->content);
        $this->assertStringContainsString('Some agent answer', json_decode($messages[1]['fields'])->content);

        // Log entries of a purpose which has been disabled meanwhile still need to be converted.
        \local_ai_manager\plugininfo\aipurpose::enable_plugin('chat', 0);
        $this->assertNotContains('chat', \local_ai_manager\plugininfo\aipurpose::get_enabled_plugins());
        $messages = $manager->convert_log_entry_to_messages($logentry);
        $this->assert_converted_messages($messages, $logentry, 'chat');
        $this->assertStringContainsString('<strong>bold</strong>', json_decode($messages[1]['fields'])->content);
    }

    /**
     * Data provider for test_convert_log_entry_to_messages_unavailable_source_reason.
     *
     * @return array Datasets with the reason code and the identifier of the expected lang string.
     */
    public static function convert_log_entry_to_messages_unavailable_source_reason_provider(): array {
        return [
            'known_reason' => ['reason' => 'othermodel', 'expectedidentifier' => 'ragsourceunavailable_othermodel'],
            'unknown_reason' => ['reason' => 'somenewreason', 'expectedidentifier' => 'ragsourceunavailable_unknown'],
        ];
    }

    /**
     * Tests the text shown for a selected source which could not be used for the answer.
     *
     * @param string $reason the reason code in the rag result of local_ai_content
     * @param string $expectedidentifier the identifier of the lang string expected as reason text
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('convert_log_entry_to_messages_unavailable_source_reason_provider')]
    public function test_convert_log_entry_to_messages_unavailable_source_reason(
        string $reason,
        string $expectedidentifier
    ): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $block = $this->getDataGenerator()->create_block(
            'ai_chat',
            ['parentcontextid' => \context_course::instance($course->id)->id]
        );
        $blockcontext = \context_block::instance($block->id);
        $manager = new manager($blockcontext->id, 'block_ai_chat');

        /** @var \local_ai_manager_generator $aimanagergenerator */
        $aimanagergenerator = $this->getDataGenerator()->get_plugin_generator('local_ai_manager');
        $logentry = $aimanagergenerator->create_request_log_entry([
            'contextid' => $blockcontext->id,
            'requestoptions' => json_encode([
                'contextdata' => [
                    'ragresult' => [
                        'sources' => [],
                        'unavailableSources' => [['sourceId' => 7, 'name' => 'Source 7', 'reason' => $reason]],
                    ],
                ],
            ]),
        ]);

        $aimessage = json_decode($manager->convert_log_entry_to_messages($logentry)[1]['fields'], true);
        $this->assertSame(
            [['name' => 'Source 7', 'reason' => get_string($expectedidentifier, 'block_ai_chat')]],
            $aimessage['ragResult']['unavailableSources']
        );
        $this->assertDebuggingNotCalled();
    }

    /**
     * Helper function to assert the general structure of the messages returned by convert_log_entry_to_messages.
     *
     * @param array $messages the messages returned by {@see manager::convert_log_entry_to_messages}
     * @param \stdClass $logentry the log entry which has been converted
     * @param string $expectedmode the expected message mode of the AI message
     */
    private function assert_converted_messages(array $messages, \stdClass $logentry, string $expectedmode): void {
        $this->assertCount(2, $messages);
        foreach ($messages as $message) {
            $this->assertSame('messages', $message['name']);
            $this->assertSame('put', $message['action']);
        }

        $usermessage = json_decode($messages[0]['fields']);
        $this->assertSame($logentry->id . '-1', $usermessage->id);
        $this->assertEquals($logentry->itemid, $usermessage->conversationid);
        $this->assertSame('user', $usermessage->sender);
        $this->assertSame('chat', $usermessage->messageMode);
        $this->assertFalse($usermessage->rendered);

        $aimessage = json_decode($messages[1]['fields']);
        $this->assertSame($logentry->id . '-2', $aimessage->id);
        $this->assertEquals($logentry->itemid, $aimessage->conversationid);
        $this->assertSame('ai', $aimessage->sender);
        $this->assertSame($expectedmode, $aimessage->messageMode);
        $this->assertFalse($aimessage->rendered);
    }

    /**
     * Tests that the system prompt combines persona and code execution prompt in chat mode only.
     *
     * @covers \block_ai_chat\manager::get_system_prompt
     */
    public function test_get_system_prompt(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $block = $this->getDataGenerator()->create_block('ai_chat', ['parentcontextid' => $coursecontext->id]);
        $blockcontext = \context_block::instance($block->id);
        $manager = new manager($blockcontext->id, 'block_ai_chat');

        $this->assertNull($manager->get_system_prompt('chat'));

        /** @var \block_ai_chat_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('block_ai_chat');
        $persona = $generator->create_persona(['prompt' => 'Persona prompt']);
        $DB->insert_record('block_ai_chat_personas_selected', ['contextid' => $blockcontext->id, 'personasid' => $persona->id]);
        $this->assertSame('Persona prompt', $manager->get_system_prompt('chat'));

        set_config('enablecodeexecution', 1, 'block_ai_chat');
        set_config('codeexecutionprompt', 'Code prompt', 'block_ai_chat');
        $this->assertSame("Persona prompt\n\nCode prompt", $manager->get_system_prompt('chat'));
        $this->assertNull($manager->get_system_prompt('agent'));

        $generator->create_option([
            'contextid' => $blockcontext->id,
            'name' => \block_ai_chat\local\code_execution\config::OPTION_NAME,
            'value' => '0',
        ]);
        $this->assertSame('Persona prompt', $manager->get_system_prompt('chat'));
    }
}
