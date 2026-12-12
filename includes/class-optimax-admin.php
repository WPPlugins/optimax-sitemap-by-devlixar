<?php
/**
 * Settings > Optimax Sitemap, and the status box on the Dashboard.
 *
 * @package Optimax_Sitemap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 */
class Optimax_Sitemap_Admin {

	const PAGE = 'optimax-sitemap';

	/** Hooks. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_action( 'admin_post_optimax_sitemap_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_optimax_sitemap_generate', array( __CLASS__, 'handle_generate' ) );
		add_action( 'admin_post_optimax_sitemap_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'wp_ajax_optimax_sitemap_status', array( __CLASS__, 'ajax_status' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( OPTIMAX_SITEMAP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/** Settings > Optimax Sitemap. */
	public static function menu() {
		add_options_page(
			__( 'Optimax Sitemap', 'optimax-sitemap-by-devlixar' ),
			__( 'Optimax Sitemap', 'optimax-sitemap-by-devlixar' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * @param array $links Plugin row links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'optimax-sitemap-by-devlixar' ) . '</a>' );

		return $links;
	}

	/** @param string $hook Current admin page. */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook && 'index.php' !== $hook ) {
			return;
		}

		$base = plugin_dir_url( OPTIMAX_SITEMAP_FILE ) . 'assets/';
		wp_enqueue_style( 'optimax-sitemap-admin', $base . 'admin.css', array(), OPTIMAX_SITEMAP_VERSION );
		wp_enqueue_script( 'optimax-sitemap-admin', $base . 'admin.js', array(), OPTIMAX_SITEMAP_VERSION, true );
		wp_localize_script(
			'optimax-sitemap-admin',
			'OptimaxSitemap',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'optimax_sitemap_status' ),
			)
		);
	}

	/** Dashboard status box. */
	public static function dashboard_widget() {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'optimax_sitemap', __( 'Optimax Sitemap', 'optimax-sitemap-by-devlixar' ), array( __CLASS__, 'render_widget' ) );
		}
	}

	/** @return string */
	private static function page_url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/** Dashboard widget body. */
	public static function render_widget() {
		$settings = Optimax_Sitemap::settings();

		if ( '' === $settings['api_key'] ) {
			echo '<p>' . esc_html__( 'Connect your Optimax API key to generate a complete sitemap and see your site health score here.', 'optimax-sitemap-by-devlixar' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Connect Optimax', 'optimax-sitemap-by-devlixar' ) . '</a></p>';

			return;
		}

		echo '<div class="optimax-status" data-optimax-status>';
		self::render_status( Optimax_Sitemap::state() );
		echo '</div>';
		echo '<p class="optimax-widget-foot"><a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings and schedule', 'optimax-sitemap-by-devlixar' ) . '</a></p>';
	}

	/** The settings page. */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings  = Optimax_Sitemap::settings();
		$account   = Optimax_Sitemap::account();
		$connected = '' !== $settings['api_key'];
		$notice    = get_transient( 'optimax_sitemap_notice_' . get_current_user_id() );
		delete_transient( 'optimax_sitemap_notice_' . get_current_user_id() );
		?>
		<div class="wrap optimax-wrap">
			<h1><?php esc_html_e( 'Optimax Sitemap', 'optimax-sitemap-by-devlixar' ); ?></h1>

			<?php $optimax_tab = isset( $_GET['tab'] ) && 'content' === $_GET['tab'] ? 'content' : 'sitemap'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<nav class="nav-tab-wrapper optimax-tabs">
				<a href="<?php echo esc_url( self::page_url() ); ?>" class="nav-tab <?php echo 'sitemap' === $optimax_tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Sitemap', 'optimax-sitemap-by-devlixar' ); ?></a>
				<a href="<?php echo esc_url( Optimax_Sitemap_Content::tab_url() ); ?>" class="nav-tab <?php echo 'content' === $optimax_tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Content plan', 'optimax-sitemap-by-devlixar' ); ?></a>
			</nav>

			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'error' === $notice['type'] ? 'error' : 'success' ); ?> is-dismissible"><p><?php echo esc_html( $notice['text'] ); ?></p></div>
			<?php endif; ?>

			<?php if ( 'content' === $optimax_tab ) : ?>
				<?php Optimax_Sitemap_Content::render(); ?>
		</div>
				<?php
				return;
			endif;
			?>

			<p class="optimax-lead">
				<?php esc_html_e( 'Optimax crawls your website like a search engine does (JavaScript pages included), builds a complete XML sitemap, saves it here at /sitemap.xml and checks your site health on every crawl.', 'optimax-sitemap-by-devlixar' ); ?>
			</p>

			<?php foreach ( Optimax_Sitemap_Server::conflicts() as $conflict ) : ?>
				<div class="notice notice-warning"><p><strong><?php echo esc_html( $conflict['name'] ); ?>:</strong> <?php echo esc_html( $conflict['fix'] ); ?></p></div>
			<?php endforeach; ?>

			<div class="optimax-grid">
				<div class="optimax-card">
					<h2><?php esc_html_e( '1. Connect', 'optimax-sitemap-by-devlixar' ); ?></h2>
					<?php self::render_account( $settings, $account ); ?>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="optimax_sitemap_save" />
						<?php wp_nonce_field( 'optimax_sitemap_save' ); ?>

						<p>
							<label for="optimax-key"><strong><?php esc_html_e( 'API key', 'optimax-sitemap-by-devlixar' ); ?></strong></label><br />
							<input type="password" id="optimax-key" name="api_key" class="regular-text" autocomplete="off" spellcheck="false"
								placeholder="<?php echo esc_attr( $connected ? self::masked( $settings['api_key'] ) : '12|optx_…' ); ?>" />
							<br /><span class="description">
							<?php
							printf(
								/* translators: 1: link to the API keys page, 2: this website's address. */
								esc_html__( 'Create a key in %1$s for %2$s. Sitemaps need the Pro or Premium plan; content plans work from Growth.', 'optimax-sitemap-by-devlixar' ),
								'<a href="' . esc_url( OPTIMAX_APP_URL . '/dashboard/api-keys' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Optimax > API keys', 'optimax-sitemap-by-devlixar' ) . '</a>',
								'<code>' . esc_html( Optimax_Sitemap::host( Optimax_Sitemap::site_url() ) ) . '</code>'
							);
							?>
							</span>
						</p>

						<p>
							<label for="optimax-frequency"><strong><?php esc_html_e( 'Update the sitemap', 'optimax-sitemap-by-devlixar' ); ?></strong></label><br />
							<select id="optimax-frequency" name="frequency">
								<option value="weekly" <?php selected( $settings['frequency'], 'weekly' ); ?>><?php esc_html_e( 'Every week', 'optimax-sitemap-by-devlixar' ); ?></option>
								<option value="daily" <?php selected( $settings['frequency'], 'daily' ); ?>><?php esc_html_e( 'Every day', 'optimax-sitemap-by-devlixar' ); ?></option>
								<option value="off" <?php selected( $settings['frequency'], 'off' ); ?>><?php esc_html_e( 'Only when I click Generate', 'optimax-sitemap-by-devlixar' ); ?></option>
							</select>
							<br /><span class="description"><?php esc_html_e( 'Runs at night, site time. Each crawl counts toward your plan\'s daily crawls.', 'optimax-sitemap-by-devlixar' ); ?></span>
						</p>

						<p class="optimax-actions">
							<?php submit_button( $connected ? __( 'Save and check', 'optimax-sitemap-by-devlixar' ) : __( 'Connect', 'optimax-sitemap-by-devlixar' ), 'primary', 'submit', false ); ?>
						</p>
					</form>

					<?php if ( $connected ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="optimax-disconnect">
							<input type="hidden" name="action" value="optimax_sitemap_disconnect" />
							<?php wp_nonce_field( 'optimax_sitemap_disconnect' ); ?>
							<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remove the key', 'optimax-sitemap-by-devlixar' ); ?></button>
						</form>
					<?php endif; ?>
				</div>

				<div class="optimax-card">
					<h2><?php esc_html_e( '2. Your sitemap', 'optimax-sitemap-by-devlixar' ); ?></h2>
					<?php if ( $connected && ! Optimax_Sitemap::can_crawl() ) : ?>
						<div class="optimax-box optimax-bad"><p><?php esc_html_e( 'Your plan includes content plans but not sitemaps through the plugin. Sitemaps are part of Pro and Premium.', 'optimax-sitemap-by-devlixar' ); ?></p></div>
					<?php endif; ?>
					<div class="optimax-status" data-optimax-status>
						<?php self::render_status( Optimax_Sitemap::state() ); ?>
					</div>

					<?php
					$optimax_state   = Optimax_Sitemap::state();
					$optimax_running = ! empty( $optimax_state['crawl']['id'] ) && empty( $optimax_state['crawl']['is_finished'] );
					?>
					<?php if ( $connected && ! $optimax_running && Optimax_Sitemap::can_crawl() ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="optimax_sitemap_generate" />
							<?php wp_nonce_field( 'optimax_sitemap_generate' ); ?>
							<?php submit_button( __( 'Generate now', 'optimax-sitemap-by-devlixar' ), 'secondary', 'submit', false ); ?>
						</form>
					<?php endif; ?>

					<?php if ( Optimax_Sitemap::has_sitemap() ) : ?>
						<h3><?php esc_html_e( 'Tell Google about it', 'optimax-sitemap-by-devlixar' ); ?></h3>
						<p class="description">
							<?php
							printf(
								/* translators: %s: sitemap address. */
								esc_html__( 'In Google Search Console, open Sitemaps and submit %s once. It stays the same address, and every crawl updates it.', 'optimax-sitemap-by-devlixar' ),
								'<code>' . esc_html( Optimax_Sitemap::sitemap_url() ) . '</code>'
							);
							?>
						</p>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Connection summary.
	 *
	 * @param array $settings Settings.
	 * @param array $account  Last account check.
	 */
	private static function render_account( $settings, $account ) {
		if ( '' === $settings['api_key'] ) {
			echo '<p>' . esc_html__( 'Not connected yet.', 'optimax-sitemap-by-devlixar' ) . '</p>';

			return;
		}

		if ( empty( $account ) ) {
			return;
		}

		if ( empty( $account['ok'] ) ) {
			$code = isset( $account['error_code'] ) ? $account['error_code'] : '';
			echo '<div class="optimax-box optimax-bad"><p>' . esc_html( (string) $account['error'] ) . '</p>';

			if ( 'plan_required' === $code ) {
				echo '<p><a class="button" href="' . esc_url( OPTIMAX_APP_URL . '/pricing' ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Pro and Premium', 'optimax-sitemap-by-devlixar' ) . '</a></p>';
			} elseif ( 'invalid_key' === $code ) {
				echo '<p>' . esc_html__( 'Copy the whole key (it looks like 12|optx_…) from Optimax > API keys. If you lost it, create a new one.', 'optimax-sitemap-by-devlixar' ) . '</p>';
			}

			echo '</div>';

			return;
		}

		echo '<div class="optimax-box optimax-good"><p>';
		printf(
			/* translators: 1: plan name, 2: website the key is for. */
			esc_html__( 'Connected. Plan: %1$s. Key for %2$s.', 'optimax-sitemap-by-devlixar' ),
			'<strong>' . esc_html( $account['plan'] ) . '</strong>',
			'<strong>' . esc_html( $account['key_domain'] ) . '</strong>'
		);

		if ( null !== $account['crawls_day'] ) {
			echo '<br />';
			printf(
				/* translators: 1: crawls used, 2: crawls per day. */
				esc_html__( 'Crawls today: %1$d of %2$d.', 'optimax-sitemap-by-devlixar' ),
				(int) $account['crawls_used'],
				(int) $account['crawls_day']
			);
		}
		echo '</p></div>';

		if ( Optimax_Sitemap::domain_mismatch() ) {
			echo '<div class="optimax-box optimax-bad"><p>';
			printf(
				/* translators: 1: website the key is for, 2: this website. */
				esc_html__( 'This key is for %1$s, but this website is %2$s. Create a key for this website in Optimax > API keys.', 'optimax-sitemap-by-devlixar' ),
				'<strong>' . esc_html( $account['key_domain'] ) . '</strong>',
				'<strong>' . esc_html( Optimax_Sitemap::host( Optimax_Sitemap::site_url() ) ) . '</strong>'
			);
			echo '</p></div>';
		}
	}

	/**
	 * Latest crawl and saved sitemap. Also returned to the page by AJAX while a crawl runs.
	 *
	 * @param array $state State.
	 */
	public static function render_status( $state ) {
		$crawl   = isset( $state['crawl'] ) ? (array) $state['crawl'] : array();
		$saved   = isset( $state['last_saved'] ) ? (array) $state['last_saved'] : array();
		$running = ! empty( $crawl['id'] ) && empty( $crawl['is_finished'] );

		echo '<div data-running="' . ( $running ? '1' : '0' ) . '">';

		if ( $running ) {
			$progress = isset( $crawl['progress'] ) ? (int) $crawl['progress'] : 0;
			echo '<p><span class="spinner is-active optimax-spinner"></span><strong>' . esc_html__( 'Crawling your website…', 'optimax-sitemap-by-devlixar' ) . '</strong></p>';
			echo '<div class="optimax-bar"><span style="width:' . esc_attr( (string) max( 3, min( 100, $progress ) ) ) . '%"></span></div>';
			echo '<p class="description">';
			printf(
				/* translators: %d: pages found so far. */
				esc_html__( '%d pages so far. You can leave this page; it carries on in the background.', 'optimax-sitemap-by-devlixar' ),
				isset( $crawl['pages_crawled'] ) ? (int) $crawl['pages_crawled'] : 0
			);
			echo '</p>';
		}

		if ( ! empty( $state['error'] ) ) {
			echo '<div class="optimax-box optimax-bad"><p>' . esc_html( (string) $state['error'] ) . '</p>';
			if ( isset( $state['error_code'] ) && 'plan_required' === $state['error_code'] ) {
				echo '<p><a href="' . esc_url( OPTIMAX_APP_URL . '/pricing' ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Pro and Premium', 'optimax-sitemap-by-devlixar' ) . '</a></p>';
			}
			echo '</div>';
		}

		if ( $saved && Optimax_Sitemap::has_sitemap() ) {
			echo '<table class="optimax-facts"><tbody>';
			echo '<tr><th>' . esc_html__( 'Sitemap', 'optimax-sitemap-by-devlixar' ) . '</th><td><a href="' . esc_url( Optimax_Sitemap::sitemap_url() ) . '" target="_blank" rel="noopener">' . esc_html( Optimax_Sitemap::sitemap_url() ) . '</a></td></tr>';

			if ( null !== $saved['url_count'] ) {
				echo '<tr><th>' . esc_html__( 'Pages', 'optimax-sitemap-by-devlixar' ) . '</th><td>' . esc_html( number_format_i18n( (int) $saved['url_count'] ) );
				if ( ! empty( $saved['limit'] ) ) {
					echo ' <span class="description">' . esc_html__( '(your plan\'s URL limit was reached)', 'optimax-sitemap-by-devlixar' ) . '</span>';
				}
				echo '</td></tr>';
			}

			if ( null !== $saved['health_score'] ) {
				$score = (int) $saved['health_score'];
				$tone  = $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'bad' );
				echo '<tr><th>' . esc_html__( 'Health score', 'optimax-sitemap-by-devlixar' ) . '</th><td><span class="optimax-score optimax-score-' . esc_attr( $tone ) . '">' . esc_html( (string) $score ) . '/100</span> ';
				echo '<a href="' . esc_url( OPTIMAX_APP_URL . '/audit/' . rawurlencode( (string) $saved['id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Full report on Optimax', 'optimax-sitemap-by-devlixar' ) . '</a></td></tr>';
			}

			echo '<tr><th>' . esc_html__( 'Updated', 'optimax-sitemap-by-devlixar' ) . '</th><td>';
			printf(
				/* translators: %s: time since, e.g. "2 hours". */
				esc_html__( '%s ago', 'optimax-sitemap-by-devlixar' ),
				esc_html( human_time_diff( (int) $saved['saved_at'] ) )
			);
			echo '</td></tr>';

			$next = wp_next_scheduled( Optimax_Sitemap::CRON_SCHEDULED );
			if ( $next ) {
				echo '<tr><th>' . esc_html__( 'Next update', 'optimax-sitemap-by-devlixar' ) . '</th><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		} elseif ( ! $running && empty( $state['error'] ) ) {
			echo '<p>' . esc_html__( 'No sitemap yet. Connect your key, then click Generate now.', 'optimax-sitemap-by-devlixar' ) . '</p>';
		}

		echo '</div>';
	}

	/** AJAX: the status box, checked again while a crawl runs. */
	public static function ajax_status() {
		check_ajax_referer( 'optimax_sitemap_status' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$state = Optimax_Sitemap::refresh();

		ob_start();
		self::render_status( $state );

		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/** Save the key and schedule, then check the key with Optimax. */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'optimax-sitemap-by-devlixar' ), 403 );
		}
		check_admin_referer( 'optimax_sitemap_save' );

		$settings = Optimax_Sitemap::settings();
		$key      = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
		$freq     = isset( $_POST['frequency'] ) ? sanitize_key( wp_unslash( $_POST['frequency'] ) ) : 'weekly';

		if ( '' !== $key ) {
			$settings['api_key'] = $key;
		}
		$settings['frequency'] = in_array( $freq, array( 'daily', 'weekly', 'off' ), true ) ? $freq : 'weekly';

		update_option( Optimax_Sitemap::SETTINGS, $settings, false );
		Optimax_Sitemap::reschedule();

		if ( '' === $settings['api_key'] ) {
			self::back( 'error', __( 'Paste your API key first.', 'optimax-sitemap-by-devlixar' ) );
		}

		try {
			Optimax_Sitemap::check_account();
		} catch ( Optimax_Sitemap_Error $e ) {
			self::back( 'error', $e->getMessage() );
		}

		if ( Optimax_Sitemap::domain_mismatch() ) {
			self::back( 'error', __( 'Saved, but this key is for another website. See below.', 'optimax-sitemap-by-devlixar' ) );
		}

		Optimax_Sitemap::reschedule();

		if ( ! Optimax_Sitemap::can_crawl() ) {
			self::back( 'success', __( 'Connected. This key is for content plans: open the Content plan tab.', 'optimax-sitemap-by-devlixar' ) );
		}

		// First connection: make the first sitemap straight away.
		if ( ! Optimax_Sitemap::has_sitemap() && empty( Optimax_Sitemap::state()['crawl'] ) ) {
			try {
				Optimax_Sitemap::generate();
				self::back( 'success', __( 'Connected. Your first crawl has started.', 'optimax-sitemap-by-devlixar' ) );
			} catch ( Optimax_Sitemap_Error $e ) {
				self::back( 'error', $e->getMessage() );
			}
		}

		self::back( 'success', __( 'Saved.', 'optimax-sitemap-by-devlixar' ) );
	}

	/** Start a crawl now. */
	public static function handle_generate() {
		self::guard( 'optimax_sitemap_generate' );

		$state = Optimax_Sitemap::state();
		if ( ! empty( $state['crawl']['id'] ) && empty( $state['crawl']['is_finished'] ) ) {
			self::back( 'success', __( 'A crawl is already running.', 'optimax-sitemap-by-devlixar' ) );
		}

		try {
			Optimax_Sitemap::generate();
		} catch ( Optimax_Sitemap_Error $e ) {
			self::back( 'error', $e->getMessage() );
		}

		self::back( 'success', __( 'Crawl started.', 'optimax-sitemap-by-devlixar' ) );
	}

	/** Forget the key. The saved sitemap stays until the plugin is deleted. */
	public static function handle_disconnect() {
		self::guard( 'optimax_sitemap_disconnect' );

		$settings            = Optimax_Sitemap::settings();
		$settings['api_key'] = '';
		update_option( Optimax_Sitemap::SETTINGS, $settings, false );
		delete_option( Optimax_Sitemap::ACCOUNT );
		Optimax_Sitemap::reschedule();

		self::back( 'success', __( 'The key was removed. Your last sitemap is still served.', 'optimax-sitemap-by-devlixar' ) );
	}

	/** @param string $action Nonce action. */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'optimax-sitemap-by-devlixar' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * @param string $type success or error.
	 * @param string $text Message.
	 */
	private static function back( $type, $text ) {
		set_transient(
			'optimax_sitemap_notice_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/** "12|optx_…abcd" */
	private static function masked( $key ) {
		return 'optx_…' . substr( $key, -4 );
	}
}
