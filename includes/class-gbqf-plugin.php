<?php
/**
 * Plugin bootstrap: wires the other classes together.
 *
 * @package GBQF
 */

namespace GBQF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Blocks handler.
	 *
	 * @var Blocks|null
	 */
	public $blocks = null;

	/**
	 * Filters handler.
	 *
	 * @var Filters|null
	 */
	public $filters = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Plugin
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
	private function __construct() {
		$this->includes();

		// All plugin hooks bootstrap from here.
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	/**
	 * Include required files.
	 */
	private function includes() {
		require_once GBQF_PLUGIN_DIR . 'includes/class-gbqf-settings.php';
		require_once GBQF_PLUGIN_DIR . 'includes/class-gbqf-params.php';
		require_once GBQF_PLUGIN_DIR . 'includes/class-gbqf-custom-field.php';
		require_once GBQF_PLUGIN_DIR . 'includes/class-gbqf-meta-box-field.php';
		require_once GBQF_PLUGIN_DIR . 'includes/class-gbqf-acf-field.php';
		require_once GBQF_PLUGIN_DIR . 'includes/class-gbqf-target.php';
		require_once GBQF_PLUGIN_DIR . 'includes/class-gbqf-targeting.php';
		require_once GBQF_PLUGIN_DIR . 'includes/class-gbqf-blocks.php';
		require_once GBQF_PLUGIN_DIR . 'includes/class-gbqf-counts.php';
		require_once GBQF_PLUGIN_DIR . 'includes/class-gbqf-filters.php';
	}

	/**
	 * Init hook.
	 */
	public function init() {

		// Initialize blocks.
		$this->blocks = new Blocks();

		// Initialize filters.
		$this->filters = new Filters();

		// Register admin hooks.
		Settings::init();

		/**
		 * Fires when GB Query Filter is fully loaded.
		 */
		do_action( 'gbqf_loaded' );
	}
}
