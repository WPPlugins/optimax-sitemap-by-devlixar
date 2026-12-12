<?php
/**
 * Settings > Optimax Sitemap > Content plan: applies an Optimax content plan
 * to this website. Existing pages get the new SEO title and description;
 * pages the plan says are new are created as drafts. Nothing is published.
 *
 * @package Optimax_Sitemap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content plans.
 */
class Optimax_Sitemap_Content {

	/** Post meta: the Optimax plan page a post was made or updated from. */
	const META_PAGE = '_optimax_plan_page';

	/** Post meta used when no SEO plugin is active. */
	const META_TITLE = '_optimax_seo_title';
	const META_DESC  = '_optimax_seo_description';

	/** Front-end hooks (titles and descriptions when no SEO plugin is active). */
	public static function init() {
		if ( is_admin() ) {
			add_action( 'admin_post_optimax_content_apply', array( __CLASS__, 'handle_apply' ) );

			return;
		}

		if ( null === self::seo_plugin() ) {
			add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ), 20 );
			add_action( 'wp_head', array( __CLASS__, 'meta_description' ), 1 );
		}
	}

	/**
	 * The SEO plugin that owns titles and descriptions on this site, if any.
	 *
	 * @return string|null yoast, rankmath, aioseo, seopress or null.
	 */
	public static function seo_plugin() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			return 'aioseo';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}

		return null;
	}

	/** @return string */
	private static function seo_plugin_name() {
		$names = array(
			'yoast'    => 'Yoast SEO',
			'rankmath' => 'Rank Math',
			'aioseo'   => 'All in One SEO',
			'seopress' => 'SEOPress',
		);
		$key   = self::seo_plugin();

		return null === $key ? __( 'Optimax (no SEO plugin found)', 'optimax-sitemap-by-devlixar' ) : $names[ $key ];
	}

	/**
	 * @param string $title Title WordPress would use.
	 * @return string
	 */
	public static function document_title( $title ) {
		if ( is_singular() ) {
			$own = get_post_meta( get_queried_object_id(), self::META_TITLE, true );
			if ( is_string( $own ) && '' !== $own ) {
				return $own;
			}
		}

		return $title;
	}

	/** <meta name="description"> for pages that have one from a plan. */
	public static function meta_description() {
		if ( ! is_singular() ) {
			return;
		}

		$desc = get_post_meta( get_queried_object_id(), self::META_DESC, true );
		if ( is_string( $desc ) && '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
		}
	}

	/**
	 * The post at an address on this site (by path, so http/https and www do not matter).
	 *
	 * @param string $url Address from the plan.
	 * @return int Post ID or 0.
	 */
	public static function find_post( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		if ( '' === trim( $path, '/' ) ) {
			return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		}

		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );

		return (int) url_to_postid( home_url( $path . ( '' !== $query ? '?' . $query : '' ) ) );
	}

	/**
	 * The draft made earlier for a new plan page.
	 *
	 * @param int $page_id Optimax page id.
	 * @return int Post ID or 0.
	 */
	public static function find_draft( $page_id ) {
		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => array( 'draft', 'pending', 'publish', 'future', 'private' ),
				'meta_key'       => self::META_PAGE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'meta_value'     => (string) (int) $page_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);

		return $posts ? (int) $posts[0] : 0;
	}

	/**
	 * Writes the SEO title and description where the site's SEO plugin reads them.
	 *
	 * @param int    $post_id     Post.
	 * @param string $title       SEO title.
	 * @param string $description Meta description.
	 */
	public static function write_seo( $post_id, $title, $description ) {
		$title       = sanitize_text_field( $title );
		$description = sanitize_textarea_field( $description );

		switch ( self::seo_plugin() ) {
			case 'yoast':
				update_post_meta( $post_id, '_yoast_wpseo_title', $title );
				update_post_meta( $post_id, '_yoast_wpseo_metadesc', $description );
				// Yoast keeps a copy (its "indexable"); saving the post refreshes it.
				wp_update_post( array( 'ID' => $post_id ) );
				break;
			case 'rankmath':
				update_post_meta( $post_id, 'rank_math_title', $title );
				update_post_meta( $post_id, 'rank_math_description', $description );
				break;
			case 'seopress':
				update_post_meta( $post_id, '_seopress_titles_title', $title );
				update_post_meta( $post_id, '_seopress_titles_desc', $description );
				break;
			case 'aioseo':
				if ( class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) && method_exists( '\AIOSEO\Plugin\Common\Models\Post', 'getPost' ) ) {
					$row              = \AIOSEO\Plugin\Common\Models\Post::getPost( $post_id );
					$row->post_id     = $post_id;
					$row->title       = $title;
					$row->description = $description;
					$row->save();
				}
				break;
			default:
				update_post_meta( $post_id, self::META_TITLE, $title );
				update_post_meta( $post_id, self::META_DESC, $description );
		}
	}

	/**
	 * Applies one plan page: updates the existing post, or creates a draft.
	 *
	 * @param array $page Page from the API.
	 * @return array{action: string, url: string, post_id: int}|null Null when the page is not on this site.
	 */
	public static function apply_page( $page ) {
		if ( empty( $page['title'] ) ) {
			return null;
		}

		if ( empty( $page['is_new'] ) ) {
			$post_id = self::find_post( (string) $page['url'] );
			if ( ! $post_id ) {
				return null;
			}

			self::write_seo( $post_id, (string) $page['title'], (string) $page['description'] );
			update_post_meta( $post_id, self::META_PAGE, (string) (int) $page['id'] );

			return array(
				'action'  => 'updated',
				'url'     => (string) get_permalink( $post_id ),
				'post_id' => $post_id,
			);
		}

		$post_id = self::find_draft( (int) $page['id'] );

		if ( ! $post_id ) {
			$slug     = basename( trim( (string) $page['slug'], '/' ) );
			$keywords = array_filter( array_map( 'sanitize_text_field', (array) $page['secondary_keywords'] ) );
			$brief    = sprintf(
				/* translators: 1: main keyword, 2: supporting keywords. */
				__( 'Optimax content plan. Main keyword: %1$s. Also cover: %2$s. Replace this text with the page content.', 'optimax-sitemap-by-devlixar' ),
				sanitize_text_field( (string) $page['primary_keyword'] ),
				$keywords ? implode( ', ', $keywords ) : '-'
			);

			$post_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => sanitize_text_field( ! empty( $page['h1'] ) ? (string) $page['h1'] : (string) $page['topic'] ),
					'post_name'    => sanitize_title( $slug ),
					'post_content' => '<!-- wp:paragraph --><p>' . esc_html( $brief ) . '</p><!-- /wp:paragraph -->',
				),
				true
			);

			if ( is_wp_error( $post_id ) ) {
				return null;
			}
		}

		self::write_seo( $post_id, (string) $page['title'], (string) $page['description'] );
		update_post_meta( $post_id, self::META_PAGE, (string) (int) $page['id'] );

		return array(
			'action'  => 'draft',
			'url'     => (string) get_permalink( $post_id ),
			'post_id' => (int) $post_id,
		);
	}

	/** Apply one page, or every page, then back to the tab. */
	public static function handle_apply() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'optimax-sitemap-by-devlixar' ), 403 );
		}
		check_admin_referer( 'optimax_content_apply' );

		$plan_id = isset( $_POST['plan'] ) ? absint( $_POST['plan'] ) : 0;
		$only    = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 0;

		try {
			// Fresh from Optimax: never what the form sent.
			$plan = Optimax_Sitemap::client()->content_plan( $plan_id );
		} catch ( Optimax_Sitemap_Error $e ) {
			self::back( $plan_id, 'error', $e->getMessage() );
		}

		$done    = 0;
		$missing = 0;
		foreach ( (array) $plan['pages'] as $page ) {
			if ( $only && (int) $page['id'] !== $only ) {
				continue;
			}

			$result = self::apply_page( $page );
			if ( null === $result ) {
				++$missing;
				continue;
			}

			++$done;
			try {
				Optimax_Sitemap::client()->content_applied( $plan_id, (int) $page['id'], $result['action'], $result['url'] );
			} catch ( Optimax_Sitemap_Error $e ) {
				// Applied here either way; the dashboard just does not show it yet.
				unset( $e );
			}
		}

		/* translators: %d: number of pages. */
		$text = sprintf( _n( '%d page applied.', '%d pages applied.', $done, 'optimax-sitemap-by-devlixar' ), $done );
		if ( $missing ) {
			/* translators: %d: number of pages. */
			$text .= ' ' . sprintf( _n( '%d page was not found on this site; copy its title from the table.', '%d pages were not found on this site; copy their titles from the table.', $missing, 'optimax-sitemap-by-devlixar' ), $missing );
		}

		self::back( $plan_id, $done ? 'success' : 'error', $text );
	}

	/**
	 * @param int    $plan_id Plan.
	 * @param string $type    success or error.
	 * @param string $text    Message.
	 */
	private static function back( $plan_id, $type, $text ) {
		set_transient(
			'optimax_sitemap_notice_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::tab_url( $plan_id ) );
		exit;
	}

	/**
	 * @param int $plan_id Plan to open.
	 * @return string
	 */
	public static function tab_url( $plan_id = 0 ) {
		$args = array(
			'page' => Optimax_Sitemap_Admin::PAGE,
			'tab'  => 'content',
		);
		if ( $plan_id ) {
			$args['plan'] = (int) $plan_id;
		}

		return add_query_arg( $args, admin_url( 'options-general.php' ) );
	}

	/** The tab. */
	public static function render() {
		$settings = Optimax_Sitemap::settings();
		$account  = Optimax_Sitemap::account();

		echo '<p class="optimax-lead">' . esc_html__( 'Apply your Optimax content plan to this website: existing pages get their new SEO title and description, and new pages are created as drafts for you to write and publish. Nothing is published by itself.', 'optimax-sitemap-by-devlixar' ) . '</p>';

		if ( '' === $settings['api_key'] ) {
			echo '<div class="optimax-card"><p>' . esc_html__( 'Connect your Optimax API key on the Sitemap tab first.', 'optimax-sitemap-by-devlixar' ) . '</p></div>';

			return;
		}

		if ( isset( $account['content'] ) && ! $account['content'] ) {
			echo '<div class="optimax-card"><div class="optimax-box optimax-bad"><p>' . esc_html__( 'Content plans are part of the Optimax Growth, Pro and Premium plans.', 'optimax-sitemap-by-devlixar' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( OPTIMAX_APP_URL . '/pricing' ) . '" target="_blank" rel="noopener">' . esc_html__( 'See the plans', 'optimax-sitemap-by-devlixar' ) . '</a></p></div></div>';

			return;
		}

		try {
			$plans = Optimax_Sitemap::client()->content_plans();
		} catch ( Optimax_Sitemap_Error $e ) {
			echo '<div class="optimax-card"><div class="optimax-box optimax-bad"><p>' . esc_html( $e->getMessage() ) . '</p></div></div>';

			return;
		}

		if ( ! $plans ) {
			echo '<div class="optimax-card"><p>';
			printf(
				/* translators: 1: this website, 2: link to Content Plan in Optimax. */
				esc_html__( 'No content plan for %1$s yet. Make one in %2$s and choose this website in its first step.', 'optimax-sitemap-by-devlixar' ),
				'<strong>' . esc_html( Optimax_Sitemap::host( Optimax_Sitemap::site_url() ) ) . '</strong>',
				'<a href="' . esc_url( OPTIMAX_APP_URL . '/dashboard/content-plan' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Optimax > Content Plan', 'optimax-sitemap-by-devlixar' ) . '</a>'
			);
			echo '</p></div>';

			return;
		}

		$ids     = wp_list_pluck( $plans, 'id' );
		$plan_id = isset( $_GET['plan'] ) ? absint( $_GET['plan'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $plan_id, array_map( 'intval', $ids ), true ) ) {
			$plan_id = (int) $ids[0];
		}

		try {
			$plan = Optimax_Sitemap::client()->content_plan( $plan_id );
		} catch ( Optimax_Sitemap_Error $e ) {
			echo '<div class="optimax-card"><div class="optimax-box optimax-bad"><p>' . esc_html( $e->getMessage() ) . '</p></div></div>';

			return;
		}

		echo '<div class="optimax-card optimax-wide">';

		if ( count( $plans ) > 1 ) {
			echo '<p class="optimax-plans">';
			foreach ( $plans as $p ) {
				$current = (int) $p['id'] === $plan_id;
				echo $current ? '<strong>' . esc_html( $p['name'] ) . '</strong>' : '<a href="' . esc_url( self::tab_url( (int) $p['id'] ) ) . '">' . esc_html( $p['name'] ) . '</a>';
				echo ' &nbsp; ';
			}
			echo '</p>';
		}

		echo '<h2>' . esc_html( $plan['name'] ) . '</h2>';
		echo '<p class="description">';
		printf(
			/* translators: %s: SEO plugin name. */
			esc_html__( 'Titles and descriptions are saved in: %s.', 'optimax-sitemap-by-devlixar' ),
			'<strong>' . esc_html( self::seo_plugin_name() ) . '</strong>'
		);
		if ( ! empty( $plan['waiting'] ) ) {
			echo ' ';
			printf(
				/* translators: 1: number of pages, 2: link. */
				esc_html__( '%1$d more pages are not written yet; write them in %2$s.', 'optimax-sitemap-by-devlixar' ),
				(int) $plan['waiting'],
				'<a href="' . esc_url( (string) $plan['dashboard_url'] ) . '" target="_blank" rel="noopener">Optimax</a>'
			);
		}
		echo '</p>';

		if ( ! $plan['pages'] ) {
			echo '<p>' . esc_html__( 'No pages are written in this plan yet.', 'optimax-sitemap-by-devlixar' ) . '</p></div>';

			return;
		}

		self::apply_form( $plan_id, 0, __( 'Apply all pages', 'optimax-sitemap-by-devlixar' ), 'primary' );

		echo '<table class="widefat striped optimax-plan"><thead><tr>';
		echo '<th>' . esc_html__( 'Page', 'optimax-sitemap-by-devlixar' ) . '</th>';
		echo '<th>' . esc_html__( 'SEO title and description', 'optimax-sitemap-by-devlixar' ) . '</th>';
		echo '<th>' . esc_html__( 'On this site', 'optimax-sitemap-by-devlixar' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $plan['pages'] as $page ) {
			$post_id = empty( $page['is_new'] ) ? self::find_post( (string) $page['url'] ) : self::find_draft( (int) $page['id'] );
			$applied = $post_id && (string) (int) $page['id'] === (string) get_post_meta( $post_id, self::META_PAGE, true );

			echo '<tr><td><strong>' . esc_html( $page['topic'] ) . '</strong><br />';
			if ( empty( $page['is_new'] ) ) {
				echo '<code>' . esc_html( (string) wp_parse_url( (string) $page['url'], PHP_URL_PATH ) ) . '</code>';
			} else {
				echo '<span class="optimax-new">' . esc_html__( 'New page', 'optimax-sitemap-by-devlixar' ) . '</span> <code>/' . esc_html( (string) $page['slug'] ) . '</code>';
			}
			echo '<br /><span class="description">' . esc_html( (string) $page['primary_keyword'] ) . '</span></td>';

			echo '<td><strong>' . esc_html( (string) $page['title'] ) . '</strong><br />' . esc_html( (string) $page['description'] );
			echo '<br /><span class="description">H1: ' . esc_html( (string) $page['h1'] ) . '</span></td><td>';

			if ( empty( $page['is_new'] ) && ! $post_id ) {
				echo '<span class="description">' . esc_html__( 'Not found here (for example a category or shop page). Paste the title in its SEO settings.', 'optimax-sitemap-by-devlixar' ) . '</span>';
			} else {
				if ( $applied ) {
					echo '<span class="optimax-done">' . esc_html( empty( $page['is_new'] ) ? __( 'Applied', 'optimax-sitemap-by-devlixar' ) : __( 'Draft created', 'optimax-sitemap-by-devlixar' ) ) . '</span> ';
					echo '<a href="' . esc_url( (string) get_edit_post_link( $post_id ) ) . '">' . esc_html__( 'Edit', 'optimax-sitemap-by-devlixar' ) . '</a><br />';
				}
				self::apply_form(
					$plan_id,
					(int) $page['id'],
					$applied ? __( 'Apply again', 'optimax-sitemap-by-devlixar' ) : ( empty( $page['is_new'] ) ? __( 'Apply', 'optimax-sitemap-by-devlixar' ) : __( 'Create draft', 'optimax-sitemap-by-devlixar' ) ),
					$applied ? 'link' : 'secondary'
				);
			}

			echo '</td></tr>';
		}

		echo '</tbody></table></div>';
	}

	/**
	 * @param int    $plan_id Plan.
	 * @param int    $page_id Page, or 0 for every page.
	 * @param string $label   Button text.
	 * @param string $style   primary, secondary or link.
	 */
	private static function apply_form( $plan_id, $page_id, $label, $style ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="optimax-apply">';
		echo '<input type="hidden" name="action" value="optimax_content_apply" />';
		echo '<input type="hidden" name="plan" value="' . esc_attr( (string) $plan_id ) . '" />';
		echo '<input type="hidden" name="page" value="' . esc_attr( (string) $page_id ) . '" />';
		wp_nonce_field( 'optimax_content_apply' );
		echo '<button type="submit" class="' . esc_attr( 'link' === $style ? 'button-link' : 'button button-' . $style ) . '">' . esc_html( $label ) . '</button>';
		echo '</form>';
	}
}
