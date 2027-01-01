<?php
/**
 * Minimal stand-in for the WordPress Customizer control.
 *
 * @package OGF\Tests\Unit
 */

/**
 * Holds a stored value for the control under test.
 */
class WP_Customize_Control {
	/** @var string Control ID. */
	public $id = 'ogf_custom_selectors';

	/** @var string Control label. */
	public $label = 'Custom Elements';

	/** @var object The setting. */
	public $setting;

	/** @var mixed The stored value. */
	private $stored;

	/**
	 * Constructor.
	 *
	 * @param mixed $stored The stored value.
	 */
	public function __construct( $stored ) {
		$this->stored  = $stored;
		$this->setting = (object) array( 'default' => '' );
	}

	/**
	 * Get the stored value.
	 *
	 * @return mixed
	 */
	public function value() {
		return $this->stored;
	}

	/**
	 * Print the setting link. The real method returns nothing, which the escaping stand-in can't handle.
	 *
	 * @return string
	 */
	public function link() {
		return '';
	}
}
