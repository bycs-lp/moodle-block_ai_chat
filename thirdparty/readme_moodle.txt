Libraries of the code execution sandbox (sandbox/frame.php)
============================================================

The files are served by sandbox/asset.php and loaded inside the sandboxed iframe only. Every library is
loaded only if the executed code needs it. Do not edit the files manually.

The libraries are npm dependencies of the plugin (package.json), their exact versions and checksums are
pinned in npm-shrinkwrap.json. scripts/update-thirdparty.mjs copies the files unmodified from node_modules
to this directory, updates the versions in thirdpartylibs.xml and the constant REVISION in
classes/local/code_execution/asset_resolver.php (invalidates the browser caches). The source maps are not
bundled, the "//# sourceMappingURL=" lines are kept so the files stay identical to the npm packages. The
license of RDKit.js (rdkit/LICENSE) is not part of the npm package and is kept from the RDKit repository
(https://github.com/rdkit/rdkit/blob/master/license.txt).

Reproduce the bundled files
---------------------------
In the plugin directory (Node.js version of Moodle, see .nvmrc of Moodle):
   npm ci
npm ci runs the script as postinstall step. git status must not show changes in thirdparty/ afterwards.
The workflow .github/workflows/thirdparty.yml checks this on every push and pull request and runs
npm audit for the libraries (also weekly, so new vulnerabilities are reported without new commits).

Update
------
Dependabot (.github/dependabot.yml) opens pull requests for new versions and security fixes. They only
change package.json and npm-shrinkwrap.json, so the check of thirdparty.yml fails until the bundled files
are updated. Manual updates start at step 2.
1. Check out the branch of the pull request.
2. Update the version of a library in package.json (exact version), e.g. for JSXGraph:
   npm install --save-exact jsxgraph@<version>
   For a Dependabot pull request run npm ci instead. Both update the files in thirdparty/ (postinstall).
3. Check the changes of the copyright notes and licenses and update thirdpartylibs.xml if necessary.
4. Test all examples of the default prompt (graph with slider, 3D plot, structure formula, math.js, RDKit).
5. Commit the changes of thirdparty/, thirdpartylibs.xml and asset_resolver.php.
