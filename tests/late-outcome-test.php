<?php
/**
 * Charges and signups whose outcome arrives late, twice or not at all.
 *
 * The rules these cover:
 *  - a card that may have been charged is never charged again on a guess;
 *  - a cancelled donation stays cancelled, whatever finishes after it;
 *  - money the bank reports late is booked, receipted and told to the schedule;
 *  - an unpaid form does not change what a known donor is called.
 *
 * Run from the plugin folder: php tests/late-outcome-test.php
 */

require_once __DIR__ . '/bootstrap.php';
foreach ( array( 'repository', 'i18n', 'stats', 'exchange-rates', 'campaigns', 'subscriptions', 'emails', 'cancel-links', 'notifications', 'pspg', 'payments', 'recurring', 'reconciliation', 'privacy' ) as $class ) {
	require_once dirname( __DIR__ ) . '/includes/class-pspgd-' . $class . '.php';
}

function determine_locale(): string {
	return 'en_US';
}

function get_locale(): string {
	return determine_locale();
}

/** Records what is asked of the bank. */
final class Late_Test_Bank {
	public function unbind_saved_card( array $args ): array {
		$GLOBALS['late_unbound'][] = $args['binding_id'];
		return array( 'ok' => true );
	}
}

/** @return object|null */
function pspg_get_bank( string $bank_id ) {
	return new Late_Test_Bank();
}

function pspg_sync_status( string $bank_id, array $args ): array {
	$GLOBALS['late_synced'][] = $args;
	return array( 'ok' => false, 'error' => 'http_error' );
}

final class Late_Test_Orders {
	public function get( int $id ): ?array {
		return null;
	}

	public function get_latest_by_source( string $source, $source_id ): ?array {
		return 'pspgd_donations' === $source ? array( 'orderNumber' => '555', 'orderId' => '' ) : null;
	}
}

final class Late_Test_Core {
	public function orders(): Late_Test_Orders {
		return new Late_Test_Orders();
	}
}

function pspg_core(): Late_Test_Core {
	return new Late_Test_Core();
}

global $wpdb;
$wpdb = new PSPGD_Test_WPDB();

function late_reset(): void {
	global $wpdb;
	test_reset_options( array( 'pspgd_bank_id' => 'arca' ) );
	test_reset_transients();
	test_reset_mail();
	test_reset_posts();
	test_set_timezone( 'UTC' );
	$wpdb                    = new PSPGD_Test_WPDB();
	$GLOBALS['late_unbound'] = array();
	$GLOBALS['late_synced']  = array();
	test_set_now( '2026-09-17 10:00:00' );
}

/** @param array<string, mixed> $overrides */
function late_donation( array $overrides = array() ): object {
	return test_row(
		array_merge(
			array(
				'id'                    => 101,
				'donor_id'              => 3,
				'subscription_id'       => 7,
				'campaign_id'           => 0,
				'bank_id'               => 'arca',
				'bank_order_id'         => '',
				'pspg_order_id'         => 555,
				'amount'                => '5000.00',
				'currency'              => 'AMD',
				'type'                  => 'recurring',
				'status'                => 'pending',
				'transaction_reference' => '',
				'language'              => 'en',
				'is_test'               => 0,
				'is_anonymous'          => 0,
				'created_at'            => '2026-09-17 08:55:00',
			),
			$overrides
		)
	);
}

/** @param array<string, mixed> $overrides */
function late_subscription( array $overrides = array() ): object {
	return test_row(
		array_merge(
			array(
				'id'                   => 7,
				'donor_id'             => 3,
				'campaign_id'          => 0,
				'bank_id'              => 'arca',
				'client_id'            => '',
				'amount'               => '5000.00',
				'currency'             => 'AMD',
				'interval_key'         => 'monthly',
				'status'               => 'active',
				'binding_id'           => 'binding-1',
				'email'                => 'donor@example.test',
				'language'             => 'en',
				'failed_payment_count' => 2,
				'is_anonymous'         => 0,
				'is_test'              => 0,
				'claimed_at'           => '2026-09-17 08:55:00',
				'created_at'           => '2026-08-17 08:55:00',
				'next_payment_at'      => '2026-09-17 08:55:00',
			),
			$overrides
		)
	);
}

function late_donor(): object {
	return test_row( array( 'id' => 3, 'email' => 'donor@example.test', 'first_name' => 'Ani', 'last_name' => 'S', 'language' => 'en' ) );
}

/** @return array<int, array<string, mixed>> */
function late_writes( string $table ): array {
	global $wpdb;

	return array_values(
		array_filter(
			$wpdb->updates,
			static function ( array $update ) use ( $table ): bool {
				return 'wp_pspgd_' . $table === $update['table'];
			}
		)
	);
}

function late_release_stuck( ?object $donation ): void {
	global $wpdb;
	late_reset();
	$wpdb->result_sets = array( array( late_subscription( array( 'status' => 'processing' ) ) ) );
	$wpdb->rows        = array( $donation );
	$method            = new ReflectionMethod( 'PSPGD_Reconciliation', 'release_stuck_subscriptions' );
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}
	$method->invoke( null );
}

run_tests(
	array(
		'an HTTP error from the bank is not a decline' => static function (): void {
			foreach ( array( 'http_error', 'http_status', 'bank_http_error' ) as $error ) {
				assert_same( 'unknown', PSPGD_PSPG::charge_outcome( array( 'ok' => false, 'error' => $error ) ), $error . ' may have charged the card.' );
			}
		},

		'a charge with no bank order id is still looked up on the ArCa network' => static function (): void {
			late_reset();
			PSPGD_PSPG::reconcile_donation( late_donation() );
			assert_same( 1, count( $GLOBALS['late_synced'] ), 'The bank is asked.' );
			assert_false( isset( $GLOBALS['late_synced'][0]['orderId'] ), 'By PSPG order, not with a blank bank id.' );
			assert_same( 555, $GLOBALS['late_synced'][0]['pspg_order_id'], 'This order.' );

			PSPGD_PSPG::reconcile_donation( late_donation( array( 'bank_id' => 'idram' ) ) );
			assert_same( 1, count( $GLOBALS['late_synced'] ), 'Other banks cannot look one up that way.' );
		},

		'an interrupted charge that may have gone through is not made due again' => static function (): void {
			late_release_stuck( late_donation( array( 'pspg_order_id' => null ) ) );

			$writes = late_writes( 'subscriptions' );
			assert_same( '2026-10-17 08:55:00', (string) $writes[0]['data']['next_payment_at'], 'The schedule moves to its next date.' );
			assert_same( 'processing', (string) $writes[0]['where']['status'], 'Only while it is still claimed.' );
			assert_same( 555, late_writes( 'donations' )[0]['data']['pspg_order_id'], 'The donation is linked to its PSPG order, so it can be re-checked.' );
		},

		'an interrupted charge that took nothing is due again' => static function (): void {
			foreach ( array( null, late_donation( array( 'status' => 'failed' ) ) ) as $donation ) {
				late_release_stuck( $donation );
				$writes = late_writes( 'subscriptions' );
				assert_same( 'active', (string) $writes[0]['data']['status'], 'Released.' );
				assert_false( isset( $writes[0]['data']['next_payment_at'] ), 'With its date left alone.' );
			}
		},

		'finishing a charge does not undo a cancellation' => static function (): void {
			global $wpdb;
			late_reset();
			PSPGD_Repository::reschedule_subscription( 7, '2026-10-17 08:55:00', true );
			PSPGD_Repository::move_subscription_on( 7, '2026-10-17 08:55:00' );
			PSPGD_Repository::reschedule_subscription( 7, '2026-09-20 08:55:00', false );

			foreach ( late_writes( 'subscriptions' ) as $write ) {
				assert_same( 'processing', (string) $write['where']['status'], 'Only a claimed row is rescheduled.' );
			}
			assert_contains( "WHERE id = 7 AND status = 'processing'", $wpdb->queries[0], 'After a failure too.' );
		},

		'a signup cancelled before it was paid stays cancelled' => static function (): void {
			global $wpdb;
			late_reset();
			$wpdb->update_result = 0;

			assert_false( PSPGD_Subscriptions::activate( late_subscription( array( 'status' => 'cancelled' ) ), 'new-binding' ), 'Not activated.' );
			assert_same( 'pending', (string) late_writes( 'subscriptions' )[0]['where']['status'], 'Only a pending signup can be.' );
			assert_same( array( 'new-binding' ), $GLOBALS['late_unbound'], 'The card just saved is released.' );
			assert_same( 0, count( test_sent_mail() ), 'No email says it has started.' );
		},

		'a late paid report is booked on a donation already given up on' => static function (): void {
			global $wpdb;
			late_reset();
			$wpdb->update_result = 0;
			$wpdb->rows          = array( late_donor() );

			PSPGD_Payments::apply_report( late_donation( array( 'type' => 'one_time', 'subscription_id' => 0, 'status' => 'abandoned' ) ), array( 'status' => 'paid', 'reference' => '600123456789' ) );

			assert_contains( "status IN ('failed','abandoned')", $wpdb->queries[0], 'Claimed from either.' );
			$mail = test_sent_mail();
			assert_same( 1, count( $mail ), 'The donor gets a receipt.' );
			assert_contains( '600123456789', (string) json_encode( $mail ), 'With the bank reference on it.' );
		},

		'a late decline does not reopen a donation already given up on' => static function (): void {
			global $wpdb;
			late_reset();
			$wpdb->update_result = 0;
			PSPGD_Payments::apply_report( late_donation( array( 'status' => 'abandoned' ) ), array( 'status' => 'failed' ) );
			assert_same( 0, count( $wpdb->queries ), 'Only money taken does.' );
		},

		'a charge settled late brings its subscription up to date' => static function (): void {
			global $wpdb;
			late_reset();
			$wpdb->rows = array( late_subscription(), late_donor(), late_subscription() );
			PSPGD_Payments::apply_report( late_donation(), array( 'status' => 'paid', 'reference' => 'x' ) );
			$write = late_writes( 'subscriptions' )[0];
			assert_same( 0, $write['data']['failed_payment_count'], 'Paid clears the failures.' );
			assert_same( 'active', (string) $write['where']['status'], 'On a subscription that is still running.' );

			late_reset();
			$wpdb->rows = array( late_subscription( array( 'failed_payment_count' => 0 ) ), late_subscription( array( 'failed_payment_count' => 1 ) ), late_donor() );
			PSPGD_Payments::apply_report( late_donation(), array( 'status' => 'failed' ) );
			assert_contains( 'failed_payment_count + 1', $wpdb->queries[0], 'A decline is counted.' );
			assert_contains( "'2026-09-20 10:00:00'", $wpdb->queries[0], 'And retried in three days.' );
			assert_same( 1, count( test_sent_mail() ), 'The donor is told.' );
		},

		'a cancelled subscription is left alone when its charge settles late' => static function (): void {
			global $wpdb;
			late_reset();
			$wpdb->rows = array( late_subscription( array( 'status' => 'cancelled' ) ) );
			PSPGD_Payments::apply_report( late_donation(), array( 'status' => 'failed' ) );
			assert_same( 0, count( $wpdb->queries ) + count( late_writes( 'subscriptions' ) ), 'No retry.' );
			assert_same( 0, count( test_sent_mail() ), 'And no email.' );
		},

		'a known donor is renamed only once the payment is confirmed' => static function (): void {
			global $wpdb;
			late_reset();
			$details    = array( 'first_name' => 'New', 'last_name' => 'Name', 'email' => 'donor@example.test', 'language' => 'en' );
			$wpdb->rows = array( late_donor() );
			assert_same( 3, PSPGD_Repository::upsert_donor( $details, false ), 'Recognised by email.' );
			assert_same( 0, count( $wpdb->updates ), 'And not changed.' );

			PSPGD_Payments::hold_donor_details( 101, $details );
			$wpdb->rows = array( late_donor(), late_donor(), late_donor() );
			PSPGD_Payments::apply_report( late_donation( array( 'type' => 'one_time', 'subscription_id' => 0 ) ), array( 'status' => 'paid' ) );
			assert_same( 'New', (string) late_writes( 'donors' )[0]['data']['first_name'], 'The new name comes with the payment.' );
		},

		'a donor is not erased while a charge is under way' => static function (): void {
			global $wpdb;
			late_reset();
			$wpdb->rows        = array( late_donor() );
			$wpdb->result_sets = array( array( late_subscription( array( 'status' => 'processing' ) ) ) );
			assert_true( PSPGD_Privacy::erase( 'donor@example.test' )['items_retained'], 'Same as an active one.' );
		},
	)
);
