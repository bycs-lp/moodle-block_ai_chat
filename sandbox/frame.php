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

/**
 * Sandbox document executing one AI generated JavaScript code block.
 *
 * The CSP sandbox directive gives the document an opaque origin, so the executed code has no access to the
 * Moodle DOM, cookies or session, and network access is limited to the bundled library files. The document is
 * only delivered for chat instances in which code execution is available.
 *
 * @package    block_ai_chat
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// No require_login(): the sandbox has an opaque origin and gets no cookies, so it cannot be bound to a session. It
// only reveals whether code execution is available in a context.
define('NO_DEBUG_DISPLAY', true);
define('NO_MOODLE_COOKIES', true);
require('../../../config.php');

use block_ai_chat\local\code_execution\asset_resolver;
use block_ai_chat\local\code_execution\config as code_execution_config;

$contextid = required_param('contextid', PARAM_INT);
$context = \core\context::instance_by_id($contextid, IGNORE_MISSING);
if (!$context || !(new code_execution_config($context))->is_available()) {
    http_response_code(404);
    die();
}

$wwwrootparts = parse_url($CFG->wwwroot);
$parentorigin = $wwwrootparts['scheme'] . '://' . $wwwrootparts['host']
    . (isset($wwwrootparts['port']) ? ':' . $wwwrootparts['port'] : '');
$sandboxbaseurl = $CFG->wwwroot . '/blocks/ai_chat/sandbox/';
$revision = rawurlencode(asset_resolver::REVISION . '-' . get_config('block_ai_chat', 'version'));

// The generated code is executed with the Function constructor and RDKit.js (Emscripten) needs eval and WebAssembly,
// both only inside this opaque origin. Libraries set inline styles, which cannot leave the sandbox either.
$csp = [
    'sandbox allow-scripts',
    "default-src 'none'",
    "script-src {$sandboxbaseurl} 'unsafe-eval' 'wasm-unsafe-eval'",
    "style-src {$sandboxbaseurl} 'unsafe-inline'",
    'img-src data: blob:',
    "connect-src {$sandboxbaseurl}",
    "frame-ancestors {$parentorigin}",
    "base-uri 'none'",
    "form-action 'none'",
];
header('Content-Security-Policy: ' . implode('; ', $csp));
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-cache');

$scriptattributes = [
    'src' => $sandboxbaseurl . 'runtime.js?rev=' . $revision,
    'data-parent-origin' => $parentorigin,
    'data-asset-url' => asset_resolver::get_base_url(),
    'data-school-axes' => empty(get_config('block_ai_chat', 'schoolcoordinatesystem')) ? '0' : '1',
    'data-text-output' => empty(get_config('block_ai_chat', 'disabletextoutput')) ? '1' : '0',
];

// A minimal document of its own: Moodle's page output would load scripts and styles the CSP does not allow.
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>block_ai_chat sandbox</title>'
    . html_writer::empty_tag('link', ['rel' => 'stylesheet', 'href' => $sandboxbaseurl . 'runtime.css?rev=' . $revision])
    . html_writer::tag('script', '', $scriptattributes)
    . '</head><body><main id="output"></main></body></html>';
