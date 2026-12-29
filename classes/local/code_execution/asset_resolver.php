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

/**
 * Resolves requested files of the libraries bundled for the code execution sandbox.
 *
 * @package    block_ai_chat
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class asset_resolver {
    /** @var string Revision of the bundled libraries, bump on every library update to invalidate browser caches. */
    public const REVISION = 'jsxgraph-1.14.3-smilesdrawer-2.4.2-mathjs-15.3.0-rdkit-2026.9.1-acorn-8.19.0';

    /** @var string[] Library directories below thirdparty/ that may be served. */
    public const LIBRARIES = ['acorn', 'jsxgraph', 'mathjs', 'rdkit', 'smilesdrawer'];

    /** @var array<string, string> Allowed file extensions and their mime types. */
    public const MIMETYPES = [
        'css' => 'text/css',
        'js' => 'text/javascript',
        'wasm' => 'application/wasm',
    ];

    /** @var string Absolute path of the thirdparty directory. */
    private string $basedir;

    /**
     * Constructor.
     *
     * @param string|null $basedir directory containing the library directories, defaults to the plugin's thirdparty dir
     */
    public function __construct(?string $basedir = null) {
        $this->basedir = $basedir ?? dirname(__DIR__, 3) . '/thirdparty';
    }

    /**
     * Resolves a requested path of the form "<library>/<file>" to an absolute file path.
     *
     * @param string $relativepath the requested path
     * @return string|null absolute path of the file or null if the path must not be served
     */
    public function resolve(string $relativepath): ?string {
        if (!preg_match('#^([a-z]+)/([A-Za-z0-9_+-][A-Za-z0-9_.+-]*)$#', $relativepath, $matches)) {
            return null;
        }
        [, $library, $filename] = $matches;
        if (!in_array($library, self::LIBRARIES, true) || self::get_mimetype($filename) === null) {
            return null;
        }
        $librarydir = realpath($this->basedir . '/' . $library);
        $path = realpath($this->basedir . '/' . $library . '/' . $filename);
        if ($librarydir === false || $path === false || !is_file($path) || !str_starts_with($path, $librarydir . '/')) {
            return null;
        }
        return $path;
    }

    /**
     * Returns the mime type for a file name or null if the extension is not allowed.
     *
     * @param string $filename the file name
     * @return string|null the mime type
     */
    public static function get_mimetype(string $filename): ?string {
        return self::MIMETYPES[strtolower(pathinfo($filename, PATHINFO_EXTENSION))] ?? null;
    }

    /**
     * Returns the base URL under which the library files are served.
     *
     * @return string URL ending with a slash, followed by "<library>/<file>"
     */
    public static function get_base_url(): string {
        global $CFG;
        return $CFG->wwwroot . '/blocks/ai_chat/sandbox/asset.php/' . self::REVISION . '/';
    }
}
