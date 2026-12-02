<?php
/**
 * Nothing about one organisation is built in: the bank, the currencies, the
 * languages, the colours and the logo all come from settings, and a fresh
 * install with no settings at all still produces a sensible, unbranded
 * form and email.
 *
 * Run from the plugin folder: php tests/customisation-test.php
 */

require_once __DIR__ . '/bootstrap.php';

function determine_locale(): string {
	return $GLOBALS['test_site_locale'] ?? 'en_US';
}
function get_locale(): string {
	return determine_locale();
}
function get_bloginfo( string $show = '' ): string {
	return 'Example Charity';
}
function wp_specialchars_decode( string $text, $quote_style = null ): string {
	return html_entity_decode( $text, ENT_QUOTES );
}
function wp_salt( string $scheme = 'auth' ): string {
	return 'test-salt-value';
}
function wpautop( string $text, bool $br = true ): string {
	return '<p>' . trim( $text ) . '</p>';
}
/** @param array<string, mixed> $allowed */
function wp_kses( string $text, array $allowed ): string {
	return strip_tags( $text, '<' . implode( '><', array_keys( $allowed ) ) . '>' );
}
/** @return mixed */
function get_theme_mod( string $name, $default = false ) {
	return 'custom_logo' === $name ? ( $GLOBALS['test_custom_logo'] ?? 0 ) : $default;
}
/** @return string|false */
function wp_get_attachment_image_url( int $id, string $size = 'thumbnail' ) {
	return $id > 0 ? 'https://example.org/wp-content/uploads/logo-' . $id . '.png' : false;
}

if ( ! defined( 'PSPGD_URL' ) ) {
	define( 'PSPGD_URL', 'https://example.org/wp-content/plugins/pspgd/' );
}
if ( ! defined( 'PSPGD_VERSION' ) ) {
	define( 'PSPGD_VERSION', '1.0.3' );
}
function shortcode_atts( array $pairs, array $atts, string $shortcode = '' ): array {
	$out = array();
	foreach ( $pairs as $name => $default ) {
		$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
	}
	return $out;
}
function get_privacy_policy_url(): string {
	return 'https://example.org/privacy-policy';
}
function wp_script_is( string $handle, string $list = 'enqueued' ): bool {
	return true;
}
function wp_register_style( string $handle, string $src, array $deps = array(), $ver = false ): void {}
function wp_register_script( string $handle, string $src, array $deps = array(), $ver = false, bool $in_footer = false ): void {}
function wp_enqueue_style( string $handle ): void {}
function wp_enqueue_script( string $handle, string $src = '', array $deps = array(), $ver = false, bool $in_footer = false ): void {}
function wp_add_inline_style( string $handle, string $data ): void {}
function wp_localize_script( string $handle, string $object_name, array $l10n ): void {}
function rest_url( string $path = '' ): string {
	return 'https://example.org/wp-json/' . ltrim( $path, '/' );
}
function admin_url( string $path = '' ): string {
	return 'https://example.org/wp-admin/' . ltrim( $path, '/' );
}
function wp_referer_field( bool $echo = true ): string {
	$field = '<input type="hidden" name="_wp_http_referer" value="/donate">';
	if ( $echo ) {
		echo $field;
	}
	return $field;
}
function esc_html_e( string $text, string $domain = '' ): void {
	echo esc_html( $text );
}
function esc_attr_e( string $text, string $domain = '' ): void {
	echo esc_attr( $text );
}
function checked( $checked, $current = true, bool $echo = true ): string {
	$result = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
	if ( $echo ) {
		echo $result;
	}
	return $result;
}
function get_the_title( int $post = 0 ): string {
	return 'Example Campaign';
}
function is_singular( string $post_type = '' ): bool {
	return 'pspgd_campaign' === $post_type && ! empty( $GLOBALS['test_in_campaign'] );
}
function in_the_loop(): bool {
	return ! empty( $GLOBALS['test_in_campaign'] );
}
function is_main_query(): bool {
	return ! empty( $GLOBALS['test_in_campaign'] );
}
function get_the_ID(): int {
	return (int) ( $GLOBALS['test_campaign_id'] ?? 0 );
}
function has_post_thumbnail( int $post_id = 0 ): bool {
	return false;
}
function do_shortcode( string $content ): string {
	if ( preg_match( '/\[pspgd_donation_form(?:\s+campaign_id="(\d+)")?\]/', $content, $match ) ) {
		return PSPGD_Form::render_shortcode( array( 'campaign_id' => isset( $match[1] ) ? (int) $match[1] : 0 ) );
	}
	return $content;
}

global $wpdb;
$wpdb = new PSPGD_Test_WPDB();

require_once dirname( __DIR__ ) . '/includes/class-pspgd-repository.php';
require_once dirname( __DIR__ ) . '/includes/class-pspgd-pspg.php';
require_once dirname( __DIR__ ) . '/includes/class-pspgd-payments.php';
require_once dirname( __DIR__ ) . '/includes/class-pspgd-exchange-rates.php';
require_once dirname( __DIR__ ) . '/includes/class-pspgd-i18n.php';
require_once dirname( __DIR__ ) . '/includes/class-pspgd-security.php';
require_once dirname( __DIR__ ) . '/includes/class-pspgd-campaigns.php';
require_once dirname( __DIR__ ) . '/includes/class-pspgd-subscriptions.php';
require_once dirname( __DIR__ ) . '/includes/class-pspgd-emails.php';
require_once dirname( __DIR__ ) . '/includes/class-pspgd-cancel-links.php';
require_once dirname( __DIR__ ) . '/includes/class-pspgd-capability.php';
require_once dirname( __DIR__ ) . '/includes/public/class-pspgd-form.php';

/** A fresh install: none of the settings the other tests start from. */
function customisation_fresh_install( array $options = array() ): void {
	test_reset_options(
		array_merge(
			array(
				'pspgd_currencies'    => array(),
				'pspgd_goal_currency' => '',
				'pspgd_languages'     => array(),
				'pspgd_bank_id'       => '',
			),
			$options
		)
	);
	test_reset_filters();
	PSPGD_I18n::reset_packs();
	$GLOBALS['test_site_locale'] = 'en_US';
	$GLOBALS['test_custom_logo'] = 0;
}

/** Every shipped file, as path => contents. Tests and tooling are not shipped. */
function customisation_shipped_files(): array {
	$root  = dirname( __DIR__ );
	$files = array();
	$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );

	foreach ( $it as $file ) {
		$relative = substr( (string) $file, strlen( $root ) + 1 );
		if ( preg_match( '#^(tests|tools|\.git)/#', $relative ) || ! preg_match( '/\.(php|js|css|txt|md|pot)$/', $relative ) ) {
			continue;
		}
		$files[ $relative ] = (string) file_get_contents( (string) $file );
	}

	return $files;
}

run_tests(
	array(
		// -------------------------------------------------------------
		// No trace of the organisation this was first built for
		// -------------------------------------------------------------

		'no shipped file carries the original organisation or its design' => static function (): void {
			$forbidden = array(
				'/frontline/i'            => 'the original plugin name',
				'/\bfyn\b/i'              => 'the organisation initials',
				'/youth/i'                => 'the organisation name',
				'/manrope/i'              => 'the original brand font',
				'/#3e0080|#b281e2|#f3ebfb|#28114a/i' => 'the original brand colours',
				'/payment2\.png/'         => 'a hardcoded media library upload',
				'/wp-content\/uploads/'   => 'a hardcoded media library path',
				'/Hakobyan/'              => 'the original sample donor',
			);

			foreach ( customisation_shipped_files() as $path => $contents ) {
				foreach ( $forbidden as $pattern => $what ) {
					assert_false( (bool) preg_match( $pattern, $contents ), sprintf( '%s still contains %s.', $path, $what ) );
				}
			}
		},

		// -------------------------------------------------------------
		// Payments
		// -------------------------------------------------------------

		'a fresh install offers AMD only and has no bank until one is chosen' => static function (): void {
			customisation_fresh_install();

			assert_same( array( 'AMD' ), PSPGD_PSPG::allowed_currencies(), 'With nothing chosen, the one currency every PSPG bank settles.' );
			assert_same( 'AMD', PSPGD_Settings::default_currency(), 'The default currency comes from what is offered.' );
			assert_same( 'AMD', PSPGD_Settings::goal_currency(), 'So does the goal currency.' );
			assert_same( '', PSPGD_PSPG::bank_id(), 'No bank is assumed.' );
			assert_false( PSPGD_PSPG::is_ready(), 'Without a bank the form must not try to take money.' );
		},

		'currencies are whatever the site ticked, in its order, and nothing it did not' => static function (): void {
			customisation_fresh_install(
				array(
					'pspgd_currencies'       => array( 'eur', 'USD', 'XYZ', 'EUR' ),
					'pspgd_default_currency' => 'USD',
					'pspgd_goal_currency'    => 'GBP',
					'pspgd_bank_id'          => 'ameria',
				)
			);

			assert_same( array( 'EUR', 'USD' ), PSPGD_Settings::currencies(), 'Unknown codes and duplicates are dropped; case is normalised.' );
			assert_same( 'USD', PSPGD_Settings::default_currency(), 'The chosen default is honoured when it is offered.' );
			assert_same( 'USD', PSPGD_Settings::goal_currency(), 'A goal currency that is not offered falls back to the default.' );
			assert_same( 'ameria', PSPGD_PSPG::bank_id(), 'The bank is the one chosen.' );
		},

		'amounts have sensible defaults for every offered currency' => static function (): void {
			customisation_fresh_install( array( 'pspgd_currencies' => array( 'USD', 'RUB', 'AMD' ) ) );

			$presets = PSPGD_I18n::amount_presets();
			$minimum = PSPGD_I18n::min_amounts();
			$maximum = PSPGD_I18n::max_amounts();

			assert_same( array( 'USD', 'RUB', 'AMD' ), array_keys( $presets ), 'One row of presets per offered currency, and only those.' );
			assert_true( count( $presets['RUB'] ) >= 2, 'A currency without saved presets still gets buttons.' );
			assert_true( $minimum['USD'] > 0 && $minimum['USD'] < $maximum['USD'], 'Every currency gets a usable range.' );
			assert_same( '1,000 AMD', PSPGD_I18n::format_amount( 1000.0, 'AMD' ), 'AMD is shown without a minor unit.' );
			assert_same( '1,000.00 RUB', PSPGD_I18n::format_amount( 1000.0, 'RUB' ), 'Other currencies keep two decimals.' );
		},

		// -------------------------------------------------------------
		// Languages
		// -------------------------------------------------------------

		'a single-language site is not shown columns for languages it does not use' => static function (): void {
			customisation_fresh_install();
			$GLOBALS['test_site_locale'] = 'de_DE';

			assert_same( array( 'de' ), PSPGD_I18n::supported_locales(), 'With no setting and no Polylang, the site language is the only one.' );
			assert_same( 'de', PSPGD_I18n::default_locale(), 'And it is the default.' );
			assert_same( 'Donate', PSPGD_I18n::t( 'donate', 'Donate', 'de' ), 'A language with no pack falls back to English, never to nothing.' );
		},

		'the Armenian pack is used when Armenian is one of the site languages' => static function (): void {
			customisation_fresh_install( array( 'pspgd_languages' => array( 'en', 'hy' ) ) );

			assert_same( 'Նվիրաբերել', PSPGD_I18n::t( 'donate', 'Donate', 'hy' ), 'The bundled pack supplies the label.' );
			assert_same( 'Ամսաթիվ', PSPGD_I18n::email_label( 'date', 'hy' ), 'And the email structure.' );
			assert_true( '' !== PSPGD_Emails::default_template( 'donation_receipt_subject', 'hy' ), 'And the email wording.' );
		},

		'another plugin can add a language pack' => static function (): void {
			customisation_fresh_install( array( 'pspgd_languages' => array( 'en', 'de' ) ) );
			test_set_filter(
				'pspgd_locale_pack',
				static function ( array $pack, string $code ): array {
					return 'de' === $code ? array( 'labels' => array( 'donate' => 'Spenden' ), 'templates' => array( 'donation_receipt_subject' => 'Danke für Ihre Spende' ) ) : $pack;
				}
			);

			assert_same( 'Spenden', PSPGD_I18n::t( 'donate', 'Donate', 'de' ), 'A filtered pack supplies labels.' );
			assert_same( 'Danke für Ihre Spende', PSPGD_Emails::template_value( 'donation_receipt_subject', array(), 'de' ), 'And templates.' );
			assert_same( 'Continue', PSPGD_I18n::t( 'continue', 'Continue', 'de' ), 'Keys the pack leaves out fall back to English.' );
		},

		// -------------------------------------------------------------
		// Appearance
		// -------------------------------------------------------------

		'the form reads its colours, font and radius from settings' => static function (): void {
			customisation_fresh_install(
				array(
					'pspgd_colors'      => array( 'primary' => '#0A7D4F', 'accent' => 'not-a-colour' ),
					'pspgd_font_family' => 'Inter, sans-serif; } body { display:none',
					'pspgd_radius'      => 99,
				)
			);

			$css = PSPGD_Form::brand_css();

			assert_contains( '--pspgd-primary:#0a7d4f', $css, 'A valid colour is used.' );
			assert_contains( '--pspgd-accent:#93c5fd', $css, 'An invalid colour falls back to the neutral default.' );
			assert_not_contains( '{ display', $css, 'The font setting cannot break out of the declaration.' );
			assert_contains( '--pspgd-radius:32px', $css, 'The radius is clamped.' );
		},

		'a quoted font name reaches the stylesheet as CSS, not as HTML' => static function (): void {
			customisation_fresh_install( array( 'pspgd_font_family' => '"Open Sans", Arial, sans-serif' ) );

			$css = PSPGD_Form::brand_css();

			assert_contains( '--pspgd-font:"Open Sans", Arial, sans-serif;', $css, 'Quotes are how CSS names a font with a space in it.' );
			assert_not_contains( '&quot;', $css, 'An HTML entity in a stylesheet is invalid CSS: the inputs and buttons lost their font.' );
		},

		'the form and campaign pages honour the selected form style and shortcode override' => static function (): void {
			customisation_fresh_install();

			assert_same( array( 'classic', 'editorial' ), PSPGD_Settings::known_styles(), 'Known styles include classic and editorial.' );
			assert_same( 'classic', PSPGD_Settings::form_style(), 'Default form style is classic.' );

			$classic_html = PSPGD_Form::render_shortcode();
			assert_contains( 'class="pspgd-donation-form"', $classic_html, 'Classic form renders base class.' );
			assert_not_contains( 'pspgd-donation-form--editorial', $classic_html, 'Classic form omits editorial modifier.' );

			$editorial_override = PSPGD_Form::render_shortcode( array( 'style' => 'editorial' ) );
			assert_contains( 'class="pspgd-donation-form pspgd-donation-form--editorial"', $editorial_override, 'Shortcode style="editorial" adds the editorial modifier.' );

			$invalid_override = PSPGD_Form::render_shortcode( array( 'style' => 'not-a-style' ) );
			assert_not_contains( 'pspgd-donation-form--editorial', $invalid_override, 'Invalid shortcode style falls back to the stored setting (classic).' );

			customisation_fresh_install( array( 'pspgd_form_style' => 'editorial' ) );
			assert_same( 'editorial', PSPGD_Settings::form_style(), 'Stored editorial style is returned.' );
			assert_contains( 'pspgd-donation-form--editorial', PSPGD_Form::render_shortcode( array( 'style' => 'invalid' ) ), 'Invalid shortcode style falls back to the stored editorial setting.' );
			assert_not_contains( 'pspgd-donation-form--editorial', PSPGD_Form::render_shortcode( array( 'style' => 'classic' ) ), 'Explicit classic shortcode style overrides editorial setting.' );

			test_reset_posts();
			test_add_campaign( 7 );
			$GLOBALS['test_in_campaign'] = true;
			$GLOBALS['test_campaign_id'] = 7;
			$campaign_editorial = PSPGD_Campaigns::append_campaign_fundraising( '<p>Story</p>' );
			assert_contains( 'class="pspgd-campaign pspgd-campaign--editorial"', $campaign_editorial, 'Campaign section gets editorial modifier when editorial style is active.' );
			assert_contains( 'pspgd-donation-form--editorial', $campaign_editorial, 'Embedded campaign form gets editorial modifier when editorial style is active.' );

			customisation_fresh_install( array( 'pspgd_form_style' => 'unexpected' ) );
			assert_same( 'classic', PSPGD_Settings::form_style(), 'Unknown stored style falls back to classic.' );
			$campaign_classic = PSPGD_Campaigns::append_campaign_fundraising( '<p>Story</p>' );
			assert_not_contains( 'pspgd-campaign--editorial', $campaign_classic, 'Campaign section omits editorial modifier when falling back to classic.' );
			$GLOBALS['test_in_campaign'] = false;
		},

		'an email with no logo set uses the theme logo, and with none shows the site name' => static function (): void {
			customisation_fresh_install( array( 'pspgd_colors' => array( 'primary' => '#0a7d4f' ) ) );

			$email = PSPGD_Emails::compose( 'donation_receipt', 'en', array( 'first_name' => 'Alex' ), array(), 'Cancel', 'https://example.org/cancel' );
			assert_not_contains( '<img', $email['html'], 'No logo configured and none in the theme: no image at all.' );
			assert_contains( 'Example Charity', $email['html'], 'The site name stands in for the logo.' );
			assert_contains( 'background:#0a7d4f', $email['html'], 'The button uses the brand colour.' );

			$GLOBALS['test_custom_logo'] = 42;
			$email = PSPGD_Emails::compose( 'donation_receipt', 'en', array(), array() );
			assert_contains( 'logo-42.png', $email['html'], 'The theme logo is used when the plugin has none of its own.' );
		},

		'mail is sent from an address at the site\'s own domain' => static function (): void {
			customisation_fresh_install();

			assert_same( 'wordpress@example.test', PSPGD_Emails::from_address(), 'The fallback sender is at the site domain, like WordPress core.' );
		},

		'a single-currency site never calls the exchange-rate service' => static function (): void {
			customisation_fresh_install( array( 'pspgd_currencies' => array( 'USD' ) ) );
			test_reset_http();

			PSPGD_Exchange_Rates::refresh_rates();
			PSPGD_Exchange_Rates::maybe_refresh();

			assert_same( 0, count( test_http_requests() ), 'Nothing to combine means no outbound request.' );
			assert_true( PSPGD_Exchange_Rates::rates_available(), 'And no "rates missing" state either.' );
		},

		// -------------------------------------------------------------
		// Campaigns
		// -------------------------------------------------------------

		'a campaign keeps the goal currency it was created with' => static function (): void {
			customisation_fresh_install( array( 'pspgd_currencies' => array( 'USD', 'EUR' ), 'pspgd_goal_currency' => 'USD' ) );
			test_reset_posts();
			test_add_campaign( 5, array( '_pspgd_campaign_goal_currency' => 'EUR' ) );
			test_add_campaign( 6 );

			assert_same( 'EUR', PSPGD_Campaigns::goal_currency( 5 ), 'A stamped campaign keeps its own currency.' );
			assert_same( 'USD', PSPGD_Campaigns::goal_currency( 6 ), 'An unstamped one uses the site setting.' );

			$view = PSPGD_Campaigns::progress_view( array( 'by_currency' => array( 'USD' => array( 'total' => 250.0, 'count' => 3 ) ) ), 1000.0, 'USD' );
			assert_same( 'USD', $view['base'], 'Progress is measured in the goal currency.' );
			assert_same( 25, $view['percent'], 'A USD campaign needs no exchange rate at all.' );
		},

		'supporters are named by first name and initial, in any script' => static function (): void {
			customisation_fresh_install();

			assert_same( 'Anna H.', PSPGD_Campaigns::public_name( 'Anna', 'Harris' ), 'First name and last initial.' );
			assert_same( 'Աննա Հ.', PSPGD_Campaigns::public_name( 'Աննա', 'Հակոբյան' ), 'A multibyte initial is a whole character, not half of one.' );
			assert_same( 'Anna', PSPGD_Campaigns::public_name( 'Anna', '' ), 'No dangling full stop without a last name.' );
		},
	)
);
