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
 * Tests for the asset resolver of the code execution libraries.
 *
 * @package    block_ai_chat
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(asset_resolver::class)]
final class asset_resolver_test extends \basic_testcase {
    /** @var string temporary thirdparty directory */
    private string $basedir;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->basedir = make_request_directory() . '/thirdparty';
        mkdir($this->basedir . '/jsxgraph/sub', 0777, true);
        mkdir($this->basedir . '/rdkit');
        mkdir($this->basedir . '/other');
        file_put_contents($this->basedir . '/jsxgraph/jsxgraphcore.js', 'js');
        file_put_contents($this->basedir . '/jsxgraph/jsxgraph.css', 'css');
        file_put_contents($this->basedir . '/jsxgraph/LICENSE.MIT', 'license');
        file_put_contents($this->basedir . '/jsxgraph/.hidden.js', 'hidden');
        file_put_contents($this->basedir . '/jsxgraph/sub/nested.js', 'nested');
        file_put_contents($this->basedir . '/rdkit/RDKit_minimal.wasm', 'wasm');
        file_put_contents($this->basedir . '/other/file.js', 'other');
        file_put_contents($this->basedir . '/secret.js', 'secret');
    }

    /**
     * Tests that only allowed files of allowed libraries are resolved.
     *
     * @param string $relativepath the requested path
     * @param string|null $expected the expected path relative to the base dir, null if it must not be served
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('resolve_provider')]
    public function test_resolve(string $relativepath, ?string $expected): void {
        $resolver = new asset_resolver($this->basedir);
        $expectedpath = $expected === null ? null : realpath($this->basedir . '/' . $expected);
        $this->assertSame($expectedpath, $resolver->resolve($relativepath));
    }

    /**
     * Data provider for test_resolve.
     *
     * @return array test cases
     */
    public static function resolve_provider(): array {
        return [
            'script' => ['jsxgraph/jsxgraphcore.js', 'jsxgraph/jsxgraphcore.js'],
            'stylesheet' => ['jsxgraph/jsxgraph.css', 'jsxgraph/jsxgraph.css'],
            'wasm file' => ['rdkit/RDKit_minimal.wasm', 'rdkit/RDKit_minimal.wasm'],
            'missing file' => ['jsxgraph/missing.js', null],
            'extension not allowed' => ['jsxgraph/LICENSE.MIT', null],
            'hidden file' => ['jsxgraph/.hidden.js', null],
            'nested file' => ['jsxgraph/sub/nested.js', null],
            'library not allowed' => ['other/file.js', null],
            'traversal' => ['jsxgraph/../secret.js', null],
            'traversal into library' => ['rdkit/../jsxgraph/jsxgraphcore.js', null],
            'absolute path' => ['/jsxgraph/jsxgraphcore.js', null],
            'empty' => ['', null],
        ];
    }

    /**
     * Tests that all files loaded by the sandbox runtime are bundled and served.
     */
    public function test_bundled_files_are_resolvable(): void {
        $resolver = new asset_resolver();
        $files = ['acorn/acorn.js', 'jsxgraph/jsxgraphcore.js', 'jsxgraph/jsxgraph.css', 'mathjs/math.js',
            'smilesdrawer/smiles-drawer.min.js', 'rdkit/RDKit_minimal.js', 'rdkit/RDKit_minimal.wasm'];
        foreach ($files as $file) {
            $this->assertNotNull($resolver->resolve($file), $file);
        }
    }
}
