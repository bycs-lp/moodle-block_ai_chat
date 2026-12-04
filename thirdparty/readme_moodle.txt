Libraries of the code execution sandbox (sandbox/frame.php)
============================================================

The files are served by sandbox/asset.php and loaded inside the sandboxed iframe only. Every library is
loaded only if the executed code needs it. Do not edit the files manually.

The libraries are npm dependencies of the plugin (package.json), their exact versions and checksums are
pinned in npm-shrinkwrap.json. scripts/update-thirdparty.mjs copies the files from node_modules to this
directory, removes the "//# sourceMappingURL=" lines (the maps are not bundled), updates the versions in
thirdpartylibs.xml and the constant REVISION in classes/local/code_execution/asset_resolver.php
(invalidates the browser caches). The license of RDKit.js (rdkit/LICENSE) is not part of the npm package
and is kept from the RDKit repository (https://github.com/rdkit/rdkit/blob/master/license.txt).

Reproduce the bundled files
---------------------------
In the plugin directory (Node.js version of Moodle, see .nvmrc of Moodle):
   npm ci
npm ci runs the script as postinstall step. git status must not show changes in thirdparty/ afterwards.

Update
------
1. Update the version of a library in package.json (exact version), e.g. for JSXGraph:
   npm install --save-exact jsxgraph@<version>
   This updates npm-shrinkwrap.json and the files in thirdparty/ (postinstall).
2. Check the changes of the copyright notes and licenses and update thirdpartylibs.xml if necessary.
3. Test all examples of the default prompt (graph with slider, 3D plot, structure formula, math.js, RDKit).
