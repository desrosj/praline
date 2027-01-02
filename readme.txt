=== Praline ===
Contributors: desrosj
Tags: markdown, bonbon, opml, content negotiation, table of contents
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Serves your posts and pages as Markdown for BonBon, the browser for the Markdown web, with a table of contents, arrows and site search.

== Description ==

[BonBon](https://github.com/scripting/bonBon) is a browser for the Markdown web. When it asks for a post or page with `Accept: text/markdown`, Praline sends it on to that page's `.md` address. Browsers get the same HTML as always.

Beyond the Markdown itself, Praline gives BonBon everything it reads:

* **Front matter** on every page: `pubDate`, `description` (a handwritten excerpt), `link` (the HTML page), `image` (the featured image, the picture that stands for the page), and `urlPrev` and `urlNext` for the arrows.
* **The featured image under the title**, in the Markdown itself, unless the post already starts with it.
* **A table of contents** at `/.well-known/toc.opml`: the posts by year, month and day, newest first, then the pages.
* **Arrows that run one way through the whole site**: from the oldest post to the newest, on to the front page, then through the pages.
* **Site search**, named in `/.well-known/bonbon.json`. BonBon's settings in that file are on **Settings → Reading**.
* **The latest posts as Markdown**, on a front page that shows them (`/index.md`) and on the posts page (`/blog.md`), with the posts the HTML page shows.
* **`Content-Location`**, naming the `.md` file when Markdown is served at an address that isn't one.

Only content anyone can read is served as Markdown or linked anywhere: published, not password protected, and not hidden from search engines with Yoast SEO. Category, tag, author and date archives keep answering with their HTML.

Praline needs no other plugin. It includes the parts of [Markdown Alternate](https://github.com/ProgressPlanner/markdown-alternate) that turn posts into Markdown, and Markdown Alternate's `markdown_alternate_*` filters all still work.

Praline sends nothing to any outside service.

== Installation ==

1. Upload the `praline` folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate it.
3. Use pretty permalinks (**Settings → Permalinks**, anything but Plain).

Praline works with or without the standalone Markdown Alternate plugin. See the FAQ.

== Frequently Asked Questions ==

= Does it change my site for anyone else? =

No. Only a request that asks for `text/markdown` is sent on to Markdown. The redirect is marked so page caches don't store it.

= Can I keep the Markdown Alternate plugin active? =

Yes, version 1.3.0 or later. Praline then leaves its bundled copy off, lets Markdown Alternate serve the Markdown, and adds BonBon's front matter, table of contents and search on top. Markdown Alternate's own rules then decide which addresses send BonBon on to Markdown, so category and tag archives and password-protected posts behave as they do in Markdown Alternate. Tools → Site Health → Info → Praline says which copy is serving.

With an older Markdown Alternate, Praline stops and asks administrators to update or deactivate it.

= `/.well-known/bonbon.json` answers 404. =

Some hosts answer every missing `.json` file themselves, before WordPress runs, so Praline writes a real one in your site's root folder when it's activated, or the first time you visit your dashboard after updating. If it couldn't, Tools → Site Health says why and what to do. On multisite, upload a `/.well-known/bonbon.json` yourself containing `{"urlSearch": "https://example.com/.well-known/bonbon-search"}`, with your own domain.

= I have a `bonbon.json` of my own. Will Praline change it? =

No. Praline only changes or deletes the file while it has the settings Praline gave it. One that was there first, or that you have edited, is left alone. Tools → Site Health then says that it doesn't match Praline's settings. To have Praline manage it, use the Reset button on Settings → Reading, which replaces everything in it. To keep your values, press Import there first, and save.

= How do I serve noindexed content as Markdown anyway? =

Praline skips anything hidden from search engines. To turn that off:

`add_filter( 'markdown_alternate_skip_noindexed', '__return_false', 20 );`

= My pages show different content to different visitors. =

Only visitors who aren't logged in and have no session cookie share the cached Markdown. Anyone logged in, or with a post password, WooCommerce or Easy Digital Downloads session or cart cookie, gets their Markdown made fresh each time, and it isn't stored by page caches. If another plugin gives visitors pages of their own through a cookie it sets, turn the cache off when a visitor has one:

`add_filter( 'markdown_alternate_cache_enabled', function ( $enabled ) { return $enabled && ! isset( $_COOKIE['my_session'] ); } );`

= Does it work with plugins that require logging in? =

Yes, when they check on `template_redirect` at the default priority (10) or earlier, or on `parse_request`, as most do. Praline answers Markdown at priority 15, and the table of contents and search at 14, after them, so a visitor they send to log in is sent to log in there too. `bonbon.json` is a real file, so anyone can read it; it says only where the search is. A plugin that checks only inside the theme's templates doesn't apply to these, which aren't rendered through a template.

= What happens when I delete the plugin? =

It removes what it stored: its site and upgrade versions, the hash of its `bonbon.json`, its settings, the cached table of contents and each post's cached Markdown. Deactivating it removes its `.md` rewrite rules, and its `bonbon.json` unless you have changed it.

== Changelog ==

See [CHANGELOG.md](https://github.com/desrosj/praline/blob/main/CHANGELOG.md) for every release.

== Credits ==

Praline includes parts of these, each with its license kept beside the code in `vendor-prefixed/`:

* [Markdown Alternate](https://github.com/ProgressPlanner/markdown-alternate) 1.3.0, by Joost de Valk and Progress Planner, GPL-2.0-or-later. Its namespaces are renamed with Strauss, and each bundled file says so at its top.
* [league/html-to-markdown](https://github.com/thephpleague/html-to-markdown), by Colin O'Dell and Nick Cernis, MIT.
