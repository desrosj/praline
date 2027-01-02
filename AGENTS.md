# Working on Praline

Praline is a WordPress plugin that serves a site as Markdown for [BonBon](https://github.com/scripting/bonBon). `README.md` says what it does; this file holds what isn't obvious from the code.

## Checks

- `composer phpcs`: coding standards.
- `composer test`: PHPUnit. Needs the WordPress test suite: `WP_TESTS_DIR`, a wordpress-develop checkout around the plugin, or `bin/install-wp-tests.sh`.
- `composer test:e2e`: a real site on PHP's built-in server. The plugin must be a real copy in `wp-content/plugins/praline`, not a symlink. Also run it with `E2E_SUBDIRECTORY=/blog`, and with `E2E_WITH_MARKDOWN_ALTERNATE=1`.

## Conventions

- Write the failing test first.
- Each part is a class in `src/` with a `register()` method, started in `Plugin::boot()` and listed in `PluginTest`.
- Anything stored is deleted in `uninstall.php`, with a test in `UninstallTest`. That file can't use the plugin's classes, so names are written out.
- Anything new at the top level that isn't part of the plugin goes in both `.distignore` and `.gitattributes`.
- Don't edit `vendor-prefixed/`; Strauss generates it.
- User-facing changes go under `## Unreleased` in `CHANGELOG.md`, and in `README.md` and `readme.txt` where they apply.

## Branches and pull requests

- Name a branch for what it does, such as `claude/manage-bonbon-json-file`. Never use a generated name.
- Keep pull requests small, one concern each. Stack the ones that depend on each other, and say the order in each.
- CI runs only on pull requests into `main`. For a stacked one, run the workflows on its branch by hand (`workflow_dispatch`).

## bonbon.json

`/.well-known/bonbon.json` tells BonBon about a site. Decided in [#40](https://github.com/desrosj/praline/issues/40):

- It has to be a real file. Some hosts answer a missing `.json` file with a 404 before WordPress runs. `Router` answers the same address as a fallback.
- Praline writes it on activation, or once after an update. A file that's already there is skipped.
- A hash of the expected settings is stored. A file that doesn't match was changed by someone else: never write to it or delete it, except when an administrator confirms the Reset button in the Praline section of Settings → Reading. That section and Site Health both say when the file differs.
- A file that was deleted isn't brought back.
- Site Health checks the file and its folder separately. Hosts document no special permissions for `.well-known`: it's read-only when another user made it (often root, for a certificate), or when all of the site's code is (Pantheon, WordPress VIP). Don't suggest 777, or insist on one mode: WP Engine restores its own (775 and 664).
- Multisite gets no file, since sites can share one root folder.
- BonBon reads only `urlSearch`, `urlUpdateSocket` and `urlMirrorOf` (`siteSettingNames` in its `code/pageRequests.js`). Each has a field in the Praline section of Settings → Reading and a filter. `cname` is in BonBon's docs but not its code, so it has neither, on purpose. Ask before adding any other setting.
- BonBon hides its magnifying glass in its own stylesheet. Search works by typing a word in the address bar. Praline can't change that.
