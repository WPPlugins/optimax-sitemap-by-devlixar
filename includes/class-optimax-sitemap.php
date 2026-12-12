<?php
/**
 * Starts crawls, follows the latest one and saves the finished sitemap.
 *
 * The files go to wp-content/uploads/optimax-sitemap/ and are served at
 * /sitemap.xml by Optimax_Sitemap_Server. What happened last is kept in the
 * optimax_sitemap_state option.
 *
 * @package Optimax_Sitemap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sitemap generation and scheduling.
 */
class Optimax_Sitemap {

	const SETTINGS = 'optimax_sitemap_settings';
	const STATE    = 'optimax_sitemap_state';
	const ACCOUNT  = 'optimax_sitemap_account';

	const CRON_SCHEDULED = 'optimax_sitemap_scheduled';
	const CRON_POLL      = 'optimax_sitemap_poll';

	/** Seconds between checks of a running crawl in the background. */
	const POLL_SECONDS = 60;

	/** Give up following a crawl after this long. */
	const GIVE_UP_SECONDS = 3 * HOUR_IN_SECONDS;

	/** Hooks. */
	public static function init() {
		add_action( self::CRON_SCHEDULED, array( __CLASS__, 'run_scheduled' ) );
		add_action( self::CRON_POLL, array( __CLASS__, 'run_poll' ) );
	}

	/** Plugin activated. */
	public static function activate() {
		Optimax_Sitemap_Server::add_rules();
		flush_rewrite_rules();
		self::reschedule();
	}

	/** Plugin deactivated: stop background work, keep settings and files. */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_SCHEDULED );
		wp_clear_scheduled_hook( self::CRON_POLL );
		flush_rewrite_rules();
	}

	/** @return array{api_key: string, frequency: string} */
	public static function settings() {
		$saved = get_option( self::SETTINGS, array() );

		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'api_key'   => '',
				'frequency' => 'weekly',
			)
		);
	}

	/** @return array */
	public static function state() {
		$state = get_option( self::STATE, array() );

		return is_array( $state ) ? $state : array();
	}

	/** The website address that gets crawled. */
	public static function site_url() {
		/**
		 * Filters the address Optimax crawls. Defaults to the home page.
		 *
		 * @param string $url Home URL.
		 */
		return (string) apply_filters( 'optimax_sitemap_site_url', home_url( '/' ) );
	}

	/** Host without www, for comparing with the API key's website. */
	public static function host( $url ) {
		$host = strtolower( (string) wp_parse_url( false === strpos( $url, '://' ) ? 'http://' . $url : $url, PHP_URL_HOST ) );

		return preg_replace( '/^www\./', '', $host );
	}

	/** @return Optimax_Sitemap_Client */
	public static function client() {
		$settings = self::settings();

		return new Optimax_Sitemap_Client( $settings['api_key'] );
	}

	/** Folder the sitemap files are saved in. */
	public static function storage_dir() {
		$uploads = wp_upload_dir( null, false );

		return trailingslashit( $uploads['basedir'] ) . 'optimax-sitemap/';
	}

	/** Whether a finished sitemap is saved and can be served. */
	public static function has_sitemap() {
		return is_file( self::storage_dir() . 'sitemap.xml' );
	}

	/** Public address of the sitemap. */
	public static function sitemap_url() {
		return self::file_url( 'sitemap.xml' );
	}

	/**
	 * Public address of one sitemap file, for the site's permalink setting.
	 *
	 * With "Plain" permalinks WordPress has no rewrite rules, so the file is
	 * asked for with a query string, the same way core's own sitemap is.
	 *
	 * @param string $name sitemap.xml or sitemap-N.xml.
	 * @return string
	 */
	public static function file_url( $name ) {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return add_query_arg( Optimax_Sitemap_Server::QUERY_VAR, $name, home_url( '/' ) );
		}

		return home_url( '/' . $name );
	}

	/**
	 * Checks the key with Optimax and remembers the plan and website it is for.
	 *
	 * @return array The account summary.
	 * @throws Optimax_Sitemap_Error When the key does not work.
	 */
	public static function check_account() {
		try {
			$me = self::client()->me();
		} catch ( Optimax_Sitemap_Error $e ) {
			update_option(
				self::ACCOUNT,
				array(
					'ok'         => false,
					'error'      => $e->getMessage(),
					'error_code' => $e->error_code,
					'checked_at' => time(),
				),
				false
			);
			throw $e;
		}

		$account = array(
			'ok'          => true,
			'plan'        => isset( $me['plan']['name'] ) ? (string) $me['plan']['name'] : '',
			'max_urls'    => isset( $me['plan']['max_urls'] ) ? $me['plan']['max_urls'] : null,
			'crawls_day'  => isset( $me['plan']['crawls_per_day'] ) ? (int) $me['plan']['crawls_per_day'] : null,
			'crawls_used' => isset( $me['plan']['crawls_used_today'] ) ? (int) $me['plan']['crawls_used_today'] : null,
			'key_domain'  => isset( $me['key']['domain'] ) ? (string) $me['key']['domain'] : '',
			// What the key can do (Growth keys: content plans only). Older servers: sitemaps.
			'sitemaps'    => isset( $me['features']['sitemaps'] ) ? (bool) $me['features']['sitemaps'] : true,
			'content'     => isset( $me['features']['content_plans'] ) ? (bool) $me['features']['content_plans'] : false,
			'checked_at'  => time(),
		);

		update_option( self::ACCOUNT, $account, false );

		return $account;
	}

	/** @return array */
	public static function account() {
		$account = get_option( self::ACCOUNT, array() );

		return is_array( $account ) ? $account : array();
	}

	/** False when the key is for content plans only (no crawls). */
	public static function can_crawl() {
		$account = self::account();

		return ! isset( $account['sitemaps'] ) || (bool) $account['sitemaps'];
	}

	/** True when the saved key belongs to another website. */
	public static function domain_mismatch() {
		$account = self::account();

		return ! empty( $account['key_domain'] ) && self::host( $account['key_domain'] ) !== self::host( self::site_url() );
	}

	/**
	 * Starts a crawl of this website.
	 *
	 * @return array The crawl.
	 * @throws Optimax_Sitemap_Error When Optimax refuses.
	 */
	public static function generate() {
		$state = self::state();

		try {
			$crawl = self::client()->start( self::site_url() );
		} catch ( Optimax_Sitemap_Error $e ) {
			$state['error']      = $e->getMessage();
			$state['error_code'] = $e->error_code;
			update_option( self::STATE, $state, false );
			throw $e;
		}

		$state['crawl']      = $crawl;
		$state['started_at'] = time();
		$state['error']      = null;
		$state['error_code'] = null;
		$state['failures']   = 0;
		update_option( self::STATE, $state, false );

		self::schedule_poll();

		return $crawl;
	}

	/**
	 * Checks the latest crawl and saves the sitemap once it has finished.
	 * Cheap to call often: a saved crawl is not fetched again.
	 *
	 * @return array The state.
	 */
	public static function refresh() {
		$state = self::state();
		$crawl = isset( $state['crawl'] ) ? (array) $state['crawl'] : array();

		if ( empty( $crawl['id'] ) || ( ! empty( $crawl['is_finished'] ) && self::is_saved( $state, $crawl ) ) ) {
			return $state;
		}

		if ( ! empty( $state['started_at'] ) && time() - (int) $state['started_at'] > self::GIVE_UP_SECONDS && empty( $crawl['is_finished'] ) ) {
			$state['crawl']['is_finished'] = true;
			$state['error']                = __( 'The crawl took too long to report back. Start a new one.', 'optimax-sitemap-by-devlixar' );
			update_option( self::STATE, $state, false );

			return $state;
		}

		try {
			if ( empty( $crawl['is_finished'] ) ) {
				$crawl          = self::client()->status( $crawl['id'] );
				$state['crawl'] = $crawl;
			}

			if ( isset( $crawl['status'] ) && 'completed' === $crawl['status'] && ! self::is_saved( $state, $crawl ) ) {
				$state = self::save( $crawl, $state );
			} elseif ( isset( $crawl['status'] ) && 'failed' === $crawl['status'] ) {
				$state['error'] = ! empty( $crawl['error'] ) ? (string) $crawl['error'] : __( 'The crawl failed.', 'optimax-sitemap-by-devlixar' );
			}

			$state['failures'] = 0;
		} catch ( Optimax_Sitemap_Error $e ) {
			// A slow status check is not a failed crawl: it keeps running on Optimax.
			$state['failures'] = isset( $state['failures'] ) ? (int) $state['failures'] + 1 : 1;

			if ( ! $e->is_temporary() || $state['failures'] >= 5 ) {
				$state['crawl']['is_finished'] = true;
				$state['error']                = $e->getMessage();
				$state['error_code']           = $e->error_code;
			}
		}

		update_option( self::STATE, $state, false );

		if ( empty( $state['crawl']['is_finished'] ) || ( isset( $state['crawl']['status'] ) && 'completed' === $state['crawl']['status'] && ! self::is_saved( $state, $state['crawl'] ) ) ) {
			self::schedule_poll();
		}

		return $state;
	}

	/**
	 * Whether this crawl's files are already saved.
	 *
	 * @param array $state State.
	 * @param array $crawl Crawl.
	 */
	private static function is_saved( $state, $crawl ) {
		return ! empty( $state['last_saved']['id'] ) && isset( $crawl['id'] ) && $state['last_saved']['id'] === $crawl['id'];
	}

	/**
	 * Downloads every file of a finished crawl and swaps them in.
	 *
	 * @param array $crawl Finished crawl.
	 * @param array $state State.
	 * @return array New state.
	 * @throws Optimax_Sitemap_Error When a download fails.
	 */
	private static function save( $crawl, $state ) {
		$dir = self::storage_dir();

		if ( ! wp_mkdir_p( $dir ) ) {
			throw new Optimax_Sitemap_Error( esc_html__( 'Could not create the folder for the sitemap in wp-content/uploads.', 'optimax-sitemap-by-devlixar' ), 'not_writable' );
		}

		// Above 50,000 URLs sitemap.xml is an index of sitemap-1.xml, sitemap-2.xml ...
		$files = ! empty( $crawl['files'] ) ? (array) $crawl['files'] : array( 'sitemap.xml' );
		$ready = array();

		foreach ( $files as $name ) {
			if ( ! preg_match( '/^sitemap(-\d+)?\.xml$/', (string) $name ) ) {
				continue;
			}

			$xml = self::client()->download( $crawl['id'], $name );

			if ( false === strpos( $xml, '<urlset' ) && false === strpos( $xml, '<sitemapindex' ) ) {
				/* translators: %s: file name. */
				throw new Optimax_Sitemap_Error( esc_html( sprintf( __( 'The downloaded file %s is not a sitemap.', 'optimax-sitemap-by-devlixar' ), $name ) ), 'bad_download' );
			}

			// An index lists Optimax's own download links; point them at this site.
			$xml = self::rewrite_index( $xml );

			if ( false === file_put_contents( $dir . $name . '.tmp', $xml ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				throw new Optimax_Sitemap_Error( esc_html__( 'Could not write the sitemap in wp-content/uploads.', 'optimax-sitemap-by-devlixar' ), 'not_writable' );
			}

			$ready[ $name ] = $dir . $name;
		}

		if ( ! $ready ) {
			throw new Optimax_Sitemap_Error( esc_html__( 'The crawl finished without a sitemap file.', 'optimax-sitemap-by-devlixar' ), 'bad_download' );
		}

		// Parts first, the index last, so the index never points at a missing part.
		foreach ( array_reverse( $ready, true ) as $target ) {
			rename( $target . '.tmp', $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		}

		// Remove parts left over from a bigger earlier crawl.
		foreach ( (array) glob( $dir . 'sitemap-*.xml' ) as $old ) {
			if ( ! in_array( $old, $ready, true ) ) {
				wp_delete_file( $old );
			}
		}

		$state['last_saved'] = array(
			'id'           => $crawl['id'],
			'url_count'    => isset( $crawl['url_count'] ) ? (int) $crawl['url_count'] : null,
			'health_score' => isset( $crawl['health_score'] ) ? $crawl['health_score'] : null,
			'limit'        => ! empty( $crawl['limit_reached'] ),
			'files'        => array_keys( $ready ),
			'saved_at'     => time(),
		);
		$state['error']      = null;
		$state['error_code'] = null;

		return $state;
	}

	/**
	 * Points the entries of a sitemap index at this website's own files.
	 *
	 * @param string $xml Sitemap or index.
	 * @return string
	 */
	public static function rewrite_index( $xml ) {
		if ( false === strpos( $xml, '<sitemapindex' ) ) {
			return $xml;
		}

		return preg_replace_callback(
			'#<loc>([^<]*?(sitemap-\d+\.xml)[^<]*)</loc>#',
			function ( $m ) {
				return '<loc>' . esc_url( self::file_url( $m[2] ) ) . '</loc>';
			},
			$xml
		);
	}

	/** Schedules the next background check of a running crawl. */
	public static function schedule_poll() {
		if ( ! wp_next_scheduled( self::CRON_POLL ) ) {
			wp_schedule_single_event( time() + self::POLL_SECONDS, self::CRON_POLL );
		}
	}

	/** Sets the recurring crawl to the chosen frequency. */
	public static function reschedule() {
		wp_clear_scheduled_hook( self::CRON_SCHEDULED );

		$settings = self::settings();

		if ( in_array( $settings['frequency'], array( 'daily', 'weekly' ), true ) && '' !== $settings['api_key'] && self::can_crawl() ) {
			// Night time on the site's clock, so crawls do not slow busy hours.
			$next = strtotime( 'tomorrow 03:00', current_time( 'timestamp' ) ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
			wp_schedule_event( $next, $settings['frequency'], self::CRON_SCHEDULED );
		}
	}

	/** Cron: the recurring crawl. */
	public static function run_scheduled() {
		$state = self::state();

		// One at a time: if the last crawl is still running, just follow it.
		if ( ! empty( $state['crawl']['id'] ) && empty( $state['crawl']['is_finished'] ) ) {
			self::refresh();

			return;
		}

		try {
			self::generate();
		} catch ( Optimax_Sitemap_Error $e ) {
			// Saved in the state and shown in the admin.
			return;
		}
	}

	/** Cron: follow a running crawl. */
	public static function run_poll() {
		self::refresh();
	}
}
