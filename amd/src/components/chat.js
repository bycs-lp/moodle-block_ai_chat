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

import BaseContent from 'block_ai_chat/components/base_content';
import * as TinyAiUtils from 'tiny_ai/utils';
import TinyAiEditorUtils from 'tiny_ai/editor_utils';
import {constants as TinyAiConstants} from 'tiny_ai/constants';
import Templates from 'core/templates';
import {getAiConfig} from 'local_ai_manager/config';
import {getString} from 'core/str';
import Log from 'core/log';
import {alert as displayAlert, exception as displayException} from 'core/notification';
import {showErrorToast} from 'block_ai_chat/utils';
import {MODES} from 'block_ai_chat/constants';
import * as DomExtractor from 'block_ai_chat/dom_extractor';
import {debounce} from 'core/utils';

class Chat extends BaseContent {
    /**
     * Function to initialize component, called by mustache template.
     *
     * @param {*} target The id of the HTMLElement to attach to
     * @returns {BaseComponent} New component attached to the HTMLElement represented by target
     */
    static init(target) {
        let element = document.querySelector(target);
        return new this({
            element: element,
        });
    }

    /**
     * It is important to follow some conventions while you write components. This way all components
     * will be implemented in a similar way and anybody will be able to understand how it works.
     *
     * All the component definition should be initialized on the "create" method.
     */
    create() {
        this.name = 'ChatComponent';
        this.selectors = {
            MESSAGES: `[data-block_ai_chat-element='messages']`,
            INPUT_TEXTAREA: `[data-block_ai_chat-element='inputtextarea']`,
            SUBMIT_BUTTON: `[data-block_ai_chat-element='submitbutton']`,
            LOADING_SPINNER_MESSAGE: `[data-block_ai_chat-element='loadingspinner']`,
            TEMPORARY_PROMPT_MESSAGE: `[data-block_ai_chat-element='temporaryprompt']`,
            TINY_AI_BUTTON: `[data-block_ai_chat-element='tinyaibutton']`,
            OUTPUT_WRAPPER: `[data-block_ai_chat-element='outputwrapper']`,
            CHAT_OUTPUT: `[data-block_ai_chat-element='chatoutput']`,
            HISTORY_MARKER: `[data-block_ai_chat-element='historymarker']`,
        };
        this._debouncedScrollToBottom = debounce((messageElement) => this._scrollToBottom(messageElement), 350);
        this._debouncedFocusInputTextarea = debounce(() => this._focusInputTextarea(), 350);
    }

    /**
     * Initial state ready method.
     *
     * Initially calls the setView action to set the view to 'chat' once ready to trigger the first
     * rendering of itself.
     */
    async stateReady() {
        this.reactive.dispatch('setView', 'chat');
    }

    getWatchers() {
        return [
            ...super.getWatchers(),
            {watch: `messages:created`, handler: this._addMessageToChatArea},
            {watch: `personas${this.reactive.state.config.currentPersona}:deleted`, handler: this._removeCurrentPersona},
            {watch: `config.loadingState:updated`, handler: this._handleLoadingStateUpdated},
            {watch: `config.codeExecutionEnabled:updated`, handler: this._handleCodeExecutionUpdated},
        ];
    }

    /**
     * Adds or removes the code runners of all AI messages after the chat options have been changed.
     *
     * @param {object} args
     * @param {object} args.element the config state object
     */
    async _handleCodeExecutionUpdated({element}) {
        // Loaded on demand, so chats without code execution do not load the module.
        const CodeRunner = await import('block_ai_chat/code_runner');
        const output = this.getElement(this.selectors.CHAT_OUTPUT);
        if (!element.codeExecutionEnabled) {
            CodeRunner.reset(output);
            return;
        }
        const {contextid, codeExecutionLanguage} = this.reactive.state.static;
        output.querySelectorAll(`[data-block_ai_chat-component='message'].ai`).forEach(
            (message) => CodeRunner.enhance(message, contextid, codeExecutionLanguage)
        );
    }

    async _addMessageToChatArea({element}) {
        let placeholder = document.createElement('div');
        placeholder.setAttribute('data-id', element.id);
        let node = this.getElement(this.selectors.CHAT_OUTPUT);
        node.appendChild(placeholder);

        const responseIsAgentResponse = element.messageMode === 'agent';

        let templateData = {
            id: element.id,
            agentMode: responseIsAgentResponse,
            senderai: element.sender === 'ai',
            loading: element.hasOwnProperty('loading') ? element.loading : false,
        };
        if (responseIsAgentResponse) {
            const agentResponse = responseIsAgentResponse ? this._getAgentAnswerTemplateContext(element.content) : {};
            templateData = {...templateData, ...agentResponse};
        } else {
            templateData.content = element.content;
        }
        templateData.ragSources = this._getRagSourcesTemplateContext(element);
        const newcomponent = await this.renderComponent(placeholder, 'block_ai_chat/components/message', templateData);
        const newelement = newcomponent.getElement();
        node.replaceChild(newelement, placeholder);
        this.reactive.dispatch('setMessageRendered', element.id, true);
        if (this.reactive.state.config.codeExecutionEnabled && element.sender === 'ai') {
            // Loaded on demand, so chats without code execution do not load the module. Must run before the
            // highlighting, it marks executable code blocks as JavaScript for Prism.
            const CodeRunner = await import('block_ai_chat/code_runner');
            const {contextid, codeExecutionLanguage} = this.reactive.state.static;
            CodeRunner.enhance(newelement, contextid, codeExecutionLanguage);
        }
        this._highlightCodeBlocks(newelement);

        // Pass the element to enable smart scrolling for long responses.
        this._debouncedScrollToBottom(newelement);
        this._debouncedFocusInputTextarea();
    }

    /**
     * Applies syntax highlighting to the code blocks of a freshly inserted message.
     *
     * The chat output is formatted with filters disabled, so filter_codehighlighter never runs and never
     * loads Prism. Even on pages where it did run, its initialization highlights only once on page load,
     * which does not cover messages arriving via AJAX.
     *
     * Workaround: we deep-include the filter's Prism module here until MDL-88910
     * (https://moodle.atlassian.net/browse/MDL-88910) ships the client-side rehighlight in the filter itself.
     *
     * @param {HTMLElement} messageElement the message node that has just been added to the DOM
     */
    async _highlightCodeBlocks(messageElement) {
        if (!messageElement.querySelector('pre code')) {
            return;
        }
        try {
            const PrismJS = await import('filter_codehighlighter/prism');
            PrismJS.plugins.customClass.prefix('prism-');
            PrismJS.highlightAllUnder(messageElement);
        } catch (exception) {
            // The codehighlighter filter is an optional plugin, so code blocks just stay unhighlighted.
            Log.debug('block_ai_chat: code highlighting unavailable', exception);
        }
    }

    async _submitAiRequestListener() {
        const textarea = this.getElement(this.selectors.INPUT_TEXTAREA);
        const prompt = textarea.value;
        if (prompt.trim() === '') {
            const errorString = getString('erroremptyprompt', 'block_ai_chat');
            await showErrorToast(errorString);
            return;
        }
        const additionalOptions = {};
        // The source selection (RAG) is provided by the optional plugin local_ai_content.
        if (this.reactive.state.static.ragAvailable) {
            let selectedsourceids;
            try {
                const {getSelectedSourceIds} = await import('local_ai_content/source_selector');
                selectedsourceids = await getSelectedSourceIds(this.reactive.state.static.contextid);
            } catch (exception) {
                // Do not silently answer without the selected sources.
                await displayException(exception);
                return;
            }
            additionalOptions.sourceids = selectedsourceids.join(',');
        }
        if (this.reactive.state.config.mode === MODES.AGENT) {
            additionalOptions.agentoptions = {
                formelements: DomExtractor.extractDomElements(),
                pageid: document.body.id
            };
        }
        this.reactive.dispatch('submitAiRequest', prompt, additionalOptions);
    }

    async _handleLoadingStateUpdated({element}) {
        const loadingSpinnerMessage = {
            'id': 'loadingspinner',
            'sender': 'ai',
            'loading': true,
            'agentMode': false
        };

        const temporaryPromptMessage = {
            'id': 'temporaryprompt',
            'sender': 'user',
            // Format the raw prompt like the persisted message (server side format_text(FORMAT_PLAIN)), so
            // the temporary message keeps line breaks and indentation and is safe for unescaped rendering.
            'content': this.formatPlainText(this.getElement(this.selectors.INPUT_TEXTAREA).value),
            'agentMode': false
        };

        if (element.loadingState) {
            await this._addMessageToChatArea({element: temporaryPromptMessage});
            await this._addMessageToChatArea({element: loadingSpinnerMessage});
            const inputTextarea = this.getElement(this.selectors.INPUT_TEXTAREA);
            inputTextarea.value = '';
            // Very hacky, but we need to fire this event manually to trigger the auto-resize.
            inputTextarea.dispatchEvent(new Event('input'));
        }
    }

    /**
     * Formats a raw prompt for display, mirroring the server side format_text(..., FORMAT_PLAIN): escapes
     * HTML special characters, keeps indentation via non-breaking spaces and turns line breaks into <br>.
     *
     * @param {string} text the raw text to format
     * @returns {string} the formatted, display-safe text
     */
    formatPlainText(text) {
        return text
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            // HTML collapses multiple spaces into one, so replace each pair by a protected space to keep indentation.
            .replace(/ {2}/g, '&nbsp; ')
            .replace(/\n/g, '<br>');
    }

    _handleKeyDownOnInputTextarea(event) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            this._submitAiRequestListener();
        }
    }

    _removeCurrentPersona() {
        this.reactive.dispatch('selectCurrentPersona', 0);
    }

    async _renderContent() {
        const {html, js} = await Templates.renderForPromise(
            'block_ai_chat/chat_content',
            {conversationContextLimit: this.reactive.state.config.conversationContextLimit}
        );
        Templates.replaceNodeContents(this.getElement(), html, js);
        await this._setupAfterContentRendering();
        const availabilityErrorMessage = await this.isAiChatAvailable();
        if (availabilityErrorMessage !== '') {
            const notice = await getString('notice', 'block_ai_chat');
            await displayAlert(notice, availabilityErrorMessage);
            this.setElementLocked(this.getElement(this.selectors.INPUT_TEXTAREA), true);
            this.setElementLocked(this.getElement(this.selectors.SUBMIT_BUTTON), true);
            this.getElement(this.selectors.INPUT_TEXTAREA).disabled = true;
            this.getElement(this.selectors.SUBMIT_BUTTON).disabled = true;
        }
    }

    async _setupAfterContentRendering() {
        this.reactive.dispatch('loadCurrentConversationMessages');
        const inputTextarea = this.getElement(this.selectors.INPUT_TEXTAREA);
        const sendRequestButton = this.getElement(this.selectors.SUBMIT_BUTTON);
        const tinyAiButton = this.getElement(this.selectors.TINY_AI_BUTTON);
        const uniqid = Math.random().toString(16).slice(2);

        await TinyAiUtils.init(uniqid, this.reactive.state.static.contextid, TinyAiConstants.modalModes.standalone);
        this.addEventListener(tinyAiButton, 'click', async() => {
            // We try to find selected text or images and inject it into the AI tools.
            const selectionObject = window.getSelection();
            if (selectionObject.rangeCount > 0) {
                // Safari browser does not really comply with MDN standard and sometimes has
                // rangeCount === 0. So we have to check for this to avoid running into an error.
                const range = selectionObject.getRangeAt(0);
                const container = document.createElement('div');
                container.appendChild(range.cloneContents());
                const images = container.querySelectorAll('img');
                if (images.length > 0 && images[0].src) {
                    // If there are more than one we just use the first one.
                    const image = images[0];
                    // This should work for both external and data urls.
                    const fetchResult = await fetch(image.src);
                    const data = await fetchResult.blob();
                    TinyAiUtils.getDatamanager(uniqid).setSelectionImg(data);
                }

                // If currently there is text selected we inject it.
                if (selectionObject.toString() && selectionObject.toString().length > 0) {
                    TinyAiUtils.getDatamanager(uniqid).setSelection(selectionObject.toString());
                }
            }

            const editorUtils = new TinyAiEditorUtils(
                uniqid,
                'block_ai_chat',
                this.reactive.state.static.contextid,
                this.reactive.state.static.userid,
                null
            );
            TinyAiUtils.setEditorUtils(uniqid, editorUtils);
            await editorUtils.displayDialogue();
        });

        this.addEventListener(sendRequestButton, 'click', this._submitAiRequestListener);
        this.addEventListener(inputTextarea, 'keydown', this._handleKeyDownOnInputTextarea);

        this._enableTextAreaAutoResize();
        this._debouncedScrollToBottom();
        this._debouncedFocusInputTextarea();
    }

    getViewName() {
        return 'chat';
    }

    /**
     * Scrolls the chat output to show the latest message optimally.
     *
     * For long responses that don't fit in the container, scrolls so that
     * the start of the response is visible while keeping the last two lines
     * of the user's prompt visible for orientation.
     * For short responses, scrolls to the bottom as usual.
     *
     * @param {HTMLElement} messageElement The message element to scroll to
     */
    _scrollToBottom(messageElement) {
        const chatOutputWrapper = this.getElement(this.selectors.OUTPUT_WRAPPER);

        // Guard: Check if the passed element is a valid message component.
        if (!messageElement || messageElement.dataset.block_ai_chatComponent !== 'message') {
            chatOutputWrapper.scrollTop = chatOutputWrapper.scrollHeight;
            return;
        }

        const containerHeight = chatOutputWrapper.clientHeight;
        const messageHeight = messageElement.offsetHeight;

        // Check if the message is taller than the container (long response).
        if (messageHeight > containerHeight) {
            // Get the previous sibling (user's prompt message) if it exists.
            const previousMessage = messageElement.previousElementSibling;
            if (previousMessage) {
                // Read the actual line height from the previous message's computed styles.
                const lineHeight = parseFloat(window.getComputedStyle(previousMessage).lineHeight) || 24;
                // Number of prompt lines to keep visible for user orientation.
                const visiblePromptLines = 2;
                const promptVisibleHeight = lineHeight * visiblePromptLines;

                // Scroll so that the last two lines of the prompt and the start of the response are visible.
                const scrollPosition = messageElement.offsetTop - promptVisibleHeight;
                chatOutputWrapper.scrollTop = Math.max(0, scrollPosition);
            } else {
                // No previous message, scroll to the start of this message.
                chatOutputWrapper.scrollTop = messageElement.offsetTop;
            }
        } else {
            // Short message - scroll to bottom to show the complete message.
            chatOutputWrapper.scrollTop = chatOutputWrapper.scrollHeight;
        }
    }

    _focusInputTextarea() {
        const inputTextarea = this.getElement(this.selectors.INPUT_TEXTAREA);
        requestAnimationFrame(() => {
            inputTextarea.focus();
        });
    }

    _enableTextAreaAutoResize() {
        const inputTextarea = this.getElement(this.selectors.INPUT_TEXTAREA);
        this.addEventListener(inputTextarea, 'input', () => {
            // Handle autogrow/-shrink.
            // Reset the height to auto to get the correct scrollHeight.
            inputTextarea.style.height = 'auto';

            // Fetch the computed styles.
            const computedStyles = window.getComputedStyle(inputTextarea);
            const lineHeight = parseFloat(computedStyles.lineHeight);
            const paddingTop = parseFloat(computedStyles.paddingTop);
            const paddingBottom = parseFloat(computedStyles.paddingBottom);
            const borderTop = parseFloat(computedStyles.borderTopWidth);
            const borderBottom = parseFloat(computedStyles.borderBottomWidth);

            // Calculate the maximum height for four rows plus padding and borders.
            const maxHeight = (lineHeight * 4) + paddingTop + paddingBottom + borderTop + borderBottom;

            // Calculate the new height based on the scrollHeight.
            const newHeight = Math.min(inputTextarea.scrollHeight + borderTop + borderBottom, maxHeight);

            // Set the new height.
            inputTextarea.style.height = newHeight + 'px';
        });
    }

    /**
     * Is user allowed to use the chatbot.
     *
     * @returns {string} Empty string if available, error message if not.
     */
    async isAiChatAvailable() {
        const contextid = this.reactive.state.static.contextid;
        // We check the availability of the purpose that matches the current mode. In agent mode the chatbot uses
        // the 'agent' purpose, in chat mode the 'chat' purpose.
        const purpose = this.reactive.state.config.mode === MODES.AGENT ? 'agent' : 'chat';
        const aiConfig = await getAiConfig(contextid, null, [purpose]);
        if (aiConfig.availability.available === 'disabled') {
            return aiConfig.availability.errormessage || await getString('aichatnotavailable', 'block_ai_chat');
        }
        if (aiConfig.purposes[0].available === 'hidden') {
            return aiConfig.purposes[0].errormessage || await getString('aichatnotavailable', 'block_ai_chat');
        }
        if (aiConfig.purposes[0].available === 'disabled') {
            return aiConfig.purposes[0].errormessage || await getString('aichatnotavailable', 'block_ai_chat');
        }
        return '';
    }

    /**
     * Get the template context for agent answer rendering.
     *
     * @param {string} content The JSON content from the AI response
     * @returns {Object} Template context for agent suggestions
     */
    _getAgentAnswerTemplateContext(content) {
        const agentAnswer = JSON.parse(content);
        const chatOutputIntroObject = agentAnswer.chatoutput.filter(object => object.type === 'intro')[0];
        const chatOutputOutroObject = agentAnswer.chatoutput.filter(object => object.type === 'outro')[0];
        const maxPreviewLength = 80;
        const suggestionContext = {
            intro: chatOutputIntroObject.text,
            suggestions: [],
            outro: chatOutputOutroObject.text
        };
        agentAnswer.formelements.forEach((formElement) => {
            const htmlElement = document.getElementById(formElement.id);
            let newValue = formElement.newValue ? formElement.newValue.toString().trim() : '';
            if (newValue.length === 0) {
                newValue = 0;
            }
            // The sanitized display value is the only value safe for the raw template rendering.
            // An empty value means the sanitizer rejected the whole suggestion.
            const displayValue = formElement.suggestiondisplayvalue || '';
            // Strip HTML tags to get plain text for computing a truncated preview of long suggestions.
            const plainText = displayValue.replace(/<[^>]*>/g, '');
            const isLong = plainText.length > maxPreviewLength;
            suggestionContext.suggestions.push({
                fieldname: formElement.label,
                explanation: formElement.explanation,
                elementId: formElement.id,
                suggestionvalue: newValue,
                suggestiondisplayvalue: displayValue,
                suggestionpreview: isLong ? plainText.substring(0, maxPreviewLength) + '…' : displayValue,
                isLong: isLong,
                disabledButtons: !htmlElement
            });
        });
        return suggestionContext;
    }

    /**
     * Build template context for the RAG source list rendering.
     *
     * @param {Object} message Assistant message object
     * @returns {?Object} Mustache context or null if the answer is not based on selected sources
     */
    _getRagSourcesTemplateContext(message) {
        // Only answers of requests with selected sources carry a rag result.
        if (!message.ragResult) {
            return null;
        }

        const sources = message.ragResult.sources.map((source) => ({
            ...source,
            locatorDisplay: source.locator ? `(${source.locator})` : '',
            isLinked: source.url !== '',
        }));
        const unavailableSources = message.ragResult.unavailableSources;

        return {
            hasSources: sources.length > 0,
            hasMore: sources.length > 2,
            collapseId: `${message.id}-rag-sources-collapse`,
            initiallyVisibleSources: sources.slice(0, 2),
            collapsedSources: sources.slice(2),
            hasUnavailableSources: unavailableSources.length > 0,
            unavailableSources,
        };
    }
}

export default Chat;
