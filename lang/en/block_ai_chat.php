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
 * Language file for block_ai_chat
 *
 * @package    block_ai_chat
 * @copyright  2024 ISB Bayern
 * @author     Tobias Garske
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['addaicontext'] = 'Add AI context entry';
$string['addblockinstance'] = 'Add an AI Chat to this course';
$string['addblockinstance_help'] = 'Adds an AI Chat to this course. The AI chat will be removed including all conversations if the checkbox is unchecked.';
$string['addpersonatitle'] = 'Add new persona';
$string['agentmodeunavailableonpagemessage'] = 'You cannot use the agent mode here, because it is not working with this page type.';
$string['agentmodeunavailableonpagetitle'] = 'Agent mode unavailable';
$string['agentmodeunavailablepagetypes'] = 'Pagetypes on which the agent mode will be unavailable';
$string['agentmodeunavailablepagetypesdesc'] = 'Insert page ids (one string per line) on which the agent mode should not be available. The string has to exactly match the id attribute of the body tag.';
$string['ai_chat'] = 'AI Chat';
$string['ai_chat:addinstance'] = 'Add an AI Chat block';
$string['ai_chat:edit'] = 'Configure the AI Chat block';
$string['ai_chat:executecode'] = 'Execute AI generated JavaScript code in the browser';
$string['ai_chat:manageaicontext'] = 'Manage AI context sent along with requests';
$string['ai_chat:managepersonatemplates'] = 'Manage global persona templates';
$string['ai_chat:myaddinstance'] = 'Add an AI Chat block to my moodle';
$string['ai_chat:useagentmode'] = 'Use agent mode';
$string['ai_chat:view'] = 'Access the AI Chat block';
$string['aichatnotavailable'] = 'The AI chat is currently not available.';
$string['aicontext'] = 'AI context';
$string['aicontextdeleted'] = 'AI context deleted';
$string['aicontextdescription'] = 'Description what the context is and what it is for (optional)';
$string['aicontextsaved'] = 'The AI context has been saved';
$string['areyousuredelete'] = 'Are you sure you want to delete this persona?';
$string['areyousuredeletetemplate'] = 'This will remove the global template for all AI chats on the whole site. Are you sure you want to delete this template?';
$string['awaitanswer'] = 'AI generating...';
$string['backtochat'] = 'Back to chat';
$string['chatwindow'] = 'Open as chat window';
$string['codeexecution'] = 'Code execution';
$string['codeexecutioninstance'] = 'Code execution';
$string['codeexecutioninstance_help'] = 'If enabled, executable JavaScript code blocks in AI answers get a button to run the code in the browser, for example to display function graphs, 3D plots or chemical structure formulas. If disabled, the code execution is not delivered for this chat.';
$string['codeexecutionprompt'] = 'System prompt for code execution';
$string['codeexecutionprompt_desc'] = 'Instruction added to the system prompt of the chat when code execution is enabled. It tells the AI which JavaScript environment and libraries are available in the browser. Leave it empty to use the default prompt, which is updated together with the plugin:{$a}';
$string['delete'] = 'Delete current dialog';
$string['deletetemplate'] = 'Delete template';
$string['deletewarning'] = 'Are you sure you want to delete this conversation? The conversation will be permanently hidden from you, but will remain stored in the system.';
$string['disabled'] = 'disabled';
$string['disabletextoutput'] = 'Disable text output of executed code';
$string['disabletextoutput_desc'] = 'If enabled, the text output of executed code (e.g. results of calculations) is not shown, only graphics are displayed.';
$string['dockright'] = 'Dock on the right';
$string['duplicatepersonaname'] = '{$a} - copy';
$string['editpersonatitle'] = 'Edit persona';
$string['enablecodeexecution'] = 'Enable code execution';
$string['enablecodeexecution_desc'] = 'Executable JavaScript code blocks in AI answers get a button to run the code in the browser of the user (isolated sandbox). Graphs, sliders, 3D plots (JSXGraph), chemical structure formulas (SmilesDrawer, RDKit.js) and calculations (math.js) are displayed in the chat, each library is only loaded if the code needs it. Requires the capability block/ai_chat:executecode. Teachers can disable it for single chats in the chat options.';
$string['enabled'] = 'enabled';
$string['error_managepersonanotallowed'] = 'You do not have the permission to manage this persona.';
$string['error_viewpersonanotallowed'] = 'You do not have the permission to view this persona.';
$string['erroremptyprompt'] = 'Please enter a non-empty prompt';
$string['errorformfieldempty'] = 'The field must not be empty';
$string['errorhistorycontextmax'] = 'History must be a number and bigger than 0';
$string['errorname'] = 'Name can\'t be empty';
$string['errornotallowedtochangetype'] = 'You are not allowed to change the type of the persona';
$string['errorpersonanotfound'] = 'Persona with the specified ID not found in the database.';
$string['errorprompt'] = 'Prompt can\'t be empty';
$string['errorpromptdataurl'] = 'The prompt may contain only formatted text. Multimedia content is not allowed.';
$string['erroruserinfo'] = 'Userinfo can\'t be empty';
$string['errorwithcode'] = 'An error occurred with code {$a}';
$string['exception_aicontextidmissing'] = 'Cannot find an AI context record with the given id';
$string['exception_aicontextnotfound'] = 'Could not find request AI context record';
$string['executecode'] = 'Calculate & display';
$string['executiondone'] = 'Done.';
$string['executionerror'] = 'The code could not be executed.';
$string['executionframe'] = 'Result of the executed code';
$string['executionnavigation'] = 'The code tried to leave the sandbox and has been stopped.';
$string['executionoutputtruncated'] = 'The output has been truncated.';
$string['executionrunning'] = 'Calculating...';
$string['executionstop'] = 'Stop';
$string['executionstopped'] = 'The calculation has been stopped.';
$string['executiontimeout'] = 'The calculation took too long and has been stopped.';
$string['floatingbuttontitle'] = 'AI Chat bot';
$string['hidecode'] = 'Hide code';
$string['hideoutput'] = 'Hide output';
$string['history'] = 'History';
$string['historycontextmax'] = 'Amount of last messages sent along for context';
$string['historylengthinfo'] = 'Number of previous messages that are sent to the AI as conversation context.';
$string['input'] = 'Send a message to the AI';
$string['linktomanageaicontextpage'] = 'Link to the AI context management page';
$string['manageaicontext'] = 'Manage additional AI context';
$string['managepersona'] = 'Manage personas';
$string['modeagent'] = 'Agent';
$string['modechat'] = 'Chat';
$string['modeinfo'] = 'Click to toggle between "chat" and "agent" mode';
$string['name'] = 'Name';
$string['newdialog'] = 'New AI Chat';
$string['newpersonadefaultname'] = 'New persona';
$string['newpersonadefaultprompt'] = 'You are a new persona without any specific instructions. Answer as helpfully as possible.';
$string['newpersonadefaultuserinfo'] = 'New persona display information';
$string['nohistory'] = 'Chat history not found';
$string['nopersona'] = 'No persona';
$string['notice'] = 'Notice';
$string['openfull'] = 'Use full width';
$string['pagetypes'] = 'Page types on which the context should be injected automatically';
$string['personabannerinfo'] = 'The chat is currently using this persona';
$string['personainfomodalpersonalink'] = 'What is a persona?';
$string['personainfomodaltitle'] = 'Persona information';
$string['personalink'] = 'Infolink to personas';
$string['personaprompt'] = 'Persona prompt';
$string['personaprompt_help'] = 'You can use a full text editor for formatting your persona prompt. Please consider that the complete formatting will be sent as HTML to the external AI system.<br/>For best results it is recommended to use only basic formatting that helps to structure the prompt.';
$string['personatemplateditwarning'] = 'You are editing a global persona template. Changes will affect all AI chats who use this persona.';
$string['pluginname'] = 'AI Chat';
$string['pluginname_userfaced'] = 'AI chatbot';
$string['preferences'] = 'Preferences';
$string['privacy:metadata:block_ai_chat_personas'] = 'Personas created by the user. Conversations are saved by local_ai_manager.';
$string['privacy:metadata:block_ai_chat_personas:name'] = 'The name of the persona';
$string['privacy:metadata:block_ai_chat_personas:prompt'] = 'The prompt of the persona that is sent to the external AI system';
$string['privacy:metadata:block_ai_chat_personas:userid'] = 'The ID of the user who created the persona';
$string['privacy:metadata:block_ai_chat_personas:userinfo'] = 'The information about the persona shown to the users of the chat';
$string['privacy:personas'] = 'Personas';
$string['prompt'] = 'Prompt';
$string['purposeplacedescription_mainwindow'] = 'Chat functionality in the main window';
$string['ragsourcecomplete'] = 'read fully';
$string['ragsourceslabel'] = 'Sources provided for this answer';
$string['ragsourcesmore'] = 'Show more sources';
$string['ragsourcesunavailablelabel'] = 'These selected sources could not be used for this answer:';
$string['ragsourceunavailable_indexing'] = 'it is being prepared for your AI model right now, please try again later.';
$string['ragsourceunavailable_nocontent'] = 'its content could not be read.';
$string['ragsourceunavailable_othermodel'] = 'it is not prepared for your AI model. Ask the person managing the sources of the course to index it with your AI model.';
$string['ragsourceunavailable_unknown'] = 'it cannot be used right now.';
$string['replacehelp'] = 'Replace help button with block_ai_chat button';
$string['schoolcoordinatesystem'] = 'Enforce school coordinate system';
$string['schoolcoordinatesystem_desc'] = 'Graphs created with JSXGraph are drawn in a coordinate system as used at school: axes with arrows and the labels x and y, unit ticks, a squared grid and equal scaling of both axes. Boards without axes (e.g. 3D plots) are not changed.';
$string['selectpersona'] = 'Select persona';
$string['showcode'] = 'Show code';
$string['showhistory'] = 'Show history';
$string['showonpagetypes'] = 'Pagetypes on which the chat bot floating button should be shown';
$string['showonpagetypesdesc'] = 'Insert a list of page types (one string per line) on which the floating button should be shown. Insert "*" to always show the block.';
$string['showoutput'] = 'Show output';
$string['suggestionaccept'] = 'Accept suggestion';
$string['suggestiondecline'] = 'Decline suggestion';
$string['suggestionexplanation'] = 'Explanation';
$string['suggestionfieldname'] = 'Settingname';
$string['suggestionlabel'] = 'Suggestion';
$string['suggestiontarget'] = 'Target field';
$string['templatepersonas'] = 'System templates';
$string['toolsofaibutton'] = 'AI tools accessible via the AI button: {$a}';
$string['type'] = 'Persona type';
$string['typetemplate'] = 'Global template';
$string['typeuser'] = 'User persona';
$string['userinfo'] = 'Info shown to users';
$string['userpersonas'] = 'My personas';
$string['yesterday'] = 'Yesterday';
