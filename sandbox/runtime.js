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
 * Runtime of the code execution sandbox: executes one AI generated JavaScript code block.
 *
 * Runs inside the sandboxed iframe delivered by sandbox/frame.php (opaque origin, no AMD loader). Loads only the
 * libraries the code refers to, provides a small helper API and reports output, errors and its height to the chat.
 *
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/* eslint-disable promise/avoid-new, promise/no-native */
// Without AMD loader and core/* modules here, library callbacks are wrapped in native promises.
(() => {
    'use strict';

    const config = document.currentScript.dataset;
    const schoolAxes = config.schoolAxes === '1';
    const textOutput = config.textOutput === '1';

    /** Maximum duration of one synchronous slice of loop iterations before the code is stopped. */
    const SLICE_LIMIT = 5000;
    const MAX_OUTPUT_LENGTH = 20000;
    const GUARD_NAME = '__aichatLoopGuard';
    const LOOP_TYPES = new Set(['ForStatement', 'ForInStatement', 'ForOfStatement', 'WhileStatement', 'DoWhileStatement']);

    /** Library files by library name, loaded only if the code refers to the library. */
    const LIBRARIES = {
        acorn: {scripts: ['acorn/acorn.js']},
        jsxgraph: {scripts: ['jsxgraph/jsxgraphcore.js'], styles: ['jsxgraph/jsxgraph.css']},
        mathjs: {scripts: ['mathjs/math.js']},
        smilesdrawer: {scripts: ['smilesdrawer/smiles-drawer.min.js']},
    };

    /**
     * Patterns detecting which libraries the code needs. Loops need acorn to add the loop guard.
     *
     * Only loops in the code itself are guarded: code created at runtime (eval, Function constructor) and endless
     * timers are not, they can freeze the browser tab of the user until the chat removes the iframe.
     */
    const DETECTORS = {
        acorn: /\b(for|while|do)\b/,
        jsxgraph: /\b(JXG|createBoard)\b/,
        mathjs: /\bmath\s*\./,
        smilesdrawer: /\b(showMolecule|SmilesDrawer)\b/,
    };

    let output = null;
    let started = false;
    let outputLength = 0;
    let boardCount = 0;
    let rdkit = null;

    const post = (message) => window.parent.postMessage(message, config.parentOrigin);

    const postError = (error) => {
        const message = error instanceof Error ? `${error.name}: ${error.message}` : String(error);
        post({type: 'error', message: message.slice(0, 2000)});
    };

    /**
     * Error thrown by the loop guard, it must not be caught by the executed code to stop it.
     */
    class LoopGuardError extends Error {
        constructor() {
            super('Execution stopped');
            this.name = 'LoopGuardError';
        }
    }

    let sliceStart = 0;
    let guardTripped = false;
    Object.defineProperty(window, GUARD_NAME, {
        value: () => {
            if (guardTripped) {
                throw new LoopGuardError();
            }
            const now = performance.now();
            if (sliceStart === 0) {
                sliceStart = now;
                // The slice ends as soon as the code yields to the event loop.
                setTimeout(() => {
                    sliceStart = 0;
                }, 0);
            } else if (now - sliceStart > SLICE_LIMIT) {
                guardTripped = true;
                post({type: 'timeout'});
                throw new LoopGuardError();
            }
        },
    });

    /**
     * Adds a guard call to the body of every loop, so endless loops cannot freeze the browser tab.
     *
     * Sandboxed iframes may share the process and the main thread with the chat page (e.g. Firefox, Safari), so the
     * iframe cannot simply be terminated from outside like a worker.
     *
     * @param {string} code the code
     * @returns {string} the instrumented code
     */
    const addLoopGuards = (code) => {
        const ast = window.acorn.parse(code, {
            ecmaVersion: 'latest',
            sourceType: 'script',
            allowAwaitOutsideFunction: true,
            allowReturnOutsideFunction: true,
        });
        const call = `${GUARD_NAME}();`;
        const inserts = [];
        const visit = (node) => {
            if (LOOP_TYPES.has(node.type)) {
                if (node.body.type === 'BlockStatement') {
                    inserts.push([node.body.start + 1, call]);
                } else {
                    inserts.push([node.body.start, `{${call}`], [node.body.end, '}']);
                }
            }
            Object.values(node).forEach((value) => {
                if (Array.isArray(value)) {
                    value.filter((child) => child && typeof child.type === 'string').forEach(visit);
                } else if (value && typeof value.type === 'string') {
                    visit(value);
                }
            });
        };
        visit(ast);
        inserts.sort((a, b) => b[0] - a[0]);
        return inserts.reduce((result, [position, text]) => result.slice(0, position) + text + result.slice(position), code);
    };

    const loadScript = (path) => new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = config.assetUrl + path;
        script.onload = resolve;
        script.onerror = () => reject(new Error(`Could not load ${path}`));
        document.head.appendChild(script);
    });

    const loadStyle = (path) => new Promise((resolve, reject) => {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = config.assetUrl + path;
        link.onload = resolve;
        link.onerror = () => reject(new Error(`Could not load ${path}`));
        document.head.appendChild(link);
    });

    const loadLibraries = (code) => Promise.all(
        Object.entries(DETECTORS)
            .filter(([, pattern]) => pattern.test(code))
            .flatMap(([name]) => [
                ...LIBRARIES[name].scripts.map(loadScript),
                ...(LIBRARIES[name].styles ?? []).map(loadStyle),
            ])
    );

    const formatValue = (value) => {
        if (typeof value === 'string') {
            return value;
        }
        if (value instanceof Error) {
            return `${value.name}: ${value.message}`;
        }
        // Objects with an own string representation, e.g. fractions or matrices of math.js.
        if (value !== null && typeof value === 'object' && !Array.isArray(value)
                && value.toString !== Object.prototype.toString) {
            return String(value);
        }
        try {
            return JSON.stringify(value) ?? String(value);
        } catch (error) {
            return String(value);
        }
    };

    const print = (...values) => {
        if (!textOutput || outputLength >= MAX_OUTPUT_LENGTH) {
            return;
        }
        let text = values.map(formatValue).join(' ') + '\n';
        if (outputLength + text.length > MAX_OUTPUT_LENGTH) {
            text = text.slice(0, MAX_OUTPUT_LENGTH - outputLength);
            post({type: 'output', text, truncated: true});
        } else {
            post({type: 'output', text});
        }
        outputLength += text.length;
    };

    const isPlainObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);

    const deepMerge = (...objects) => objects.reduce((result, object) => {
        Object.entries(object).forEach(([key, value]) => {
            result[key] = isPlainObject(value) && isPlainObject(result[key]) ? deepMerge(result[key], value) : value;
        });
        return result;
    }, {});

    const SCHOOL_TICKS = {ticksDistance: 1, insertTicks: false, minorTicks: 0, drawZero: false, majorHeight: 8};
    const SCHOOL_AXES = {
        grid: true,
        keepAspectRatio: true,
        defaultAxes: {
            x: {name: 'x', withLabel: true, label: {position: 'rt', offset: [-12, 12]}, ticks: SCHOOL_TICKS},
            y: {name: 'y', withLabel: true, label: {position: 'rt', offset: [10, -8]}, ticks: SCHOOL_TICKS},
        },
    };

    /**
     * Creates a JSXGraph board below the previous output.
     *
     * @param {Object} options attributes for JXG.JSXGraph.initBoard and the optional height of the board in pixels
     * @returns {Object} the board
     */
    const createBoard = (options = {}) => {
        const {height, ...attributes} = options;
        const container = document.createElement('div');
        container.id = `board${++boardCount}`;
        container.className = 'jxgbox board';
        container.style.height = `${Number(height) > 0 ? Number(height) : Math.min(output.clientWidth || 400, 420)}px`;
        output.appendChild(container);
        let boardattributes = deepMerge({boundingbox: [-6, 6, 6, -6], axis: true, showCopyright: false}, attributes);
        // 3D views and constructions without axes are left as they are.
        if (schoolAxes && boardattributes.axis !== false) {
            boardattributes = deepMerge(boardattributes, SCHOOL_AXES);
        }
        return window.JXG.JSXGraph.initBoard(container.id, boardattributes);
    };

    /**
     * Draws a chemical structure formula with SmilesDrawer.
     *
     * @param {string} smiles the SMILES string
     * @param {string} legend optional caption
     * @returns {Promise} resolved when the formula has been drawn
     */
    const showMolecule = (smiles, legend = '') => new Promise((resolve, reject) => {
        const figure = document.createElement('figure');
        figure.className = 'molecule';
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        figure.appendChild(svg);
        if (legend) {
            const caption = document.createElement('figcaption');
            caption.textContent = legend;
            figure.appendChild(caption);
        }
        output.appendChild(figure);
        window.SmilesDrawer.parse(String(smiles), (tree) => {
            new window.SmilesDrawer.SvgDrawer({width: 320, height: 240}).draw(tree, svg, 'light');
            resolve();
        }, () => {
            figure.remove();
            reject(new Error(`Invalid SMILES: ${smiles}`));
        });
    });

    /**
     * Loads RDKit.js (WebAssembly, large), only for molecule properties SmilesDrawer cannot provide.
     *
     * @returns {Promise<Object>} the RDKit module
     */
    const loadRDKit = () => {
        if (!rdkit) {
            const base = `${config.assetUrl}rdkit/`;
            rdkit = loadScript('rdkit/RDKit_minimal.js')
                .then(() => window.initRDKitModule({locateFile: (file) => base + file}));
        }
        return rdkit;
    };

    const run = async(code) => {
        try {
            await loadLibraries(code);
            const executable = window.acorn ? addLoopGuards(code) : code;
            const AsyncFunction = (async() => undefined).constructor;
            await new AsyncFunction(executable)();
            post({type: 'done'});
        } catch (error) {
            if (!(error instanceof LoopGuardError)) {
                postError(error);
            }
        }
    };

    Object.assign(window, {createBoard, showMolecule, loadRDKit, print});
    ['log', 'info', 'warn', 'error'].forEach((method) => {
        window.console[method] = print;
    });

    window.addEventListener('error', (event) => {
        if (!(event.error instanceof LoopGuardError)) {
            postError(event.error ?? event.message);
        }
    });
    window.addEventListener('unhandledrejection', (event) => {
        if (!(event.reason instanceof LoopGuardError)) {
            postError(event.reason);
        }
    });

    window.addEventListener('message', (event) => {
        if (started || event.source !== window.parent || event.origin !== config.parentOrigin) {
            return;
        }
        if (event.data?.type === 'run' && typeof event.data.code === 'string') {
            started = true;
            run(event.data.code);
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        output = document.getElementById('output');
        // The document is at least as high as the iframe, so measure the content instead.
        new ResizeObserver(() => post({type: 'resize', height: Math.ceil(output.getBoundingClientRect().height)}))
            .observe(output);
        post({type: 'ready'});
    });
})();
