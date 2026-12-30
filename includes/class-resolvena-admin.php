<?php
/**
 * The settings screen.
 *
 * @package Resolvena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings → Resolvena.
 *
 * One screen, and the first thing on it is the only thing most sites need:
 * a button that connects the site to a workspace. Everything else — the
 * messenger's language and colours, the WooCommerce store, the addresses
 * for people who run their own Resolvena — sits under it.
 */
final class Resolvena_Admin {

	/** The screen's slug, and the settings group. */
	const PAGE = 'resolvena';

	/** Capability for everything here. */
	const CAP = 'manage_options';

	/** User meta remembering a dismissed "not connected yet" notice. */
	const DISMISSED_META = 'resolvena_dismissed_connect_notice';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_init', array( $this, 'store_returned' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'connect_notice' ) );
		add_action( 'admin_post_resolvena_connect', array( $this, 'connect' ) );
		add_action( 'admin_post_resolvena_connect_store', array( $this, 'connect_store' ) );
		add_action( 'admin_post_resolvena_disconnect', array( $this, 'disconnect' ) );
		add_action( 'admin_post_resolvena_dismiss_notice', array( $this, 'dismiss_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( RESOLVENA_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * The screen's address.
	 *
	 * @param array<string, string> $args Query arguments to add.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Settings → Resolvena.
	 *
	 * @return void
	 */
	public function menu() {
		add_options_page(
			__( 'Resolvena', 'resolvena' ),
			__( 'Resolvena', 'resolvena' ),
			self::CAP,
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * The option, through the Settings API, so options.php does the saving.
	 *
	 * @return void
	 */
	public function register() {
		register_setting(
			self::PAGE,
			Resolvena_Options::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Resolvena_Options', 'sanitize' ),
				'show_in_rest'      => false,
				'capability'        => self::CAP,
			)
		);
	}

	/**
	 * Styles for the screen only.
	 *
	 * @param string $hook The current admin page.
	 *
	 * @return void
	 */
	public function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'resolvena-admin', RESOLVENA_URL . 'admin/resolvena-admin.css', array(), RESOLVENA_VERSION );
	}

	/**
	 * "Settings" beside the plugin on the plugins list.
	 *
	 * @param string[] $links The plugin's action links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$label = Resolvena_Options::is_connected() ? __( 'Settings', 'resolvena' ) : __( 'Connect', 'resolvena' );
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html( $label ) . '</a>' );
		return $links;
	}

	/**
	 * Until the site is connected, say so where the admin will look:
	 * the dashboard and the plugins list. Dismissable, per person.
	 *
	 * @return void
	 */
	public function connect_notice() {
		if ( Resolvena_Options::is_connected() || ! current_user_can( self::CAP ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=resolvena_dismiss_notice' ), 'resolvena_dismiss_notice' );
		?>
		<div class="notice notice-info resolvena-notice">
			<p>
				<strong><?php esc_html_e( 'Resolvena is installed but not connected yet.', 'resolvena' ); ?></strong>
				<?php esc_html_e( 'The messenger appears on your site once it knows which workspace answers.', 'resolvena' ); ?>
				<a class="button button-primary" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Connect to resolvena', 'resolvena' ); ?></a>
				<a class="resolvena-notice-dismiss" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Not now', 'resolvena' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * The admin pressed "Connect": make the state now, then go.
	 *
	 * @return void
	 */
	public function connect() {
		$this->guard( 'resolvena_connect' );
		$this->redirect_away( Resolvena_Connect::start_url( self::url() ) );
	}

	/**
	 * The admin pressed "Connect the store": WooCommerce's screen, now.
	 *
	 * @return void
	 */
	public function connect_store() {
		$this->guard( 'resolvena_connect_store' );
		if ( ! Resolvena_WooCommerce::can_connect_store() ) {
			wp_safe_redirect( self::url( array( 'resolvena' => 'store-needs-connection' ) ) );
			$this->stop();
		}
		// wp_nonce_url() runs esc_html(), which turns & into &amp;. That is
		// right in an href, and wrong in the return_url WooCommerce is given:
		// the browser would come back with amp;_wpnonce and the nonce check
		// would fail. Build the query with add_query_arg instead.
		$return = add_query_arg(
			'_wpnonce',
			wp_create_nonce( 'resolvena_store_returned' ),
			self::url( array( 'resolvena' => 'store' ) )
		);
		wp_safe_redirect( Resolvena_WooCommerce::authorize_url( $return ) );
		$this->stop();
	}

	/**
	 * Forget the workspace.
	 *
	 * @return void
	 */
	public function disconnect() {
		$this->guard( 'resolvena_disconnect' );
		Resolvena_Options::disconnect();
		wp_safe_redirect( self::url( array( 'resolvena' => 'disconnected' ) ) );
		$this->stop();
	}

	/**
	 * Hide the "not connected yet" notice for this person.
	 *
	 * @return void
	 */
	public function dismiss_notice() {
		$this->guard( 'resolvena_dismiss_notice' );
		update_user_meta( get_current_user_id(), self::DISMISSED_META, 1 );
		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer : admin_url() );
		$this->stop();
	}

	/**
	 * WooCommerce sent the browser back from its authorization screen.
	 *
	 * `success=1` means it made the keys and posted them to Resolvena. That is
	 * all this side learns, and all it records; the keys themselves never
	 * pass through here.
	 *
	 * @return void
	 */
	public function store_returned() {
		$page = $this->query_key( 'page' );
		$flag = $this->query_key( 'resolvena' );
		if ( self::PAGE !== $page || 'store' !== $flag ) {
			return;
		}
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$nonce = $this->query_text( '_wpnonce' );
		if ( ! wp_verify_nonce( $nonce, 'resolvena_store_returned' ) ) {
			return;
		}
		$success = $this->query_text( 'success' );
		$error   = $this->query_text( 'error' );
		if ( '1' === $success ) {
			Resolvena_Options::update( array( 'store_connected_at' => gmdate( 'c' ) ) );
			wp_safe_redirect( self::url( array( 'resolvena' => 'store-connected' ) ) );
			$this->stop();
		}
		wp_safe_redirect(
			self::url(
				array(
					'resolvena' => 'store-failed',
					'reason'    => rawurlencode( mb_substr( $error, 0, 200 ) ),
				)
			)
		);
		$this->stop();
	}

	/**
	 * Capability and nonce, or nothing.
	 *
	 * @param string $action The nonce action.
	 *
	 * @return void
	 */
	private function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'resolvena' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Leave for resolvena's site.
	 *
	 * `wp_safe_redirect` refuses hosts it does not know, which is right
	 * everywhere else on this screen; here the destination is the service
	 * the plugin exists for, so it is allowed by name.
	 *
	 * @param string $url The destination.
	 *
	 * @return void
	 */
	private function redirect_away( $url ) {
		$host = wp_parse_url( Resolvena_Options::origin(), PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);
		wp_safe_redirect( $url );
		$this->stop();
	}

	/**
	 * End the request after a redirect. Tests define DIR_TESTDATA, so they
	 * can assert what the handler did without the process exiting.
	 *
	 * @return void
	 */
	private function stop() {
		if ( defined( 'DIR_TESTDATA' ) ) {
			return;
		}
		exit;
	}

	/**
	 * A query-string key, unslashed and sanitized.
	 *
	 * @param string $name Parameter name.
	 * @return string Empty when the parameter is absent or not a string.
	 */
	private function query_key( $name ) {
		if ( ! isset( $_GET[ $name ] ) || ! is_string( $_GET[ $name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- callers check the nonce when the read changes state.
			return '';
		}
		return sanitize_key( wp_unslash( $_GET[ $name ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on this line; nonce is the caller's job.
	}

	/**
	 * A query-string value, unslashed and sanitized as text.
	 *
	 * @param string $name Parameter name.
	 * @return string Empty when the parameter is absent or not a string.
	 */
	private function query_text( $name ) {
		if ( ! isset( $_GET[ $name ] ) || ! is_string( $_GET[ $name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- callers check the nonce when the read changes state.
			return '';
		}
		return sanitize_text_field( wp_unslash( $_GET[ $name ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on this line; nonce is the caller's job.
	}

	/**
	 * The screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$connected = Resolvena_Options::is_connected();
		$settings  = Resolvena_Options::all();
		?>
		<div class="wrap resolvena-wrap">
			<h1 class="resolvena-title">
				<img class="resolvena-mark" src="<?php echo esc_url( RESOLVENA_URL . 'admin/resolvena-mark.svg' ); ?>" alt="" width="28" height="28">
				<?php esc_html_e( 'Resolvena', 'resolvena' ); ?>
			</h1>

			<?php settings_errors( Resolvena_Options::OPTION ); ?>
			<?php $this->flash(); ?>

			<?php if ( $connected ) : ?>
				<?php $this->connected_card( $settings ); ?>
			<?php else : ?>
				<?php $this->connect_card(); ?>
			<?php endif; ?>

			<form method="post" action="options.php" class="resolvena-form">
				<?php settings_fields( self::PAGE ); ?>
				<input type="hidden" name="<?php echo esc_attr( Resolvena_Options::OPTION ); ?>[_form]" value="1">

				<h2><?php esc_html_e( 'Messenger', 'resolvena' ); ?></h2>
				<p class="description"><?php esc_html_e( 'How the messenger looks on your site. Everything about what it says — the agent, its knowledge, your team — is set in your Resolvena workspace.', 'resolvena' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					$this->radio_row(
						'locale',
						__( 'Language', 'resolvena' ),
						array(
							'auto' => __( 'Same as the site', 'resolvena' ),
							'fa'   => __( 'Persian', 'resolvena' ),
							'en'   => __( 'English', 'resolvena' ),
						),
						$settings['locale']
					);
					$this->radio_row(
						'theme',
						__( 'Colours', 'resolvena' ),
						array(
							'auto'  => __( 'Match the page', 'resolvena' ),
							'light' => __( 'Light', 'resolvena' ),
							'dark'  => __( 'Dark', 'resolvena' ),
						),
						$settings['theme']
					);
					$this->radio_row(
						'alignment',
						__( 'Corner', 'resolvena' ),
						array(
							'right' => __( 'Bottom right', 'resolvena' ),
							'left'  => __( 'Bottom left', 'resolvena' ),
						),
						$settings['alignment']
					);
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Signed-in customers', 'resolvena' ); ?></th>
						<td>
							<label for="resolvena-identify">
								<input type="checkbox" id="resolvena-identify" name="<?php echo esc_attr( Resolvena_Options::OPTION ); ?>[identify]" value="1" <?php checked( ! empty( $settings['identify'] ) ); ?>>
								<?php esc_html_e( 'Tell the messenger who is signed in', 'resolvena' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'The agent greets a signed-in customer by name and, with WooCommerce connected, can find their orders without asking who they are. This server signs a short-lived JWT (HS256) with the identity secret, which stays in WordPress and never reaches the browser, so nobody can pretend to be somebody else.', 'resolvena' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php if ( Resolvena_WooCommerce::is_active() ) : ?>
					<?php $this->store_section( $settings ); ?>
				<?php endif; ?>

				<details class="resolvena-advanced" <?php echo ( ! $connected || '' !== $settings['origin'] ) ? 'open' : ''; ?>>
					<summary><?php esc_html_e( 'Advanced', 'resolvena' ); ?></summary>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="resolvena-key"><?php esc_html_e( 'Workspace key', 'resolvena' ); ?></label></th>
							<td>
								<?php if ( Resolvena_Options::key_is_pinned() ) : ?>
									<code><?php echo esc_html( Resolvena_Options::key() ); ?></code>
									<p class="description"><?php esc_html_e( 'Set by RESOLVENA_KEY in wp-config.php.', 'resolvena' ); ?></p>
								<?php else : ?>
									<input type="text" id="resolvena-key" class="regular-text code" dir="ltr" name="<?php echo esc_attr( Resolvena_Options::OPTION ); ?>[key]" value="<?php echo esc_attr( $settings['key'] ); ?>" placeholder="d24_pk_…" autocomplete="off" spellcheck="false">
									<p class="description"><?php esc_html_e( 'The Connect button fills this in. To do it by hand, copy it from Settings → Install in your workspace.', 'resolvena' ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="resolvena-secret"><?php esc_html_e( 'Identity secret', 'resolvena' ); ?></label></th>
							<td>
								<?php if ( defined( 'RESOLVENA_IDENTITY_SECRET' ) && RESOLVENA_IDENTITY_SECRET ) : ?>
									<p class="description"><?php esc_html_e( 'Set by RESOLVENA_IDENTITY_SECRET in wp-config.php.', 'resolvena' ); ?></p>
								<?php else : ?>
									<input type="password" id="resolvena-secret" class="regular-text code" dir="ltr" name="<?php echo esc_attr( Resolvena_Options::OPTION ); ?>[secret]" value="" placeholder="<?php echo '' !== $settings['secret'] ? esc_attr__( '•••••••• (set — leave blank to keep)', 'resolvena' ) : ''; ?>" autocomplete="new-password" spellcheck="false">
									<p class="description"><?php esc_html_e( 'Signs a short-lived JWT (HS256) for each signed-in customer, on this server. The secret stays in WordPress and is never printed on the page. Made on the Install page of your workspace and shown once; the Connect button brings it over on its own.', 'resolvena' ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="resolvena-origin"><?php esc_html_e( 'Service address', 'resolvena' ); ?></label></th>
							<td>
								<?php if ( Resolvena_Options::origin_is_pinned() ) : ?>
									<code><?php echo esc_html( Resolvena_Options::origin() ); ?></code>
									<p class="description"><?php esc_html_e( 'Set by RESOLVENA_ORIGIN in wp-config.php.', 'resolvena' ); ?></p>
								<?php else : ?>
									<input type="url" id="resolvena-origin" class="regular-text code" dir="ltr" name="<?php echo esc_attr( Resolvena_Options::OPTION ); ?>[origin]" value="<?php echo esc_attr( $settings['origin'] ); ?>" placeholder="<?php echo esc_attr( Resolvena_Options::DEFAULT_ORIGIN ); ?>">
									<p class="description"><?php esc_html_e( 'Only for a self-hosted Resolvena. Leave blank for the service.', 'resolvena' ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					</table>
				</details>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * The card a site sees before it is connected.
	 *
	 * @return void
	 */
	private function connect_card() {
		$connect = wp_nonce_url( admin_url( 'admin-post.php?action=resolvena_connect' ), 'resolvena_connect' );
		?>
		<div class="resolvena-card resolvena-card--connect">
			<h2><?php esc_html_e( 'Put the messenger on your site', 'resolvena' ); ?></h2>
			<p><?php esc_html_e( 'One button. You sign in to Resolvena, choose the workspace that answers for this site, and come back connected — the key and the identity secret arrive on their own, nothing to copy.', 'resolvena' ); ?></p>
			<p class="resolvena-actions">
				<a class="button button-primary button-hero" href="<?php echo esc_url( $connect ); ?>"><?php esc_html_e( 'Connect to resolvena', 'resolvena' ); ?></a>
			</p>
			<p class="description">
				<?php
				printf(
					/* translators: %s: link to Resolvena sign-up */
					esc_html__( 'No workspace yet? %s — it takes a minute, and the messenger works from the first message.', 'resolvena' ),
					'<a href="' . esc_url( Resolvena_Options::origin() . '/signup' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Create one', 'resolvena' ) . '</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * The card a connected site sees.
	 *
	 * @param array<string, mixed> $settings Every setting.
	 *
	 * @return void
	 */
	private function connected_card( array $settings ) {
		$reconnect  = wp_nonce_url( admin_url( 'admin-post.php?action=resolvena_connect' ), 'resolvena_connect' );
		$disconnect = wp_nonce_url( admin_url( 'admin-post.php?action=resolvena_disconnect' ), 'resolvena_disconnect' );
		$name       = '' !== $settings['workspace_name'] ? $settings['workspace_name'] : Resolvena_Options::key();
		$since      = '' !== $settings['connected_at'] ? $this->date( $settings['connected_at'] ) : '';
		$proven     = '' !== Resolvena_Options::secret();
		?>
		<div class="resolvena-card resolvena-card--connected">
			<div class="resolvena-card-body">
				<h2>
					<span class="resolvena-dot resolvena-dot--on" aria-hidden="true"></span>
					<?php esc_html_e( 'Connected', 'resolvena' ); ?>
				</h2>
				<p>
					<?php
					if ( '' !== $since ) {
						printf(
							/* translators: 1: workspace name, 2: date */
							esc_html__( 'This site talks to the workspace %1$s, since %2$s. The messenger is on every public page.', 'resolvena' ),
							'<strong>' . esc_html( $name ) . '</strong>',
							esc_html( $since )
						);
					} else {
						printf(
							/* translators: %s: workspace name or key */
							esc_html__( 'This site talks to the workspace %s. The messenger is on every public page.', 'resolvena' ),
							'<strong>' . esc_html( $name ) . '</strong>'
						);
					}
					?>
				</p>
				<ul class="resolvena-facts">
					<li>
						<?php if ( $proven ) : ?>
							<span class="resolvena-dot resolvena-dot--on" aria-hidden="true"></span>
							<?php esc_html_e( 'Signed-in customers are introduced with a server-signed JWT.', 'resolvena' ); ?>
						<?php else : ?>
							<span class="resolvena-dot resolvena-dot--off" aria-hidden="true"></span>
							<?php esc_html_e( 'No identity secret: signed-in customers are introduced as a claim, and the agent will not look their orders up. Reconnect to fix this.', 'resolvena' ); ?>
						<?php endif; ?>
					</li>
					<?php if ( Resolvena_WooCommerce::is_active() ) : ?>
						<li>
							<?php if ( '' !== $settings['store_connected_at'] ) : ?>
								<span class="resolvena-dot resolvena-dot--on" aria-hidden="true"></span>
								<?php
								printf(
									/* translators: %s: date */
									esc_html__( 'Store connected on %s: the agent can find a customer\'s order.', 'resolvena' ),
									esc_html( $this->date( $settings['store_connected_at'] ) )
								);
								?>
							<?php else : ?>
								<span class="resolvena-dot resolvena-dot--off" aria-hidden="true"></span>
								<?php esc_html_e( 'Store not connected yet: the agent cannot see orders. See WooCommerce below.', 'resolvena' ); ?>
							<?php endif; ?>
						</li>
					<?php endif; ?>
				</ul>
			</div>
			<p class="resolvena-actions">
				<a class="button" href="<?php echo esc_url( Resolvena_Options::origin() . '/app' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open resolvena', 'resolvena' ); ?></a>
				<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See it on the site', 'resolvena' ); ?></a>
				<?php if ( ! Resolvena_Options::key_is_pinned() ) : ?>
					<a class="button" href="<?php echo esc_url( $reconnect ); ?>"><?php esc_html_e( 'Connect a different workspace', 'resolvena' ); ?></a>
					<a class="resolvena-link-danger" href="<?php echo esc_url( $disconnect ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Disconnect? The messenger disappears from the site until you connect again.', 'resolvena' ) ); ?>');"><?php esc_html_e( 'Disconnect', 'resolvena' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * The WooCommerce part of the form.
	 *
	 * @param array<string, mixed> $settings Every setting.
	 *
	 * @return void
	 */
	private function store_section( array $settings ) {
		$connect_store = wp_nonce_url( admin_url( 'admin-post.php?action=resolvena_connect_store' ), 'resolvena_connect_store' );
		$can           = Resolvena_WooCommerce::can_connect_store();
		$done          = '' !== $settings['store_connected_at'];
		?>
		<h2><?php esc_html_e( 'WooCommerce', 'resolvena' ); ?></h2>
		<p class="description"><?php esc_html_e( 'With the store connected, the agent looks up the order a customer asks about, checks what is in stock, and — only when a teammate approves — changes an order\'s status. WooCommerce makes the keys itself on its own screen; nothing is copied by hand.', 'resolvena' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Orders', 'resolvena' ); ?></th>
				<td>
					<?php if ( $done ) : ?>
						<p>
							<span class="resolvena-dot resolvena-dot--on" aria-hidden="true"></span>
							<?php
							printf(
								/* translators: %s: date */
								esc_html__( 'Connected on %s.', 'resolvena' ),
								esc_html( $this->date( $settings['store_connected_at'] ) )
							);
							?>
						</p>
						<p><a class="button" href="<?php echo esc_url( $connect_store ); ?>"><?php esc_html_e( 'Connect the store again', 'resolvena' ); ?></a></p>
						<p class="description"><?php esc_html_e( 'The keys live in WooCommerce → Settings → Advanced → REST API, named Resolvena. Revoke them there to cut the store off.', 'resolvena' ); ?></p>
					<?php elseif ( $can ) : ?>
						<p><a class="button button-primary" href="<?php echo esc_url( $connect_store ); ?>"><?php esc_html_e( 'Connect the store', 'resolvena' ); ?></a></p>
						<p class="description"><?php esc_html_e( 'WooCommerce will ask you to approve read and write access for Resolvena, then bring you back here.', 'resolvena' ); ?></p>
					<?php else : ?>
						<p><span class="button button-primary disabled" aria-disabled="true"><?php esc_html_e( 'Connect the store', 'resolvena' ); ?></span></p>
						<p class="description"><?php esc_html_e( 'Connect the site to a workspace with the button at the top first; the store connection is signed with what that brings over.', 'resolvena' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * One row of radio buttons.
	 *
	 * @param string                $name    Setting name.
	 * @param string                $label   Row label.
	 * @param array<string, string> $choices Value to label.
	 * @param string                $current The stored value.
	 *
	 * @return void
	 */
	private function radio_row( $name, $label, array $choices, $current ) {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<fieldset>
					<legend class="screen-reader-text"><span><?php echo esc_html( $label ); ?></span></legend>
					<?php foreach ( $choices as $value => $text ) : ?>
						<label class="resolvena-radio">
							<input type="radio" name="<?php echo esc_attr( Resolvena_Options::OPTION . '[' . $name . ']' ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current, $value ); ?>>
							<?php echo esc_html( $text ); ?>
						</label>
					<?php endforeach; ?>
				</fieldset>
			</td>
		</tr>
		<?php
	}

	/**
	 * The notice for what just happened, from the query string.
	 *
	 * @return void
	 */
	private function flash() {
		// Display only: which notice to show. Nothing is written.
		$what   = $this->query_key( 'resolvena' );
		$reason = $this->query_text( 'reason' );
		if ( '' === $what ) {
			return;
		}

		$messages = array(
			'connected'              => array( 'success', __( 'Connected. The messenger is on your site now — open a page and look in the corner.', 'resolvena' ) ),
			'disconnected'           => array( 'info', __( 'Disconnected. The messenger is off the site until you connect again.', 'resolvena' ) ),
			'store-connected'        => array( 'success', __( 'Store connected. The agent can now find a customer\'s order.', 'resolvena' ) ),
			'store-failed'           => array( 'error', __( 'WooCommerce did not connect the store.', 'resolvena' ) ),
			'store-needs-connection' => array( 'error', __( 'Connect the site to a workspace first, then the store.', 'resolvena' ) ),
			'error'                  => array( 'error', __( 'Resolvena could not connect this site.', 'resolvena' ) ),
		);
		if ( ! isset( $messages[ $what ] ) ) {
			return;
		}
		list( $kind, $text ) = $messages[ $what ];
		if ( '' !== $reason ) {
			$text .= ' ' . $reason;
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $kind ),
			esc_html( $text )
		);
	}

	/**
	 * A stored ISO timestamp as the site would write a date.
	 *
	 * @param string $iso The timestamp.
	 * @return string
	 */
	private function date( $iso ) {
		$time = strtotime( (string) $iso );
		if ( false === $time ) {
			return (string) $iso;
		}
		return wp_date( get_option( 'date_format' ), $time );
	}
}
