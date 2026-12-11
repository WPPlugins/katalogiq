<?php
/**
 * Katalogiq API client.
 *
 * @package Katalogiq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin wrapper around the Katalogiq WordPress API (wp/v1).
 */
class Katalogiq_API {

	const OPTION_TOKEN      = 'katalogiq_token';
	const OPTION_SITE_ID    = 'katalogiq_site_id';
	const OPTION_WORKSPACE  = 'katalogiq_workspace_name';
	const OPTION_AUTH_ERROR = 'katalogiq_auth_error';
	const TRANSIENT_SITE    = 'katalogiq_site_info';

	/**
	 * Base URL of the Katalogiq API, without trailing slash.
	 *
	 * @return string
	 */
	public static function api_base() {
		$base = defined( 'KATALOGIQ_API_BASE' ) ? (string) KATALOGIQ_API_BASE : 'https://api.katalogiq.com';
		/**
		 * Filters the base URL of the Katalogiq API.
		 *
		 * @param string $base Base URL without trailing slash.
		 */
		return untrailingslashit( (string) apply_filters( 'katalogiq_api_base', $base ) );
	}

	/**
	 * Base URL of the Katalogiq web app, without trailing slash.
	 *
	 * @return string
	 */
	public static function app_base() {
		$base = defined( 'KATALOGIQ_APP_BASE' ) ? (string) KATALOGIQ_APP_BASE : 'https://app.katalogiq.com';
		/**
		 * Filters the base URL of the Katalogiq web app.
		 *
		 * @param string $base Base URL without trailing slash.
		 */
		return untrailingslashit( (string) apply_filters( 'katalogiq_app_base', $base ) );
	}

	/**
	 * Whether a site token is stored.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return '' !== (string) get_option( self::OPTION_TOKEN, '' );
	}

	/**
	 * Stores the credentials returned by the connect exchange.
	 *
	 * @param array $data Response of /wp/v1/connect/exchange.
	 */
	public static function store_connection( array $data ) {
		update_option( self::OPTION_TOKEN, sanitize_text_field( (string) $data['token'] ), false );
		update_option( self::OPTION_SITE_ID, sanitize_text_field( (string) ( $data['site_id'] ?? '' ) ), false );
		update_option( self::OPTION_WORKSPACE, sanitize_text_field( (string) ( $data['workspace_name'] ?? '' ) ), false );
		delete_option( self::OPTION_AUTH_ERROR );
		delete_transient( self::TRANSIENT_SITE );
	}

	/**
	 * Removes the stored connection.
	 */
	public static function forget_connection() {
		delete_option( self::OPTION_TOKEN );
		delete_option( self::OPTION_SITE_ID );
		delete_option( self::OPTION_WORKSPACE );
		delete_transient( self::TRANSIENT_SITE );
	}

	/**
	 * Performs a request against the Katalogiq API.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path starting with a slash, e.g. /wp/v1/site.
	 * @param array|null $body   JSON body.
	 * @param array      $args   Extra options: auth (bool), timeout (int).
	 * @return array|WP_Error Decoded JSON response.
	 */
	public static function request( $method, $path, $body = null, array $args = array() ) {
		$auth    = isset( $args['auth'] ) ? (bool) $args['auth'] : true;
		$timeout = isset( $args['timeout'] ) ? (int) $args['timeout'] : 20;
		$headers = array(
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
		);

		if ( $auth ) {
			$token = (string) get_option( self::OPTION_TOKEN, '' );
			if ( '' === $token ) {
				return new WP_Error( 'katalogiq_not_connected', __( 'This site is not connected to Katalogiq.', 'katalogiq' ) );
			}
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		$request = array(
			'method'     => $method,
			'timeout'    => $timeout,
			'headers'    => $headers,
			'user-agent' => 'Katalogiq-WordPress/' . KATALOGIQ_VERSION . '; ' . home_url( '/' ),
		);
		if ( null !== $body ) {
			$request['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::api_base() . $path, $request );
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'katalogiq_http',
				/* translators: %s: technical error message. */
				sprintf( __( 'Could not reach Katalogiq: %s', 'katalogiq' ), $response->get_error_message() )
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $status >= 200 && $status < 300 ) {
			return is_array( $data ) ? $data : array();
		}

		$detail = ( is_array( $data ) && isset( $data['detail'] ) && is_string( $data['detail'] ) ) ? $data['detail'] : '';
		return self::error_for_status( $status, $detail, $auth );
	}

	/**
	 * Maps an HTTP error status to a WP_Error with a user-facing message.
	 *
	 * @param int    $status HTTP status.
	 * @param string $detail Error detail from the API.
	 * @param bool   $auth   Whether the request was authenticated.
	 * @return WP_Error
	 */
	protected static function error_for_status( $status, $detail, $auth ) {
		if ( 401 === $status && $auth ) {
			// The token was revoked or is invalid: drop it so the UI asks to reconnect.
			self::forget_connection();
			update_option( self::OPTION_AUTH_ERROR, 1, false );
			return new WP_Error( 'katalogiq_unauthorized', __( 'Katalogiq is disconnected: the connection was revoked or is no longer valid. Please reconnect.', 'katalogiq' ), array( 'status' => 401 ) );
		}
		if ( 402 === $status ) {
			return new WP_Error(
				'katalogiq_payment_required',
				__( 'Your Katalogiq credit or billing needs attention before more work can be done.', 'katalogiq' ),
				array(
					'status' => 402,
					'link'   => self::app_base() . '/billing',
					'detail' => $detail,
				)
			);
		}
		if ( 429 === $status ) {
			return new WP_Error(
				'katalogiq_quota',
				__( 'Your Katalogiq plan quota has been reached.', 'katalogiq' ),
				array(
					'status' => 429,
					'link'   => self::app_base() . '/billing',
					'detail' => $detail,
				)
			);
		}

		$message = '' !== $detail
			/* translators: 1: HTTP status code, 2: error message from Katalogiq. */
			? sprintf( __( 'Katalogiq returned an error (%1$d): %2$s', 'katalogiq' ), $status, $detail )
			/* translators: %d: HTTP status code. */
			: sprintf( __( 'Katalogiq returned an error (%d).', 'katalogiq' ), $status );
		return new WP_Error( 'katalogiq_api', $message, array( 'status' => $status ) );
	}

	/**
	 * Exchanges a one-time connect code for a site token.
	 *
	 * @param string $code Code from the Katalogiq connect page.
	 * @return array|WP_Error
	 */
	public static function exchange_code( $code ) {
		return self::request(
			'POST',
			'/wp/v1/connect/exchange',
			array(
				'code'     => $code,
				'site_url' => home_url(),
			),
			array( 'auth' => false )
		);
	}

	/**
	 * Fetches site info, cached for a few minutes.
	 *
	 * @param bool $fresh Bypass the cache.
	 * @return array|WP_Error
	 */
	public static function site( $fresh = false ) {
		if ( ! $fresh ) {
			$cached = get_transient( self::TRANSIENT_SITE );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$data = self::request( 'GET', '/wp/v1/site', null, array( 'timeout' => 10 ) );
		if ( ! is_wp_error( $data ) ) {
			set_transient( self::TRANSIENT_SITE, $data, 5 * MINUTE_IN_SECONDS );
			if ( ! empty( $data['workspace_name'] ) ) {
				update_option( self::OPTION_WORKSPACE, sanitize_text_field( (string) $data['workspace_name'] ), false );
			}
		}
		return $data;
	}

	/**
	 * Disconnects the site remotely. Local credentials are removed by the caller.
	 *
	 * @return array|WP_Error
	 */
	public static function delete_site() {
		return self::request( 'DELETE', '/wp/v1/site', null, array( 'timeout' => 10 ) );
	}

	/**
	 * Sends up to 50 products.
	 *
	 * @param array $products Product payloads.
	 * @return array|WP_Error
	 */
	public static function sync_products( array $products ) {
		return self::request( 'POST', '/wp/v1/products/sync', array( 'products' => array_values( $products ) ), array( 'timeout' => 60 ) );
	}

	/**
	 * Fetches products by external (WooCommerce) id, max 100.
	 *
	 * @param int[] $ids WooCommerce product ids.
	 * @return array|WP_Error
	 */
	public static function products_by_ids( array $ids ) {
		$ids = array_slice( array_filter( array_map( 'absint', $ids ) ), 0, 100 );
		return self::request( 'GET', '/wp/v1/products?external_ids=' . rawurlencode( implode( ',', $ids ) ) );
	}

	/**
	 * Fetches a page of products by status.
	 *
	 * @param string $status review, approved or all.
	 * @param int    $page   Page number (1-based).
	 * @return array|WP_Error
	 */
	public static function products_by_status( $status, $page = 1 ) {
		$query = http_build_query(
			array(
				'status' => $status,
				'page'   => max( 1, (int) $page ),
			),
			'',
			'&'
		);
		return self::request( 'GET', '/wp/v1/products?' . $query );
	}

	/**
	 * Sets the approval of one image.
	 *
	 * @param string      $product_id Katalogiq product id.
	 * @param string      $key        Image key.
	 * @param string|null $approval   approved, rejected or null.
	 * @param string      $reason     Optional reason.
	 * @return array|WP_Error
	 */
	public static function set_approval( $product_id, $key, $approval, $reason = '' ) {
		$body = array(
			'product_id' => (string) $product_id,
			'key'        => (string) $key,
			'approval'   => $approval,
		);
		if ( '' !== $reason ) {
			$body['reason'] = $reason;
		}
		return self::request( 'POST', '/wp/v1/images/approval', $body );
	}

	/**
	 * Requests (or quotes) image generation for a product.
	 *
	 * @param string $product_id Katalogiq product id.
	 * @param bool   $dry_run    Only return a quote.
	 * @return array|WP_Error
	 */
	public static function generate( $product_id, $dry_run ) {
		return self::request(
			'POST',
			'/wp/v1/products/' . rawurlencode( (string) $product_id ) . '/generate',
			array( 'dry_run' => (bool) $dry_run ),
			array( 'timeout' => 30 )
		);
	}
}
