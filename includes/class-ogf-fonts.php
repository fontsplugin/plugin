<?php
/**
 * Build the URL to load the chosen Google Fonts.
 *
 * @package   olympus-google-fonts
 * @copyright Copyright (c) 2020, Fonts Plugin
 * @license   http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/**
 * This class builds the Google Fonts URL.
 */
class OGF_Fonts {
	/**
	 * All Google Fonts.
	 *
	 * @var array
	 */
	public static $google_fonts = array();

	/**
	 * The users font choices.
	 *
	 * @var array
	 */
	public $choices = array();

	/**
	 * The URL of an overdue CSS refresh to do at the end of this request.
	 *
	 * @var string
	 */
	private $overdue_url = '';

	/**
	 * Single instance of the class.
	 *
	 * @var OGF_Fonts|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return OGF_Fonts
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor - made public for backward compatibility.
	 * External plugins/code can still use 'new OGF_Fonts()'.
	 */
	public function __construct() {
		// Initialize the instance (works for both singleton and backward compatibility instances).
		$this->initialize();
	}

	/**
	 * Initialize the font data and choices.
	 */
	private function initialize() {
		// Only load fonts array if not already loaded.
		if ( empty( self::$google_fonts ) ) {
			self::$google_fonts = ogf_fonts_array();
		}
		$this->get_choices();
	}

	/**
	 * Prevent cloning of the instance.
	 */
	private function __clone() {}

	/**
	 * Prevent unserialization of the instance.
	 *
	 * @throws Exception When attempting to unserialize.
	 */
	public function __wakeup() {
		throw new Exception( 'Cannot unserialize singleton' );
	}

	/**
	 * Get the users font choices.
	 */
	public function get_choices() {
		foreach ( array_keys( ogf_get_elements() ) as $element ) {
			$font = get_theme_mod( $element . '_font' );
			if ( $font && 'default' !== $font ) {
				$this->choices[] = $font;
			}
		}

		$custom = ogf_get_custom_elements();
		if ( ! empty( $custom ) ) {
			foreach ( array_keys( $custom ) as $element ) {
				$font = get_theme_mod( $element . '_font' );
				if ( $font && 'default' !== $font ) {
					$this->choices[] = $font;
				}
			}
		}

		$load_fonts_css = get_theme_mod( 'ogf_load_fonts', array() );

		if ( is_array( $load_fonts_css ) ) {
			foreach ( $load_fonts_css as $key => $value ) {
				$this->choices[] = $value;
			}
		}
	}

	/**
	 * Make the font name safe for use in URLs
	 *
	 * @param string $font The font we are getting the id of.
	 */
	public function get_font_id( $font ) {
		return str_replace( ' ', '+', $font );
	}

	/**
	 * Get the font weights from ID.
	 *
	 * @param string $font_id The font ID.
	 */
	public function get_font_weights( $font_id ) {
		// Check if font exists in the array.
		if ( ! array_key_exists( $font_id, self::$google_fonts ) ) {
			return array();
		}

		// Check if the font has variants data.
		if ( ! isset( self::$google_fonts[ $font_id ]['v'] ) ) {
			return array();
		}

		$weights = self::$google_fonts[ $font_id ]['v'];

		if ( ! is_array( $weights ) ) {
			return array();
		}

		unset( $weights['0'] );

		return $weights;
	}

	/**
	 * Get the font subsets from ID.
	 *
	 * @param string $font_id The font ID.
	 */
	public function get_font_subsets( $font_id ) {
		// Check if font exists in the array.
		if ( ! array_key_exists( $font_id, self::$google_fonts ) ) {
			return array();
		}

		// Check if the font has subsets data.
		if ( ! isset( self::$google_fonts[ $font_id ]['s'] ) ) {
			return array();
		}

		$subsets = self::$google_fonts[ $font_id ]['s'];

		if ( ! is_array( $subsets ) ) {
			return array();
		}

		// We need both the key and value to be the subset name.
		$combined = array_combine( $subsets, $subsets );
		unset( $combined['latin'] );
		return $combined;
	}

	/**
	 * Get the font name from ID.
	 *
	 * @param string $font_id The font ID.
	 */
	public function get_font_name( $font_id ) {
		if ( array_key_exists( $font_id, self::$google_fonts ) && isset( self::$google_fonts[ $font_id ]['f'] ) ) {
			return self::$google_fonts[ $font_id ]['f'];
		} else {
			return __( 'Font Missing', 'olympus-google-fonts' );
		}
	}

	/**
	 * DEPRECATED use has_google_fonts() instead.
	 */
	public function has_custom_fonts() {
		return $this->has_google_fonts();
	}

	/**
	 * Helper to check if the user is using any Google fonts.
	 */
	public function has_google_fonts() {
		if ( empty( $this->choices ) ) {
			return false;
		}

		foreach ( $this->choices as $choice ) {
			if ( ogf_is_google_font( $choice ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Remove the font variants the user has chosen not to load.
	 *
	 * @param string $font_id The font ID.
	 * @param array  $weights The font weights.
	 * @return array
	 */
	public function filter_selected_weights( $font_id, $weights ) {
		unset( $weights['0'] );

		$selected_weights = get_theme_mod( $font_id . '_weights', false );

		if ( ! $selected_weights ) {
			return $weights;
		}

		return array_intersect_key( $weights, array_flip( $selected_weights ) );
	}

	/**
	 * Get contents from remote URL.
	 *
	 * @param string $url     The Google Fonts URL.
	 * @param int    $timeout Seconds to wait for a response.
	 *
	 * @return string
	 */
	public function get_remote_url_contents( $url, $timeout = 5 ) {
		$user_agent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:108.0) Gecko/20100101 Firefox/108.0';

		// Get the response.
		$response = wp_remote_get(
			$url,
			array(
				'user-agent' => $user_agent,
				'timeout'    => $timeout,
			)
		);

		// Early exit if there was an error.
		if ( is_wp_error( $response ) ) {
			return '';
		}
		if ( wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return '';
		}

		// Get the CSS from our response.
		$contents = wp_remote_retrieve_body( $response );

		return $contents;
	}

	/**
	 * Get the stored CSS for the URL provided.
	 *
	 * CSS more than a day old is still returned, and a background refresh is scheduled.
	 * The page only waits for Google when there is no CSS at all.
	 *
	 * @param string $url The Google Fonts URL.
	 *
	 * @return string The CSS, or an empty string if there is none and it couldn't be fetched.
	 */
	public function stored_css( $url ) {
		$url_to_id         = md5( $url );
		$external_font_css = get_transient( 'ogf_external_font_css_' . $url_to_id );

		// Earlier versions could store an empty response, so check there is a font in it.
		if ( ! $this->is_font_css( $external_font_css ) ) {
			$external_font_css = '';
		}

		// The status is 'fresh' for a day after a success and 'failed' for five minutes after a failure.
		// An object cache can drop the CSS before its status, so 'fresh' only counts if the CSS is there.
		$status = get_transient( 'ogf_external_font_status_' . $url_to_id );
		if ( '' !== $external_font_css ) {
			if ( false === $status ) {
				$this->schedule_refresh( $url );
			}
		} elseif ( 'failed' !== $status && ! is_customize_preview() && $this->refresh_stored_css( $url, 3 ) ) {
			$external_font_css = (string) get_transient( 'ogf_external_font_css_' . $url_to_id );
		}

		return $external_font_css;
	}

	/**
	 * Schedule a background refresh of the stored CSS, unless one is already waiting.
	 *
	 * Scheduled tasks don't run on every site. If the refresh is well overdue, it is
	 * done at the end of this request instead.
	 *
	 * @param string $url The Google Fonts URL.
	 */
	private function schedule_refresh( $url ) {
		// Fonts being tried out in the Customizer may never be published.
		if ( is_customize_preview() ) {
			return;
		}

		$scheduled = wp_next_scheduled( 'ogf_refresh_font_css', array( $url ) );

		if ( ! $scheduled ) {
			wp_schedule_single_event( time(), 'ogf_refresh_font_css', array( $url ) );
		} elseif ( $scheduled < time() - 10 * MINUTE_IN_SECONDS ) {
			$this->overdue_url = $url;
			// WordPress sends the rest of the page at priority 1.
			add_action( 'shutdown', array( $this, 'refresh_overdue_css' ), 100 );
		}
	}

	/**
	 * Do an overdue refresh once the page has been sent.
	 */
	public function refresh_overdue_css() {
		if ( '' === $this->overdue_url ) {
			return;
		}

		$url               = $this->overdue_url;
		$this->overdue_url = '';

		// Finish the visitor's request first, where the server supports it.
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}

		wp_clear_scheduled_hook( 'ogf_refresh_font_css', array( $url ) );
		$this->refresh_stored_css( $url );
	}

	/**
	 * Request the CSS from Google and store it. Existing CSS is kept if the request fails.
	 *
	 * @param string $url     The Google Fonts URL.
	 * @param int    $timeout Seconds to wait for a response.
	 *
	 * @return bool Whether there is up-to-date CSS stored.
	 */
	public function refresh_stored_css( $url, $timeout = 5 ) {
		$url_to_id = md5( $url );

		if ( ! $this->acquire_lock( $url_to_id ) ) {
			return false;
		}

		// Another request may have finished while this one was waiting to start.
		$status = get_transient( 'ogf_external_font_status_' . $url_to_id );
		$stored = $this->is_font_css( get_transient( 'ogf_external_font_css_' . $url_to_id ) );
		if ( 'failed' === $status || ( 'fresh' === $status && $stored ) ) {
			$this->release_lock( $url_to_id );
			return 'fresh' === $status;
		}

		$contents = $this->get_remote_url_contents( $url, $timeout );
		$is_valid = $this->is_font_css( $contents );

		if ( $is_valid ) {
			$external_font_css = '/* Cached: ' . gmdate( 'F j, Y \a\t g:ia' ) . ' */' . PHP_EOL . $contents . PHP_EOL;

			// The CSS outlives its status, so there is something to serve until a refresh succeeds.
			set_transient( 'ogf_external_font_css_' . $url_to_id, $external_font_css, MONTH_IN_SECONDS );
			set_transient( 'ogf_external_font_status_' . $url_to_id, 'fresh', DAY_IN_SECONDS );
		} else {
			set_transient( 'ogf_external_font_status_' . $url_to_id, 'failed', 5 * MINUTE_IN_SECONDS );
		}

		$this->release_lock( $url_to_id );

		return $is_valid;
	}

	/**
	 * Take the refresh lock. Transients can't be used as two requests could both take one.
	 *
	 * @param string $url_to_id The hashed URL.
	 *
	 * @return bool Whether this request now holds the lock.
	 */
	private function acquire_lock( $url_to_id ) {
		global $wpdb;

		$name = 'ogf_font_css_lock_' . $url_to_id;

		if ( wp_using_ext_object_cache() ) {
			return wp_cache_add( $name, 1, 'ogf_font_css', MINUTE_IN_SECONDS );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock must be a single uncached query; core's upgrader lock works the same way.
		$locked = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, time() ) );

		if ( ! $locked ) {
			// Take over a lock left behind by a request that died.
			$locked = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d", time(), $name, time() - MINUTE_IN_SECONDS ) );
		}
		// phpcs:enable

		// WordPress remembers missing options for the whole request. Forget them, so CSS stored by another request is seen.
		wp_cache_delete( 'notoptions', 'options' );

		return (bool) $locked;
	}

	/**
	 * Release the refresh lock.
	 *
	 * @param string $url_to_id The hashed URL.
	 */
	private function release_lock( $url_to_id ) {
		global $wpdb;

		$name = 'ogf_font_css_lock_' . $url_to_id;

		if ( wp_using_ext_object_cache() ) {
			wp_cache_delete( $name, 'ogf_font_css' );
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See acquire_lock().
		$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
	}

	/**
	 * Check that a value is CSS containing at least one font.
	 *
	 * @param mixed $css The value to check.
	 *
	 * @return bool
	 */
	private function is_font_css( $css ) {
		return is_string( $css ) && false !== strpos( $css, '@font-face' );
	}

	/**
	 * Return the Google Fonts URL.
	 *
	 * @return false|string
	 */
	public function build_url() {
		$families = array();

		if ( empty( $this->choices ) ) {
			return false;
		}

		$seen = array();
		foreach ( $this->choices as $font_id ) {
			if ( isset( $seen[ $font_id ] ) ) {
				continue;
			}
			$seen[ $font_id ] = true;

			if ( ! array_key_exists( $font_id, self::$google_fonts ) ) {
				continue;
			}

			$font_id_for_url = $this->get_font_id( self::$google_fonts[ $font_id ]['f'] );

			$weights = $this->filter_selected_weights( $font_id, self::$google_fonts[ $font_id ]['v'] );

			$families[] = $font_id_for_url . ':' . implode( ',', array_keys( $weights ) );
		}

		$query_args = array(
			'family'  => implode( '|', $families ),
			'display' => get_theme_mod( 'ogf_font_display', 'swap' ),
		);

		return add_query_arg( $query_args, 'https://fonts.googleapis.com/css' );
	}
}
