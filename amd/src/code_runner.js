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
 * Executes JavaScript code blocks of AI answers in sandboxed iframes and shows their results in the chat.
 *
 * Every executable code block gets its own iframe (sandbox/frame.php) with an opaque origin, so the executed code has
 * no access to the Moodle page, cookies or session. The libraries are loaded inside the iframe only.
 *
 * @module     block_ai_chat/code_runner
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import Templates from 'core/templates';
import Pending from 'core/pending';
import {getString} from 'core/str';

const ENHANCED_ATTRIBUTE = 'data-block_ai_chat-coderunner';
const FRAME_PATH = '/blocks/ai_chat/sandbox/frame.php';
/** Maximum time for loading the libraries and running the code, RDKit.js needs a few seconds on slow connections. */
const RUN_TIMEOUT = 60000;
const MAX_FRAME_HEIGHT = 1500;
/** Maximum time between loading the sandbox document and its ready message, it is missing if not delivered. */
const READY_TIMEOUT = 5000;

const selectors = {
    RUNNER: '[data-block_ai_chat-element="coderunner"]',
    RUN_BUTTON: '[data-block_ai_chat-action="runcode"]',
    STOP_BUTTON: '[data-block_ai_chat-action="stopcode"]',
    TOGGLE_CODE_BUTTON: '[data-block_ai_chat-action="togglecode"]',
    TOGGLE_CODE_LABEL: '[data-block_ai_chat-element="togglecodelabel"]',
    TOGGLE_OUTPUT_BUTTON: '[data-block_ai_chat-action="toggleoutput"]',
    TOGGLE_OUTPUT_LABEL: '[data-block_ai_chat-element="toggleoutputlabel"]',
    STATUS: '[data-block_ai_chat-element="coderunnerstatus"]',
    ERROR: '[data-block_ai_chat-element="coderunnererror"]',
    FRAME: '[data-block_ai_chat-element="coderunnerframe"]',
    OUTPUT: '[data-block_ai_chat-element="coderunneroutput"]',
};

/** @type {Map<Window, Runner>} runners with a running sandbox by the window of their iframe */
const activeRunners = new Map();

/** @type {WeakMap<HTMLElement, Runner>} runners by their root element */
const runners = new WeakMap();

let codeCounter = 0;

/**
 * Controls the execution of one code block.
 */
class Runner {
    /**
     * Constructor.
     *
     * @param {HTMLElement} element the root element of the rendered code_runner template
     * @param {HTMLElement} pre the code block
     * @param {number} contextid the context id of the chat instance, the sandbox is only delivered if enabled there
     * @param {string} language the language identifier of executable code blocks
     */
    constructor(element, pre, contextid, language) {
        this.element = element;
        this.pre = pre;
        this.code = pre.textContent;
        this.contextid = contextid;
        this.language = language;
        this.iframe = null;
        this.ready = false;
        this.readyTimer = null;
        this.status = '';
        this.timer = null;
        this.pending = null;
        element.addEventListener('click', (event) => {
            if (event.target.closest(selectors.RUN_BUTTON)) {
                this.start();
            } else if (event.target.closest(selectors.STOP_BUTTON)) {
                this.finish('executionstopped');
            } else if (event.target.closest(selectors.TOGGLE_CODE_BUTTON)) {
                this.toggle(pre, selectors.TOGGLE_CODE_BUTTON, selectors.TOGGLE_CODE_LABEL, 'hidecode', 'showcode');
            } else if (event.target.closest(selectors.TOGGLE_OUTPUT_BUTTON)) {
                this.toggle(this.get(selectors.OUTPUT), selectors.TOGGLE_OUTPUT_BUTTON, selectors.TOGGLE_OUTPUT_LABEL,
                    'hideoutput', 'showoutput');
            }
        });
    }

    /**
     * Returns an element of the runner.
     *
     * @param {string} selector the selector
     * @returns {HTMLElement} the element
     */
    get(selector) {
        return this.element.querySelector(selector);
    }

    /**
     * Executes the code in a fresh sandbox.
     */
    async start() {
        this.removeFrame();
        this.pending?.resolve();
        this.pending = new Pending('block_ai_chat/code_runner:run');
        const output = this.get(selectors.OUTPUT);
        output.textContent = '';
        output.classList.add('d-none');
        this.get(selectors.TOGGLE_OUTPUT_BUTTON).classList.add('d-none');
        this.get(selectors.ERROR).classList.add('d-none');
        this.get(selectors.STOP_BUTTON).classList.remove('d-none');
        this.setStatus('executionrunning');

        const iframe = document.createElement('iframe');
        iframe.setAttribute('sandbox', 'allow-scripts');
        this.ready = false;
        let loads = 0;
        iframe.addEventListener('load', () => {
            loads++;
            if (loads > 1) {
                // The code navigated the iframe away from the sandbox document, which also drops its CSP.
                this.removeFrame();
                this.setStatus('');
                this.showError('', 'executionnavigation');
            } else if (!this.ready) {
                // The ready message can arrive after the load event, without it the sandbox has not been delivered.
                this.readyTimer = setTimeout(() => {
                    this.removeFrame();
                    this.showError('');
                }, READY_TIMEOUT);
            }
        });
        iframe.src = `${Config.wwwroot}${FRAME_PATH}?contextid=${encodeURIComponent(this.contextid)}`;
        this.iframe = iframe;
        this.get(selectors.FRAME).appendChild(iframe);
        activeRunners.set(iframe.contentWindow, this);
        this.timer = setTimeout(() => this.finish('executiontimeout'), RUN_TIMEOUT);
        iframe.title = await getString('executionframe', 'block_ai_chat');
    }

    /**
     * Handles a message of the sandbox.
     *
     * @param {Object} data the message data
     */
    handleMessage(data) {
        switch (data.type) {
            case 'ready':
                if (!this.ready) {
                    this.ready = true;
                    clearTimeout(this.readyTimer);
                    // The sandbox has an opaque origin, so there is no other target origin to address it.
                    this.iframe.contentWindow.postMessage({type: 'run', code: this.code}, '*');
                }
                break;
            case 'resize':
                if (Number.isFinite(data.height)) {
                    this.iframe.style.height = `${Math.min(Math.max(data.height, 0), MAX_FRAME_HEIGHT)}px`;
                }
                break;
            case 'output':
                if (typeof data.text === 'string') {
                    this.appendOutput(data.text, data.truncated === true);
                }
                break;
            case 'error':
                if (typeof data.message === 'string') {
                    this.showError(data.message);
                }
                break;
            case 'done':
                this.finish('executiondone', false);
                break;
            case 'timeout':
                this.finish('executiontimeout');
                break;
        }
    }

    /**
     * Appends text output of the code, the output area is shown on first output.
     *
     * @param {string} text the text
     * @param {boolean} truncated whether further output has been dropped
     */
    async appendOutput(text, truncated) {
        const output = this.get(selectors.OUTPUT);
        if (output.textContent === '') {
            output.classList.remove('d-none');
            this.get(selectors.TOGGLE_OUTPUT_BUTTON).classList.remove('d-none');
        }
        output.textContent += text;
        if (truncated) {
            output.textContent += '\n' + await getString('executionoutputtruncated', 'block_ai_chat');
        }
    }

    /**
     * Shows an error, errors of event handlers of the code can arrive after the code has been executed.
     *
     * @param {string} message the error message of the code or ''
     * @param {string} identifier the identifier of the string introducing the message
     */
    async showError(message, identifier = 'executionerror') {
        if (this.timer) {
            this.finish('', false);
        }
        const error = this.get(selectors.ERROR);
        error.textContent = `${await getString(identifier, 'block_ai_chat')} ${message}`.trim();
        error.classList.remove('d-none');
    }

    /**
     * Ends the execution phase.
     *
     * @param {string} status the identifier of the status string or '' for no status
     * @param {boolean} removeframe whether to remove the sandbox, keeping it keeps interactive graphics usable
     */
    finish(status, removeframe = true) {
        clearTimeout(this.timer);
        this.timer = null;
        if (removeframe) {
            this.removeFrame();
        }
        this.get(selectors.STOP_BUTTON).classList.add('d-none');
        this.setStatus(status);
        this.pending?.resolve();
        this.pending = null;
    }

    /**
     * Removes the sandbox, which also stops all code running in it.
     */
    removeFrame() {
        clearTimeout(this.readyTimer);
        if (this.iframe) {
            activeRunners.delete(this.iframe.contentWindow);
            this.iframe.remove();
            this.iframe = null;
        }
    }

    /**
     * Sets the status text.
     *
     * @param {string} identifier the identifier of the status string or '' to clear the status
     */
    async setStatus(identifier) {
        this.status = identifier;
        const text = identifier ? await getString(identifier, 'block_ai_chat') : '';
        // Strings resolve asynchronously, a later status must not be overwritten by an earlier one.
        if (this.status === identifier) {
            this.get(selectors.STATUS).textContent = text;
        }
    }

    /**
     * Shows or hides a target element.
     *
     * @param {HTMLElement} target the element to toggle
     * @param {string} buttonselector the selector of the toggle button
     * @param {string} labelselector the selector of the label of the toggle button
     * @param {string} hidestring the identifier of the label to hide the element
     * @param {string} showstring the identifier of the label to show the element
     */
    async toggle(target, buttonselector, labelselector, hidestring, showstring) {
        const show = target.classList.toggle('d-none') === false;
        this.get(buttonselector).setAttribute('aria-expanded', show ? 'true' : 'false');
        this.get(labelselector).textContent = await getString(show ? hidestring : showstring, 'block_ai_chat');
    }

    /**
     * Removes the runner and shows the code block again.
     */
    destroy() {
        this.finish('');
        this.element.remove();
        this.pre.classList.remove('d-none');
        this.pre.classList.replace('language-javascript', `language-${this.language}`);
        this.pre.removeAttribute(ENHANCED_ATTRIBUTE);
    }
}

/**
 * Renders the controls for one code block.
 *
 * @param {HTMLElement} pre the code block
 * @param {number} contextid the context id of the chat instance
 * @param {string} language the language identifier of executable code blocks
 */
const render = async(pre, contextid, language) => {
    const codeid = pre.id || `block_ai_chat-code-${++codeCounter}`;
    pre.id = codeid;
    const {html, js} = await Templates.renderForPromise('block_ai_chat/code_runner', {outputid: `${codeid}-output`});
    const placeholder = document.createElement('div');
    pre.before(placeholder);
    const element = Templates.replaceNode(placeholder, html, js).find((node) => node.nodeType === Node.ELEMENT_NODE);
    element.querySelector(selectors.TOGGLE_CODE_BUTTON).setAttribute('aria-controls', codeid);
    runners.set(element, new Runner(element, pre, contextid, language));
};

window.addEventListener('message', (event) => {
    const runner = activeRunners.get(event.source);
    if (runner && event.data && typeof event.data.type === 'string') {
        runner.handleMessage(event.data);
    }
});

/**
 * Adds the execution controls to the executable code blocks of a message and hides the code.
 *
 * The language class is replaced synchronously before the first await, so a subsequent highlighting with Prism
 * highlights the code as JavaScript.
 *
 * @param {HTMLElement} messageElement the message element
 * @param {number} contextid the context id of the chat instance
 * @param {string} language the language identifier of executable code blocks
 * @returns {Promise} resolved when all controls have been rendered
 */
export const enhance = (messageElement, contextid, language) => {
    const blocks = [...messageElement.querySelectorAll(`pre.language-${language}`)];
    blocks.forEach((pre) => {
        pre.setAttribute(ENHANCED_ATTRIBUTE, '');
        pre.classList.replace(`language-${language}`, 'language-javascript');
        pre.classList.add('d-none');
    });
    const pending = new Pending('block_ai_chat/code_runner:enhance');
    return Promise.all(blocks.map((pre) => render(pre, contextid, language))).finally(() => pending.resolve());
};

/**
 * Removes all execution controls below an element and shows the code blocks again.
 *
 * @param {HTMLElement} root the element, e.g. the chat output
 */
export const reset = (root) => {
    root.querySelectorAll(selectors.RUNNER).forEach((element) => runners.get(element)?.destroy());
};
