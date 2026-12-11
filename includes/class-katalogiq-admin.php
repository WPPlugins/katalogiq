<?php
/**
 * Admin screens: settings, review, bulk sync, products list and meta box.
 *
 * @package Katalogiq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI.
 */
class Katalogiq_Admin {

	/**
	 * Hook suffixes of the plugin's own pages.
	 *
	 * @var string[]
	 */
	protected static $pages = array();

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_post_katalogiq_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_katalogiq_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_filter( 'option_page_capability_katalogiq', array( __CLASS__, 'settings_capability' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( KATALOGIQ_FILE ), array( __CLASS__, 'action_links' ) );

		// Products list.
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'add_column' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
		add_filter( 'bulk_actions-edit-product', array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( __CLASS__, 'handle_bulk_action' ), 10, 3 );

		// Product edit screen.
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'add_meta_box' ) );
	}

	/**
	 * URL of an admin page of this plugin.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function page_url( $page = 'katalogiq', array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Capability to save the settings form.
	 *
	 * @return string
	 */
	public static function settings_capability() {
		return Katalogiq_Plugin::CAP;
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'katalogiq' ) . '</a>' );
		return $links;
	}

	/**
	 * Registers the menu pages.
	 */
	public static function menu() {
		$review_count = 0;
		$site         = Katalogiq_API::is_connected() ? get_transient( Katalogiq_API::TRANSIENT_SITE ) : false;
		if ( is_array( $site ) && ! empty( $site['review_count'] ) ) {
			$review_count = (int) $site['review_count'];
		}
		$bubble = $review_count ? ' <span class="awaiting-mod count-' . $review_count . '"><span class="pending-count">' . number_format_i18n( $review_count ) . '</span></span>' : '';

		self::$pages[] = add_menu_page(
			__( 'Katalogiq', 'katalogiq' ),
			__( 'Katalogiq', 'katalogiq' ) . $bubble,
			Katalogiq_Plugin::CAP,
			'katalogiq',
			array( __CLASS__, 'page_settings' ),
			'dashicons-format-gallery',
			56
		);
		self::$pages[] = add_submenu_page( 'katalogiq', __( 'Katalogiq settings', 'katalogiq' ), __( 'Settings', 'katalogiq' ), Katalogiq_Plugin::CAP, 'katalogiq', array( __CLASS__, 'page_settings' ) );
		self::$pages[] = add_submenu_page( 'katalogiq', __( 'Review images', 'katalogiq' ), __( 'Review', 'katalogiq' ) . $bubble, Katalogiq_Plugin::CAP, 'katalogiq-review', array( __CLASS__, 'page_review' ) );
		self::$pages[] = add_submenu_page( 'katalogiq', __( 'Sync products', 'katalogiq' ), __( 'Sync products', 'katalogiq' ), Katalogiq_Plugin::CAP, 'katalogiq-sync', array( __CLASS__, 'page_sync' ) );

		// The return from the Katalogiq connect page lands on the settings page.
		add_action( 'load-' . self::$pages[0], array( __CLASS__, 'maybe_finish_connect' ) );
	}

	/**
	 * Registers the settings.
	 */
	public static function register_settings() {
		register_setting(
			'katalogiq',
			Katalogiq_Plugin::OPTION_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Katalogiq_Plugin', 'sanitize_settings' ),
				'default'           => Katalogiq_Plugin::defaults(),
			)
		);
	}

	/**
	 * Enqueues assets only on the plugin's own screens and on product screens.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public static function assets( $hook ) {
		$screen     = get_current_screen();
		$is_product = $screen && 'product' === $screen->post_type && in_array( $screen->base, array( 'post', 'edit' ), true );
		if ( ! in_array( $hook, self::$pages, true ) && ! $is_product ) {
			return;
		}

		wp_enqueue_style( 'katalogiq-admin', KATALOGIQ_URL . 'assets/css/admin.css', array(), KATALOGIQ_VERSION );
		if ( $is_product && 'edit' === $screen->base ) {
			return; // Products list only needs the column styles.
		}

		wp_enqueue_script( 'katalogiq-admin', KATALOGIQ_URL . 'assets/js/admin.js', array( 'jquery', 'wp-i18n' ), KATALOGIQ_VERSION, true );
		wp_set_script_translations( 'katalogiq-admin', 'katalogiq' );

		$post_id = ( $is_product && isset( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof WP_Post ) ? (int) $GLOBALS['post']->ID : 0;
		wp_localize_script(
			'katalogiq-admin',
			'katalogiqAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'katalogiq_ajax' ),
				'postId'     => $post_id,
				'billingUrl' => Katalogiq_API::app_base() . '/billing',
			)
		);
	}

	/**
	 * Admin notices about the connection state.
	 */
	public static function notices() {
		if ( ! current_user_can( Katalogiq_Plugin::CAP ) ) {
			return;
		}
		// Only on the plugin's own screens (guideline 11): never site-wide, and the
		// product screens show the connection state in their own meta box.
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, self::$pages, true ) ) {
			return;
		}

		if ( get_option( Katalogiq_API::OPTION_AUTH_ERROR ) && ! Katalogiq_API::is_connected() ) {
			printf(
				'<div class="notice notice-error is-dismissible"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html__( 'Katalogiq is disconnected: the connection was revoked or is no longer valid.', 'katalogiq' ),
				esc_url( self::page_url() ),
				esc_html__( 'Reconnect', 'katalogiq' )
			);
		}

		// Shown once, on the plugin's own screens only.
		$stopped = get_option( Katalogiq_Sync::OPTION_NOTICE );
		if ( $stopped ) {
			$message = 'quota' === $stopped
				? __( 'Automatic sync to Katalogiq stopped: your plan quota has been reached.', 'katalogiq' )
				: __( 'Automatic sync to Katalogiq stopped: there is not enough credit.', 'katalogiq' );
			printf(
				'<div class="notice notice-warning is-dismissible"><p>%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a></p></div>',
				esc_html( $message ),
				esc_url( Katalogiq_API::app_base() . '/billing' ),
				esc_html__( 'Go to billing', 'katalogiq' )
			);
			delete_option( Katalogiq_Sync::OPTION_NOTICE );
		}
	}

	/**
	 * Starts the connect flow: stores a state and redirects to Katalogiq.
	 */
	public static function handle_connect() {
		if ( ! current_user_can( Katalogiq_Plugin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'katalogiq' ), 403 );
		}
		check_admin_referer( 'katalogiq_connect' );

		$state = wp_generate_password( 32, false, false );
		set_transient( 'katalogiq_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );

		$url = add_query_arg(
			array(
				'site_url'   => rawurlencode( home_url() ),
				'site_name'  => rawurlencode( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				// The return address carries a WordPress nonce, verified before the
				// code from Katalogiq is used (next to the one-time state).
				'return_url' => rawurlencode( self::page_url( 'katalogiq', array( '_wpnonce' => wp_create_nonce( 'katalogiq_connect_return' ) ) ) ),
				'state'      => rawurlencode( $state ),
			),
			Katalogiq_API::app_base() . '/connect/wordpress'
		);

		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_app_host' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Allows redirects to the Katalogiq app host.
	 *
	 * @param string[] $hosts Allowed hosts.
	 * @return string[]
	 */
	public static function allow_app_host( $hosts ) {
		$host = wp_parse_url( Katalogiq_API::app_base(), PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/**
	 * Finishes the connect flow when Katalogiq sends the browser back with a code.
	 * The state (stored per user, 15 minutes) acts as the nonce for this request.
	 */
	public static function maybe_finish_connect() {
		if ( ! isset( $_GET['katalogiq_code'] ) ) {
			return;
		}
		if ( ! current_user_can( Katalogiq_Plugin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'katalogiq' ), 403 );
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'katalogiq_connect_return' ) ) {
			self::redirect_with_notice( 'state' );
		}
		$code  = isset( $_GET['katalogiq_code'] ) ? sanitize_text_field( wp_unslash( $_GET['katalogiq_code'] ) ) : '';
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';

		$key      = 'katalogiq_state_' . get_current_user_id();
		$expected = (string) get_transient( $key );
		delete_transient( $key );

		if ( '' === $expected || '' === $state || ! hash_equals( $expected, $state ) ) {
			self::redirect_with_notice( 'state' );
		}

		$data = Katalogiq_API::exchange_code( $code );
		if ( is_wp_error( $data ) || empty( $data['token'] ) ) {
			set_transient( 'katalogiq_notice_' . get_current_user_id(), is_wp_error( $data ) ? $data->get_error_message() : '', 60 );
			self::redirect_with_notice( 'exchange' );
		}

		Katalogiq_API::store_connection( $data );
		if ( ! wp_next_scheduled( Katalogiq_Images::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', Katalogiq_Images::CRON_HOOK );
		}
		self::redirect_with_notice( 'connected' );
	}

	/**
	 * Disconnects: tells Katalogiq, then always removes the local credentials.
	 */
	public static function handle_disconnect() {
		if ( ! current_user_can( Katalogiq_Plugin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'katalogiq' ), 403 );
		}
		check_admin_referer( 'katalogiq_disconnect' );

		if ( Katalogiq_API::is_connected() ) {
			Katalogiq_API::delete_site();
		}
		Katalogiq_API::forget_connection();
		delete_option( Katalogiq_API::OPTION_AUTH_ERROR );
		delete_option( Katalogiq_Sync::OPTION_QUEUE );
		wp_clear_scheduled_hook( Katalogiq_Images::CRON_HOOK );
		self::redirect_with_notice( 'disconnected' );
	}

	/**
	 * Redirects to the settings page with a notice code.
	 *
	 * @param string $notice Notice code.
	 */
	protected static function redirect_with_notice( $notice ) {
		// Kept server-side for this user rather than in the URL, so the page
		// never acts on request input for it.
		set_transient( 'katalogiq_flash_' . get_current_user_id(), sanitize_key( $notice ), MINUTE_IN_SECONDS );
		wp_safe_redirect( self::page_url( 'katalogiq' ) );
		exit;
	}

	/**
	 * The pending flash notice for the current user, consumed on read.
	 *
	 * @return string
	 */
	protected static function take_flash() {
		$key    = 'katalogiq_flash_' . get_current_user_id();
		$notice = (string) get_transient( $key );
		delete_transient( $key );
		return sanitize_key( $notice );
	}

	/**
	 * Settings page.
	 */
	public static function page_settings() {
		if ( ! current_user_can( Katalogiq_Plugin::CAP ) ) {
			return;
		}
		$connected = Katalogiq_API::is_connected();
		$site      = $connected ? Katalogiq_API::site( true ) : null;
		$connected = Katalogiq_API::is_connected(); // A 401 above disconnects.
		$notice = self::take_flash();
		?>
		<div class="wrap katalogiq-wrap">
			<h1><?php esc_html_e( 'Katalogiq', 'katalogiq' ); ?></h1>
			<?php self::render_flash( $notice ); ?>

			<div class="katalogiq-panel">
				<h2><?php esc_html_e( 'Connection', 'katalogiq' ); ?></h2>
				<?php if ( $connected ) : ?>
					<?php if ( is_wp_error( $site ) ) : ?>
						<?php self::render_error( $site ); ?>
					<?php endif; ?>
					<table class="form-table katalogiq-facts" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Workspace', 'katalogiq' ); ?></th>
							<td><?php echo esc_html( (string) get_option( Katalogiq_API::OPTION_WORKSPACE, '' ) ); ?></td>
						</tr>
						<?php if ( is_array( $site ) ) : ?>
							<?php if ( ! empty( $site['payg'] ) ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Credit', 'katalogiq' ); ?></th>
									<td>
										<?php echo esc_html( null === $site['credit_cents'] ? '–' : Katalogiq_Plugin::format_cents( (int) $site['credit_cents'] ) ); ?>
										<a href="<?php echo esc_url( Katalogiq_API::app_base() . '/billing' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Top up', 'katalogiq' ); ?></a>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Prices', 'katalogiq' ); ?></th>
									<td>
										<?php
										/* translators: %s: price per product, e.g. "€ 0.50". */
										echo esc_html( sprintf( __( 'First photo of a product: %s', 'katalogiq' ), Katalogiq_Plugin::format_cents( (int) $site['product_fee_cents'] ) ) );
										if ( isset( $site['image_price_cents'] ) && null !== $site['image_price_cents'] ) {
											echo '<br />';
											/* translators: %s: price per generated image. */
											echo esc_html( sprintf( __( 'Per generated image: %s', 'katalogiq' ), Katalogiq_Plugin::format_cents( (int) $site['image_price_cents'] ) ) );
										}
										?>
									</td>
								</tr>
							<?php endif; ?>
							<tr>
								<th scope="row"><?php esc_html_e( 'Awaiting review', 'katalogiq' ); ?></th>
								<td>
									<?php
									$count = (int) ( $site['review_count'] ?? 0 );
									echo esc_html(
										sprintf(
											/* translators: %d: number of products. */
											_n( '%d product with images to review', '%d products with images to review', $count, 'katalogiq' ),
											$count
										)
									);
									?>
									<?php if ( $count ) : ?>
										<a href="<?php echo esc_url( self::page_url( 'katalogiq-review' ) ); ?>"><?php esc_html_e( 'Review now', 'katalogiq' ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endif; ?>
					</table>
					<p class="katalogiq-actions">
						<a class="button" href="<?php echo esc_url( is_array( $site ) && ! empty( $site['app_url'] ) ? (string) $site['app_url'] : Katalogiq_API::app_base() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Katalogiq', 'katalogiq' ); ?></a>
						<a class="button" href="<?php echo esc_url( wp_nonce_url( self::page_url( 'katalogiq-sync', array( 'scope' => 'all' ) ), 'katalogiq_sync_page' ) ); ?>"><?php esc_html_e( 'Sync all products', 'katalogiq' ); ?></a>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="katalogiq-disconnect">
						<input type="hidden" name="action" value="katalogiq_disconnect" />
						<?php wp_nonce_field( 'katalogiq_disconnect' ); ?>
						<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Disconnect', 'katalogiq' ); ?></button>
					</form>
				<?php else : ?>
					<p><?php esc_html_e( 'Connect this store to your Katalogiq workspace. You will be sent to Katalogiq to log in or create an account, and then back here. No product data is sent before you connect.', 'katalogiq' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="katalogiq_connect" />
						<?php wp_nonce_field( 'katalogiq_connect' ); ?>
						<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Connect to Katalogiq', 'katalogiq' ); ?></button>
					</form>
					<p class="description"><?php esc_html_e( 'Katalogiq is a paid service: you pay per use from prepaid credit or have a plan with a monthly quota. You can see the prices in your Katalogiq account.', 'katalogiq' ); ?></p>
				<?php endif; ?>
				<p class="katalogiq-legal">
					<a href="https://katalogiq.com/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms of service', 'katalogiq' ); ?></a>
					&middot;
					<a href="https://katalogiq.com/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'katalogiq' ); ?></a>
				</p>
			</div>

			<div class="katalogiq-panel">
				<h2><?php esc_html_e( 'Settings', 'katalogiq' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
					<?php settings_fields( 'katalogiq' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Automatic sync', 'katalogiq' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="katalogiq_settings[auto_sync]" value="1" <?php checked( (bool) Katalogiq_Plugin::get_setting( 'auto_sync' ) ); ?> />
									<?php esc_html_e( 'Sync products to Katalogiq when they are published or updated', 'katalogiq' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Changed products are queued and sent in the background a little later. On pay-as-you-go, the first photo of every new product costs the product fee.', 'katalogiq' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Approved images', 'katalogiq' ); ?></th>
							<td>
								<fieldset>
									<legend class="screen-reader-text"><?php esc_html_e( 'Approved images', 'katalogiq' ); ?></legend>
									<label><input type="radio" name="katalogiq_settings[gallery_mode]" value="add" <?php checked( 'add', Katalogiq_Plugin::get_setting( 'gallery_mode' ) ); ?> /> <?php esc_html_e( 'Add to the product gallery', 'katalogiq' ); ?></label><br />
									<label><input type="radio" name="katalogiq_settings[gallery_mode]" value="replace" <?php checked( 'replace', Katalogiq_Plugin::get_setting( 'gallery_mode' ) ); ?> /> <?php esc_html_e( 'Replace the gallery with Katalogiq images, in slot order', 'katalogiq' ); ?></label>
								</fieldset>
								<p>
									<label>
										<input type="checkbox" name="katalogiq_settings[set_featured]" value="1" <?php checked( (bool) Katalogiq_Plugin::get_setting( 'set_featured' ) ); ?> />
										<?php esc_html_e( 'Set the first approved image as featured image when the product has none', 'katalogiq' ); ?>
									</label>
								</p>
								<p class="description"><?php esc_html_e( 'Images are imported into the media library once. A rejected image is taken out of the gallery but stays in the media library.', 'katalogiq' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button(); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Shows the notice that belongs to a redirect.
	 *
	 * @param string $notice Notice code.
	 */
	protected static function render_flash( $notice ) {
		$messages = array(
			'connected'    => array( 'success', __( 'Connected to Katalogiq.', 'katalogiq' ) ),
			'disconnected' => array( 'success', __( 'Disconnected from Katalogiq.', 'katalogiq' ) ),
			'state'        => array( 'error', __( 'The connection request expired or was not started from this account. Please try again.', 'katalogiq' ) ),
			'exchange'     => array( 'error', __( 'Connecting to Katalogiq failed. Please try again.', 'katalogiq' ) ),
		);
		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}
		$detail = '';
		if ( 'exchange' === $notice ) {
			$detail = (string) get_transient( 'katalogiq_notice_' . get_current_user_id() );
			delete_transient( 'katalogiq_notice_' . get_current_user_id() );
		}
		printf(
			'<div class="notice notice-%1$s"><p>%2$s %3$s</p></div>',
			esc_attr( $messages[ $notice ][0] ),
			esc_html( $messages[ $notice ][1] ),
			esc_html( $detail )
		);
	}

	/**
	 * Renders an API error, with a billing link for credit and quota errors.
	 *
	 * @param WP_Error $error Error.
	 */
	public static function render_error( WP_Error $error ) {
		$data = $error->get_error_data();
		echo '<div class="notice notice-error inline"><p>' . esc_html( $error->get_error_message() );
		if ( is_array( $data ) && ! empty( $data['link'] ) ) {
			echo ' <a href="' . esc_url( $data['link'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Go to billing', 'katalogiq' ) . '</a>';
		}
		if ( 'katalogiq_unauthorized' === $error->get_error_code() ) {
			echo ' <a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Reconnect', 'katalogiq' ) . '</a>';
		}
		echo '</p></div>';
	}

	/**
	 * Shows the "connect first" message.
	 */
	protected static function render_not_connected() {
		echo '<div class="katalogiq-panel"><p>' . esc_html__( 'This site is not connected to Katalogiq yet.', 'katalogiq' ) . ' <a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Connect to Katalogiq', 'katalogiq' ) . '</a></p></div>';
	}

	/**
	 * Review page: products with images awaiting a decision.
	 */
	public static function page_review() {
		if ( ! current_user_can( Katalogiq_Plugin::CAP ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		?>
		<div class="wrap katalogiq-wrap">
			<h1><?php esc_html_e( 'Review images', 'katalogiq' ); ?></h1>
			<?php
			if ( ! Katalogiq_API::is_connected() ) {
				self::render_not_connected();
				echo '</div>';
				return;
			}
			$response = Katalogiq_API::products_by_status( 'review', $page );
			if ( is_wp_error( $response ) ) {
				self::render_error( $response );
				echo '</div>';
				return;
			}
			$products = isset( $response['products'] ) ? (array) $response['products'] : array();
			?>
			<p class="katalogiq-intro"><?php esc_html_e( 'Approve the images you want in your shop. Approved images are added to the product in WordPress; rejected images are taken out again.', 'katalogiq' ); ?></p>
			<?php if ( empty( $products ) ) : ?>
				<div class="katalogiq-panel"><p><?php esc_html_e( 'Nothing to review right now.', 'katalogiq' ); ?></p></div>
			<?php else : ?>
				<div class="katalogiq-grid">
					<?php
					foreach ( $products as $remote ) {
						$post_id = absint( $remote['external_id'] ?? 0 );
						if ( $post_id && 'product' === get_post_type( $post_id ) ) {
							Katalogiq_Images::store_review_count( $post_id, $remote );
						}
						echo Katalogiq_Render::product_card( $remote ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside product_card().
					}
					?>
				</div>
			<?php endif; ?>
			<?php
			$next = isset( $response['next_page'] ) ? absint( $response['next_page'] ) : 0;
			if ( $page > 1 || $next ) :
				?>
				<nav class="katalogiq-pagination" aria-label="<?php esc_attr_e( 'Review pages', 'katalogiq' ); ?>">
					<?php if ( $page > 1 ) : ?>
						<a class="button" href="<?php echo esc_url( self::page_url( 'katalogiq-review', array( 'paged' => $page - 1 ) ) ); ?>">&larr; <?php esc_html_e( 'Previous', 'katalogiq' ); ?></a>
					<?php endif; ?>
					<span class="katalogiq-pagination__current">
						<?php
						/* translators: %d: page number. */
						printf( esc_html__( 'Page %d', 'katalogiq' ), (int) $page );
						?>
					</span>
					<?php if ( $next ) : ?>
						<a class="button" href="<?php echo esc_url( self::page_url( 'katalogiq-review', array( 'paged' => $next ) ) ); ?>"><?php esc_html_e( 'Next', 'katalogiq' ); ?> &rarr;</a>
					<?php endif; ?>
				</nav>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Bulk sync page: shows the fee notice, then syncs in batches via AJAX.
	 */
	public static function page_sync() {
		if ( ! current_user_can( Katalogiq_Plugin::CAP ) ) {
			return;
		}
		// A selection only comes from our own links, which carry a nonce;
		// without a valid one the page shows "all products" and reads nothing.
		$scope = 'all';
		$batch = '';
		if ( isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'katalogiq_sync_page' ) ) {
			$scope = isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : 'all';
			$batch = isset( $_GET['batch'] ) ? sanitize_key( wp_unslash( $_GET['batch'] ) ) : '';
		}

		$ids = array();
		if ( 'selection' === $scope && '' !== $batch ) {
			$stored = get_transient( 'katalogiq_bulk_' . get_current_user_id() . '_' . $batch );
			$ids    = is_array( $stored ) ? array_map( 'absint', $stored ) : array();
		} else {
			$scope = 'all';
			$ids   = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);
		}
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		?>
		<div class="wrap katalogiq-wrap">
			<h1><?php esc_html_e( 'Sync products to Katalogiq', 'katalogiq' ); ?></h1>
			<?php
			if ( ! Katalogiq_API::is_connected() ) {
				self::render_not_connected();
				echo '</div>';
				return;
			}
			$site = Katalogiq_API::site( true );
			if ( is_wp_error( $site ) ) {
				self::render_error( $site );
				if ( ! Katalogiq_API::is_connected() ) {
					echo '</div>';
					return;
				}
				$site = array();
			}

			$new_with_photo = 0;
			foreach ( $ids as $id ) {
				if ( ! get_post_meta( $id, Katalogiq_Sync::META_PRODUCT_ID, true ) && get_post_thumbnail_id( $id ) ) {
					++$new_with_photo;
				}
			}
			$count = count( $ids );
			?>
			<div class="katalogiq-panel katalogiq-sync" data-ids="<?php echo esc_attr( wp_json_encode( $ids ) ); ?>">
				<?php if ( 0 === $count ) : ?>
					<p><?php esc_html_e( 'There are no products to sync.', 'katalogiq' ); ?></p>
				<?php else : ?>
					<p>
						<?php
						echo esc_html(
							'all' === $scope
								/* translators: %d: number of products. */
								? sprintf( _n( 'You are about to sync %d published product to Katalogiq.', 'You are about to sync all %d published products to Katalogiq.', $count, 'katalogiq' ), $count )
								/* translators: %d: number of products. */
								: sprintf( _n( 'You are about to sync %d selected product to Katalogiq.', 'You are about to sync %d selected products to Katalogiq.', $count, 'katalogiq' ), $count )
						);
						?>
					</p>
					<?php if ( ! empty( $site['payg'] ) ) : ?>
						<div class="notice notice-info inline katalogiq-fee">
							<p>
								<?php
								$fee = (int) ( $site['product_fee_cents'] ?? 0 );
								echo esc_html(
									sprintf(
										/* translators: 1: price per product, 2: number of products, 3: total amount. */
										_n(
											'Pay-as-you-go: the first photo of a product costs %1$s. %2$d of these products is new to Katalogiq and has a photo, so this sync can cost up to %3$s.',
											'Pay-as-you-go: the first photo of a product costs %1$s. %2$d of these products are new to Katalogiq and have a photo, so this sync can cost up to %3$s.',
											$new_with_photo,
											'katalogiq'
										),
										Katalogiq_Plugin::format_cents( $fee ),
										$new_with_photo,
										Katalogiq_Plugin::format_cents( $fee * $new_with_photo )
									)
								);
								if ( isset( $site['credit_cents'] ) && null !== $site['credit_cents'] ) {
									echo ' ';
									/* translators: %s: current credit. */
									echo esc_html( sprintf( __( 'Your credit: %s.', 'katalogiq' ), Katalogiq_Plugin::format_cents( (int) $site['credit_cents'] ) ) );
								}
								?>
							</p>
						</div>
					<?php endif; ?>
					<p><button type="button" class="button button-primary katalogiq-sync-start"><?php esc_html_e( 'Start sync', 'katalogiq' ); ?></button></p>
					<div class="katalogiq-progress" hidden>
						<progress max="<?php echo esc_attr( (string) $count ); ?>" value="0"></progress>
						<p class="katalogiq-progress__text" role="status" aria-live="polite"></p>
					</div>
					<ul class="katalogiq-sync-log"></ul>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Adds the Katalogiq column to the products list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$columns['katalogiq'] = __( 'Katalogiq', 'katalogiq' );
		return $columns;
	}

	/**
	 * Renders the Katalogiq column from local meta (no remote calls).
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Product id.
	 */
	public static function render_column( $column, $post_id ) {
		if ( 'katalogiq' !== $column ) {
			return;
		}
		if ( ! get_post_meta( $post_id, Katalogiq_Sync::META_PRODUCT_ID, true ) ) {
			echo '<span class="katalogiq-col katalogiq-col--none">' . esc_html__( 'Not synced', 'katalogiq' ) . '</span>';
			return;
		}
		$review = (int) get_post_meta( $post_id, Katalogiq_Images::META_REVIEW, true );
		if ( $review > 0 ) {
			printf(
				'<a class="katalogiq-col katalogiq-col--review" href="%1$s">%2$s</a>',
				esc_url( get_edit_post_link( $post_id ) . '#katalogiq-meta-box' ),
				/* translators: %d: number of images awaiting review. */
				esc_html( sprintf( _n( '%d to review', '%d to review', $review, 'katalogiq' ), $review ) )
			);
			return;
		}
		echo '<span class="katalogiq-col katalogiq-col--ok">' . esc_html__( 'Synced', 'katalogiq' ) . '</span>';
	}

	/**
	 * Adds the bulk action.
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		if ( current_user_can( Katalogiq_Plugin::CAP ) ) {
			$actions['katalogiq_sync'] = __( 'Sync to Katalogiq', 'katalogiq' );
		}
		return $actions;
	}

	/**
	 * Handles the bulk action by sending the user to the sync page, which shows
	 * the fee notice before anything is sent. WordPress already checked the
	 * bulk-posts nonce at this point.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action name.
	 * @param int[]  $ids      Selected post ids.
	 * @return string
	 */
	public static function handle_bulk_action( $redirect, $action, $ids ) {
		if ( 'katalogiq_sync' !== $action || ! current_user_can( Katalogiq_Plugin::CAP ) ) {
			return $redirect;
		}
		$batch = strtolower( wp_generate_password( 12, false, false ) );
		set_transient( 'katalogiq_bulk_' . get_current_user_id() . '_' . $batch, array_map( 'absint', (array) $ids ), HOUR_IN_SECONDS );
		return wp_nonce_url(
			self::page_url(
				'katalogiq-sync',
				array(
					'scope' => 'selection',
					'batch' => $batch,
				)
			),
			'katalogiq_sync_page'
		);
	}

	/**
	 * Registers the product meta box.
	 */
	public static function add_meta_box() {
		if ( ! current_user_can( Katalogiq_Plugin::CAP ) ) {
			return;
		}
		add_meta_box( 'katalogiq-meta-box', __( 'Katalogiq', 'katalogiq' ), array( __CLASS__, 'render_meta_box' ), 'product', 'normal', 'default' );
	}

	/**
	 * Meta box placeholder; the content loads via AJAX so saving or opening a
	 * product never waits for Katalogiq.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_meta_box( $post ) {
		if ( ! Katalogiq_API::is_connected() ) {
			echo '<p>' . esc_html__( 'This site is not connected to Katalogiq yet.', 'katalogiq' ) . ' <a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Connect to Katalogiq', 'katalogiq' ) . '</a></p>';
			return;
		}
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html__( 'Save the product first, then you can sync it to Katalogiq.', 'katalogiq' ) . '</p>';
			return;
		}
		echo '<div class="katalogiq-metabox" data-post-id="' . esc_attr( (string) $post->ID ) . '"><p class="katalogiq-muted"><span class="spinner is-active katalogiq-spinner"></span>' . esc_html__( 'Loading Katalogiq status…', 'katalogiq' ) . '</p></div>';
	}
}
