<?php
/**
 * Settings page, API key handling, the test tool and admin notices.
 *
 * @package BounceLayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens. Every action checks the manage_options capability and a nonce.
 */
class BounceLayer_Admin {

	const PAGE = 'bouncelayer';

	/**
	 * Registers admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_post_bouncelayer_save_key', array( __CLASS__, 'save_key' ) );
		add_action( 'admin_post_bouncelayer_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_bouncelayer_test', array( __CLASS__, 'test_email' ) );
		add_action( 'admin_post_bouncelayer_dismiss', array( __CLASS__, 'dismiss' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BOUNCELAYER_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Adds Settings > BounceLayer.
	 */
	public static function menu() {
		add_options_page(
			__( 'BounceLayer Email Verification', 'bouncelayer-email-verification' ),
			__( 'BounceLayer', 'bouncelayer-email-verification' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'bouncelayer-email-verification' ) . '</a>' );
		return $links;
	}

	/**
	 * URL of the settings page.
	 *
	 * @return string
	 */
	private static function url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * Loads the stylesheet on the settings page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE === $hook ) {
			wp_enqueue_style( 'bouncelayer-admin', BOUNCELAYER_URL . 'assets/admin.css', array(), BOUNCELAYER_VERSION );
		}
	}

	/**
	 * Registers the settings with the Settings API.
	 */
	public static function register_setting() {
		register_setting(
			'bouncelayer',
			BounceLayer_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => BounceLayer_Settings::defaults(),
			)
		);
	}

	/**
	 * Cleans the posted settings.
	 *
	 * @param mixed $input Posted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = BounceLayer_Settings::defaults();
		$clean    = array();

		foreach ( array( 'forms', 'block' ) as $group ) {
			$clean[ $group ] = array();
			foreach ( array_keys( $defaults[ $group ] ) as $id ) {
				$clean[ $group ][ $id ] = empty( $input[ $group ][ $id ] ) ? 0 : 1;
			}
		}

		foreach ( array( 'allowlist', 'blocklist' ) as $list ) {
			$lines = isset( $input[ $list ] ) ? preg_split( '/[\r\n,]+/', (string) $input[ $list ] ) : array();
			$keep  = array();
			foreach ( $lines as $line ) {
				$line = strtolower( trim( sanitize_text_field( $line ) ) );
				if ( '' !== $line && preg_match( '/^[a-z0-9._%+\-@]+$/', $line ) ) {
					$keep[] = $line;
				}
			}
			$clean[ $list ] = implode( "\n", array_unique( $keep ) );
		}

		$clean['messages'] = array();
		foreach ( array_keys( BounceLayer_Settings::default_messages() ) as $reason ) {
			if ( ! empty( $input['messages'][ $reason ] ) ) {
				$clean['messages'][ $reason ] = sanitize_text_field( $input['messages'][ $reason ] );
			}
		}

		$clean['timeout']    = isset( $input['timeout'] ) ? max( 1, min( 10, absint( $input['timeout'] ) ) ) : $defaults['timeout'];
		$clean['ip_limit']   = isset( $input['ip_limit'] ) ? min( 1000, absint( $input['ip_limit'] ) ) : $defaults['ip_limit'];
		$clean['skip_admin'] = empty( $input['skip_admin'] ) ? 0 : 1;

		return $clean;
	}

	/**
	 * Stops a request that lacks the capability or a valid nonce.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'bouncelayer-email-verification' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Reads one posted text field after the nonce has been checked.
	 *
	 * @param string $action Nonce action.
	 * @param string $field  Field name.
	 * @return string
	 */
	private static function posted( $action, $field ) {
		self::guard( $action );
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), $action ) ) {
			wp_die( esc_html__( 'This link has expired. Please go back and try again.', 'bouncelayer-email-verification' ), '', array( 'response' => 403 ) );
		}
		return isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
	}

	/**
	 * Stores a one-time message for the current user and returns to the settings page.
	 *
	 * @param array $flash Message data.
	 */
	private static function back( $flash ) {
		set_transient( 'bouncelayer_flash_' . get_current_user_id(), $flash, 120 );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Saves an API key after checking it works.
	 */
	public static function save_key() {
		$key = self::posted( 'bouncelayer_save_key', 'bouncelayer_api_key' );
		$key = preg_replace( '/[^A-Za-z0-9_\-]/', '', $key );

		if ( '' === $key ) {
			self::back(
				array(
					'type' => 'error',
					'text' => __( 'Paste an API key first.', 'bouncelayer-email-verification' ),
				)
			);
		}

		$response = BounceLayer_API::credits( $key );
		if ( 200 !== $response['code'] ) {
			$text = ( 401 === $response['code'] || 403 === $response['code'] )
				? __( 'That key does not work. Copy it again from API keys in your BounceLayer dashboard.', 'bouncelayer-email-verification' )
				: __( 'Could not reach BounceLayer to check the key. Please try again in a minute.', 'bouncelayer-email-verification' );
			self::back(
				array(
					'type' => 'error',
					'text' => $text,
				)
			);
		}

		BounceLayer_Settings::set_api_key( $key );
		delete_option( BounceLayer_Settings::NOTICE );
		delete_transient( 'bouncelayer_balance' );
		self::back(
			array(
				'type' => 'success',
				'text' => __( 'Connected. Your forms are now protected.', 'bouncelayer-email-verification' ),
			)
		);
	}

	/**
	 * Removes the API key.
	 */
	public static function disconnect() {
		self::guard( 'bouncelayer_disconnect' );
		BounceLayer_Settings::set_api_key( '' );
		delete_option( BounceLayer_Settings::NOTICE );
		delete_transient( 'bouncelayer_balance' );
		self::back(
			array(
				'type' => 'success',
				'text' => __( 'Disconnected. Forms are no longer checked.', 'bouncelayer-email-verification' ),
			)
		);
	}

	/**
	 * Checks one address from the settings page.
	 */
	public static function test_email() {
		$email = self::posted( 'bouncelayer_test', 'bouncelayer_test_email' );
		$d     = BounceLayer_Checker::check( $email, 'admin_test', true );
		delete_transient( 'bouncelayer_balance' );
		self::back(
			array(
				'type'     => 'test',
				'email'    => $email,
				'decision' => $d,
			)
		);
	}

	/**
	 * Dismisses the credits or key notice.
	 */
	public static function dismiss() {
		self::guard( 'bouncelayer_dismiss' );
		delete_option( BounceLayer_Settings::NOTICE );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Credit balance, cached for five minutes. Null when unknown.
	 *
	 * @return int|null
	 */
	private static function balance() {
		if ( '' === BounceLayer_Settings::api_key() ) {
			return null;
		}
		$cached = get_transient( 'bouncelayer_balance' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$response = BounceLayer_API::credits();
		if ( 200 !== $response['code'] || ! isset( $response['data']['balance'] ) ) {
			return null;
		}
		set_transient( 'bouncelayer_balance', (int) $response['data']['balance'], 5 * MINUTE_IN_SECONDS );
		return (int) $response['data']['balance'];
	}

	/**
	 * The admin notices: after activation, out of credits, key stopped working.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen  = get_current_screen();
		$on_page = $screen && 'settings_page_' . self::PAGE === $screen->id;

		if ( ! $on_page && get_transient( BounceLayer_Settings::ACTIVATE ) && '' === BounceLayer_Settings::api_key() ) {
			delete_transient( BounceLayer_Settings::ACTIVATE );
			printf(
				'<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'BounceLayer is installed. Add your API key to start checking email addresses in your forms.', 'bouncelayer-email-verification' ),
				esc_url( self::url() ),
				esc_html__( 'Connect', 'bouncelayer-email-verification' )
			);
		}

		$code = get_option( BounceLayer_Settings::NOTICE );
		if ( ! $code ) {
			return;
		}
		if ( 'no_credits' === $code ) {
			$text = __( 'BounceLayer: your account is out of credits, so form addresses are not being checked. Forms still work.', 'bouncelayer-email-verification' );
			$link = 'https://bouncelayer.com/pricing';
			$cta  = __( 'Buy credits', 'bouncelayer-email-verification' );
		} else {
			$text = __( 'BounceLayer: the API key stopped working, so form addresses are not being checked. Forms still work.', 'bouncelayer-email-verification' );
			$link = self::url();
			$cta  = __( 'Reconnect', 'bouncelayer-email-verification' );
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=bouncelayer_dismiss' ), 'bouncelayer_dismiss' );
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a> · <a href="%s">%s</a></p></div>',
			esc_html( $text ),
			esc_url( $link ),
			esc_html( $cta ),
			esc_url( $dismiss ),
			esc_html__( 'Dismiss', 'bouncelayer-email-verification' )
		);
	}

	/**
	 * Human label for a decision reason.
	 *
	 * @param string $reason Reason id.
	 * @return string
	 */
	private static function reason_label( $reason ) {
		$labels = array(
			'valid'               => __( 'Valid mailbox', 'bouncelayer-email-verification' ),
			'invalid'             => __( 'Invalid address', 'bouncelayer-email-verification' ),
			'typo'                => __( 'Likely typo', 'bouncelayer-email-verification' ),
			'disposable'          => __( 'Throwaway address', 'bouncelayer-email-verification' ),
			'do_not_mail'         => __( 'Risky address', 'bouncelayer-email-verification' ),
			'catch_all'           => __( 'Catch-all domain', 'bouncelayer-email-verification' ),
			'free'                => __( 'Free provider', 'bouncelayer-email-verification' ),
			'unknown'             => __( 'Could not be confirmed (allowed, no credit used)', 'bouncelayer-email-verification' ),
			'own_domain'          => __( 'Your own domain (always allowed)', 'bouncelayer-email-verification' ),
			'allowlist'           => __( 'On your allow list', 'bouncelayer-email-verification' ),
			'blocklist'           => __( 'On your block list', 'bouncelayer-email-verification' ),
			'no_key'              => __( 'Not checked: no API key yet', 'bouncelayer-email-verification' ),
			'no_credits'          => __( 'Not checked: out of credits', 'bouncelayer-email-verification' ),
			'bad_key'             => __( 'Not checked: the API key does not work', 'bouncelayer-email-verification' ),
			'service_unavailable' => __( 'Not checked: BounceLayer did not answer in time (allowed)', 'bouncelayer-email-verification' ),
			'empty'               => __( 'Empty address', 'bouncelayer-email-verification' ),
		);
		return isset( $labels[ $reason ] ) ? $labels[ $reason ] : $reason;
	}

	/**
	 * Renders the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings  = BounceLayer_Settings::get();
		$key       = BounceLayer_Settings::api_key();
		$connected = '' !== $key;
		$balance   = self::balance();
		$stats     = BounceLayer_Settings::stats();
		$flash     = get_transient( 'bouncelayer_flash_' . get_current_user_id() );
		if ( $flash ) {
			delete_transient( 'bouncelayer_flash_' . get_current_user_id() );
		}
		$name     = BounceLayer_Settings::OPTION;
		$messages = BounceLayer_Settings::default_messages();
		?>
		<div class="wrap bouncelayer">
			<h1><?php esc_html_e( 'BounceLayer Email Verification', 'bouncelayer-email-verification' ); ?></h1>

			<?php if ( is_array( $flash ) && 'test' !== $flash['type'] ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'success' === $flash['type'] ? 'success' : 'error' ); ?> is-dismissible"><p><?php echo esc_html( $flash['text'] ); ?></p></div>
			<?php endif; ?>

			<div class="bouncelayer-cards">
				<div class="bouncelayer-card">
					<h2><?php esc_html_e( 'Connection', 'bouncelayer-email-verification' ); ?></h2>
					<?php if ( $connected ) : ?>
						<p class="bouncelayer-status is-on">
							<?php
							/* translators: %s: last four characters of the API key. */
							printf( esc_html__( 'Connected with key ending %s', 'bouncelayer-email-verification' ), '<code>' . esc_html( substr( $key, -4 ) ) . '</code>' );
							?>
						</p>
						<?php if ( null !== $balance ) : ?>
							<p class="bouncelayer-big">
								<?php
								/* translators: %s: number of credits. */
								echo esc_html( sprintf( _n( '%s credit left', '%s credits left', $balance, 'bouncelayer-email-verification' ), number_format_i18n( $balance ) ) );
								?>
								<a class="button" href="https://bouncelayer.com/pricing" target="_blank" rel="noopener"><?php esc_html_e( 'Buy credits', 'bouncelayer-email-verification' ); ?></a>
							</p>
						<?php endif; ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="bouncelayer_disconnect">
							<?php wp_nonce_field( 'bouncelayer_disconnect' ); ?>
							<button type="submit" class="button-link bouncelayer-danger"><?php esc_html_e( 'Disconnect', 'bouncelayer-email-verification' ); ?></button>
						</form>
					<?php else : ?>
						<p><?php esc_html_e( 'Paste an API key from your BounceLayer dashboard. New accounts get 300 free credits every month.', 'bouncelayer-email-verification' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bouncelayer-inline">
							<input type="hidden" name="action" value="bouncelayer_save_key">
							<?php wp_nonce_field( 'bouncelayer_save_key' ); ?>
							<label class="screen-reader-text" for="bouncelayer_api_key"><?php esc_html_e( 'API key', 'bouncelayer-email-verification' ); ?></label>
							<input type="password" id="bouncelayer_api_key" name="bouncelayer_api_key" class="regular-text" autocomplete="off" placeholder="<?php esc_attr_e( 'API key', 'bouncelayer-email-verification' ); ?>">
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Connect', 'bouncelayer-email-verification' ); ?></button>
						</form>
						<p><a href="https://bouncelayer.com/sign-up" target="_blank" rel="noopener"><?php esc_html_e( 'Create a free account', 'bouncelayer-email-verification' ); ?></a></p>
					<?php endif; ?>
				</div>

				<div class="bouncelayer-card">
					<h2><?php esc_html_e( 'This month', 'bouncelayer-email-verification' ); ?></h2>
					<p class="bouncelayer-stats">
						<span><strong><?php echo esc_html( number_format_i18n( $stats['checked'] ) ); ?></strong> <?php esc_html_e( 'checked', 'bouncelayer-email-verification' ); ?></span>
						<span><strong><?php echo esc_html( number_format_i18n( $stats['blocked'] ) ); ?></strong> <?php esc_html_e( 'blocked', 'bouncelayer-email-verification' ); ?></span>
					</p>
				</div>

				<div class="bouncelayer-card">
					<h2><?php esc_html_e( 'Test an address', 'bouncelayer-email-verification' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bouncelayer-inline">
						<input type="hidden" name="action" value="bouncelayer_test">
						<?php wp_nonce_field( 'bouncelayer_test' ); ?>
						<label class="screen-reader-text" for="bouncelayer_test_email"><?php esc_html_e( 'Email address', 'bouncelayer-email-verification' ); ?></label>
						<input type="email" id="bouncelayer_test_email" name="bouncelayer_test_email" class="regular-text" required placeholder="name@example.com" value="<?php echo esc_attr( is_array( $flash ) && 'test' === $flash['type'] ? $flash['email'] : '' ); ?>">
						<button type="submit" class="button"><?php esc_html_e( 'Check', 'bouncelayer-email-verification' ); ?></button>
					</form>
					<?php
					if ( is_array( $flash ) && 'test' === $flash['type'] ) :
						$d = $flash['decision'];
						?>
						<p class="bouncelayer-result is-<?php echo esc_attr( $d['action'] ); ?>" role="status">
							<strong><?php echo 'block' === $d['action'] ? esc_html__( 'Blocked', 'bouncelayer-email-verification' ) : esc_html__( 'Allowed', 'bouncelayer-email-verification' ); ?></strong>
							· <?php echo esc_html( self::reason_label( $d['reason'] ) ); ?>
							<?php if ( ! empty( $d['credits_used'] ) ) : ?>
								· <?php echo esc_html( sprintf( /* translators: %d: credits used. */ _n( '%d credit used', '%d credits used', (int) $d['credits_used'], 'bouncelayer-email-verification' ), (int) $d['credits_used'] ) ); ?>
							<?php endif; ?>
							<?php if ( 'block' === $d['action'] ) : ?>
								<br><span class="description"><?php esc_html_e( 'Visitor sees:', 'bouncelayer-email-verification' ); ?> <?php echo esc_html( $d['message'] ); ?></span>
							<?php endif; ?>
						</p>
					<?php endif; ?>
				</div>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'bouncelayer' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Protected forms', 'bouncelayer-email-verification' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Protected forms', 'bouncelayer-email-verification' ); ?></legend>
								<?php foreach ( BounceLayer_Settings::forms() as $id => $label ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name . '[forms][' . $id . ']' ); ?>" value="1" <?php checked( ! empty( $settings['forms'][ $id ] ) ); ?>> <?php echo esc_html( $label ); ?></label><br>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'A form plugin is checked only when it is installed and active.', 'bouncelayer-email-verification' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Block', 'bouncelayer-email-verification' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Block', 'bouncelayer-email-verification' ); ?></legend>
								<label><input type="checkbox" checked disabled> <?php esc_html_e( 'Invalid addresses (always)', 'bouncelayer-email-verification' ); ?></label><br>
								<?php foreach ( BounceLayer_Settings::rules() as $id => $label ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name . '[block][' . $id . ']' ); ?>" value="1" <?php checked( ! empty( $settings['block'][ $id ] ) ); ?>> <?php echo esc_html( $label ); ?></label><br>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Addresses that cannot be confirmed are always allowed, and so is every address when BounceLayer is slow or unreachable.', 'bouncelayer-email-verification' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bouncelayer_allowlist"><?php esc_html_e( 'Always allow', 'bouncelayer-email-verification' ); ?></label></th>
						<td>
							<textarea id="bouncelayer_allowlist" name="<?php echo esc_attr( $name . '[allowlist]' ); ?>" rows="3" class="large-text code" placeholder="partner.com&#10;jane@example.com"><?php echo esc_textarea( $settings['allowlist'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One domain or address per line. Your own site domain is always allowed.', 'bouncelayer-email-verification' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bouncelayer_blocklist"><?php esc_html_e( 'Always block', 'bouncelayer-email-verification' ); ?></label></th>
						<td>
							<textarea id="bouncelayer_blocklist" name="<?php echo esc_attr( $name . '[blocklist]' ); ?>" rows="3" class="large-text code" placeholder="competitor.com"><?php echo esc_textarea( $settings['blocklist'] ); ?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Messages', 'bouncelayer-email-verification' ); ?></th>
						<td>
							<?php foreach ( $messages as $reason => $default ) : ?>
								<p>
									<label for="<?php echo esc_attr( 'bouncelayer_msg_' . $reason ); ?>"><?php echo esc_html( self::reason_label( 'blocklist' === $reason ? 'blocklist' : $reason ) ); ?></label><br>
									<input type="text" class="large-text" id="<?php echo esc_attr( 'bouncelayer_msg_' . $reason ); ?>" name="<?php echo esc_attr( $name . '[messages][' . $reason . ']' ); ?>" value="<?php echo esc_attr( isset( $settings['messages'][ $reason ] ) ? $settings['messages'][ $reason ] : '' ); ?>" placeholder="<?php echo esc_attr( $default ); ?>">
								</p>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Leave empty to use the default. In the typo message, {suggestion} is replaced with the suggested address.', 'bouncelayer-email-verification' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bouncelayer_timeout"><?php esc_html_e( 'Wait at most', 'bouncelayer-email-verification' ); ?></label></th>
						<td>
							<input type="number" id="bouncelayer_timeout" name="<?php echo esc_attr( $name . '[timeout]' ); ?>" value="<?php echo esc_attr( $settings['timeout'] ); ?>" min="1" max="10" class="small-text"> <?php esc_html_e( 'seconds, then let the form through', 'bouncelayer-email-verification' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bouncelayer_ip_limit"><?php esc_html_e( 'Checks per visitor', 'bouncelayer-email-verification' ); ?></label></th>
						<td>
							<input type="number" id="bouncelayer_ip_limit" name="<?php echo esc_attr( $name . '[ip_limit]' ); ?>" value="<?php echo esc_attr( $settings['ip_limit'] ); ?>" min="0" max="1000" class="small-text"> <?php esc_html_e( 'per 10 minutes (0 for no limit)', 'bouncelayer-email-verification' ); ?>
							<p class="description"><?php esc_html_e( 'Stops bots from spending your credits. Above the limit, addresses are let through unchecked.', 'bouncelayer-email-verification' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Administrators', 'bouncelayer-email-verification' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name . '[skip_admin]' ); ?>" value="1" <?php checked( ! empty( $settings['skip_admin'] ) ); ?>> <?php esc_html_e( 'Do not check addresses entered by logged-in administrators', 'bouncelayer-email-verification' ); ?></label>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<p class="description">
				<?php esc_html_e( 'Each address is sent to BounceLayer only when a protected form is submitted. A check costs 1 credit; results that cannot be confirmed are free, and the same address is not checked again for an hour.', 'bouncelayer-email-verification' ); ?>
				<a href="https://bouncelayer.com/privacy" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy policy', 'bouncelayer-email-verification' ); ?></a>
			</p>
		</div>
		<?php
	}
}
