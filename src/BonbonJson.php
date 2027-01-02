<?php
/**
 * The site's settings for BonBon: what /.well-known/bonbon.json says, and
 * the real file that says it.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Router answers /.well-known/bonbon.json, but some hosts answer every
 * missing .json file with a 404 themselves, before WordPress runs. So there
 * is a real file too, with the same contents.
 *
 * It's written when the plugin is activated, unless there's a file there
 * already, and the expected file's hash is stored. While the file matches
 * that hash, it's Praline's: it's kept current when the settings change, and
 * deleted on deactivation. Once it doesn't, someone else changed it, and
 * Praline leaves it alone until someone resets it. Hashes are of the settings, not the bytes, so
 * the same settings laid out another way still match.
 */
class BonbonJson {

	/**
	 * The option holding the hash of the file Praline last expected.
	 */
	const HASH_OPTION = 'praline_bonbon_json_hash';

	/**
	 * The site's root folder, with a trailing slash, or null when unknown.
	 *
	 * @var string|null
	 */
	private readonly ?string $root;

	/**
	 * Sets up.
	 *
	 * @param string|null $root The folder the site's home address serves, with a trailing
	 *                          slash, or null to work it out.
	 */
	public function __construct( ?string $root = null ) {
		$this->root = $root ?? self::find_root();
	}

	/**
	 * Hooks in.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'sync' ) );
	}

	/**
	 * The settings, name => address, without the ones that aren't set.
	 *
	 * @return array<string, string>
	 */
	public static function settings(): array {
		$settings = array(
			/**
			 * Filters the address BonBon sends a search of this site to.
			 *
			 * @param string $url The address, or '' to leave urlSearch out. By default, the one on Settings > Reading, or Praline's own.
			 */
			'urlSearch'       => apply_filters( 'praline_url_search', self::saved( 'praline_url_search', home_url( Router::SEARCH_PATH ) ) ),

			/**
			 * Filters the address of the WebSocket that tells BonBon a page changed.
			 *
			 * @param string $url The address (ws:// or wss://), or '' to leave urlUpdateSocket out. By default, the one on Settings > Reading.
			 */
			'urlUpdateSocket' => apply_filters( 'praline_url_update_socket', self::saved( 'praline_url_update_socket' ) ),

			/**
			 * Filters the address of the HTML site this site is the Markdown version of.
			 *
			 * @param string $url The address, or '' to leave urlMirrorOf out. By default, the one on Settings > Reading.
			 */
			'urlMirrorOf'     => apply_filters( 'praline_url_mirror_of', self::saved( 'praline_url_mirror_of' ) ),
		);

		return array_filter( $settings, static fn( $url ) => is_string( $url ) && '' !== $url );
	}

	/**
	 * An address saved on Settings > Reading.
	 *
	 * @param string $option   The option.
	 * @param string $fallback The address when none is saved.
	 */
	private static function saved( string $option, string $fallback = '' ): string {
		$url = (string) get_option( $option, '' );
		return '' === $url ? $fallback : $url;
	}

	/**
	 * The settings as the file's JSON.
	 */
	public static function contents(): string {
		return (string) wp_json_encode( self::settings(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * A hash of the settings in a file, the same however they're laid out.
	 *
	 * @param string $contents The file's contents.
	 */
	public static function hash( string $contents ): string {
		$settings = json_decode( $contents, true );
		if ( is_array( $settings ) ) {
			ksort( $settings );
			$contents = (string) wp_json_encode( $settings );
		}
		return hash( 'sha256', $contents );
	}

	/**
	 * Where the file is, or null when this site can't have one.
	 */
	public function path(): ?string {
		return null === $this->root ? null : $this->root . '.well-known/bonbon.json';
	}

	/**
	 * Writes the file if there isn't one, and stores the expected file's
	 * hash either way, so a file that was already there can be told apart.
	 */
	public function create(): void {
		if ( $this->is_managed() ) {
			$this->sync();
			return;
		}

		update_option( self::HASH_OPTION, self::hash( self::contents() ), false );

		if ( null !== $this->path() && ! file_exists( $this->path() ) ) {
			$this->write();
		}
	}

	/**
	 * Brings the file up to date with the settings, if it's Praline's.
	 */
	public function sync(): void {
		if ( ! $this->is_managed() ) {
			return;
		}

		$expected = self::hash( self::contents() );
		if ( self::hash( (string) $this->read() ) === $expected || $this->write() ) {
			update_option( self::HASH_OPTION, $expected, false );
		}
	}

	/**
	 * Writes the file whoever's it is, which makes it Praline's. Only for
	 * when someone asks for it.
	 *
	 * @return bool Whether it was written.
	 */
	public function reset(): bool {
		if ( null === $this->path() || ! $this->write() ) {
			return false;
		}
		update_option( self::HASH_OPTION, self::hash( self::contents() ), false );
		return true;
	}

	/**
	 * Deletes the file, if it's Praline's.
	 */
	public function remove(): void {
		if ( $this->is_managed() ) {
			wp_delete_file( (string) $this->path() );
		}
	}

	/**
	 * Whether the file is there and is Praline's: as Praline last wrote it,
	 * or with the very settings Praline would write now.
	 */
	public function is_managed(): bool {
		$contents = $this->read();
		return null !== $contents
			&& in_array( self::hash( $contents ), array( get_option( self::HASH_OPTION ), self::hash( self::contents() ) ), true );
	}

	/**
	 * Whether there is a file, and it doesn't say what the settings are now:
	 * someone else changed it, or Praline couldn't update it.
	 */
	public function differs(): bool {
		return null !== $this->path()
			&& file_exists( $this->path() )
			&& self::hash( (string) $this->read() ) !== self::hash( self::contents() );
	}

	/**
	 * Whether the site lets plugins change files at all: DISALLOW_FILE_MODS
	 * turns that off.
	 */
	public static function is_allowed(): bool {
		return wp_is_file_mod_allowed( 'praline_bonbon_json' );
	}

	/**
	 * Whether Praline can write the file: over the one that's there, or by
	 * making it.
	 */
	public function is_writable(): bool {
		$path = $this->path();
		return null !== $path && ( file_exists( $path ) ? wp_is_writable( $path ) : null === $this->unwritable_folder() );
	}

	/**
	 * The folder that has to be made writable before Praline can make or
	 * delete the file: .well-known, or the site's own while there isn't one.
	 * Null when none does.
	 */
	public function unwritable_folder(): ?string {
		if ( null === $this->path() ) {
			return null;
		}
		$folder = dirname( $this->path() );
		if ( ! file_exists( $folder ) ) {
			$folder = dirname( $folder );
		}
		return is_dir( $folder ) && wp_is_writable( $folder ) ? null : $folder;
	}

	/**
	 * Everything in the file, whoever wrote it, or nothing when it can't be
	 * read or isn't a JSON object.
	 *
	 * @return array<array-key, mixed>
	 */
	public function read_settings(): array {
		$settings = json_decode( (string) $this->read(), true );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * What the file says, or null when there isn't one that can be read.
	 */
	private function read(): ?string {
		$path = $this->path();
		if ( null === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		return false === $contents ? null : $contents;
	}

	/**
	 * Writes the file, the way WordPress writes .htaccess: directly, and
	 * only when that's possible without asking for credentials.
	 *
	 * @return bool Whether it was written.
	 */
	private function write(): bool {
		$path = (string) $this->path();
		if ( ! self::is_allowed() || ! $this->is_writable() || ! wp_mkdir_p( dirname( $path ) ) ) {
			return false;
		}
		return false !== file_put_contents( $path, self::contents(), LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- See above: WP_Filesystem may need credentials.
	}

	/**
	 * The folder the site's home address serves: WordPress's own, or the one
	 * above it when WordPress is in a folder of its own. Like core's
	 * get_home_path(), but the same from wp-admin, WP-Cron and WP-CLI.
	 *
	 * Null when it can't be told, and on multisite, where many sites with
	 * different settings share one folder.
	 */
	private static function find_root(): ?string {
		if ( is_multisite() ) {
			return null;
		}

		$home = untrailingslashit( set_url_scheme( (string) get_option( 'home' ), 'http' ) );
		$site = untrailingslashit( set_url_scheme( (string) get_option( 'siteurl' ), 'http' ) );
		$root = wp_normalize_path( ABSPATH );
		if ( $home === $site ) {
			return $root;
		}

		$folder = str_starts_with( $site, $home . '/' ) ? substr( $site, strlen( $home ) ) . '/' : null;
		return null !== $folder && str_ends_with( $root, $folder ) ? substr( $root, 0, 1 - strlen( $folder ) ) : null;
	}
}
