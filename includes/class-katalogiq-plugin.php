<?php
/**
 * Plugin bootstrap.
 *
 * @package Katalogiq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class: wires up hooks, settings and scheduled events.
 */
class Katalogiq_Plugin {

	/** Option holding the plugin settings. */
	const OPTION_SETTINGS = 'katalogiq_settings';

	/** Capability required for everything in this plugin. */
	const CAP = 'manage_woocommerce';

	/**
	 * Singleton instance.
	 *
	 * @var Katalogiq_Plugin|null
	 */
	protected static $instance = null;

	/**
	 * Returns the instance.
	 *
	 * @return Katalogiq_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	protected function __construct() {
		// Translations come from translate.wordpress.org; WordPress loads them
		// for the "katalogiq" text domain by itself.
		add_action( 'plugins_loaded', array( $this, 'boot' ) );
	}

	/**
	 * Boots the plugin once all plugins are loaded.
	 */
	public function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'notice_missing_woocommerce' ) );
			return;
		}

		Katalogiq_Sync::init();
		Katalogiq_Images::init();

		if ( is_admin() ) {
			Katalogiq_Admin::init();
			Katalogiq_Ajax::init();
		}

		// Make sure the hourly import is scheduled (e.g. after an update).
		if ( Katalogiq_API::is_connected() && ! wp_next_scheduled( Katalogiq_Images::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', Katalogiq_Images::CRON_HOOK );
		}
	}

	/**
	 * Admin notice when WooCommerce is not active.
	 */
	public function notice_missing_woocommerce() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		// Only on the Plugins screen and dismissible (guideline 11). Since
		// WordPress 6.5 the "Requires Plugins" header already prevents activating
		// Katalogiq without WooCommerce; this covers WooCommerce being turned off later.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Katalogiq needs WooCommerce. Please install and activate WooCommerce to sync your products.', 'katalogiq' ) . '</p></div>';
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'auto_sync'    => false,
			'gallery_mode' => 'add',
			'set_featured' => false,
		);
	}

	/**
	 * Returns one setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get_setting( $key ) {
		$settings = get_option( self::OPTION_SETTINGS, array() );
		$settings = wp_parse_args( is_array( $settings ) ? $settings : array(), self::defaults() );
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Sanitizes the settings array.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'auto_sync'    => ! empty( $input['auto_sync'] ),
			'gallery_mode' => ( isset( $input['gallery_mode'] ) && 'replace' === $input['gallery_mode'] ) ? 'replace' : 'add',
			'set_featured' => ! empty( $input['set_featured'] ),
		);
	}

	/**
	 * Activation: nothing is sent anywhere until the admin connects.
	 */
	public static function activate() {
		add_option( self::OPTION_SETTINGS, self::defaults(), '', false );
	}

	/**
	 * Deactivation: clear scheduled events.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( Katalogiq_Images::CRON_HOOK );
		wp_clear_scheduled_hook( Katalogiq_Sync::QUEUE_HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Katalogiq_Sync::QUEUE_HOOK, array(), 'katalogiq' );
		}
	}

	/**
	 * Formats an amount in euro cents for display.
	 *
	 * @param int $cents Amount in cents.
	 * @return string
	 */
	public static function format_cents( $cents ) {
		return '€ ' . number_format_i18n( ( (int) $cents ) / 100, 2 );
	}
}
