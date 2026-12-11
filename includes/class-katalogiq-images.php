<?php
/**
 * Imports approved Katalogiq images into the media library and product galleries.
 *
 * @package Katalogiq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Image import and gallery management.
 */
class Katalogiq_Images {

	/** Post meta: map of image key => array( id, slot, state, created ). */
	const META_MAP = '_katalogiq_images';

	/** Post meta: attachment id we set as featured image. */
	const META_FEATURED = '_katalogiq_featured_set';

	/** Post meta: number of images awaiting a decision. */
	const META_REVIEW = '_katalogiq_review_count';

	/** Post meta on attachments: the Katalogiq image key. */
	const META_ATTACHMENT_KEY = '_katalogiq_image_key';

	/** Hourly cron hook. */
	const CRON_HOOK = 'katalogiq_import_approved';

	/** Option: offset for the hourly scan of linked products. */
	const OPTION_CRON_OFFSET = 'katalogiq_import_offset';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_cron' ) );
	}

	/**
	 * Returns the image map of a product.
	 *
	 * @param int $post_id Product id.
	 * @return array
	 */
	public static function get_map( $post_id ) {
		$map = get_post_meta( $post_id, self::META_MAP, true );
		return is_array( $map ) ? $map : array();
	}

	/**
	 * Applies the state of one or more remote images to the local product.
	 * Approved images are imported (once) and placed in the gallery, rejected
	 * or reset images are taken out of the gallery. Attachments are never deleted.
	 *
	 * @param int   $post_id    WooCommerce product id.
	 * @param array $images     Image objects from the API.
	 * @param int   $max_import Maximum number of downloads in this call.
	 * @return array{imported:int,removed:int,errors:string[]}
	 */
	public static function apply_images( $post_id, array $images, $max_import = 50 ) {
		$result = array(
			'imported' => 0,
			'removed'  => 0,
			'errors'   => array(),
		);
		$map     = self::get_map( $post_id );
		$changed = false;

		foreach ( $images as $image ) {
			if ( empty( $image['key'] ) ) {
				continue;
			}
			$key      = (string) $image['key'];
			$approval = isset( $image['approval'] ) ? $image['approval'] : null;
			$slot     = ( isset( $image['slot'] ) && is_numeric( $image['slot'] ) ) ? (int) $image['slot'] : null;
			$entry    = isset( $map[ $key ] ) ? $map[ $key ] : null;

			if ( 'approved' === $approval ) {
				$attachment_id = $entry ? (int) $entry['id'] : 0;
				if ( ! $attachment_id || ! get_post( $attachment_id ) ) {
					if ( $result['imported'] >= $max_import ) {
						continue;
					}
					$attachment_id = self::import_image( $post_id, $image );
					if ( is_wp_error( $attachment_id ) ) {
						$result['errors'][] = $attachment_id->get_error_message();
						continue;
					}
					++$result['imported'];
				}
				$new_entry = array(
					'id'      => (int) $attachment_id,
					'slot'    => $slot,
					'state'   => 'approved',
					'created' => isset( $image['created_at'] ) ? (string) $image['created_at'] : '',
				);
				if ( $entry !== $new_entry ) {
					$map[ $key ] = $new_entry;
					$changed     = true;
				}
			} elseif ( $entry && 'approved' === $entry['state'] ) {
				$map[ $key ]['state'] = ( 'rejected' === $approval ) ? 'rejected' : 'pending';
				$changed              = true;
				++$result['removed'];
			}
		}

		if ( $changed ) {
			update_post_meta( $post_id, self::META_MAP, $map );
			self::rebuild_gallery( $post_id );
		}
		return $result;
	}

	/**
	 * Updates the cached number of images awaiting review.
	 *
	 * @param int   $post_id Product id.
	 * @param array $remote  Product object from the API.
	 */
	public static function store_review_count( $post_id, array $remote ) {
		$count = 0;
		foreach ( isset( $remote['images'] ) && is_array( $remote['images'] ) ? $remote['images'] : array() as $image ) {
			if ( ! isset( $image['approval'] ) || null === $image['approval'] ) {
				++$count;
			}
		}
		update_post_meta( $post_id, self::META_REVIEW, $count );
	}

	/**
	 * Downloads one image and attaches it to the product.
	 *
	 * @param int   $post_id Product id.
	 * @param array $image   Image object (url is a short-lived signed URL).
	 * @return int|WP_Error Attachment id.
	 */
	public static function import_image( $post_id, array $image ) {
		if ( empty( $image['url'] ) ) {
			return new WP_Error( 'katalogiq_no_url', __( 'The image has no download URL.', 'katalogiq' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$url = esc_url_raw( (string) $image['url'] );
		$tmp = download_url( $url, 60 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$mime = wp_get_image_mime( $tmp );
		$exts = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
			'image/avif' => 'avif',
			'image/gif'  => 'gif',
		);
		if ( ! $mime || ! isset( $exts[ $mime ] ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'katalogiq_not_image', __( 'The downloaded file is not a supported image.', 'katalogiq' ) );
		}

		$post  = get_post( $post_id );
		$slug  = $post && $post->post_name ? $post->post_name : 'product-' . $post_id;
		$label = isset( $image['label'] ) ? sanitize_text_field( (string) $image['label'] ) : '';
		$name  = sanitize_file_name( $slug . '-' . substr( md5( (string) $image['key'] ), 0, 8 ) . '.' . $exts[ $mime ] );

		$file_array = array(
			'name'     => $name,
			'tmp_name' => $tmp,
		);
		$title      = $post ? get_the_title( $post ) : '';
		if ( '' !== $label ) {
			$title = trim( $title . ' – ' . $label, ' –' );
		}

		$attachment_id = media_handle_sideload( $file_array, $post_id, $title );
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $tmp );
			return $attachment_id;
		}

		update_post_meta( $attachment_id, self::META_ATTACHMENT_KEY, sanitize_text_field( (string) $image['key'] ) );
		if ( $post ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( get_the_title( $post ) ) );
		}
		return (int) $attachment_id;
	}

	/**
	 * Rebuilds the gallery (and optionally the featured image) of a product
	 * from its approved Katalogiq images, respecting the gallery setting.
	 *
	 * @param int $post_id Product id.
	 */
	public static function rebuild_gallery( $post_id ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}

		$map    = self::get_map( $post_id );
		$kq_ids = array();
		$approved = array();
		foreach ( $map as $entry ) {
			$id       = (int) $entry['id'];
			$kq_ids[] = $id;
			if ( 'approved' === $entry['state'] && get_post( $id ) ) {
				$approved[] = $entry;
			}
		}
		usort(
			$approved,
			static function ( $a, $b ) {
				$sa = null === $a['slot'] ? PHP_INT_MAX : (int) $a['slot'];
				$sb = null === $b['slot'] ? PHP_INT_MAX : (int) $b['slot'];
				if ( $sa !== $sb ) {
					return $sa <=> $sb;
				}
				return strcmp( (string) $a['created'], (string) $b['created'] );
			}
		);
		$approved_ids = array_map( 'intval', wp_list_pluck( $approved, 'id' ) );

		$current = array_map( 'intval', $product->get_gallery_image_ids() );
		$foreign = array_values( array_diff( $current, $kq_ids ) );
		$mode    = Katalogiq_Plugin::get_setting( 'gallery_mode' );
		$base    = ( 'replace' === $mode && ! empty( $approved_ids ) ) ? array() : $foreign;

		// Featured image handling.
		$featured     = (int) $product->get_image_id();
		$featured_set = (int) get_post_meta( $post_id, self::META_FEATURED, true );
		$new_featured = $featured;
		if ( $featured && $featured === $featured_set && ! in_array( $featured, $approved_ids, true ) ) {
			// We set this featured image and it is no longer approved.
			$new_featured = 0;
			delete_post_meta( $post_id, self::META_FEATURED );
		}
		if ( ! $new_featured && Katalogiq_Plugin::get_setting( 'set_featured' ) && ! empty( $approved_ids ) ) {
			$new_featured = $approved_ids[0];
			update_post_meta( $post_id, self::META_FEATURED, $new_featured );
		}

		$gallery = array_values( array_unique( array_merge( $base, $approved_ids ) ) );
		$gallery = array_values( array_diff( $gallery, array( $new_featured ) ) );

		if ( $gallery === $current && $new_featured === $featured ) {
			return;
		}

		Katalogiq_Sync::$suspend = true;
		$product->set_gallery_image_ids( $gallery );
		if ( $new_featured !== $featured ) {
			$product->set_image_id( $new_featured ? $new_featured : '' );
		}
		$product->save();
		Katalogiq_Sync::$suspend = false;
	}

	/**
	 * Hourly job: fetches the state of linked products so approvals made in
	 * the Katalogiq app arrive in WordPress too. Works through the linked
	 * products in chunks of 100 and limits the number of downloads per run.
	 */
	public static function run_cron() {
		if ( ! Katalogiq_API::is_connected() ) {
			return;
		}
		$budget  = (int) apply_filters( 'katalogiq_import_per_run', 25 );
		$started = time();
		$offset  = (int) get_option( self::OPTION_CRON_OFFSET, 0 );

		do {
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'any',
					'fields'         => 'ids',
					'posts_per_page' => 100,
					'offset'         => $offset,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed meta key lookup in a background job.
					'meta_key'       => Katalogiq_Sync::META_PRODUCT_ID,
					'no_found_rows'  => true,
				)
			);
			if ( empty( $ids ) ) {
				$offset = 0;
				break;
			}
			$response = Katalogiq_API::products_by_ids( $ids );
			if ( is_wp_error( $response ) ) {
				break;
			}
			foreach ( isset( $response['products'] ) ? (array) $response['products'] : array() as $remote ) {
				$post_id = absint( $remote['external_id'] ?? 0 );
				if ( ! $post_id || ! in_array( $post_id, $ids, true ) ) {
					continue;
				}
				self::store_review_count( $post_id, $remote );
				$res     = self::apply_images( $post_id, isset( $remote['images'] ) ? (array) $remote['images'] : array(), max( 0, $budget ) );
				$budget -= $res['imported'];
			}
			if ( $budget <= 0 ) {
				// Out of download budget: retry this chunk next run.
				break;
			}
			$offset += count( $ids );
			if ( count( $ids ) < 100 ) {
				$offset = 0;
				break;
			}
		} while ( time() - $started < 45 );

		update_option( self::OPTION_CRON_OFFSET, $offset, false );
	}
}
