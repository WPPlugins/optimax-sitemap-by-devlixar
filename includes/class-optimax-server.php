<?php
/**
 * Serves the saved sitemap at /sitemap.xml and lists it in robots.txt.
 *
 * @package Optimax_Sitemap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front end: /sitemap.xml, /sitemap-N.xml and robots.txt.
 */
class Optimax_Sitemap_Server {

	const QUERY_VAR = 'optimax_sitemap';

	/** Hooks. */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'serve' ), 0 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 20, 2 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_trailing_slash' ), 10, 2 );

		// WordPress's own wp-sitemap.xml would list the same pages twice.
		add_filter(
			'wp_sitemaps_enabled',
			function ( $enabled ) {
				return Optimax_Sitemap::has_sitemap() ? false : $enabled;
			}
		);
	}

	/** /sitemap.xml and /sitemap-2.xml ... */
	public static function add_rules() {
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?' . self::QUERY_VAR . '=sitemap.xml', 'top' );
		add_rewrite_rule( '^(sitemap-[0-9]+\.xml)$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/**
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * Sends the file and stops WordPress there.
	 *
	 * @param WP $wp Request.
	 */
	public static function serve( $wp ) {
		if ( empty( $wp->query_vars[ self::QUERY_VAR ] ) ) {
			return;
		}

		$name = (string) $wp->query_vars[ self::QUERY_VAR ];
		$file = Optimax_Sitemap::storage_dir() . $name;

		if ( ! preg_match( '/^sitemap(-\d+)?\.xml$/', $name ) || ! is_file( $file ) ) {
			// Not generated yet: hand /sitemap.xml to WordPress's own sitemap, as before.
			if ( 'sitemap.xml' === $name && function_exists( 'wp_sitemaps_get_server' ) ) {
				$core = wp_sitemaps_get_server();

				if ( $core->sitemaps_enabled() ) {
					wp_safe_redirect( $core->index->get_index_url(), 302 );
					exit;
				}
			}

			$wp->query_vars = array( 'error' => '404' );

			return;
		}

		$modified = (int) filemtime( $file );
		$body     = null;

		// An index lists the part files: build their addresses for the current
		// permalink setting, in case it changed since the sitemap was saved.
		if ( 'sitemap.xml' === $name ) {
			$xml = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

			if ( false !== strpos( $xml, '<sitemapindex' ) ) {
				$body = Optimax_Sitemap::rewrite_index( $xml );
			}
		}

		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT' );
		header( 'Cache-Control: public, max-age=3600' );
		if ( null !== $body ) {
			header( 'Content-Length: ' . strlen( $body ) );
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML file saved by this plugin; its addresses are escaped with esc_url().
			exit;
		}

		header( 'Content-Length: ' . filesize( $file ) );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Adds the Sitemap line to the robots.txt WordPress makes.
	 *
	 * @param string $output Robots.txt.
	 * @param bool   $public Whether the site is visible to search engines.
	 * @return string
	 */
	public static function robots_txt( $output, $public ) {
		if ( ! $public || ! Optimax_Sitemap::has_sitemap() ) {
			return $output;
		}

		$line = 'Sitemap: ' . Optimax_Sitemap::sitemap_url();

		if ( false !== stripos( $output, $line ) ) {
			return $output;
		}

		return rtrim( $output ) . "\n\n" . $line . "\n";
	}

	/**
	 * Keeps /sitemap.xml from being redirected to /sitemap.xml/.
	 *
	 * @param string|false $redirect Redirect URL.
	 * @return string|false
	 */
	public static function no_trailing_slash( $redirect ) {
		if ( get_query_var( self::QUERY_VAR ) ) {
			return false;
		}

		return $redirect;
	}

	/**
	 * Other things that may answer /sitemap.xml instead of this plugin.
	 *
	 * @return array<int, array{name: string, fix: string}>
	 */
	public static function conflicts() {
		$found = array();

		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		// Only matters with pretty permalinks: the web server sends a real
		// file before WordPress runs.
		if ( '' !== (string) get_option( 'permalink_structure' ) && is_file( get_home_path() . 'sitemap.xml' ) ) {
			$found[] = array(
				'name' => __( 'A sitemap.xml file in your website folder', 'optimax-sitemap-by-devlixar' ),
				'fix'  => __( 'Your web server sends that file instead of the one from Optimax. Delete or rename it (keep a copy first).', 'optimax-sitemap-by-devlixar' ),
			);
		}

		if ( defined( 'WPSEO_VERSION' ) && class_exists( 'WPSEO_Options' ) && WPSEO_Options::get( 'enable_xml_sitemap', true ) ) {
			$found[] = array(
				'name' => 'Yoast SEO',
				'fix'  => __( 'Yoast makes its own sitemap. Turn it off in Yoast SEO > Settings > Site features > XML sitemaps, so search engines get one complete sitemap.', 'optimax-sitemap-by-devlixar' ),
			);
		}

		if ( class_exists( '\\RankMath\\Helper' ) && method_exists( '\\RankMath\\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'sitemap' ) ) {
			$found[] = array(
				'name' => 'Rank Math',
				'fix'  => __( 'Rank Math makes its own sitemap. Turn off the Sitemap module in Rank Math > Dashboard > Modules.', 'optimax-sitemap-by-devlixar' ),
			);
		}

		if ( defined( 'AIOSEO_VERSION' ) ) {
			$found[] = array(
				'name' => 'All in One SEO',
				'fix'  => __( 'All in One SEO can make its own sitemap. If it is on, turn it off in All in One SEO > Sitemaps.', 'optimax-sitemap-by-devlixar' ),
			);
		}

		return $found;
	}
}
