#!/usr/bin/env bash
#
# End-to-end check: a real WordPress, served by PHP's built-in server, with
# this plugin active, asked for pages the way BonBon asks for them. With
# E2E_WITH_MARKDOWN_ALTERNATE=1, the standalone Markdown Alternate (in
# ../markdown-alternate) is active too, and serves the Markdown in place of
# the bundled copy. Needs php, curl, and a MySQL server (root, no password,
# on 127.0.0.1 unless E2E_DB_* say otherwise). Drops and recreates the
# database named by E2E_DB_NAME (praline_e2e). With E2E_SUBDIRECTORY=/blog,
# the site is served from /blog rather than the top of the domain.

set -u
cd "$(dirname "$0")"

PORT="${E2E_PORT:-8765}"
SUBDIRECTORY="${E2E_SUBDIRECTORY:-}"
if [ -n "$SUBDIRECTORY" ] && ! [[ "$SUBDIRECTORY" =~ ^(/[a-z0-9-]+)+$ ]]; then
	echo "E2E_SUBDIRECTORY must be a path like /blog"; exit 1
fi
BASE="http://localhost:$PORT$SUBDIRECTORY"
DB="${E2E_DB_NAME:-praline_e2e}"
DOCROOT="$(cd ../../../../.. && pwd)"
BONBON_ACCEPT='Accept: text/markdown, text/x-opml'
BROWSER_ACCEPT='Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'
export E2E_LOG="${TMPDIR:-/tmp}/praline-e2e-debug.log"
WITH_MA="${E2E_WITH_MARKDOWN_ALTERNATE:-}"
export E2E_WITH_MARKDOWN_ALTERNATE="$WITH_MA"
if [ -n "$WITH_MA" ] && [ ! -f ../../../markdown-alternate/markdown-alternate.php ]; then
	echo "E2E_WITH_MARKDOWN_ALTERNATE needs Markdown Alternate in wp-content/plugins/markdown-alternate"; exit 1
fi

mysql -u"${E2E_DB_USER:-root}" -h"${E2E_DB_HOST:-127.0.0.1}" ${E2E_DB_PASSWORD:+-p"$E2E_DB_PASSWORD"} \
	-e "DROP DATABASE IF EXISTS \`$DB\`; CREATE DATABASE \`$DB\`;" || exit 1
rm -f "$E2E_LOG"

IDS="$(php install.php)" || { echo "install failed"; exit 1; }

# For a subdirectory, serve a folder that holds the checkout at that path.
SERVER_ROOT="$DOCROOT"
if [ -n "$SUBDIRECTORY" ]; then
	SERVER_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/praline-e2e-root.XXXXXX")"
	mkdir -p "$SERVER_ROOT$(dirname "$SUBDIRECTORY")"
	ln -s "$DOCROOT" "$SERVER_ROOT$SUBDIRECTORY"
fi
cleanup() {
	kill $SERVER ${PLUGIN_SERVER:-} 2>/dev/null
	if [ "$SERVER_ROOT" != "$DOCROOT" ]; then rm -rf "$SERVER_ROOT"; fi
}

php -S "localhost:$PORT" -t "$SERVER_ROOT" router.php >/dev/null 2>&1 &
SERVER=$!
trap cleanup EXIT
for _ in $(seq 50); do curl -s -o /dev/null "$BASE/" && break; sleep 0.1; done

passed=0
failed=0
check() { # check "description" condition-exit-status
	if [ "$2" -eq 0 ]; then
		passed=$((passed + 1)); echo "  ok   $1"
	else
		failed=$((failed + 1)); echo "  FAIL $1"
	fi
}
headers() { curl -s -o /dev/null -D - "$@" | tr -d '\r'; }
header_value() { grep -i "^$1:" | head -1 | cut -d' ' -f2-; }
# Whether an answer was kept out of Batcache: "303 1" is a 303 that was.
BATCACHE='X-E2E-Batcache: 1'
batcache() { headers -H "$BATCACHE" -H "$1" "$2" | awk 'NR == 1 { status = $2 } tolower($1) == "x-e2e-batcache-canceled:" { canceled = " " $2 } END { print status canceled }'; }
# The Markdown addresses a browser's HTML page links to in its head.
alternate_links() { curl -s -H "$BROWSER_ACCEPT" "$1" | grep -o '<link rel="alternate" type="text/markdown" href="[^"]*"' | cut -d'"' -f6; }

echo "A browser and BonBon at the same address"
h="$(headers -H "$BROWSER_ACCEPT" "$BASE/")"
echo "$h" | grep -q '^HTTP/1.1 200'; check "a browser gets 200" $?
echo "$h" | header_value Content-Type | grep -q '^text/html'; check "a browser gets HTML" $?

h="$(headers -H "$BONBON_ACCEPT" "$BASE/")"
echo "$h" | grep -q '^HTTP/1.1 303'; check "BonBon is sent on with a 303" $?
[ "$(echo "$h" | header_value Location)" = "$BASE/index.md" ]; check "to /index.md" $?

final="$(curl -s -L -o /dev/null -w '%{url_effective} %{http_code} %{content_type}' -H "$BONBON_ACCEPT" "$BASE/")"
[ "$final" = "$BASE/index.md 200 text/markdown; charset=UTF-8" ]; check "following it, BonBon gets Markdown at /index.md ($final)" $?

echo "Front matter"
home="$(curl -s -L -H "$BONBON_ACCEPT" "$BASE/")"
echo "$home" | grep -Eq '^pubDate: "[A-Z][a-z]{2}, [0-9]{2} [A-Z][a-z]{2} [0-9]{4} [0-9:]{8} GMT"$'; check "the home page has an RFC 822 pubDate" $?
echo "$home" | grep -qx "link: \"$BASE/\""; check "its link is the HTML home page" $?

older="$(curl -s -L -H "$BONBON_ACCEPT" "$BASE/2026/11/01/older-rhubarb-post/")"
newer="$(curl -s -L -H "$BONBON_ACCEPT" "$BASE/2026/11/02/newer-rhubarb-post/")"
echo "$older" | grep -qx "urlNext: \"$BASE/2026/11/02/newer-rhubarb-post.md\""; check "the older post's right arrow goes to the newer" $?
echo "$newer" | grep -qx "urlPrev: \"$BASE/2026/11/01/older-rhubarb-post.md\""; check "the newer post's left arrow goes to the older" $?
echo "$newer" | grep -qx "urlNext: \"$BASE/index.md\""; check "the newest post's right arrow skips the protected post and goes on to the front page" $?
echo "$home" | grep -qx "urlPrev: \"$BASE/2026/11/02/newer-rhubarb-post.md\""; check "the front page's left arrow goes back to the newest post" $?
echo "$home" | grep -qx "urlNext: \"$BASE/about.md\""; check "the front page's right arrow goes to the next page" $?
echo "$newer" | grep -qx 'description: "The newer one."'; check "the newer post's description is its excerpt" $?

echo "/.well-known/toc.opml"
h="$(headers "$BASE/.well-known/toc.opml")"
echo "$h" | grep -q '^HTTP/1.1 200'; check "200" $?
[ "$(echo "$h" | header_value Content-Type)" = "text/x-opml; charset=UTF-8" ]; check "text/x-opml" $?
toc="$(curl -s "$BASE/.well-known/toc.opml")"
echo "$toc" | php -r 'exit(simplexml_load_string(stream_get_contents(STDIN)) === false ? 1 : 0);'; check "parses as XML" $?
first="$(echo "$toc" | grep -o 'url="[^"]*"' | head -1)"
[ "$first" = "url=\"$BASE/2026/11/02/newer-rhubarb-post.md\"" ]; check "the newest post is the first line" $?
first_page="$(echo "$toc" | grep -o 'url="[^"]*\.md"' | grep -v '/2026/' | head -1)"
[ "$first_page" = "url=\"$BASE/index.md\"" ]; check "the front page is the first page, after the posts" $?
echo "$toc" | grep -q 'type="calendarYear" name="2026"'; check "posts are under a 2026 calendarYear" $?
echo "$toc" | grep -q 'protected-rhubarb-post'; [ $? -ne 0 ]; check "the protected post isn't listed" $?
echo "$toc" | grep -q "$BASE/news.md"; [ $? -ne 0 ]; check "the posts page isn't listed" $?
all_ok=0
for url in $(echo "$toc" | grep -o 'url="[^"]*"' | sed 's/url="//; s/"$//'); do
	got="$(curl -s -o /dev/null -w '%{http_code} %{content_type}' -H "$BONBON_ACCEPT" "$url")"
	if [ "$got" != "200 text/markdown; charset=UTF-8" ]; then echo "       $url -> $got"; all_ok=1; fi
done
check "every address in the outline answers BonBon with Markdown" $all_ok

echo "/.well-known/bonbon.json and search"
json="$(curl -s "$BASE/.well-known/bonbon.json")"
search_url="$(echo "$json" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["urlSearch"] ?? "";')"
[ "$search_url" = "$BASE/.well-known/bonbon-search" ]; check "bonbon.json names the search" $?
h="$(headers "$search_url?q=rhubarb")"
[ "$(echo "$h" | header_value Content-Type)" = "text/markdown; charset=UTF-8" ]; check "search answers Markdown" $?
results="$(curl -s "$search_url?q=rhubarb")"
echo "$results" | grep -q "($BASE/2026/11/02/newer-rhubarb-post.md)"; check "search finds a post, linked as Markdown" $?
echo "$results" | grep -q 'protected-rhubarb-post'; [ $? -ne 0 ]; check "search leaves out the protected post" $?

if [ -z "$WITH_MA" ]; then
	echo "Archives, which the outline, arrows and search don't cover"
	for path in /author/admin/ /2026/11/ /2026/11/02/ /category/uncategorized/; do
		got="$(curl -s -o /dev/null -w '%{http_code} %{content_type}' -H "$BONBON_ACCEPT" "$BASE$path")"
		[ "$got" = "200 text/html; charset=UTF-8" ]; check "BonBon at $path gets the HTML ($got)" $?
	done
	got="$(curl -s -o /dev/null -w '%{http_code}' -H "$BONBON_ACCEPT" "$BASE/category/uncategorized.md")"
	[ "$got" = "404" ]; check "a category archive has no .md ($got)" $?
else
	echo "Archives, routed by the standalone Markdown Alternate's own rules"
	got="$(curl -s -o /dev/null -w '%{http_code}' -H "$BONBON_ACCEPT" "$BASE/category/uncategorized/")"
	[ "$got" = "303" ]; check "BonBon at /category/uncategorized/ gets the standalone plugin's 303, so it is the one routing ($got)" $?
fi

echo "Content-Location"
h="$(headers "$BASE/2026/11/02/newer-rhubarb-post/?format=markdown")"
[ "$(echo "$h" | header_value Content-Type)" = "text/markdown; charset=UTF-8" ]; check "?format=markdown answers Markdown" $?
[ "$(echo "$h" | header_value Content-Location)" = "$BASE/2026/11/02/newer-rhubarb-post.md" ]; check "with Content-Location naming the .md file" $?
h="$(headers -H "$BROWSER_ACCEPT" "$BASE/2026/11/02/newer-rhubarb-post/")"
echo "$h" | grep -qi '^Content-Location:'; [ $? -ne 0 ]; check "no Content-Location on the HTML page" $?

echo "Redirects on template_redirect run before the Markdown"
newer_id="$(echo "$IDS" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["newer"];')"
got="$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$BASE/?format=markdown")"
[ "$got" = "200 text/markdown; charset=UTF-8" ]; check "the static front page's ?format=markdown is still Markdown ($got)" $?
h="$(headers "$BASE/?p=$newer_id&format=markdown")"
echo "$h" | grep -q '^HTTP/1.1 301'; check "WordPress's canonical redirect sends ?p= on to the post's address" $?
[ "$(echo "$h" | header_value Location)" = "$BASE/2026/11/02/newer-rhubarb-post/?format=markdown" ]; check "keeping ?format=markdown" $?
h="$(headers "$BASE/.well-known/toc.opml")"
echo "$h" | header_value Cache-Control | grep -qi 'no-cache'; [ $? -ne 0 ]; check "toc.opml isn't marked uncacheable the way a 404 is" $?
LOGIN='X-E2E-Login-Required: 1'
for path in /2026/11/02/newer-rhubarb-post.md /2026/11/02/newer-rhubarb-post/?format=markdown /index.md /.well-known/toc.opml /.well-known/bonbon.json '/.well-known/bonbon-search?q=rhubarb'; do
	got="$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -H "$LOGIN" -H "$BONBON_ACCEPT" "$BASE$path")"
	[ "$got" = "302 $BASE/wp-login.php" ]; check "with a login required at priority 10, $path is sent to log in ($got)" $?
done
got="$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -H "$LOGIN" -H "$BONBON_ACCEPT" "$BASE/2026/11/02/newer-rhubarb-post/")"
[ "$got" = "302 $BASE/wp-login.php" ]; check "and so is BonBon's Accept: text/markdown, not sent on to the .md ($got)" $?

if [ -z "$WITH_MA" ]; then
	echo "Standalone: only this plugin is active"
	label="the bundled Markdown Alternate"
	got="$(batcache "$BONBON_ACCEPT" "$BASE/2026/11/02/newer-rhubarb-post/")"
	[ "$got" = "303 1" ]; check "BonBon's redirect from a post is kept out of Batcache ($got)" $?
	got="$(batcache "$BROWSER_ACCEPT" "$BASE/2026/11/02/newer-rhubarb-post/")"
	[ "$got" = "200" ]; check "but a browser's HTML isn't ($got)" $?
else
	echo "With the standalone Markdown Alternate active"
	label="the standalone Markdown Alternate"
fi
got="$(curl -s -o /dev/null -w '%{http_code} %{content_type}' -H "$BONBON_ACCEPT" "$BASE/2026/11/02/newer-rhubarb-post.md")"
[ "$got" = "200 text/markdown; charset=UTF-8" ]; check "$label serves a .md address ($got)" $?
got="$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -H "$BONBON_ACCEPT" "$BASE/2026/11/02/newer-rhubarb-post.md/")"
[ "$got" = "301 $BASE/2026/11/02/newer-rhubarb-post.md" ]; check "and sends one with a trailing slash on to it ($got)" $?
curl -s -H "$BONBON_ACCEPT" "$BASE/2026/11/02/newer-rhubarb-post.md" | grep -q '^categories:'; [ $? -ne 0 ]; check "its front matter has no category links" $?
links="$(curl -s -H "$BROWSER_ACCEPT" "$BASE/2026/11/02/newer-rhubarb-post/" | grep -c 'rel="alternate" type="text/markdown"')"
[ "$links" = "1" ]; check "the HTML page has one Markdown alternate link, not one from each copy ($links)" $?

echo "The posts page"
h="$(headers -H "$BONBON_ACCEPT" "$BASE/news/")"
echo "$h" | grep -q '^HTTP/1.1 303'; check "BonBon is sent on with a 303" $?
[ "$(echo "$h" | header_value Location)" = "$BASE/news.md" ]; check "to /news.md" $?
got="$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$BASE/news.md")"
[ "$got" = "200 text/markdown; charset=UTF-8" ]; check "which answers Markdown ($got)" $?
blog="$(curl -s "$BASE/news.md")"
echo "$blog" | grep -qx '# News'; check "titled with the posts page's title" $?
echo "$blog" | grep -qx "## \[Newer rhubarb post\]($BASE/2026/11/02/newer-rhubarb-post.md)"; check "listing a post, linked to its Markdown" $?
echo "$blog" | grep -q "($BASE/2026/11/03/protected-rhubarb-post/)"; check "and the protected post, linked to its HTML" $?
echo "$blog" | grep -q 'Secret'; [ $? -ne 0 ]; check "without its text" $?
got="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/news/page/2.md")"
[ "$got" = "404" ]; check "a page past the last is a 404 ($got)" $?
links="$(alternate_links "$BASE/news/")"
[ "$links" = "$BASE/news.md" ]; check "its HTML links to its Markdown, once ($links)" $?
got="$(batcache "$BONBON_ACCEPT" "$BASE/news/")"
[ "$got" = "303 1" ]; check "BonBon's redirect is kept out of Batcache ($got)" $?

echo "Latest posts on the front page"
php show-posts-on-front.php || { echo "switching the front page failed"; exit 1; }
h="$(headers -H "$BONBON_ACCEPT" "$BASE/")"
echo "$h" | grep -q '^HTTP/1.1 303'; check "BonBon is sent on with a 303" $?
[ "$(echo "$h" | header_value Location)" = "$BASE/index.md" ]; check "to /index.md" $?
final="$(curl -s -L -o /dev/null -w '%{url_effective} %{http_code} %{content_type}' -H "$BONBON_ACCEPT" "$BASE/")"
[ "$final" = "$BASE/index.md 200 text/markdown; charset=UTF-8" ]; check "following it, BonBon gets Markdown at /index.md ($final)" $?
home="$(curl -s "$BASE/index.md")"
echo "$home" | grep -qx '# BonBon E2E'; check "titled with the site's name" $?
echo "$home" | grep -qx "urlPrev: \"$BASE/page/2.md\""; check "its left arrow goes to the older posts" $?
h="$(headers -H "$BONBON_ACCEPT" "$BASE/page/2/")"
[ "$(echo "$h" | header_value Location)" = "$BASE/page/2.md" ]; check "the second page is sent on to /page/2.md" $?
page2="$(curl -s "$BASE/page/2.md")"
echo "$page2" | grep -qx "## \[Newer rhubarb post\]($BASE/2026/11/02/newer-rhubarb-post.md)"; check "which lists the next post" $?
echo "$page2" | grep -qx "urlNext: \"$BASE/index.md\""; check "with a right arrow back to /index.md" $?
echo "$page2" | grep -qx "urlPrev: \"$BASE/page/3.md\""; check "and a left arrow on to /page/3.md" $?
got="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/page/9.md")"
[ "$got" = "404" ]; check "a page past the last is a 404 ($got)" $?
links="$(alternate_links "$BASE/")"
[ "$links" = "$BASE/index.md" ]; check "its HTML links to /index.md, once ($links)" $?
links="$(alternate_links "$BASE/page/2/")"
[ "$links" = "$BASE/page/2.md" ]; check "and the second page's to /page/2.md ($links)" $?
got="$(batcache "$BONBON_ACCEPT" "$BASE/")"
[ "$got" = "303 1" ]; check "BonBon's redirect is kept out of Batcache ($got)" $?
got="$(batcache "$BROWSER_ACCEPT" "$BASE/")"
[ "$got" = "200" ]; check "but a browser's HTML isn't ($got)" $?

echo "Dev scripts don't run over the web"
PLUGIN_PORT=$((PORT + 1))
php -S "localhost:$PLUGIN_PORT" -t "$(cd ../.. && pwd)" >/dev/null 2>&1 &
PLUGIN_SERVER=$!
for _ in $(seq 50); do curl -s -o /dev/null "http://localhost:$PLUGIN_PORT/" && break; sleep 0.1; done
for script in tests/e2e/install.php tests/e2e/show-posts-on-front.php bin/mark-modified.php; do
	body="$(curl -s "http://localhost:$PLUGIN_PORT/$script")"
	[ -z "$body" ]; check "$script over the web does nothing (${#body} bytes)" $?
done

echo "PHP notices and warnings"
if [ -s "$E2E_LOG" ] && grep -E 'PHP (Warning|Notice|Fatal|Deprecated)' "$E2E_LOG" | grep -q 'praline'; then
	grep -E 'praline' "$E2E_LOG" | head -5; check "none from this plugin" 1
else
	check "none from this plugin" 0
fi

echo
echo "$passed passed, $failed failed"
[ "$failed" -eq 0 ]
