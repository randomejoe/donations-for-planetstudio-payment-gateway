<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The donor's side of a recurring donation: switching it on once the bank
 * has saved their card, and cancelling it from the link every email
 * carries (see PSPGD_Cancel_Links). The emails themselves are PSPGD_Emails.
 */
final class PSPGD_Subscriptions {

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'render_cancel_confirmation' ) );
		add_action( 'admin_post_nopriv_pspgd_donation_cancel', array( __CLASS__, 'handle_cancel' ) );
		add_action( 'admin_post_pspgd_donation_cancel', array( __CLASS__, 'handle_cancel' ) );
	}

	/** @return bool False when it had been cancelled, so only the first payment was taken. */
	public static function activate( object $subscription, string $binding_id ): bool {
		if ( 'active' === $subscription->status ) {
			return true;
		}

		$next_payment_at = PSPGD_Recurring::next_anniversary( $subscription );
		if ( ! PSPGD_Repository::activate_subscription( (int) $subscription->id, $binding_id, $next_payment_at ) ) {
			// Cancelled before the first payment arrived: it stays cancelled, and
			// the card the bank has just saved is released.
			$released             = clone $subscription;
			$released->binding_id = $binding_id;
			PSPGD_Repository::log_event(
				'subscription',
				(int) $subscription->id,
				'recurring_activation_skipped',
				'The first payment arrived after this recurring donation was cancelled, so it was not switched on and the bank was asked to release the card.',
				PSPGD_PSPG::unbind_subscription( $released )
			);

			return false;
		}

		PSPGD_Emails::notify_recurring_activated( $subscription, $next_payment_at );

		return true;
	}

	/** 'processing' is a charge in progress, not something the donor did, so it can be cancelled too. */
	private static function is_cancellable( object $subscription ): bool {
		return in_array( (string) $subscription->status, array( 'active', 'processing' ), true );
	}

	public static function render_cancel_confirmation(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A link from the donor's email, authenticated by the cancel token checked below. It only shows a confirmation; cancelling is a POST with a nonce.
		if ( ! isset( $_GET['pspgd_cancel'], $_GET['token'] ) ) {
			return;
		}
		$subscription = PSPGD_Repository::find_subscription( absint( $_GET['pspgd_cancel'] ) );
		$token        = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! PSPGD_Cancel_Links::is_valid( $subscription, $token ) || ! self::is_cancellable( $subscription ) ) {
			wp_die( esc_html__( 'This cancellation link is invalid or has already been used.', 'joedavtian-donations-for-planetstudio-payment-gateway' ), 404 );
		}
		wp_die(
			'<h1>' . esc_html__( 'Cancel recurring donation?', 'joedavtian-donations-for-planetstudio-payment-gateway' ) . '</h1><p>' . esc_html__( 'No future recurring payments will be made.', 'joedavtian-donations-for-planetstudio-payment-gateway' ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="pspgd_donation_cancel"><input type="hidden" name="subscription_id" value="' . esc_attr( (string) $subscription->id ) . '"><input type="hidden" name="token" value="' . esc_attr( $token ) . '"><input type="hidden" name="pspgd_cancel_nonce" value="' . esc_attr( wp_create_nonce( 'pspgd_donation_cancel_' . $subscription->id ) ) . '"><button type="submit">' . esc_html__( 'Cancel recurring donation', 'joedavtian-donations-for-planetstudio-payment-gateway' ) . '</button></form>',
			esc_html__( 'Cancel recurring donation', 'joedavtian-donations-for-planetstudio-payment-gateway' ),
			array( 'response' => 200 )
		);
	}

	public static function handle_cancel(): void {
		$subscription = PSPGD_Repository::find_subscription( absint( $_POST['subscription_id'] ?? 0 ) );
		$token        = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
		if ( ! $subscription || ! isset( $_POST['pspgd_cancel_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pspgd_cancel_nonce'] ) ), 'pspgd_donation_cancel_' . $subscription->id ) || ! PSPGD_Cancel_Links::is_valid( $subscription, $token ) ) {
			wp_die( esc_html__( 'This cancellation request is invalid.', 'joedavtian-donations-for-planetstudio-payment-gateway' ), 403 );
		}

		// The cancel link is now stable for the life of the subscription, so
		// the status is what makes cancelling single-use: a second submission
		// must not unbind the card again or send a second confirmation.
		if ( ! self::is_cancellable( $subscription ) ) {
			wp_die( esc_html__( 'This recurring donation has already been cancelled.', 'joedavtian-donations-for-planetstudio-payment-gateway' ), 200 );
		}

		PSPGD_Repository::cancel_subscription( (int) $subscription->id );
		$result = PSPGD_PSPG::unbind_subscription( $subscription );
		PSPGD_Repository::log_event( 'subscription', (int) $subscription->id, 'subscription_cancelled', '', $result );

		PSPGD_Emails::notify_recurring_cancelled( $subscription );
		wp_die( '<h1>' . esc_html__( 'Recurring donation cancelled', 'joedavtian-donations-for-planetstudio-payment-gateway' ) . '</h1><p>' . esc_html__( 'No future payments will be made.', 'joedavtian-donations-for-planetstudio-payment-gateway' ) . '</p>', esc_html__( 'Recurring donation cancelled', 'joedavtian-donations-for-planetstudio-payment-gateway' ), array( 'response' => 200 ) );
	}
}
