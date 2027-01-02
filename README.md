![Praline: your voice on the web of Markdown. Support the BonBon Markdown browser in WordPress.](assets/banner-1544x500.png)

# Praline

Serves a WordPress site's posts and pages as Markdown for [BonBon](https://github.com/scripting/bonBon), the browser for the Markdown web, with everything BonBon reads beyond the Markdown itself.

When BonBon asks for a post or page with `Accept: text/markdown`, it gets a 303 to that page's `.md` address. Browsers get the same HTML as always. The Markdown itself comes from the parts of [Markdown Alternate](https://github.com/ProgressPlanner/markdown-alternate) this plugin bundles (see [Credits and license](#credits-and-license)), so it needs no other plugin.

**With the standalone Markdown Alternate plugin active** (1.3.0 or later), Praline leaves its bundled copy off and lets the standalone plugin serve the Markdown, adding its front matter, outline, search and `Content-Location` on top through the same filters. Deactivate the standalone plugin and Praline's bundled copy takes over on the next request. **Tools → Site Health → Info → Praline** says which copy is serving. With an older standalone plugin, Praline stops and shows administrators a notice asking to update or deactivate it.

While the standalone plugin serves the Markdown, its own rules decide which addresses send BonBon on to a `.md`, so Markdown Alternate's behavior applies there: BonBon is sent from a password-protected post to a 403, and category and tag archives have Markdown of their own. The outline, arrows and search still link only posts and pages that have Markdown.

## What it adds

**Front matter**, on every page it renders:

| Field | From | What BonBon does with it |
|---|---|---|
| `pubDate` | publish time, RFC 822, GMT | `{{page.pubDate}}` |
| `description` | the handwritten excerpt, when there is one | `{{page.description}}` |
| `link` | the HTML permalink (for a Page Links To post, the page it links to) | makes the title a link |
| `image` | the featured image (PNG, JPEG, GIF, WebP; never SVG) | nothing: it stands for the page, for example as the card for a shared link (the picture in the page comes from the text, below) |
| `urlPrev`, `urlNext` | the `.md` before and after it in one line through the site (below) | the ◀ ▶ arrows |

**The featured image under the title**, as an image alone in its paragraph, with the image's alt text, which BonBon shows centered with the alt text as its caption. It's left out when the text already starts with that image, at any size.

**`/.well-known/toc.opml`**: the table of contents.
- The posts come first, as `calendarYear` → `calendarMonth` → `calendarDay` nodes, newest first, the shape of Scripting News's outline. A day's line is its newest post, and that day's other posts sit under it.
- Then come the pages, flat, with the static front page first.

**The arrows** run one way through the whole site, and every post and page names its own in front matter:

```
oldest post ⇄ … ⇄ newest post ⇄ front page ⇄ next page ⇄ … ⇄ last page
```

So ◀ on a post is the older one, ▶ on the newest post goes to the front page, and ◀ on the front page goes back to the newest post.

**`/.well-known/bonbon.json`** names `urlSearch`, at **`/.well-known/bonbon-search?q=word`**, which answers a Markdown page of results. In BonBon, type a word in the address bar to search the site.
- It's a real file in the site's root folder, because some hosts answer every missing `.json` file with a 404 themselves, before WordPress runs. Praline writes it on activation, or on the first visit to wp-admin after an update from a version that didn't, keeps it current, and deletes it on deactivation. Where it can't write the file, WordPress answers the address.
- A file that was there already, or that someone has changed, is left alone. Praline stores a hash of the settings it expects (`praline_bonbon_json_hash`) to tell. Tools → Site Health says when the file doesn't match Praline's settings, and when Praline can't write to it or its folder, with what to do about their permissions. The Reset button in the Praline section of **Settings → Reading** replaces the file with the saved settings, and Praline manages it again. To keep what's in the file, press Import there first: it fills in the fields from the file, to be saved.
- On multisite, where sites can share one root folder, no file is written.
- Each of BonBon's settings has a field in that section: `urlSearch` (Praline's own search while it's empty), `urlUpdateSocket` and `urlMirrorOf` (left out while they're empty).
- The `praline_url_search`, `praline_url_update_socket` and `praline_url_mirror_of` filters are given the saved addresses and have the last word. After a change in code, the file is updated on the next visit to wp-admin.

```php
add_filter( 'praline_url_mirror_of', fn() => 'https://example.com/' );
```

**`Content-Location`** names the `.md` file when Markdown is served at an address that isn't one (`?format=markdown`).

## What is linked

Only content that is actually served as Markdown is linked anywhere: published, supported types, not password protected, not skipped as noindexed, and not the posts page. The posts page's Markdown is served, at its own `.md` address, but it isn't in the outline or on the arrows yet.

A post's cached Markdown is rebuilt when that post is edited. Every post's cached Markdown and the outline are rebuilt when a post or page is published or unpublished, when a published one's title, date, slug, password, parent, order or Yoast noindex setting changes, or when the front page, posts page, site name or permalinks change. Those are what the outline and the arrows show, so an edit to anything else, such as a post's text, rebuilds only that post. `FrontMatter::FORMAT` is part of the cache token; change it whenever the output changes for every post.

## Not included

- A server for `urlUpdateSocket`: it needs a long-running WebSocket server, which PHP on shared hosting can't keep. If you run one, name it on Settings → Reading.
- A value for `urlMirrorOf`: same-domain content negotiation makes it unnecessary for most sites. Name one on Settings → Reading.

## Credits and license

GPL-2.0-or-later.

`vendor-prefixed/` holds parts of [Markdown Alternate](https://github.com/ProgressPlanner/markdown-alternate) by Joost de Valk / Progress Planner (GPL-2.0-or-later), version 1.3.0:
- `RewriteHandler`, `UrlConverter`, `ContentRenderer`, `TermRenderer`, `MarkdownDocument`, `CachePolicy`, `MarkdownConverter`, `EmbedConverter`, `ImageConverter`, `PostTypeSupport`, `TaxonomySupport` and `AlternateLinkHandler`
- [league/html-to-markdown](https://github.com/thephpleague/html-to-markdown) by Colin O'Dell and Nick Cernis (MIT), which it uses

[Strauss](https://github.com/BrianHenryIE/strauss) renames their namespaces to `Praline\Vendor\`, and each bundled Markdown Alternate file says so in a notice at its top. Both license files are kept beside the code. Nothing in `vendor-prefixed/` is edited by hand.

## Updating Markdown Alternate

1. Change the `joost/markdown-alternate` version in `composer.json`.
2. Run `composer update joost/markdown-alternate`. Composer reruns Strauss and `bin/mark-modified.php`.
3. Read what changed: `gh api repos/ProgressPlanner/markdown-alternate/compare/v<old>...v<new>`. Look closest at `src/Router/RewriteHandler.php`, which `MarkdownRouter` extends, and at the filters this plugin uses.
4. Run the tests below. The Bundled Code workflow confirms `vendor-prefixed/` matches `composer.lock`.
5. Commit `composer.json`, `composer.lock` and `vendor-prefixed/`.

## Tests

`composer install` installs the test tools and rebuilds `vendor-prefixed/` (add `--no-scripts` to leave it as committed). Then, from this folder:

```
composer test                       # 130 PHPUnit integration tests
composer test:e2e                   # 51 HTTP checks, as BonBon asks; drops and recreates the praline_e2e database
E2E_WITH_MARKDOWN_ALTERNATE=1 composer test:e2e   # 47 of them again with the standalone Markdown Alternate active (needs it in ../markdown-alternate)
composer phpcs                      # WordPress coding standards
composer phpcompat                  # PHP 8.2+ compatibility, including the bundled code
```

PHPUnit needs the WordPress test suite. It uses `WP_TESTS_DIR` when that's set; otherwise the surrounding [wordpress-develop](https://github.com/WordPress/wordpress-develop) checkout when the plugin sits in its `src/wp-content/plugins/`; otherwise the one `bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]` installs in the temp folder. The end-to-end checks need the plugin inside a WordPress install (`wp-content/plugins/praline`), a MySQL server and `curl`.

GitHub Actions runs all of this on pull requests and on `main`:

- **PHPUnit Tests:** PHP 8.2 to 8.6, each with the latest WordPress release and with nightly (trunk), plus PHP 8.2 with WordPress 6.5.
- **End-to-end Tests:** the end-to-end checks on PHP 8.2 and 8.6 with the latest WordPress, with the bundled and with the standalone Markdown Alternate (its 1.3.0 release, checked against its SHA-256).
- **Bundled Code:** a rebuild of `vendor-prefixed/` that must match what's committed.
- **Coding Standards:** PHPCS and PHP compatibility, with results shown on the pull request.
- **Lint Workflows:** actionlint and zizmor on the workflow files.
- **Deploy to WordPress.org:** on pushes to `wp-org` only (see below).

Dependabot proposes GitHub Actions and Composer updates weekly. A Composer update that changes the bundled code fails the Bundled Code workflow until `vendor-prefixed/` is rebuilt (`composer prefix`) and committed.

## Packaging a release

What a site gets is everything not listed in `.distignore`: `praline.php`, `uninstall.php`, `readme.txt`, `CHANGELOG.md`, `LICENSE`, `src/` and the committed `vendor-prefixed/`. `.gitattributes` leaves out the same files, so `git archive` and GitHub's zip downloads match. Keep the two lists in step.

1. Set the new version in three places: the `Version:` header in `praline.php`, `Stable tag:` in `readme.txt`, and a `## <version>` entry at the top of `CHANGELOG.md`. `readme.txt`'s `== Changelog ==` links to `CHANGELOG.md` rather than repeating it.
2. Check `Tested up to:` in `readme.txt` against the current WordPress release.
3. Run the tests above.
4. Build the zip with `wp dist-archive .` (WP-CLI's `dist-archive` command), or `git archive --format=zip --prefix=praline/ -o praline.zip HEAD`.

### Deploying to WordPress.org

The **Deploy to WordPress.org** workflow (`.github/workflows/deploy.yml`) deploys whatever is pushed to the `wp-org` branch, using [10up's WordPress Plugin Deploy action](https://github.com/10up/action-wordpress-plugin-deploy):

1. Merge the release into `main`, with the version set in all three places above.
2. Push `main` to `wp-org`: `git push origin main:wp-org`.
3. Approve the deploy in the `w.org Plugin Deploy` environment when GitHub asks.

The workflow first checks that `Version:`, `Stable tag:` and a `CHANGELOG.md` entry agree. It then commits everything not in `.distignore` to SVN `trunk` and `tags/<version>`, and `assets/` to SVN `assets/`. When `tags/<version>` is already in SVN, it commits nothing, so a release must have a new version. To see what would be committed without committing it, run the workflow by hand on the `wp-org` branch with **dry run** on (the default).

The `w.org Plugin Deploy` environment holds the `SVN_USERNAME` and `SVN_PASSWORD` secrets, allows only the `wp-org` branch, and needs a reviewer's approval.

There's no need for `composer install --no-dev`: the bundled code is already in `vendor-prefixed/`, and Composer is needed only to rebuild it.

`assets/` is for the WordPress.org listing, deployed to the SVN `assets/` folder, never to sites. It holds the icon and banner so far. WordPress.org reads these names:

- **Icon:** `icon.svg`, or `icon-128x128.png` and `icon-256x256.png`.
- **Banner:** `banner-772x250.png` and `banner-1544x500.png`.
- **Screenshots:** `screenshot-1.png`, `screenshot-2.png` and so on, each captioned in a `== Screenshots ==` section of `readme.txt`.
