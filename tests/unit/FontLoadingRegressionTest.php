<?php
/**
 * Regression tests for Google Fonts caching, weight selection and custom elements.
 *
 * @package OGF\Tests\Unit
 */

use Brain\Monkey\Functions;

/**
 * Runs the plugin code against small in-memory stand-ins for WordPress storage.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class FontLoadingRegressionTest extends OGF_Unit_TestCase {

	const URL = 'https://fonts.googleapis.com/css?family=Roboto:400&display=swap';
	const CSS = "@font-face { font-family: 'Roboto'; }";

	/** @var int Current time. */
	private $now = 1000000;

	/** @var array Transients as name => array( value, expiry ). */
	private $transients = array();

	/** @var array Object cache entries. */
	private $cache = array();

	/** @var array Scheduled background jobs. */
	private $events = array();

	/** @var array Theme settings. */
	private $mods = array();

	/** @var string|false Google's response body, or false for a failure. */
	private $response = self::CSS;

	/** @var int Number of requests made to Google. */
	private $requests = 0;

	/** @var int|null Seconds the last request to Google could take. */
	private $timeout = null;

	/** @var callable|null Runs during a request to Google. */
	private $during_request = null;

	/** @var bool Whether this is a Customizer preview. */
	private $preview = false;

	/**
	 * Set up the WordPress stand-ins and load the plugin files.
	 */
	protected function set_up() {
		parent::set_up();

		foreach ( array( 'MINUTE_IN_SECONDS' => 60, 'DAY_IN_SECONDS' => 86400, 'WEEK_IN_SECONDS' => 604800, 'MONTH_IN_SECONDS' => 2592000 ) as $name => $value ) {
			if ( ! defined( $name ) ) {
				define( $name, $value );
			}
		}
		if ( ! defined( 'OGF_DIR_PATH' ) ) {
			define( 'OGF_DIR_PATH', dirname( dirname( __DIR__ ) ) . '/' );
		}

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\stubs(
			array(
				'get_theme_mod'                    => function ( $name, $fallback = false ) {
					return array_key_exists( $name, $this->mods ) ? $this->mods[ $name ] : $fallback;
				},
				'set_theme_mod'                    => function ( $name, $value ) {
					$this->mods[ $name ] = $value;
				},
				'remove_theme_mod'                 => function ( $name ) {
					unset( $this->mods[ $name ] );
				},
				'get_transient'                    => function ( $name ) {
					$entry = isset( $this->transients[ $name ] ) ? $this->transients[ $name ] : null;
					return $entry && $entry[1] > $this->now ? $entry[0] : false;
				},
				'set_transient'                    => function ( $name, $value, $ttl ) {
					$this->transients[ $name ] = array( $value, $this->now + $ttl );
				},
				'wp_using_ext_object_cache'        => true,
				'wp_cache_add'                     => function ( $key, $value ) {
					if ( isset( $this->cache[ $key ] ) ) {
						return false;
					}
					$this->cache[ $key ] = $value;
					return true;
				},
				'wp_cache_delete'                  => function ( $key ) {
					unset( $this->cache[ $key ] );
				},
				'is_customize_preview'             => function () {
					return $this->preview;
				},
				'wp_next_scheduled'                => function ( $hook, $args ) {
					foreach ( $this->events as $event ) {
						if ( array( $hook, $args ) === array( $event[0], $event[1] ) ) {
							return $event[2];
						}
					}
					return false;
				},
				'wp_schedule_single_event'         => function ( $time, $hook, $args ) {
					$this->events[] = array( $hook, $args, $time );
				},
				'wp_clear_scheduled_hook'          => function () {
					$this->events = array();
				},
				'wp_remote_get'                    => function ( $url, $args ) {
					++$this->requests;
					$this->timeout = $args['timeout'];
					if ( $this->during_request ) {
						call_user_func( $this->during_request );
					}
					return $this->response;
				},
				'is_wp_error'                      => function ( $response ) {
					return false === $response;
				},
				'wp_remote_retrieve_response_code' => 200,
				'wp_remote_retrieve_body'          => function ( $response ) {
					return $response;
				},
				'check_ajax_referer'               => true,
				'current_user_can'                 => true,
				'wp_unslash'                       => null,
				'sanitize_text_field'              => null,
				'sanitize_key'                     => null,
				'wp_send_json_success'             => null,
				'wp_send_json_error'               => function ( $data ) {
					throw new RuntimeException( $data['message'] );
				},
				'ogf_is_pro_active'                => true,
			)
		);

		require_once OGF_DIR_PATH . 'includes/functions.php';
		require_once OGF_DIR_PATH . 'includes/class-ogf-fonts.php';
	}

	/**
	 * Run the waiting background jobs.
	 */
	private function run_background_jobs() {
		$events       = $this->events;
		$this->events = array();
		foreach ( $events as $event ) {
			OGF_Fonts::get_instance()->refresh_stored_css( $event[1][0] );
		}
	}

	/**
	 * Load a page and return the CSS it was given.
	 *
	 * @return string
	 */
	private function visit() {
		return OGF_Fonts::get_instance()->stored_css( self::URL );
	}

	/**
	 * With nothing cached, the first visitor's page fetches the CSS and uses it.
	 */
	public function test_no_cache_is_fetched_for_the_first_visitor() {
		$this->assertStringContainsString( self::CSS, $this->visit() );
		$this->assertStringContainsString( self::CSS, $this->visit() );

		$this->assertSame( 1, $this->requests );
		$this->assertSame( 3, $this->timeout, 'The visitor waits three seconds at most.' );
		$this->assertCount( 0, $this->events );
	}

	/**
	 * Visitors arriving during the first fetch get the fallback rather than waiting too.
	 */
	public function test_other_visitors_do_not_wait_for_the_first_fetch() {
		$this->during_request = function () {
			$this->during_request = null;
			$this->assertSame( '', $this->visit() );
		};

		$this->assertStringContainsString( self::CSS, $this->visit() );
		$this->assertSame( 1, $this->requests );
	}

	/**
	 * Fresh CSS is served with no background work.
	 */
	public function test_fresh_cache_is_served_without_refreshing() {
		$this->visit();
		$this->run_background_jobs();

		$this->assertStringContainsString( self::CSS, $this->visit() );
		$this->assertCount( 0, $this->events );
		$this->assertSame( 1, $this->requests );
	}

	/**
	 * Expired CSS is still served while new CSS is fetched in the background.
	 */
	public function test_expired_cache_is_served_while_refreshing() {
		$this->visit();
		$this->run_background_jobs();
		$this->now     += DAY_IN_SECONDS + 1;
		$this->response = self::CSS . '/* new */';

		$this->assertStringContainsString( self::CSS, $this->visit() );
		$this->assertSame( 1, $this->requests );
		$this->assertCount( 1, $this->events );

		$this->run_background_jobs();
		$this->assertStringContainsString( '/* new */', $this->visit() );
	}

	/**
	 * Failed, empty and non-CSS responses keep the old CSS and are retried after five minutes.
	 *
	 * @dataProvider bad_responses
	 *
	 * @param string|false $response The bad response.
	 */
	public function test_bad_response_keeps_css_and_retries_after_five_minutes( $response ) {
		$this->visit();
		$this->run_background_jobs();
		$good           = $this->visit();
		$this->now     += DAY_IN_SECONDS + 1;
		$this->response = $response;
		$this->visit();
		$this->run_background_jobs();

		$this->now += 299;
		$this->assertSame( $good, $this->visit() );
		$this->assertCount( 0, $this->events, 'No retry before five minutes.' );

		$this->now += 2;
		$this->assertSame( $good, $this->visit() );
		$this->assertCount( 1, $this->events, 'Retry after five minutes.' );
	}

	/**
	 * Bad responses.
	 *
	 * @return array
	 */
	public function bad_responses() {
		return array(
			'request failed' => array( false ),
			'empty'          => array( '' ),
			'error page'     => array( '<html>Error</html>' ),
		);
	}

	/**
	 * An object cache can drop the CSS but keep its status. The CSS is fetched again straight away.
	 */
	public function test_css_evicted_while_fresh_is_fetched_again() {
		$this->visit();
		unset( $this->transients[ 'ogf_external_font_css_' . md5( self::URL ) ] );

		$this->assertStringContainsString( self::CSS, $this->visit() );
		$this->assertSame( 2, $this->requests );
	}

	/**
	 * With nothing cached, a failure gives the fallback and is retried after five minutes.
	 *
	 * @dataProvider bad_responses
	 *
	 * @param string|false $response The bad response.
	 */
	public function test_failure_with_no_cache_uses_fallback_and_waits_five_minutes( $response ) {
		$this->response = $response;
		$this->assertSame( '', $this->visit() );

		$this->now += 299;
		$this->assertSame( '', $this->visit() );
		$this->assertSame( 1, $this->requests, 'No retry before five minutes.' );

		$this->now     += 2;
		$this->response = self::CSS;
		$this->assertStringContainsString( self::CSS, $this->visit() );
	}

	/**
	 * Empty CSS stored by version 4.2.3 and earlier is replaced.
	 */
	public function test_empty_css_stored_by_earlier_versions_is_replaced() {
		$this->transients[ 'ogf_external_font_css_' . md5( self::URL ) ] = array( "/* Cached: today */\n\n", $this->now + 100 );

		$this->assertStringContainsString( self::CSS, $this->visit() );
	}

	/**
	 * Only one refresh runs at a time, and the lock is released afterwards.
	 */
	public function test_simultaneous_refreshes_make_one_request() {
		$fonts                = OGF_Fonts::get_instance();
		$this->during_request = function () use ( $fonts ) {
			$this->during_request = null;
			$this->assertFalse( $fonts->refresh_stored_css( self::URL ) );
		};

		$this->assertTrue( $fonts->refresh_stored_css( self::URL ) );
		$this->assertSame( 1, $this->requests );
		$this->assertCount( 0, $this->cache, 'The lock is released.' );
	}

	/**
	 * A request that gets the lock just after another has finished uses that result.
	 */
	public function test_refresh_is_skipped_if_another_has_just_finished() {
		$this->visit();

		$this->assertTrue( OGF_Fonts::get_instance()->refresh_stored_css( self::URL ) );
		$this->assertSame( 1, $this->requests );
		$this->assertCount( 0, $this->cache, 'The lock is released.' );
	}

	/**
	 * A background job that was already waiting respects the five-minute wait after a visitor's fetch fails.
	 */
	public function test_waiting_background_job_respects_a_failed_page_fetch() {
		$this->events[] = array( 'ogf_refresh_font_css', array( self::URL ), $this->now );
		$this->response = false;
		$this->visit();
		$this->run_background_jobs();

		$this->assertSame( 1, $this->requests );
		$this->assertCount( 0, $this->cache, 'The lock is released.' );

		$this->now += 301;
		OGF_Fonts::get_instance()->refresh_stored_css( self::URL );
		$this->assertSame( 2, $this->requests );
	}

	/**
	 * Only a page with no CSS has the three-second limit. Background requests keep the usual five.
	 */
	public function test_short_time_limit_is_only_for_missing_css() {
		$this->visit();
		$this->assertSame( 3, $this->timeout );

		$this->now += DAY_IN_SECONDS + 1;
		$this->visit();
		$this->assertSame( 1, $this->requests );
		$this->run_background_jobs();
		$this->assertSame( 2, $this->requests );
		$this->assertSame( 5, $this->timeout );
	}

	/**
	 * Load a page with a refresh that has been waiting, and report whether it runs at the end.
	 *
	 * @param int $waiting Seconds the refresh has been waiting.
	 * @return bool
	 */
	private function visit_with_waiting_refresh( $waiting ) {
		$this->visit();
		$this->now += DAY_IN_SECONDS + 1;
		$this->visit();
		$this->events[0][2] = time() - $waiting;
		$this->visit();

		$this->assertSame( 1, $this->requests, 'Google is not contacted while the page is being built.' );
		return false !== has_action( 'shutdown', array( OGF_Fonts::get_instance(), 'refresh_overdue_css' ) );
	}

	/**
	 * Where scheduled tasks don't run, an overdue refresh is done after the page.
	 */
	public function test_overdue_refresh_runs_after_the_page() {
		$this->assertTrue( $this->visit_with_waiting_refresh( 11 * 60 ) );
		$this->response = self::CSS . '/* new */';

		OGF_Fonts::get_instance()->refresh_overdue_css();
		OGF_Fonts::get_instance()->refresh_overdue_css();

		$this->assertSame( 2, $this->requests );
		$this->assertCount( 0, $this->events );
		$this->assertStringContainsString( '/* new */', $this->visit() );
	}

	/**
	 * Scheduled tasks get ten minutes to do the refresh themselves.
	 */
	public function test_recent_refresh_is_left_to_scheduled_tasks() {
		$this->assertFalse( $this->visit_with_waiting_refresh( 9 * 60 ) );
		$this->assertCount( 1, $this->events );
	}

	/**
	 * A failed overdue refresh keeps the CSS and waits five minutes before it is tried again.
	 */
	public function test_failed_overdue_refresh_waits_before_retrying() {
		$this->visit_with_waiting_refresh( 11 * 60 );
		$this->response = false;
		OGF_Fonts::get_instance()->refresh_overdue_css();

		$this->assertStringContainsString( self::CSS, $this->visit() );
		$this->assertCount( 0, $this->events );

		$this->now += 301;
		$this->visit();
		$this->assertCount( 1, $this->events );
	}

	/**
	 * Trying out fonts in the Customizer doesn't fetch or store CSS for fonts that may never be used.
	 */
	public function test_customizer_preview_does_not_fetch_or_schedule() {
		$this->preview = true;

		$this->assertSame( '', $this->visit() );
		$this->assertSame( 0, $this->requests );
		$this->assertCount( 0, $this->events );
	}

	/**
	 * Damaged custom element data gives no elements rather than warnings or a crash.
	 *
	 * @dataProvider damaged_selectors
	 *
	 * @param mixed $stored   The stored value.
	 * @param array $expected The expected element IDs.
	 */
	public function test_damaged_custom_elements_are_skipped( $stored, $expected ) {
		$this->mods['ogf_custom_selectors'] = $stored;

		$elements = ogf_get_custom_elements();

		$this->assertSame( $expected, array_keys( $elements ) );
		foreach ( $elements as $element ) {
			$this->assertSame( 'ogf_advanced__custom', $element['section'] );
		}
		$this->assertIsArray( array_merge( ogf_get_elements(), $elements ) );
	}

	/**
	 * Damaged and valid stored values.
	 *
	 * @return array
	 */
	public function damaged_selectors() {
		return array(
			'broken JSON'    => array( '{broken', array() ),
			'not a list'     => array( '5', array() ),
			'not a string'   => array( array( 'x' ), array() ),
			'one bad entry'  => array( '{"a":"text","b":{"label":"B"},"c":{"label":"C","selectors":".c"}}', array( 'c' ) ),
			'valid elements' => array( '[{"label":"A","selectors":".a"},{"label":"B","selectors":".b"}]', array( 0, 1 ) ),
		);
	}

	/**
	 * Load the settings page and return the weights shown as on.
	 *
	 * @param OGF_Admin_Page $page The admin page.
	 * @return string[]
	 */
	private function weights_shown_on( $page ) {
		$method = new ReflectionMethod( 'OGF_Admin_Page', 'render_font_loading_card' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$font = array(
			'name'    => 'Roboto',
			'weights' => OGF_Fonts::get_instance()->get_font_weights( 'roboto' ),
			'subsets' => array(),
		);

		ob_start();
		$method->invoke( $page, 'roboto', $font, true );
		preg_match_all( '/class="ogf-toggle-xs on"[^>]*data-weight="([^"]+)"/', ob_get_clean(), $matches );

		return $matches[1];
	}

	/**
	 * Save the weights, as the settings page does.
	 *
	 * @param OGF_Admin_Page $page    The admin page.
	 * @param string[]       $weights The weights that are on.
	 */
	private function save_weights( $page, $weights ) {
		$_POST = array(
			'font_id' => 'roboto',
			'kind'    => 'weight',
			'values'  => json_encode( array_values( $weights ) ),
		);
		try {
			$page->ajax_save_font_loading();
		} catch ( SaveFinished $e ) {
			return;
		}
	}

	/**
	 * Pro: save weights, refresh, change another weight and save again without losing any.
	 */
	public function test_weight_selection_survives_refresh_and_second_save() {
		// The real function ends the request.
		Functions\when( 'wp_send_json_success' )->alias(
			function () {
				throw new SaveFinished();
			}
		);
		require_once OGF_DIR_PATH . 'admin/class-ogf-admin-page.php';
		$page = ( new ReflectionClass( 'OGF_Admin_Page' ) )->newInstanceWithoutConstructor();

		$this->assertCount( 18, $this->weights_shown_on( $page ), 'Everything is on by default.' );

		$this->save_weights( $page, array( '400', '700', '400i' ) );
		$shown = $this->weights_shown_on( $page );
		$this->assertSame( array( '400', '700', '400i' ), $shown, 'Saved weights are on after a refresh.' );

		// Turn on 300. The page sends every weight that is showing as on.
		$this->save_weights( $page, array_merge( $shown, array( '300' ) ) );
		$this->assertSame( array( '300', '400', '700', '400i' ), $this->weights_shown_on( $page ), 'Earlier weights are kept.' );

		$weights = OGF_Fonts::$google_fonts['roboto']['v'];
		$loaded  = array_map( 'strval', array_keys( OGF_Fonts::get_instance()->filter_selected_weights( 'roboto', $weights ) ) );
		$this->assertSame( array( '300', '400', '700', '400i' ), $loaded, 'The same weights are loaded from Google.' );
	}
}

/**
 * Stands in for the end of a successful AJAX request.
 */
class SaveFinished extends Exception {} // phpcs:ignore
