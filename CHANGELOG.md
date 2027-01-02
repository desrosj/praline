# Changelog

All notable changes to Praline are listed here, newest first.

## Unreleased

- **A real `bonbon.json`.** Some hosts answer every missing `.json` file with a 404 themselves, so BonBon never learned where the site's search is. Praline now writes `/.well-known/bonbon.json` in the site's root folder when it's activated, or on the first visit to wp-admin after updating, keeps it current, and deletes it when it's deactivated. A file that was there already, or that someone has changed, is left alone. ([#40](https://github.com/desrosj/praline/issues/40))
- **A Site Health check for `bonbon.json`.** Tools → Site Health says when the file doesn't match Praline's settings, because it was changed or was there first, or when there isn't one. ([#40](https://github.com/desrosj/praline/issues/40))
- **A Site Health check for whether `bonbon.json` is writable.** When it isn't, it says whether to change the permissions of the file or its folder, or to delete the file. ([#40](https://github.com/desrosj/praline/issues/40))
- **BonBon's settings, on Settings → Reading.** A search of your own, an update socket, and the site this one is a mirror of, for `urlSearch`, `urlUpdateSocket` and `urlMirrorOf` in `bonbon.json`. A Reset button replaces a file that was changed with the saved settings, and an Import button fills in the fields from it first. ([#40](https://github.com/desrosj/praline/issues/40))
- **Filters for the same settings.** `praline_url_search`, `praline_url_update_socket` and `praline_url_mirror_of` change the saved addresses, or add them in code. ([#40](https://github.com/desrosj/praline/issues/40))

## 1.1.1

- **The featured image under the title.** BonBon 0.6.59 no longer draws a picture named in the front matter, so the featured image now comes in the Markdown, between the title and the text, with its alt text. It's left out when the text already starts with the same image, at any size. The `image` field stays in the front matter. Markdown cached by 1.1.0 is rebuilt, so every post gets its image. ([#34](https://github.com/desrosj/praline/pull/34))
- **A change of Praline's own output adds a fourth number to the format.** `FrontMatter::FORMAT` is now `0.6.59.1`, so the cache token reads `praline:0.6.59.1:<site version>`. ([#34](https://github.com/desrosj/praline/pull/34))

## 1.1.0

- **The latest posts as Markdown.** A front page that shows the latest posts is answered at `/index.md`, and a posts page at its own `.md` address (`/blog.md`), with `/page/2.md` and so on for the pages after the first. The posts and their order are the ones the HTML page shows. Each post's date is under its title, in italics: *Published on: December 4, 2026*. In a block theme, each post is shown whole, as an excerpt, or as a title, the way the template's Query Loop shows it, with the rest of the template's main part around the list. In a classic theme, each post is shown whole or as an excerpt, as the site's feeds show it. The arrows go on to older and newer pages of the list. ([#27](https://github.com/desrosj/praline/issues/27))
- **The featured image is sent as `image`.** BonBon 0.6.59 replaced `rightMarginImage` with `image`, the picture that stands for the whole page, and ignores the old name. Markdown cached by 1.0.0 is rebuilt, so every post gets the new name. ([#28](https://github.com/desrosj/praline/pull/28))
- **Cached Markdown is marked with the BonBon version it was made for.** The output format in the cache token, `FrontMatter::FORMAT`, was a counter that went up whenever the output changed for every post. It is now the version of BonBon whose front matter Praline writes, `0.6.59`, so the token reads `praline:0.6.59:<site version>`. ([#29](https://github.com/desrosj/praline/pull/29))
- **`.md` addresses work on sites whose home is in a subdirectory,** such as `https://example.com/blog/`. Before, every `.md` address there answered 404, and `/blog/a.md/` was redirected to `/blog/blog/a.md`. With the standalone Markdown Alternate plugin active, it serves `.md` addresses itself and still has this bug. ([#26](https://github.com/desrosj/praline/issues/26))
- **The bundled code is built with Strauss 0.32.0**, up from 0.22.6. In `vendor-prefixed/`, only Composer's list of the bundled packages and one code comment changed, so the bundled code works the same. ([#17](https://github.com/desrosj/praline/pull/17))

## 1.0.0

Hello, world! This is Praline's first release.

Praline puts a WordPress site on the Markdown web. [BonBon](https://github.com/scripting/bonBon) is a browser for the Markdown web: it reads pages written in Markdown, and the front matter at their top, rather than HTML. Praline answers BonBon with each post and page as Markdown, and adds everything BonBon reads beyond the Markdown itself, so a reader can open your site, follow its arrows from post to post, browse its table of contents and search it. Browsers get the same HTML as always.

- **Markdown for every post and page** that anyone can read, at its `.md` address (`/hello-world.md`) or with `?format=markdown`. A request that asks for `text/markdown` is sent on to the `.md` address.
- **Front matter BonBon reads:** `pubDate`, `description` (a handwritten excerpt), `link` (the HTML page), `rightMarginImage` (the featured image), and `urlPrev` and `urlNext` for the arrows.
- **Arrows that run one way through the whole site:** from the oldest post to the newest, on to the front page, then through the pages.
- **A table of contents** at `/.well-known/toc.opml`: the posts by year, month and day, newest first, then the pages.
- **Site search**, named in `/.well-known/bonbon.json` and answered at `/.well-known/bonbon-search?q=`.
- **`Content-Location`**, naming the `.md` file when Markdown is served at an address that isn't one.
- **Only what anyone can read is served or linked:** published, not password protected, not hidden from search engines with Yoast SEO, and not the posts page.
- **Works with login and private-site plugins** that check on `template_redirect` at the default priority or earlier, or on `parse_request`.
- **Needs no other plugin.** It includes the parts of [Markdown Alternate](https://github.com/ProgressPlanner/markdown-alternate) 1.3.0 that turn posts into Markdown, and works alongside the standalone Markdown Alternate plugin, 1.3.0 or later.
- **Caches the Markdown and the table of contents,** rebuilding them when what they show changes, and keeps Markdown made for one visitor out of shared caches.
- **Cleans up after itself:** deleting the plugin removes everything it stored.

Earlier versions (0.1.0 and 0.1.1) were prereleases.
