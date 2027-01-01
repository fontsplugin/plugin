<?php
/**
 * Regression tests for the custom elements control in the Customizer.
 *
 * @package OGF\Tests\Unit
 */

use Brain\Monkey\Functions;

/**
 * Renders the control with valid and damaged stored values.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class RepeaterControlTest extends OGF_Unit_TestCase {

	/**
	 * Render the control.
	 *
	 * @param mixed $stored The stored value.
	 * @return string
	 */
	private function render( $stored ) {
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );

		if ( ! defined( 'ABSPATH' ) ) {
			define( 'ABSPATH', '/' );
		}
		require_once __DIR__ . '/stubs/class-wp-customize-control.php';
		require_once dirname( dirname( __DIR__ ) ) . '/includes/customizer/controls/class-ogf-customize-repeater-control.php';

		ob_start();
		( new OGF_Customize_Repeater_Control( $stored ) )->render_content();
		return ob_get_clean();
	}

	/**
	 * Damaged values show one empty row instead of crashing the Customizer.
	 *
	 * @dataProvider damaged_values
	 *
	 * @param mixed $stored The stored value.
	 */
	public function test_damaged_value_shows_one_empty_row( $stored ) {
		$html = $this->render( $stored );

		$this->assertSame( 1, substr_count( $html, 'customizer-repeater-general-control-repeater-container' ) );
		$this->assertSame( 3, preg_match_all( '/type="text"\s+value=""/', $html ) );
	}

	/**
	 * Damaged and empty values.
	 *
	 * @return array
	 */
	public function damaged_values() {
		return array(
			'array'         => array( array( array( 'label' => 'A' ) ) ),
			'object'        => array( (object) array( 'label' => 'A' ) ),
			'broken JSON'   => array( '{broken' ),
			'list of text'  => array( '["text"]' ),
			'nothing saved' => array( '' ),
		);
	}

	/**
	 * Valid values are shown and passed on unchanged.
	 */
	public function test_valid_value_is_shown() {
		$html = $this->render( '[{"label":"One","description":"","selectors":".one"},{"label":"Two","description":"","selectors":".two"}]' );

		$this->assertSame( 2, substr_count( $html, 'customizer-repeater-general-control-repeater-container' ) );
		$this->assertStringContainsString( 'value="One"', $html );
		$this->assertStringContainsString( 'value=".two"', $html );
	}
}
