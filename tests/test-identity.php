<?php
/**
 * Who the tag says is signed in, and the proof beside it.
 *
 * @package Resolvena
 */

class Test_Identity extends WP_UnitTestCase {

	const SECRET = 'd951a306786d19b30bd5b1c8aa6902183cbb38d0df87a670fd338b09cdc942ee';

	public function set_up() {
		parent::set_up();
		delete_option( Resolvena_Options::OPTION );
		Resolvena_Options::update( array( 'key' => 'd24_pk_oPJYZVIIFNlTucNtha4LLFdh' ) );
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Decode a JWT part the way a verifier would.
	 *
	 * @param string $part Base64url segment.
	 * @return array<string, mixed>
	 */
	private function decode_part( $part ) {
		$padded = strtr( $part, '-_', '+/' );
		$pad    = strlen( $padded ) % 4;
		if ( $pad ) {
			$padded .= str_repeat( '=', 4 - $pad );
		}
		$json = base64_decode( $padded ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- reading a JWT the plugin just issued.
		$this->assertNotFalse( $json );
		$data = json_decode( $json, true );
		$this->assertIsArray( $data );
		return $data;
	}

	/**
	 * Assert the compact token is HS256 and signed with the workspace secret.
	 *
	 * @param string $token Compact JWT.
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} Header and payload.
	 */
	private function assert_signed_jwt( $token ) {
		$parts = explode( '.', $token );
		$this->assertCount( 3, $parts );
		$this->assertLessThanOrEqual( Resolvena_Identity::MAX_TOKEN_CHARS, strlen( $token ) );

		$header  = $this->decode_part( $parts[0] );
		$payload = $this->decode_part( $parts[1] );
		$this->assertSame( 'HS256', $header['alg'] );
		$this->assertSame( 'JWT', $header['typ'] );

		$expected = hash_hmac( 'sha256', $parts[0] . '.' . $parts[1], self::SECRET, true );
		$given    = strtr( $parts[2], '-_', '+/' );
		$pad      = strlen( $given ) % 4;
		if ( $pad ) {
			$given .= str_repeat( '=', 4 - $pad );
		}
		$this->assertSame( $expected, base64_decode( $given ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- verifying the JWT signature.

		return array( $header, $payload );
	}

	public function test_sign_is_hmac_sha256_of_the_id() {
		$this->assertSame(
			hash_hmac( 'sha256', '42', self::SECRET ),
			Resolvena_Identity::sign( self::SECRET, 42 )
		);
		// The same computation resolvena's server makes, from its own test vector.
		$this->assertSame( 64, strlen( Resolvena_Identity::sign( self::SECRET, 'u_1024' ) ) );
	}

	public function test_issue_token_is_hs256_jwt_with_required_claims() {
		$now   = 1789172023;
		$token = Resolvena_Identity::issue_token(
			self::SECRET,
			array(
				'id'    => '42',
				'name'  => 'Sara',
				'email' => 'sara@example.com',
			),
			Resolvena_Identity::DEFAULT_TTL,
			$now
		);

		list( , $payload ) = $this->assert_signed_jwt( $token );
		$this->assertSame( '42', $payload['sub'] );
		$this->assertSame( $now, $payload['iat'] );
		$this->assertSame( $now + 3600, $payload['exp'] );
		$this->assertSame( 'Sara', $payload['name'] );
		$this->assertSame( 'sara@example.com', $payload['email'] );
	}

	public function test_issue_token_caps_ttl_at_one_day_and_defaults_when_asked_for_zero() {
		$now = 1789172023;

		$token             = Resolvena_Identity::issue_token( self::SECRET, array( 'id' => 7 ), 999999, $now );
		list( , $payload ) = $this->assert_signed_jwt( $token );
		$this->assertSame( $now + 86400, $payload['exp'] );

		$token             = Resolvena_Identity::issue_token( self::SECRET, array( 'sub' => '7' ), 0, $now );
		list( , $payload ) = $this->assert_signed_jwt( $token );
		$this->assertSame( $now + 3600, $payload['exp'] );
	}

	public function test_issue_token_carries_phone_plan_and_scalar_attributes() {
		$token = Resolvena_Identity::issue_token(
			self::SECRET,
			array(
				'id'         => '42',
				'phone'      => '+15551212',
				'plan'       => 'gold',
				'attributes' => array(
					'seats'  => 4,
					'vip'    => true,
					'note'   => "hello\x00world",
					'nested' => array( 'no' => 'objects' ),
					''       => 'empty-key',
					'skip'   => null,
				),
			),
			3600,
			1789172023
		);

		list( , $payload ) = $this->assert_signed_jwt( $token );
		$this->assertSame( '+15551212', $payload['phone'] );
		$this->assertSame( 'gold', $payload['plan'] );
		$this->assertSame( 4, $payload['attributes']['seats'] );
		$this->assertTrue( $payload['attributes']['vip'] );
		$this->assertSame( 'helloworld', $payload['attributes']['note'] );
		$this->assertArrayNotHasKey( 'nested', $payload['attributes'] );
		$this->assertArrayNotHasKey( 'skip', $payload['attributes'] );
	}

	public function test_issue_token_refuses_a_bool_or_empty_subject() {
		$this->assertSame( '', Resolvena_Identity::issue_token( self::SECRET, array( 'id' => true ) ) );
		$this->assertSame( '', Resolvena_Identity::issue_token( self::SECRET, array( 'id' => '' ) ) );
		$this->assertSame( '', Resolvena_Identity::issue_token( '', array( 'id' => '42' ) ) );
	}

	public function test_a_visitor_is_nobody() {
		$this->assertNull( Resolvena_Identity::current() );
	}

	public function test_a_signed_in_user_with_a_secret_is_proven() {
		Resolvena_Options::update( array( 'secret' => self::SECRET ) );
		$id = self::factory()->user->create(
			array(
				'user_email'   => 'sara@example.com',
				'display_name' => 'Sara',
			)
		);
		wp_set_current_user( $id );

		$user = Resolvena_Identity::current();

		$this->assertSame( (string) $id, $user['id'] );
		$this->assertSame( 'sara@example.com', $user['email'] );
		$this->assertSame( 'Sara', $user['name'] );
		$this->assertSame( Resolvena_Identity::sign( self::SECRET, $id ), $user['hash'] );
	}

	public function test_without_a_secret_the_user_is_a_claim() {
		$id = self::factory()->user->create();
		wp_set_current_user( $id );

		$user = Resolvena_Identity::current();

		$this->assertSame( (string) $id, $user['id'] );
		$this->assertArrayNotHasKey( 'hash', $user );
	}

	public function test_the_switch_turns_it_off() {
		Resolvena_Options::update( array( 'identify' => false ) );
		wp_set_current_user( self::factory()->user->create() );

		$this->assertNull( Resolvena_Identity::current() );
	}

	public function test_the_filter_can_veto_or_rewrite_and_the_id_is_signed_afterwards() {
		Resolvena_Options::update( array( 'secret' => self::SECRET ) );
		wp_set_current_user( self::factory()->user->create() );

		add_filter( 'resolvena_user', '__return_null' );
		$this->assertNull( Resolvena_Identity::current() );
		remove_filter( 'resolvena_user', '__return_null' );

		$rewrite = static function ( $data ) {
			$data['id']         = 'crm_' . $data['id'];
			$data['plan']       = 'gold';
			$data['phone']      = '+15550000';
			$data['attributes'] = array(
				'region' => 'eu',
				'nested' => array( 'drop' => true ),
			);
			$data['junk']       = 'ignored';
			return $data;
		};
		add_filter( 'resolvena_user', $rewrite );
		$user = Resolvena_Identity::current();
		remove_filter( 'resolvena_user', $rewrite );

		$this->assertStringStartsWith( 'crm_', $user['id'] );
		$this->assertSame( 'gold', $user['plan'] );
		$this->assertSame( '+15550000', $user['phone'] );
		$this->assertSame( array( 'region' => 'eu' ), $user['attributes'] );
		$this->assertArrayNotHasKey( 'junk', $user );
		$this->assertSame( Resolvena_Identity::sign( self::SECRET, $user['id'] ), $user['hash'] );

		$token             = Resolvena_Identity::issue_token( self::SECRET, $user, 3600, 1789172023 );
		list( , $payload ) = $this->assert_signed_jwt( $token );
		$this->assertSame( $user['id'], $payload['sub'] );
		$this->assertSame( '+15550000', $payload['phone'] );
		$this->assertSame( 'eu', $payload['attributes']['region'] );
	}
}
