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
 * Copies the libraries of the code execution sandbox from node_modules to thirdparty/.
 *
 * The versions are pinned in npm-shrinkwrap.json. The script also updates the versions in thirdpartylibs.xml and the
 * cache revision \block_ai_chat\local\code_execution\asset_resolver::REVISION. Runs automatically after npm install.
 *
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import fs from 'fs';
import path from 'path';
import {fileURLToPath} from 'url';

const rootDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

/**
 * Libraries in the order of the revision string: target directory below thirdparty/, npm package, the files to
 * copy (source path in the package => target file name) and files of the directory not provided by the package.
 */
const LIBRARIES = [
    {
        location: 'jsxgraph',
        packageName: 'jsxgraph',
        files: {
            'distrib/jsxgraphcore.js': 'jsxgraphcore.js',
            'distrib/jsxgraph.css': 'jsxgraph.css',
            'distrib/LICENSE.MIT': 'LICENSE.MIT',
            'distrib/LICENSE.LGPL': 'LICENSE.LGPL',
        },
    },
    {
        location: 'smilesdrawer',
        packageName: 'smiles-drawer',
        files: {
            'dist/smiles-drawer.min.js': 'smiles-drawer.min.js',
            'LICENSE.md': 'LICENSE',
        },
    },
    {
        location: 'mathjs',
        packageName: 'mathjs',
        files: {
            'lib/browser/math.js': 'math.js',
            // Referenced by the header of math.js: licenses of the libraries bundled into math.js.
            'lib/browser/math.js.LICENSE.txt': 'math.js.LICENSE.txt',
            'LICENSE': 'LICENSE',
            'NOTICE': 'NOTICE',
        },
    },
    {
        location: 'rdkit',
        packageName: '@rdkit/rdkit',
        files: {
            'dist/RDKit_minimal.js': 'RDKit_minimal.js',
            'dist/RDKit_minimal.wasm': 'RDKit_minimal.wasm',
        },
        // The npm package contains no license file, it is taken from the RDKit repository.
        keep: ['LICENSE'],
    },
    {
        location: 'acorn',
        packageName: 'acorn',
        files: {
            'dist/acorn.js': 'acorn.js',
            'LICENSE': 'LICENSE',
        },
    },
];

/**
 * Returns the version of a package pinned in npm-shrinkwrap.json and checks that it is installed.
 *
 * @param {string} packageName the npm package name
 * @returns {string} the version
 */
const getPackageVersion = (packageName) => {
    const shrinkwrap = JSON.parse(fs.readFileSync(path.join(rootDir, 'npm-shrinkwrap.json'), 'utf-8'));
    const version = shrinkwrap.packages[`node_modules/${packageName}`]?.version;
    if (!version) {
        throw new Error(`${packageName} is not a dependency in package.json / npm-shrinkwrap.json.`);
    }
    const installed = JSON.parse(
        fs.readFileSync(path.join(rootDir, 'node_modules', packageName, 'package.json'), 'utf-8')
    ).version;
    if (installed !== version) {
        throw new Error(`${packageName} ${installed} is installed, but ${version} is pinned. Run npm ci.`);
    }
    return version;
};

/**
 * Replaces the content of a library directory with the unmodified files of the npm package.
 *
 * The files are kept byte-identical to the package, so they can be verified against npm-shrinkwrap.json. Source map
 * references stay, the maps are not bundled and are only requested by the browser developer tools.
 *
 * @param {Object} library the library definition
 */
const copyLibrary = (library) => {
    const targetDir = path.join(rootDir, 'thirdparty', library.location);
    const keep = new Set(library.keep ?? []);
    fs.mkdirSync(targetDir, {recursive: true});
    fs.readdirSync(targetDir).filter((file) => !keep.has(file)).forEach((file) => {
        fs.rmSync(path.join(targetDir, file), {recursive: true, force: true});
    });
    Object.entries(library.files).forEach(([source, target]) => {
        const content = fs.readFileSync(path.join(rootDir, 'node_modules', library.packageName, source));
        // Written instead of copied, so file modes of the package (e.g. executable bits) are not taken over.
        fs.writeFileSync(path.join(targetDir, target), content, {mode: 0o644});
    });
};

/**
 * Replaces the first match of a pattern in a file and fails if there is none.
 *
 * @param {string} file the path relative to the plugin root
 * @param {RegExp} pattern the pattern, group 1 and 3 are kept, group 2 is replaced
 * @param {string} value the new value of group 2
 */
const replaceInFile = (file, pattern, value) => {
    const filePath = path.join(rootDir, file);
    const content = fs.readFileSync(filePath, 'utf-8');
    if (!pattern.test(content)) {
        throw new Error(`${pattern} not found in ${file}.`);
    }
    fs.writeFileSync(filePath, content.replace(pattern, (match, before, old, after) => before + value + after));
};

const revision = [];
LIBRARIES.forEach((library) => {
    const version = getPackageVersion(library.packageName);
    copyLibrary(library);
    replaceInFile(
        'thirdpartylibs.xml',
        new RegExp(`(<location>thirdparty/${library.location}</location>[\\s\\S]*?<version>)([^<]*)(</version>)`),
        version
    );
    revision.push(`${library.location}-${version}`);
    console.log(`${library.packageName} ${version} -> thirdparty/${library.location}`); // eslint-disable-line no-console
});
replaceInFile(
    'classes/local/code_execution/asset_resolver.php',
    /(public const REVISION = ')([^']*)(';)/,
    revision.join('-')
);
