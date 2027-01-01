<?php
/**
 * Integration tests for Pro's local font hosting.
 *
 * @package OGF\Tests\Integration
 */

if ( ! function_exists( 'fonts_plugin_pro_init' ) ) {
	/**
	 * Stands in for Pro, which isn't installed here.
	 */
	function fonts_plugin_pro_init() {} // phpcs:ignore
}
if ( ! defined( 'OGF_PRO' ) ) {
	define( 'OGF_PRO', true );
}

/**
 * With local hosting on, the free plugin must leave Google Fonts to Pro.
 */
class LocalHostingTest extends WP_UnitTestCase {

	/** @var int Number of requests made to Google. */
	private $requests = 0;

	/**
	 * Output the font CSS with nothing stored and count the requests to Google.
	 *
	 * @dataProvider settings
	 *
	 * @param bool $pro      Whether Pro has a valid licence.
	 * @param bool $local    Whether local hosting is on.
	 * @param int  $requests The expected number of requests to Google.
	 */
	public function test_local_hosting_is_respected( $pro, $local, $requests ) {
		$filters = array(
			'pre_option_fpp_license_key'    => function () use ( $pro ) {
				return $pro ? 'test' : '';
			},
			'pre_option_fpp_license_status' => function () use ( $pro ) {
				return $pro ? 'valid' : 'invalid';
			},
			'theme_mod_fpp_host_locally'    => function () use ( $local ) {
				return $local;
			},
			'pre_http_request'              => function () {
				++$this->requests;
				return new WP_Error( 'offline' );
			},
		);
		foreach ( $filters as $name => $filter ) {
			add_filter( $name, $filter, 99 );
		}

		$fonts          = OGF_Fonts::get_instance();
		$original       = $fonts->choices;
		$fonts->choices = array( 'roboto' );
		$url            = $fonts->build_url();
		delete_transient( 'ogf_external_font_css_' . md5( $url ) );
		delete_transient( 'ogf_external_font_status_' . md5( $url ) );

		ob_start();
		ogf_output_css();
		$output = ob_get_clean();

		$fonts->choices = $original;
		foreach ( $filters as $name => $filter ) {
			remove_filter( $name, $filter, 99 );
		}

		$this->assertSame( $requests, $this->requests );
		$this->assertSame( (bool) $requests, false !== strpos( $output, 'fonts.googleapis.com' ) );
		$this->assertFalse( wp_next_scheduled( 'ogf_refresh_font_css', array( $url ) ) );
	}

	/**
	 * Pro and local hosting settings.
	 *
	 * @return array
	 */
	public function settings() {
		return array(
			'Pro with local hosting'       => array( true, true, 0 ),
			'Pro without local hosting'    => array( true, false, 1 ),
			'setting left on, Pro expired' => array( false, true, 1 ),
		);
	}
}
