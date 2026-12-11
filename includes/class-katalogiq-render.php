<?php
/**
 * HTML fragments shared by the review page and the product meta box.
 *
 * @package Katalogiq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders product cards and image tiles. Every value is escaped on output.
 */
class Katalogiq_Render {

	/**
	 * Renders a product card with its images.
	 *
	 * @param array $remote  Product object from the API.
	 * @param bool  $heading Whether to show the product name heading (review page).
	 * @return string
	 */
	public static function product_card( array $remote, $heading = true ) {
		$post_id    = absint( $remote['external_id'] ?? 0 );
		$product_id = (string) ( $remote['product_id'] ?? '' );
		$images     = isset( $remote['images'] ) && is_array( $remote['images'] ) ? $remote['images'] : array();

		// Images awaiting a decision first, then the rest; keep slot order within each group.
		usort(
			$images,
			static function ( $a, $b ) {
				$pa = ( isset( $a['approval'] ) && null !== $a['approval'] ) ? 1 : 0;
				$pb = ( isset( $b['approval'] ) && null !== $b['approval'] ) ? 1 : 0;
				if ( $pa !== $pb ) {
					return $pa <=> $pb;
				}
				$sa = isset( $a['slot'] ) && null !== $a['slot'] ? (int) $a['slot'] : PHP_INT_MAX;
				$sb = isset( $b['slot'] ) && null !== $b['slot'] ? (int) $b['slot'] : PHP_INT_MAX;
				return $sa <=> $sb;
			}
		);

		ob_start();
		?>
		<div class="katalogiq-card" data-product-id="<?php echo esc_attr( $product_id ); ?>" data-post-id="<?php echo esc_attr( (string) $post_id ); ?>">
			<?php if ( $heading ) : ?>
				<div class="katalogiq-card__head">
					<h2 class="katalogiq-card__title">
						<?php
						$edit = $post_id ? get_edit_post_link( $post_id ) : '';
						$name = isset( $remote['name'] ) ? (string) $remote['name'] : '';
						if ( $edit ) {
							echo '<a href="' . esc_url( $edit ) . '">' . esc_html( $name ) . '</a>';
						} else {
							echo esc_html( $name );
						}
						?>
					</h2>
					<?php if ( ! empty( $remote['generating'] ) ) : ?>
						<span class="katalogiq-badge katalogiq-badge--info"><?php esc_html_e( 'Generating…', 'katalogiq' ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $remote['app_url'] ) ) : ?>
						<a class="katalogiq-card__open" href="<?php echo esc_url( (string) $remote['app_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open in Katalogiq', 'katalogiq' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'katalogiq' ); ?></span></a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( empty( $images ) ) : ?>
				<p class="katalogiq-muted"><?php esc_html_e( 'No images yet.', 'katalogiq' ); ?></p>
			<?php else : ?>
				<ul class="katalogiq-images">
					<?php
					foreach ( $images as $image ) {
						echo self::image_tile( $image, $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside image_tile().
					}
					?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Renders one image tile with its approve/reject controls.
	 *
	 * @param array $image   Image object from the API.
	 * @param int   $post_id WooCommerce product id.
	 * @return string
	 */
	public static function image_tile( array $image, $post_id ) {
		$approval = isset( $image['approval'] ) ? (string) $image['approval'] : '';
		$state    = in_array( $approval, array( 'approved', 'rejected' ), true ) ? $approval : 'pending';
		$label    = isset( $image['label'] ) ? (string) $image['label'] : '';
		$map      = $post_id ? Katalogiq_Images::get_map( $post_id ) : array();
		$key      = (string) ( $image['key'] ?? '' );
		$in_wp    = isset( $map[ $key ] ) && 'approved' === $map[ $key ]['state'];
		$uid      = 'katalogiq-r-' . substr( md5( $key . $post_id ), 0, 10 );

		ob_start();
		?>
		<li class="katalogiq-image is-<?php echo esc_attr( $state ); ?>" data-key="<?php echo esc_attr( $key ); ?>">
			<a class="katalogiq-image__thumb" href="<?php echo esc_url( (string) ( $image['url'] ?? '' ) ); ?>" target="_blank" rel="noopener noreferrer">
				<img src="<?php echo esc_url( (string) ( $image['url'] ?? '' ) ); ?>" alt="<?php echo esc_attr( $label ); ?>" loading="lazy" decoding="async" />
			</a>
			<div class="katalogiq-image__meta">
				<?php if ( '' !== $label ) : ?>
					<span class="katalogiq-image__label"><?php echo esc_html( $label ); ?></span>
				<?php endif; ?>
				<span class="katalogiq-badges">
					<?php if ( isset( $image['ai_generated'] ) && false === $image['ai_generated'] ) : ?>
						<span class="katalogiq-badge katalogiq-badge--real"><?php esc_html_e( 'Real photo, cut out', 'katalogiq' ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $image['warn'] ) ) : ?>
						<span class="katalogiq-badge katalogiq-badge--warn" title="<?php esc_attr_e( 'The similarity check thinks the product in this image may differ from your original photo. Check it carefully.', 'katalogiq' ); ?>"><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php esc_html_e( 'May differ from original', 'katalogiq' ); ?></span>
					<?php endif; ?>
					<?php if ( 'approved' === $state ) : ?>
						<span class="katalogiq-badge katalogiq-badge--ok"><?php echo $in_wp ? esc_html__( 'Approved, in gallery', 'katalogiq' ) : esc_html__( 'Approved', 'katalogiq' ); ?></span>
					<?php elseif ( 'rejected' === $state ) : ?>
						<span class="katalogiq-badge katalogiq-badge--no"><?php esc_html_e( 'Rejected', 'katalogiq' ); ?></span>
					<?php endif; ?>
				</span>
			</div>
			<div class="katalogiq-image__actions">
				<?php if ( 'approved' !== $state ) : ?>
					<button type="button" class="button button-primary katalogiq-approve" data-approval="approved"><?php esc_html_e( 'Approve', 'katalogiq' ); ?></button>
				<?php endif; ?>
				<?php if ( 'rejected' !== $state ) : ?>
					<button type="button" class="button katalogiq-reject-open" aria-expanded="false" aria-controls="<?php echo esc_attr( $uid ); ?>"><?php esc_html_e( 'Reject', 'katalogiq' ); ?></button>
				<?php endif; ?>
				<?php if ( 'pending' !== $state ) : ?>
					<button type="button" class="button-link katalogiq-undo" data-approval=""><?php esc_html_e( 'Undo decision', 'katalogiq' ); ?></button>
				<?php endif; ?>
			</div>
			<?php if ( 'rejected' !== $state ) : ?>
				<div class="katalogiq-reject-form" id="<?php echo esc_attr( $uid ); ?>" hidden>
					<label for="<?php echo esc_attr( $uid ); ?>-reason"><?php esc_html_e( 'Reason (optional)', 'katalogiq' ); ?></label>
					<textarea id="<?php echo esc_attr( $uid ); ?>-reason" class="katalogiq-reason" rows="2" maxlength="500"></textarea>
					<button type="button" class="button katalogiq-reject" data-approval="rejected"><?php esc_html_e( 'Reject image', 'katalogiq' ); ?></button>
					<button type="button" class="button-link katalogiq-reject-cancel"><?php esc_html_e( 'Cancel', 'katalogiq' ); ?></button>
				</div>
			<?php endif; ?>
		</li>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Renders the meta box body for a product.
	 *
	 * @param int        $post_id WooCommerce product id.
	 * @param array|null $remote  Product object from the API, or null when not found.
	 * @return string
	 */
	public static function meta_box( $post_id, $remote ) {
		ob_start();
		$synced_at = (string) get_post_meta( $post_id, Katalogiq_Sync::META_SYNCED_AT, true );
		$error     = (string) get_post_meta( $post_id, Katalogiq_Sync::META_ERROR, true );
		?>
		<div class="katalogiq-status">
			<?php if ( $remote ) : ?>
				<p>
					<strong><?php esc_html_e( 'Synced to Katalogiq', 'katalogiq' ); ?></strong>
					<?php if ( $synced_at ) : ?>
						<br /><span class="katalogiq-muted">
						<?php
						/* translators: %s: date and time of the last sync. */
						printf( esc_html__( 'Last sync: %s', 'katalogiq' ), esc_html( get_date_from_gmt( $synced_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) );
						?>
						</span>
					<?php endif; ?>
				</p>
				<?php if ( ! empty( $remote['generating'] ) ) : ?>
					<p><span class="katalogiq-badge katalogiq-badge--info"><?php esc_html_e( 'Generating…', 'katalogiq' ); ?></span></p>
				<?php endif; ?>
			<?php else : ?>
				<p><strong><?php esc_html_e( 'Not synced yet', 'katalogiq' ); ?></strong></p>
			<?php endif; ?>
			<?php if ( '' !== $error ) : ?>
				<p class="katalogiq-error">
					<?php
					/* translators: %s: error message. */
					printf( esc_html__( 'Last sync failed: %s', 'katalogiq' ), esc_html( self::sync_error_text( $error ) ) );
					?>
				</p>
			<?php endif; ?>
			<p class="katalogiq-actions">
				<button type="button" class="button katalogiq-sync-now"><?php esc_html_e( 'Sync now', 'katalogiq' ); ?></button>
				<?php if ( $remote ) : ?>
					<button type="button" class="button katalogiq-generate"><?php esc_html_e( 'Generate images', 'katalogiq' ); ?></button>
					<?php if ( ! empty( $remote['app_url'] ) ) : ?>
						<a href="<?php echo esc_url( (string) $remote['app_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open in Katalogiq', 'katalogiq' ); ?></a>
					<?php endif; ?>
				<?php endif; ?>
			</p>
			<div class="katalogiq-message" role="status" aria-live="polite"></div>
		</div>
		<?php
		if ( $remote ) {
			echo self::product_card( $remote, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside product_card().
		}
		return (string) ob_get_clean();
	}

	/**
	 * Human text for a sync error code.
	 *
	 * @param string $error Error code or text from the API.
	 * @return string
	 */
	public static function sync_error_text( $error ) {
		if ( 'credit' === $error ) {
			return __( 'not enough Katalogiq credit.', 'katalogiq' );
		}
		if ( 'quota' === $error ) {
			return __( 'your Katalogiq plan quota has been reached.', 'katalogiq' );
		}
		return $error;
	}
}
