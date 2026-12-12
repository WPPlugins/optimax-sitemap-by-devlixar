<?php
/**
 * Talks to the Optimax API v1 with the WordPress HTTP API.
 *
 * @package Optimax_Sitemap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An answer from Optimax that was not a success.
 */
class Optimax_Sitemap_Error extends Exception {

	/**
	 * Optimax error code, e.g. invalid_key, plan_required, quota_exceeded.
	 *
	 * @var string
	 */
	public $error_code;

	/**
	 * HTTP status (0 when Optimax could not be reached).
	 *
	 * @var int
	 */
	public $status;

	/**
	 * @param string $message    Readable message.
	 * @param string $error_code Optimax error code.
	 * @param int    $status     HTTP status.
	 */
	public function __construct( $message, $error_code = 'error', $status = 0 ) {
		parent::__construct( $message );
		$this->error_code = $error_code;
		$this->status     = (int) $status;
	}

	/** A dropped connection or a busy server: worth trying again later. */
	public function is_temporary() {
		return 'connection_failed' === $this->error_code || $this->status >= 500 || 429 === $this->status;
	}
}

/**
 * Optimax API v1 client.
 */
class Optimax_Sitemap_Client {

	/**
	 * API key from Optimax > Dashboard > API keys.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * @param string $key API key.
	 */
	public function __construct( $key ) {
		$this->key = trim( (string) $key );
	}

	/** Account, plan, crawls used today and the website this key is for. */
	public function me() {
		return $this->request( 'GET', '/me' );
	}

	/**
	 * Starts a crawl.
	 *
	 * @param string $url Website address.
	 * @return array The crawl.
	 */
	public function start( $url ) {
		$body = $this->request( 'POST', '/sitemaps', array( 'url' => $url ) );

		return isset( $body['data'] ) ? (array) $body['data'] : array();
	}

	/**
	 * @param string $id Crawl id.
	 * @return array The crawl.
	 */
	public function status( $id ) {
		$body = $this->request( 'GET', '/sitemaps/' . rawurlencode( $id ) );

		return isset( $body['data'] ) ? (array) $body['data'] : array();
	}

	/**
	 * A finished sitemap file (sitemap.xml, or sitemap-2.xml ... above 50,000 URLs).
	 *
	 * @param string $id   Crawl id.
	 * @param string $file File name.
	 * @return string XML.
	 */
	public function download( $id, $file = 'sitemap.xml' ) {
		$path = '/sitemaps/' . rawurlencode( $id ) . '/download';
		if ( 'sitemap.xml' !== $file ) {
			$path .= '?file=' . rawurlencode( $file );
		}

		return $this->request( 'GET', $path, null, true );
	}

	/** @return array Content plans for this key's website. */
	public function content_plans() {
		$body = $this->request( 'GET', '/content-plans' );

		return isset( $body['data'] ) ? (array) $body['data'] : array();
	}

	/**
	 * @param int $id Plan id.
	 * @return array The plan with its written pages.
	 */
	public function content_plan( $id ) {
		$body = $this->request( 'GET', '/content-plans/' . absint( $id ) );

		return array(
			'name'          => isset( $body['name'] ) ? (string) $body['name'] : '',
			'pages'         => isset( $body['pages'] ) ? (array) $body['pages'] : array(),
			'waiting'       => isset( $body['waiting'] ) ? (int) $body['waiting'] : 0,
			'dashboard_url' => isset( $body['dashboard_url'] ) ? (string) $body['dashboard_url'] : OPTIMAX_APP_URL,
		);
	}

	/**
	 * Tells Optimax a page was applied, so its dashboard shows it.
	 *
	 * @param int    $plan_id Plan.
	 * @param int    $page_id Page.
	 * @param string $action  updated or draft.
	 * @param string $url     The page's address here.
	 */
	public function content_applied( $plan_id, $page_id, $action, $url ) {
		$this->request(
			'POST',
			'/content-plans/' . absint( $plan_id ) . '/pages/' . absint( $page_id ) . '/applied',
			array(
				'action' => $action,
				'url'    => $url,
			)
		);
	}

	/**
	 * @param string     $method HTTP method.
	 * @param string     $path   Path under the API base.
	 * @param array|null $data   JSON body.
	 * @param bool       $raw    Return the body as text.
	 * @return array|string
	 * @throws Optimax_Sitemap_Error When the call fails.
	 */
	private function request( $method, $path, $data = null, $raw = false ) {
		if ( '' === $this->key ) {
			throw new Optimax_Sitemap_Error( esc_html__( 'Add your Optimax API key first.', 'optimax-sitemap-by-devlixar' ), 'not_configured' );
		}

		global $wp_version;

		$args = array(
			'method'     => $method,
			'timeout'    => $raw ? 120 : 30,
			'user-agent' => 'optimax-wordpress/' . OPTIMAX_SITEMAP_VERSION,
			'headers'    => array(
				'Authorization'      => 'Bearer ' . $this->key,
				'Accept'             => $raw ? 'application/xml' : 'application/json',
				// Lets Optimax support see which versions a site runs.
				'X-Optimax-Platform' => 'PHP ' . PHP_VERSION . '; WordPress ' . $wp_version,
			),
		);

		if ( null !== $data ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $data );
		}

		$response = wp_remote_request( untrailingslashit( OPTIMAX_API_BASE ) . $path, $args );

		if ( is_wp_error( $response ) ) {
			/* translators: %s: error from the server's connection. */
			throw new Optimax_Sitemap_Error( esc_html( sprintf( __( 'Could not reach Optimax: %s', 'optimax-sitemap-by-devlixar' ), $response->get_error_message() ) ), 'connection_failed' );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = (string) wp_remote_retrieve_body( $response );

		if ( $status < 200 || $status >= 300 ) {
			$json    = json_decode( $body, true );
			$message = is_array( $json ) && ! empty( $json['message'] ) ? (string) $json['message'] : sprintf( 'Optimax answered with HTTP %d.', $status );
			$code    = is_array( $json ) && ! empty( $json['code'] ) ? (string) $json['code'] : 'http_' . $status;

			throw new Optimax_Sitemap_Error( esc_html( $message ), esc_html( $code ), absint( $status ) );
		}

		if ( $raw ) {
			return $body;
		}

		$json = json_decode( $body, true );

		return is_array( $json ) ? $json : array();
	}
}
