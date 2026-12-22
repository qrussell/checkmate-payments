<?php
/**
 * The online payment provider base class.
 *
 * Each provider is a Chkm_Pay_Gateway: its settings fields, how to start a
 * checkout for a registration and how to check whether it was paid. People
 * always pay on the provider's own page or in its own secure fields, so card
 * numbers never reach the site. Add another provider with the
 * chkm_pay_gateways filter.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/**
 * One online payment provider.
 */
abstract class Chkm_Pay_Gateway {

	/**
	 * Key, e.g. stripe. Used in settings ("stripe_secret") and as the activity's method.
	 *
	 * @return string
	 */
	abstract public function key();

	/**
	 * Name people know it by, e.g. Stripe.
	 *
	 * @return string
	 */
	abstract public function name();

	/**
	 * The choice in the activity form, e.g. "Stripe: card, Apple Pay and Google Pay".
	 *
	 * @return string
	 */
	abstract public function choice();

	/**
	 * Settings fields: key => label, type (text, secret or check), help, required.
	 *
	 * @return array<string, array>
	 */
	abstract public function fields();

	/**
	 * Start paying: where to send the person.
	 *
	 * @param object $event Event row.
	 * @param object $reg   Registration row.
	 * @param int    $cents Amount due.
	 * @param string $back  Where the provider sends the person back to.
	 * @return array{session: string, redirect?: string, html?: string}|WP_Error
	 */
	abstract public function start( $event, $reg, $cents, $back );

	/**
	 * Check a checkout: paid, and with how much.
	 *
	 * @param object $event   Event row.
	 * @param object $reg     Registration row.
	 * @param string $session The checkout started with start().
	 * @param array  $query   The return link's query (provider's parameters).
	 * @return array{ref: string, cents: int}|null|WP_Error Paid, not (yet) paid, or failed.
	 */
	abstract public function check( $event, $reg, $session, array $query );

	/**
	 * Text of the Pay button.
	 *
	 * @return string
	 */
	public function button() {
		/* translators: %s: payment provider */
		return sprintf( __( 'Pay with %s', 'checkmate-payments' ), $this->name() );
	}

	/**
	 * Line under the Pay button.
	 *
	 * @return string
	 */
	public function note() {
		/* translators: %s: payment provider */
		return sprintf( __( 'You pay on %s\'s secure page, then come back here.', 'checkmate-payments' ), $this->name() );
	}

	/**
	 * One of this provider's saved settings.
	 *
	 * @param string $field Field key.
	 * @return string
	 */
	public function setting( $field ) {
		return (string) ( chkm_pay_settings()[ $this->key() . '_' . $field ] ?? '' );
	}

	/**
	 * Whether every required field is filled in.
	 *
	 * @return bool
	 */
	public function connected() {
		foreach ( $this->fields() as $field => $spec ) {
			if ( ! empty( $spec['required'] ) && '' === $this->setting( $field ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether the test (sandbox) mode is ticked.
	 *
	 * @return bool
	 */
	public function sandbox() {
		return '1' === $this->setting( 'sandbox' );
	}

	/**
	 * Look up refunds and disputes of a payment made through this provider.
	 * Providers that can't be asked return null, and staff untick Paid by hand.
	 *
	 * @param string $ref The payment's id at the provider (paid_ref).
	 * @return array{refunded?: int, disputed?: bool, lost?: bool}|null|WP_Error
	 *         refunded: cents given back in all; disputed: a chargeback is open;
	 *         lost: a chargeback was lost. Null when it can't be looked up.
	 */
	public function refunds( $ref ) {
		return null;
	}

	/**
	 * Extra lines for the settings (e.g. a webhook address).
	 *
	 * @return string[]
	 */
	public function setup_notes() {
		return array();
	}
}
