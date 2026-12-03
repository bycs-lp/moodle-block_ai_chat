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
use core_form\dynamic_form;
use context;

/**
 * Dynamic form class for configuring the options of an AI chat.
 *
 * @package    block_ai_chat
 * @copyright  2025 Tobias Garske, ISB Bayern
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class options_form extends dynamic_form {
    /** @var int $contextid */
    protected int $contextid;

    /** @var string $component The component name of the plugin using block_ai_chat */
    protected string $component;

    /**
     * Form definition.
     */
    public function definition() {
        // Load default and user personas here since select options need to be inserted.
        $contextid = $this->optional_param('contextid', null, PARAM_INT);
        $component = $this->optional_param('component', null, PARAM_INT);

        $mform =& $this->_form;

        $mform->addElement('hidden', 'contextid');
        $mform->setType('contextid', PARAM_INT);
        $mform->setDefault('contextid', $contextid);

        $mform->addElement('hidden', 'component');
        $mform->setType('component', PARAM_COMPONENT);
        $mform->setDefault('component', $component);

        $mform->addElement('text', 'historycontextmax', get_string('historycontextmax', 'block_ai_chat'));
        $mform->setType('historycontextmax', PARAM_INT);
        $mform->setDefault('historycontextmax', 5);

        if (!empty(get_config('block_ai_chat', 'enablecodeexecution'))) {
            $mform->addElement(
                'advcheckbox',
                code_execution_config::OPTION_NAME,
                get_string('codeexecutioninstance', 'block_ai_chat')
            );
            $mform->addHelpButton(code_execution_config::OPTION_NAME, 'codeexecutioninstance', 'block_ai_chat');
            $mform->setDefault(code_execution_config::OPTION_NAME, 1);
        }
    }

    /**
     * Returns the user context
     *
     * @return context
     */
    protected function get_context_for_dynamic_submission(): context {
        // When modal is built, contextid is passed as optional_param. For submission, it is accessed via formdata.
        if (!isset($this->contextid)) {
            $this->contextid = $this->optional_param('contextid', null, PARAM_INT);
        }
        return \context::instance_by_id($this->contextid);
    }

    /**
     *
     * Checks if current user has sufficient permissions, otherwise throws exception
     */
    protected function check_access_for_dynamic_submission(): void {
        require_capability('block/ai_chat:edit', $this->get_context_for_dynamic_submission());
    }

    /**
     * Form validation.
     *
     * @param array $data array of ("fieldname"=>value) of submitted data
     * @param array $files array of uploaded files "element_name"=>tmp_file_path
     * @return array of "element_name"=>"error_description" if there are errors,
     *         or an empty array if everything is OK (true allowed for backwards compatibility too).
     */
    public function validation($data, $files) {
        $errors = [];
        if (empty($data['historycontextmax']) || !is_int($data['historycontextmax'])) {
            $errors['name'] = get_string('errorhistorycontextmax', 'block_ai_chat');
        }
        return $errors;
    }

    /**
     * Process the form submission, used if form was submitted via AJAX
     *
     * @return array Returns whether a new source was created.
     */
    public function process_dynamic_submission(): array {
        global $DB;

        $formdata = $this->get_data();

        $context = $this->get_context_for_dynamic_submission();

        // Update historycontextmax.
        $historycontextmax = $DB->get_record_select(
            'block_ai_chat_options',
            'contextid = ? AND name = ?',
            [$formdata->contextid, 'historycontextmax']
        );
        if ($historycontextmax) {
            // Update config.
            $record = new \stdClass();
            $record->id = $historycontextmax->id;
            $record->value = $formdata->historycontextmax;
            $DB->update_record('block_ai_chat_options', $record);
        } else {
            $record = new \stdClass();
            $record->name = 'historycontextmax';
            $record->value = $formdata->historycontextmax;
            $record->contextid = $formdata->contextid;
            $DB->insert_record('block_ai_chat_options', $record);
        }

        // The field only exists while code execution is enabled site-wide.
        if (isset($formdata->{code_execution_config::OPTION_NAME})) {
            $value = empty($formdata->{code_execution_config::OPTION_NAME}) ? '0' : '1';
            $conditions = ['contextid' => $context->id, 'name' => code_execution_config::OPTION_NAME];
            $existingid = $DB->get_field('block_ai_chat_options', 'id', $conditions);
            if ($existingid) {
                $DB->set_field('block_ai_chat_options', 'value', $value, ['id' => $existingid]);
            } else {
                $DB->insert_record('block_ai_chat_options', $conditions + ['value' => $value]);
            }
        }

        return [
            [
                'name' => 'config',
                'action' => 'update',
                'fields' => [
                    'conversationContextLimit' => $formdata->historycontextmax,
                    'codeExecutionEnabled' => (new code_execution_config($context))->is_enabled(),
                ],
            ],
        ];
    }

    /**
     * Load in existing data as form defaults
     */
    public function set_data_for_dynamic_submission(): void {
        global $DB;

        $this->get_context_for_dynamic_submission();

        // Get options for this instance.
        $param = [$this->contextid];
        $options = $DB->get_records_select('block_ai_chat_options', 'contextid = ?', $param);
        // Set defaults.
        $data = [
            'historycontextmax' => 5,
            code_execution_config::OPTION_NAME => 1,
        ];
        foreach ($options as $option) {
            $data[$option->name] = $option->value;
        }

        $this->set_data($data);
    }

    /**
     * Returns url to set in $PAGE->set_url() when form is being rendered or submitted via AJAX
     *
     * @return moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return new \moodle_url('/block_ai_chat_options_dummy.php');
    }
}
