Libraries of the code execution sandbox (sandbox/frame.php)
============================================================

The files are served by sandbox/asset.php and loaded inside the sandboxed iframe only. Every library is
loaded only if the executed code needs it. Keep the files unmodified.

Update
------
1. Download the new versions in an empty directory:
   npm install jsxgraph smiles-drawer mathjs acorn
2. Copy the files:
   - node_modules/jsxgraph/distrib/{jsxgraphcore.js,jsxgraph.css,LICENSE.MIT,LICENSE.LGPL} -> jsxgraph/
   - node_modules/smiles-drawer/dist/smiles-drawer.min.js -> smilesdrawer/
     node_modules/smiles-drawer/LICENSE.md -> smilesdrawer/LICENSE
   - node_modules/mathjs/lib/browser/math.js, node_modules/mathjs/{LICENSE,NOTICE} -> mathjs/
   - node_modules/acorn/dist/acorn.js, node_modules/acorn/LICENSE -> acorn/
   - RDKit.js: RDKit_minimal.js and RDKit_minimal.wasm of the npm package @rdkit/rdkit (dist/) -> rdkit/
3. Remove the "//# sourceMappingURL=" lines from math.js and smiles-drawer.min.js (the maps are not bundled).
4. Update the versions in thirdpartylibs.xml and the constant REVISION in
   classes/local/code_execution/asset_resolver.php (invalidates the browser caches).
5. Test all examples of the default prompt (graph with slider, 3D plot, structure formula, math.js, RDKit).
