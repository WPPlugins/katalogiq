<?php
/**
 * AJAX endpoints for the admin UI.
 *
 * @package Katalogiq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX handlers. Every handler checks the nonce and the capability.
 */
class Katalogiq_Ajax {

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_katalogiq_approval', array( __CLASS__, 'approval' ) );
		add_action( 'wp_ajax_katalogiq_product', array( __CLASS__, 'product' ) );
		add_action( 'wp_ajax_katalogiq_sync', array( __CLASS__, 'sync' ) );
		add_action( 'wp_ajax_katalogiq_generate', array( __CLASS__, 'generate' ) );
	}

	/**
	 * Verifies the nonce and the capability. Called first in every handler,
	 * before any other request field is read.
	 */
	protected static function guard() {
		check_ajax_referer( 'katalogiq_ajax', 'nonce' );
		if ( ! current_user_can( Katalogiq_Plugin::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'katalogiq' ) ), 403 );
		}
	}

	/**
	 * Verifies that the current user may edit this product. Call after guard().
	 *
	 * @param int $post_id Product id.
	 */
	protected static function guard_product( $post_id ) {
		if ( ! $post_id || 'product' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Product not found.', 'katalogiq' ) ), 404 );
		}
	}

	/**
	 * Sends a WP_Error as JSON error with a billing link when relevant.
	 *
	 * @param WP_Error $error Error.
	 */
	protected static function send_error( WP_Error $error ) {
		$data = $error->get_error_data();
		wp_send_json_error(
			array(
				'message' => $error->get_error_message(),
				'code'    => $error->get_error_code(),
				'link'    => is_array( $data ) && ! empty( $data['link'] ) ? esc_url_raw( $data['link'] ) : '',
				'relink'  => 'katalogiq_unauthorized' === $error->get_error_code() ? esc_url_raw( Katalogiq_Admin::page_url() ) : '',
			)
		);
	}

	/**
	 * Reads a posted integer.
	 *
	 * @param string $key Field name.
	 * @return int
	 */
	protected static function post_int( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in guard().
		return isset( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : 0;
	}

	/**
	 * Reads a posted string.
	 *
	 * @param string $key Field name.
	 * @return string
	 */
	protected static function post_text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in guard().
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Approves, rejects or resets one image and updates the gallery.
	 */
	public static function approval() {
		self::guard();
		$post_id = self::post_int( 'post_id' );
		self::guard_product( $post_id );

		$product_id = self::post_text( 'product_id' );
		$key        = self::post_text( 'key' );
		$approval   = self::post_text( 'approval' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in guard().
		$reason = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : '';

		if ( ! $post_id || '' === $product_id || '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Missing data.', 'katalogiq' ) ) );
		}
		if ( ! in_array( $approval, array( 'approved', 'rejected', '' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown decision.', 'katalogiq' ) ) );
		}
		$linked = (string) get_post_meta( $post_id, Katalogiq_Sync::META_PRODUCT_ID, true );
		if ( '' !== $linked && $linked !== $product_id ) {
			wp_send_json_error( array( 'message' => __( 'This image belongs to another product.', 'katalogiq' ) ) );
		}

		$response = Katalogiq_API::set_approval( $product_id, $key, '' === $approval ? null : $approval, 'rejected' === $approval ? $reason : '' );
		if ( is_wp_error( $response ) ) {
			self::send_error( $response );
		}
		if ( '' === $linked ) {
			update_post_meta( $post_id, Katalogiq_Sync::META_PRODUCT_ID, $product_id );
		}

		$image = isset( $response['image'] ) && is_array( $response['image'] ) ? $response['image'] : array(
			'key'      => $key,
			'approval' => '' === $approval ? null : $approval,
		);
		$result  = Katalogiq_Images::apply_images( $post_id, array( $image ) );
		$message = '';
		if ( ! empty( $result['errors'] ) ) {
			/* translators: %s: error message. */
			$message = sprintf( __( 'Approved in Katalogiq, but the image could not be added to WordPress: %s', 'katalogiq' ), implode( ' ', $result['errors'] ) );
		} elseif ( 'approved' === $approval ) {
			$message = __( 'Approved and added to the product.', 'katalogiq' );
		} elseif ( 'rejected' === $approval ) {
			$message = __( 'Rejected.', 'katalogiq' );
		}

		$count = (int) get_post_meta( $post_id, Katalogiq_Images::META_REVIEW, true );
		if ( '' !== $approval && $count > 0 ) {
			update_post_meta( $post_id, Katalogiq_Images::META_REVIEW, $count - 1 );
		}
		delete_transient( Katalogiq_API::TRANSIENT_SITE );

		wp_send_json_success(
			array(
				'html'    => Katalogiq_Render::image_tile( $image, $post_id ),
				'message' => $message,
				'warning' => ! empty( $result['errors'] ),
			)
		);
	}

	/**
	 * Returns the meta box content for a product.
	 */
	public static function product() {
		self::guard();
		$post_id = self::post_int( 'post_id' );
		self::guard_product( $post_id );

		$remote = null;
		if ( get_post_meta( $post_id, Katalogiq_Sync::META_PRODUCT_ID, true ) ) {
			$response = Katalogiq_API::products_by_ids( array( $post_id ) );
			if ( is_wp_error( $response ) ) {
				self::send_error( $response );
			}
			foreach ( isset( $response['products'] ) ? (array) $response['products'] : array() as $row ) {
				if ( absint( $row['external_id'] ?? 0 ) === $post_id ) {
					$remote = $row;
					break;
				}
			}
			if ( $remote ) {
				Katalogiq_Images::store_review_count( $post_id, $remote );
				// Bring in approvals made in the Katalogiq app.
				Katalogiq_Images::apply_images( $post_id, isset( $remote['images'] ) ? (array) $remote['images'] : array(), 5 );
			}
		}
		wp_send_json_success( array( 'html' => Katalogiq_Render::meta_box( $post_id, $remote ) ) );
	}

	/**
	 * Syncs up to 50 products.
	 */
	public static function sync() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in guard(); values are cast to integers below.
		$raw = isset( $_POST['ids'] ) ? wp_unslash( $_POST['ids'] ) : array();
		$ids = array_slice( array_values( array_filter( array_map( 'absint', (array) $raw ) ) ), 0, Katalogiq_Sync::BATCH );
		$ids = array_values(
			array_filter(
				$ids,
				static function ( $id ) {
					return 'product' === get_post_type( $id ) && current_user_can( 'edit_post', $id );
				}
			)
		);
		if ( empty( $ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No products selected.', 'katalogiq' ) ) );
		}

		$res = Katalogiq_Sync::sync_batch( $ids );
		if ( $res['error'] && ! $res['stopped'] ) {
			self::send_error( $res['error'] );
		}

		$counts = array(
			'created'   => 0,
			'updated'   => 0,
			'unchanged' => 0,
			'failed'    => 0,
		);
		$failed = array();
		foreach ( $res['results'] as $row ) {
			$status = isset( $counts[ $row['status'] ] ) ? $row['status'] : 'failed';
			++$counts[ $status ];
			if ( 'failed' === $status ) {
				$failed[] = array(
					'name'  => get_the_title( (int) $row['external_id'] ),
					'error' => Katalogiq_Render::sync_error_text( $row['error'] ),
				);
			}
		}

		$stop_message = '';
		if ( 'credit' === $res['stopped'] ) {
			$stop_message = __( 'Sync stopped: there is not enough Katalogiq credit. Top up and sync the remaining products again.', 'katalogiq' );
		} elseif ( 'quota' === $res['stopped'] ) {
			$stop_message = __( 'Sync stopped: your Katalogiq plan quota has been reached.', 'katalogiq' );
		}

		delete_transient( Katalogiq_API::TRANSIENT_SITE );
		wp_send_json_success(
			array(
				'counts'  => $counts,
				'failed'  => $failed,
				'stopped' => $res['stopped'],
				'message' => $stop_message,
				'link'    => $res['stopped'] ? esc_url_raw( Katalogiq_API::app_base() . '/billing' ) : '',
			)
		);
	}

	/**
	 * Quotes or starts image generation for a product.
	 */
	public static function generate() {
		self::guard();
		$post_id = self::post_int( 'post_id' );
		self::guard_product( $post_id );
		$dry_run    = '0' !== self::post_text( 'dry_run' );
		$product_id = (string) get_post_meta( $post_id, Katalogiq_Sync::META_PRODUCT_ID, true );
		if ( '' === $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Sync this product to Katalogiq first.', 'katalogiq' ) ) );
		}

		$response = Katalogiq_API::generate( $product_id, $dry_run );
		if ( is_wp_error( $response ) ) {
			self::send_error( $response );
		}
		$images = (int) ( $response['images'] ?? 0 );
		$cost   = isset( $response['cost_cents'] ) && null !== $response['cost_cents'] ? (int) $response['cost_cents'] : null;

		if ( $dry_run ) {
			if ( $images < 1 ) {
				wp_send_json_error( array( 'message' => __( 'There is nothing to generate for this product right now.', 'katalogiq' ) ) );
			}
			$question = null === $cost
				/* translators: %d: number of images. */
				? sprintf( _n( 'Generate %d image for this product?', 'Generate %d images for this product?', $images, 'katalogiq' ), $images )
				/* translators: 1: number of images, 2: cost. */
				: sprintf( _n( 'Generate %1$d image for this product? This costs %2$s.', 'Generate %1$d images for this product? This costs %2$s.', $images, 'katalogiq' ), $images, Katalogiq_Plugin::format_cents( $cost ) );
			wp_send_json_success( array( 'confirm' => $question ) );
		}

		delete_transient( Katalogiq_API::TRANSIENT_SITE );
		wp_send_json_success(
			array(
				/* translators: %d: number of images. */
				'message' => sprintf( _n( 'Generating %d image. It will appear here for review when it is ready.', 'Generating %d images. They will appear here for review when they are ready.', $images, 'katalogiq' ), $images ),
			)
		);
	}
}
