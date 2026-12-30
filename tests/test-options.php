<?php
/**
 * The option: defaults, precedence, and what the form is allowed to store.
 *
 * @package Resolvena
 */

class Test_Options extends WP_UnitTestCase {

	const KEY    = 'd24_pk_oPJYZVIIFNlTucNtha4LLFdh';
	const SECRET = 'd951a306786d19b30bd5b1c8aa6902183cbb38d0df87a670fd338b09cdc942ee';

	public function set_up() {
		parent::set_up();
		delete_option( Resolvena_Options::OPTION );
	}

	public function test_defaults_fill_in_what_is_not_stored() {
		update_option( Resolvena_Options::OPTION, array( 'key' => self::KEY ) );

		$all = Resolvena_Options::all();

		$this->assertSame( self::KEY, $all['key'] );
		$this->assertSame( 'auto', $all['locale'] );
		$this->assertTrue( $all['identify'] );
		$this->assertSame( '', $all['secret'] );
	}

	public function test_a_corrupt_option_is_treated_as_empty() {
		update_option( Resolvena_Options::OPTION, 'not an array' );

		$this->assertSame( Resolvena_Options::defaults(), Resolvena_Options::all() );
		$this->assertNull( Resolvena_Options::get( 'no_such_setting' ) );
	}

	public function test_update_keeps_the_rest() {
		Resolvena_Options::update( array( 'key' => self::KEY ) );
		Resolvena_Options::update( array( 'theme' => 'dark' ) );

		$this->assertSame( self::KEY, Resolvena_Options::get( 'key' ) );
		$this->assertSame( 'dark', Resolvena_Options::get( 'theme' ) );
	}

	public function test_connected_means_a_key() {
		$this->assertFalse( Resolvena_Options::is_connected() );
		Resolvena_Options::update( array( 'key' => self::KEY ) );
		$this->assertTrue( Resolvena_Options::is_connected() );
	}

	public function test_disconnect_forgets_the_workspace_but_not_the_look() {
		Resolvena_Options::update(
			array(
				'key'            => self::KEY,
				'secret'         => self::SECRET,
				'workspace_name' => 'Shop',
				'connected_at'   => '2026-09-12T00:00:00+00:00',
				'theme'          => 'dark',
				'identify'       => false,
			)
		);

		Resolvena_Options::disconnect();

		$this->assertSame( '', Resolvena_Options::key() );
		$this->assertSame( '', Resolvena_Options::secret() );
		$this->assertSame( '', Resolvena_Options::get( 'workspace_name' ) );
		$this->assertSame( '', Resolvena_Options::get( 'connected_at' ) );
		$this->assertSame( 'dark', Resolvena_Options::get( 'theme' ) );
		$this->assertFalse( Resolvena_Options::get( 'identify' ) );
	}

	public function test_origin_defaults_to_the_service_and_loses_its_slash() {
		$this->assertSame( 'https://resolvena.com', Resolvena_Options::origin() );
		Resolvena_Options::update( array( 'origin' => 'https://staging.example.com/' ) );
		$this->assertSame( 'https://staging.example.com', Resolvena_Options::origin() );
	}

	/**
	 * @dataProvider keys
	 */
	public function test_key_shape( $key, $valid ) {
		$this->assertSame( $valid, Resolvena_Options::valid_key( $key ) );
	}

	public function keys() {
		return array(
			'real'         => array( self::KEY, true ),
			'short'        => array( 'd24_pk_abc', false ),
			'wrong prefix' => array( 'pk_oPJYZVIIFNlTucNtha4LLFdh', false ),
			'spaces'       => array( 'd24_pk_oPJYZVIIF NlTucNtha4LLFdh', false ),
			'script'       => array( 'd24_pk_<script>alert(1)</script>', false ),
			'not a string' => array( array( self::KEY ), false ),
		);
	}

	/**
	 * @dataProvider origins
	 */
	public function test_origin_shape( $origin, $valid ) {
		$this->assertSame( $valid, Resolvena_Options::valid_origin( $origin ) );
	}

	public function origins() {
		return array(
			'service'        => array( 'https://resolvena.com', true ),
			'port'           => array( 'http://localhost:3000', true ),
			'trailing slash' => array( 'https://resolvena.com/', true ),
			'path'           => array( 'https://resolvena.com/app', false ),
			'query'          => array( 'https://resolvena.com/?x=1', false ),
			'credentials'    => array( 'https://user:pass@resolvena.com', false ),
			'javascript'     => array( 'javascript:alert(1)', false ),
			'bare host'      => array( 'resolvena.com', false ),
			'empty'          => array( '', false ),
		);
	}

	public function test_sanitize_stores_a_good_key_and_refuses_a_bad_one() {
		$clean = Resolvena_Options::sanitize( array( 'key' => ' ' . self::KEY . ' ' ) );
		$this->assertSame( self::KEY, $clean['key'] );

		Resolvena_Options::update( array( 'key' => self::KEY ) );
		$clean = Resolvena_Options::sanitize( array( 'key' => 'nope' ) );
		$this->assertSame( self::KEY, $clean['key'], 'a bad key leaves the stored one alone' );
		$this->assertNotEmpty( get_settings_errors( Resolvena_Options::OPTION ) );
	}

	public function test_sanitize_keeps_the_secret_when_the_field_is_blank() {
		Resolvena_Options::update( array( 'secret' => self::SECRET ) );

		$clean = Resolvena_Options::sanitize( array( 'secret' => '' ) );

		$this->assertSame( self::SECRET, $clean['secret'] );
	}

	public function test_sanitize_carries_over_what_the_form_does_not_have() {
		Resolvena_Options::update(
			array(
				'workspace_name' => 'Shop',
				'connected_at'   => '2026-09-12T00:00:00+00:00',
			)
		);

		$clean = Resolvena_Options::sanitize( array( 'locale' => 'fa' ) );

		$this->assertSame( 'fa', $clean['locale'] );
		$this->assertSame( 'Shop', $clean['workspace_name'] );
		$this->assertSame( '2026-09-12T00:00:00+00:00', $clean['connected_at'] );
	}

	public function test_sanitize_falls_back_for_choices_it_does_not_know() {
		$clean = Resolvena_Options::sanitize(
			array(
				'locale'    => 'de',
				'theme'     => 'sepia',
				'alignment' => 'middle',
			)
		);

		$this->assertSame( 'auto', $clean['locale'] );
		$this->assertSame( 'auto', $clean['theme'] );
		$this->assertSame( 'right', $clean['alignment'] );
	}

	public function test_sanitize_reads_the_checkbox_only_from_a_full_form() {
		$clean = Resolvena_Options::sanitize( array( 'locale' => 'en' ) );
		$this->assertTrue( $clean['identify'], 'no form marker: the checkbox is not judged' );

		$clean = Resolvena_Options::sanitize( array( '_form' => '1' ) );
		$this->assertFalse( $clean['identify'], 'a submitted form without the box is off' );

		$clean = Resolvena_Options::sanitize(
			array(
				'_form'    => '1',
				'identify' => '1',
			)
		);
		$this->assertTrue( $clean['identify'] );
	}

	public function test_sanitize_treats_the_default_origin_as_blank() {
		$clean = Resolvena_Options::sanitize( array( 'origin' => 'https://resolvena.com/' ) );
		$this->assertSame( '', $clean['origin'] );

		$clean = Resolvena_Options::sanitize( array( 'origin' => 'https://resolvena.com/app' ) );
		$this->assertSame( '', $clean['origin'] );
		$this->assertNotEmpty( get_settings_errors( Resolvena_Options::OPTION ) );
	}

	public function test_sanitize_accepts_connection_fields_only_from_an_internal_write() {
		Resolvena_Options::update(
			array(
				'workspace_name'     => 'Old shop',
				'connected_at'       => '2026-09-12T00:00:00+00:00',
				'store_connected_at' => '',
			)
		);

		$internal = Resolvena_Options::sanitize(
			array(
				'workspace_id'       => 'ws-1',
				'workspace_name'     => 'New shop',
				'connected_at'       => '2026-12-30T00:00:00+00:00',
				'store_connected_at' => '2026-12-30T01:00:00+00:00',
			)
		);
		$this->assertSame( 'ws-1', $internal['workspace_id'] );
		$this->assertSame( 'New shop', $internal['workspace_name'] );
		$this->assertSame( '2026-12-30T00:00:00+00:00', $internal['connected_at'] );
		$this->assertSame( '2026-12-30T01:00:00+00:00', $internal['store_connected_at'] );

		$form = Resolvena_Options::sanitize(
			array(
				'_form'              => '1',
				'workspace_name'     => 'Hacked',
				'store_connected_at' => '2026-12-30T02:00:00+00:00',
			)
		);
		$this->assertSame( 'Old shop', $form['workspace_name'], 'the settings form cannot rewrite connection metadata' );
		$this->assertSame( '', $form['store_connected_at'] );
	}

	public function test_registered_setting_does_not_drop_an_internal_store_timestamp() {
		$admin = new Resolvena_Admin();
		$admin->register();

		Resolvena_Options::update( array( 'store_connected_at' => '2026-12-30T01:00:00+00:00' ) );

		$this->assertSame( '2026-12-30T01:00:00+00:00', Resolvena_Options::get( 'store_connected_at' ) );
	}

	public function test_sanitize_unslashes_posted_choices() {
		$clean = Resolvena_Options::sanitize(
			array(
				'locale'    => 'fa',
				'theme'     => 'dark',
				'alignment' => 'left',
				'key'       => self::KEY,
			)
		);

		$this->assertSame( 'fa', $clean['locale'] );
		$this->assertSame( 'dark', $clean['theme'] );
		$this->assertSame( 'left', $clean['alignment'] );
		$this->assertSame( self::KEY, $clean['key'] );
	}
}
