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

use core\context;

/**
 * Availability and configuration of the execution of AI generated JavaScript code in a chat instance.
 *
 * @package    block_ai_chat
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class code_execution {
    /** @var string Language identifier of fenced code blocks which can be executed. */
    public const LANGUAGE = 'jsxrun';

    /** @var string Name of the chat instance option in table block_ai_chat_options. */
    public const OPTION_NAME = 'codeexecution';

    /**
     * Constructor.
     *
     * @param context $context the context of the chat instance
     */
    public function __construct(
        /** @var context the context of the chat instance */
        private readonly context $context,
    ) {
    }

    /**
     * Whether code execution is enabled site-wide and not disabled in the options of the chat instance.
     *
     * @return bool true if code execution is available in this chat instance
     */
    public function is_available(): bool {
        global $DB;
        if (empty(get_config('block_ai_chat', 'enablecodeexecution'))) {
            return false;
        }
        $option = $DB->get_field(
            'block_ai_chat_options',
            'value',
            ['contextid' => $this->context->id, 'name' => self::OPTION_NAME]
        );
        // Without a stored option the default of the chat options form (enabled) applies.
        return $option === false || !empty($option);
    }

    /**
     * Whether the current user may execute AI generated code in this chat instance.
     *
     * @return bool true if code execution is available and allowed
     */
    public function is_enabled(): bool {
        return $this->is_available() && has_capability('block/ai_chat:executecode', $this->context);
    }

    /**
     * Returns the instruction for the AI about the JavaScript environment in the browser.
     *
     * @return string the configured prompt or the default prompt
     */
    public function get_prompt(): string {
        return get_config('block_ai_chat', 'codeexecutionprompt') ?: self::get_default_prompt();
    }

    /**
     * Returns the default instruction for the AI about the JavaScript environment in the browser.
     *
     * @return string the default code execution prompt
     */
    public static function get_default_prompt(): string {
        $language = self::LANGUAGE;
        return <<<EOT
        JavaScript code in a fenced code block with the language identifier "{$language}" (```{$language}) can be
        executed by the user directly in the browser. Provide such code when a calculation, a function graph,
        a geometric construction, a 3D plot or a chemical structure formula helps to answer the question.
        Use the language identifier "{$language}" only for this purpose and "javascript" for any other JavaScript code.
        Always choose the lightest tool that solves the task:
        - Graphs, geometry, sliders and 3D plots: JSXGraph. Call createBoard(options) to get a JSXGraph board, options
          are passed to JXG.JSXGraph.initBoard (e.g. {boundingbox: [-5, 5, 5, -5]}, add height in pixels if needed).
          Add parameters as sliders with board.create('slider', ...) and use them in functions via slider.Value().
          Create 3D plots with board.create('view3d', ...); they can be rotated with the mouse.
        - Chemical structure formulas: call showMolecule(smiles, legend) with a valid SMILES string.
        - Calculations: plain JavaScript and Math. Only if really needed (fractions, big numbers, symbolic
          simplification or derivatives, matrices) use the global object math of math.js.
        - Molecule properties (e.g. molar mass): only if really needed, const RDKit = await loadRDKit(); then use
          RDKit.get_mol(smiles).get_descriptors().
        Rules for this code:
        - No imports, no network access, no access to the page outside the provided functions, no alert() or prompt().
        - Show results with print(...); keep the text output short.
        - await is allowed at top level.
        - Every code block must be complete and self-contained.
        EOT;
    }
}
