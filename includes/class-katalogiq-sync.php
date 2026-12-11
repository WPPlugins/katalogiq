<?php
/**
 * Product sync to Katalogiq.
 *
 * @package Katalogiq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends WooCommerce products to Katalogiq.
 */
class Katalogiq_Sync {

	/** Post meta: Katalogiq product id. */
	const META_PRODUCT_ID = '_katalogiq_product_id';

	/** Post meta: time of the last successful sync (GMT, MySQL format). */
	const META_SYNCED_AT = '_katalogiq_synced_at';

	/** Post meta: last sync error. */
	const META_ERROR = '_katalogiq_sync_error';

	/** Option: queue of product ids waiting for auto-sync. */
	const OPTION_QUEUE = 'katalogiq_sync_queue';

	/** Option: notice about an auto-sync that stopped (credit or quota). */
	const OPTION_NOTICE = 'katalogiq_sync_notice';

	/** Hook that processes the queue. */
	const QUEUE_HOOK = 'katalogiq_process_sync_queue';

	/** Products per API call. */
	const BATCH = 50;

	/**
	 * Set while the plugin itself saves a product, so that save does not queue a sync.
	 *
	 * @var bool
	 */
	public static $suspend = false;

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_new_product', array( __CLASS__, 'maybe_queue' ), 20 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'maybe_queue' ), 20 );
		add_action( self::QUEUE_HOOK, array( __CLASS__, 'process_queue' ) );
	}

	/**
	 * Builds the payload for one product.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function payload( $product ) {
		$description = $product->get_description();
		if ( '' === trim( wp_strip_all_tags( $description ) ) ) {
			$description = $product->get_short_description();
		}
		$description = wp_strip_all_tags( strip_shortcodes( (string) $description ) );
		$description = html_entity_decode( $description, ENT_QUOTES, get_bloginfo( 'charset' ) );
		$description = trim( (string) preg_replace( '/[ \t]+/', ' ', (string) preg_replace( '/\R{3,}/u', "\n\n", $description ) ) );
		if ( function_exists( 'mb_substr' ) ) {
			$description = mb_substr( $description, 0, 5000 );
		} else {
			$description = substr( $description, 0, 5000 );
		}

		$image_url = '';
		$image_id  = (int) $product->get_image_id();
		if ( $image_id ) {
			$image_url = (string) wp_get_attachment_url( $image_id );
		}

		$modified = $product->get_date_modified() ? $product->get_date_modified() : $product->get_date_created();

		return array(
			'external_id' => (string) $product->get_id(),
			'sku'         => (string) $product->get_sku(),
			'name'        => wp_strip_all_tags( $product->get_name() ),
			'description' => $description,
			'category'    => self::primary_category( $product->get_id() ),
			'permalink'   => (string) get_permalink( $product->get_id() ),
			'image_url'   => $image_url,
			'modified'    => $modified ? $modified->date( DATE_ATOM ) : gmdate( DATE_ATOM ),
		);
	}

	/**
	 * Name of the primary product category (Yoast primary term when set, else the first one).
	 *
	 * @param int $post_id Product id.
	 * @return string
	 */
	public static function primary_category( $post_id ) {
		$primary = (int) get_post_meta( $post_id, '_yoast_wpseo_primary_product_cat', true );
		if ( $primary ) {
			$term = get_term( $primary, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				return html_entity_decode( $term->name, ENT_QUOTES, get_bloginfo( 'charset' ) );
			}
		}
		$terms = get_the_terms( $post_id, 'product_cat' );
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			return html_entity_decode( $terms[0]->name, ENT_QUOTES, get_bloginfo( 'charset' ) );
		}
		return '';
	}

	/**
	 * Syncs up to 50 products in one API call.
	 *
	 * @param int[] $ids Product ids (max 50).
	 * @return array{results:array,stopped:string,error:?WP_Error}
	 *         stopped is '', 'credit' or 'quota'.
	 */
	public static function sync_batch( array $ids ) {
		$out = array(
			'results' => array(),
			'stopped' => '',
			'error'   => null,
		);

		$payload = array();
		foreach ( array_slice( array_unique( array_map( 'absint', $ids ) ), 0, self::BATCH ) as $id ) {
			$product = $id ? wc_get_product( $id ) : null;
			if ( ! $product || $product->is_type( 'variation' ) ) {
				continue;
			}
			$payload[] = self::payload( $product );
		}
		if ( empty( $payload ) ) {
			return $out;
		}

		$response = Katalogiq_API::sync_products( $payload );
		if ( is_wp_error( $response ) ) {
			$out['error'] = $response;
			if ( 'katalogiq_payment_required' === $response->get_error_code() ) {
				$out['stopped'] = 'credit';
			} elseif ( 'katalogiq_quota' === $response->get_error_code() ) {
				$out['stopped'] = 'quota';
			}
			return $out;
		}

		foreach ( isset( $response['results'] ) ? (array) $response['results'] : array() as $row ) {
			$post_id = absint( $row['external_id'] ?? 0 );
			if ( ! $post_id ) {
				continue;
			}
			$error  = isset( $row['error'] ) ? (string) $row['error'] : '';
			$status = isset( $row['status'] ) ? (string) $row['status'] : 'failed';
			if ( ! empty( $row['product_id'] ) && 'failed' !== $status ) {
				update_post_meta( $post_id, self::META_PRODUCT_ID, sanitize_text_field( (string) $row['product_id'] ) );
				update_post_meta( $post_id, self::META_SYNCED_AT, current_time( 'mysql', true ) );
				delete_post_meta( $post_id, self::META_ERROR );
			} else {
				update_post_meta( $post_id, self::META_ERROR, sanitize_text_field( '' !== $error ? $error : $status ) );
			}
			if ( 'credit' === $error || 'quota' === $error ) {
				$out['stopped'] = $error;
			}
			$out['results'][] = array(
				'external_id' => (string) $post_id,
				'status'      => sanitize_key( $status ),
				'error'       => sanitize_text_field( $error ),
				'photo'       => sanitize_key( (string) ( $row['photo'] ?? 'none' ) ),
			);
		}
		return $out;
	}

	/**
	 * Queues a product for auto-sync. Never syncs on the saving request itself.
	 *
	 * @param int $product_id Product id.
	 */
	public static function maybe_queue( $product_id ) {
		if ( self::$suspend || ! Katalogiq_Plugin::get_setting( 'auto_sync' ) || ! Katalogiq_API::is_connected() ) {
			return;
		}
		if ( wp_is_post_revision( $product_id ) || wp_is_post_autosave( $product_id ) ) {
			return;
		}
		if ( 'publish' !== get_post_status( $product_id ) || 'product' !== get_post_type( $product_id ) ) {
			return;
		}
		$queue = get_option( self::OPTION_QUEUE, array() );
		$queue = is_array( $queue ) ? $queue : array();
		if ( ! in_array( (int) $product_id, $queue, true ) ) {
			$queue[] = (int) $product_id;
			update_option( self::OPTION_QUEUE, $queue, false );
		}
		self::schedule_queue();
	}

	/**
	 * Schedules the queue processor, using Action Scheduler when WooCommerce provides it.
	 *
	 * @param int $delay Seconds from now.
	 */
	public static function schedule_queue( $delay = 30 ) {
		if ( function_exists( 'as_schedule_single_action' ) && function_exists( 'as_has_scheduled_action' ) ) {
			if ( ! as_has_scheduled_action( self::QUEUE_HOOK, array(), 'katalogiq' ) ) {
				as_schedule_single_action( time() + $delay, self::QUEUE_HOOK, array(), 'katalogiq' );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::QUEUE_HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::QUEUE_HOOK );
		}
	}

	/**
	 * Processes one batch of the auto-sync queue and reschedules if needed.
	 */
	public static function process_queue() {
		$queue = get_option( self::OPTION_QUEUE, array() );
		$queue = is_array( $queue ) ? array_values( $queue ) : array();
		if ( empty( $queue ) || ! Katalogiq_API::is_connected() ) {
			delete_option( self::OPTION_QUEUE );
			return;
		}
		$batch = array_slice( $queue, 0, self::BATCH );
		$rest  = array_slice( $queue, self::BATCH );
		$res   = self::sync_batch( $batch );

		if ( $res['stopped'] ) {
			// Stop: keep nothing queued, tell the admin. A later save queues again.
			delete_option( self::OPTION_QUEUE );
			update_option( self::OPTION_NOTICE, $res['stopped'], false );
			return;
		}
		if ( $res['error'] ) {
			// Temporary problem: retry the whole queue later.
			self::schedule_queue( 15 * MINUTE_IN_SECONDS );
			return;
		}
		if ( $rest ) {
			update_option( self::OPTION_QUEUE, $rest, false );
			self::schedule_queue( 5 );
		} else {
			delete_option( self::OPTION_QUEUE );
		}
	}
}
