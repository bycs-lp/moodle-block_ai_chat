Libraries of the code execution sandbox (sandbox/frame.php)
============================================================

The files are served by sandbox/asset.php and loaded inside the sandboxed iframe only. Every library is
loaded only if the executed code needs it. Do not edit the files manually.

The libraries are npm dependencies of the plugin (package.json), their exact versions and checksums are
pinned in package-lock.json. scripts/update-thirdparty.mjs copies the files unmodified from node_modules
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
npm audit for all dependencies including sass (also weekly, so new vulnerabilities are reported without
new commits).

Update
------
The workflow .github/workflows/thirdparty.yml (job "update") runs weekly and can be started manually
(Actions > Third-party libraries > Run workflow). It updates all libraries to their latest versions, the
development dependencies (sass) within their version range, fixes vulnerable indirect dependencies (npm
audit fix), runs the script and opens the pull request "Update the bundled libraries" (branch
thirdparty-update). The next run updates this pull request. For the pull request:
1. Check the changes of the copyright notes and licenses and update thirdpartylibs.xml if necessary.
2. Test all examples of the default prompt (graph with slider, 3D plot, structure formula, math.js, RDKit).
3. Merge the pull request.
Pull requests created by workflows do not start other workflows. To run the checks (ci.yml, thirdparty.yml)
for the pull request, close and reopen it.

Requirements in the repository settings: "Allow GitHub Actions to create and approve pull requests"
(Settings > Actions > General) enabled, Dependabot security updates disabled (they would open pull requests
without the bundled files). Dependabot alerts can stay enabled, they only notify.

Manual update of a library:
1. Update the version in package.json (exact version), e.g. for JSXGraph:
   npm install --save-exact jsxgraph@<version>
   This updates the files in thirdparty/ (postinstall).
2. Check the copyright notes and licenses and test the examples as described above.
3. Commit the changes of package.json, package-lock.json, thirdparty/, thirdpartylibs.xml and
   asset_resolver.php.
