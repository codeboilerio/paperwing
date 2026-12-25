<?php
/**
 * Model totals, VAT breakdown and rounding.
 *
 * @package Paperwing
 */

use Paperwing\Model;
use PHPUnit\Framework\TestCase;

class ModelTest extends TestCase {

	private function fx( $name ) {
		return Model::finalize( paperwing_fixtures()[ $name ] );
	}

	public function test_cents_and_money() {
		$this->assertSame( 1999, Model::cents( '19.99' ) );
		$this->assertSame( 1999, Model::cents( 19.985 ) );
		$this->assertSame( -500, Model::cents( -5 ) );
		$this->assertSame( '19.99', Model::money( 1999 ) );
		$this->assertSame( '-0.05', Model::money( -5 ) );
	}

	public function test_mixed_rates_breakdown_per_rate() {
		$m     = $this->fx( 'be-b2b-mixed-rates' );
		$rates = array();
		foreach ( $m['breakdown'] as $b ) {
			$rates[ $b['category'] . (string) $b['rate'] ] = $b;
		}
		$this->assertArrayHasKey( 'S21', $rates );
		$this->assertArrayHasKey( 'S6', $rates );
		$sum = 0;
		foreach ( $m['breakdown'] as $b ) {
			$sum += $b['tax'];
		}
		$this->assertSame( $m['totals']['vat'], $sum );
		$this->assertSame( $m['totals']['exclusive'] + $m['totals']['vat'], $m['totals']['inclusive'] );
		$this->assertSame( 27168, $m['totals']['payable'] );
	}

	public function test_exclusive_is_lines_minus_allowances_plus_charges() {
		foreach ( paperwing_fixtures() as $name => $raw ) {
			$m = Model::finalize( $raw );
			$t = $m['totals'];
			$this->assertSame( $t['lines'] - $t['allowances'] + $t['charges'], $t['exclusive'], $name );
			$this->assertSame( $t['inclusive'] - $t['prepaid'] + $t['rounding'], $t['payable'], $name );
		}
	}

	public function test_rounding_keeps_total_equal_to_paid() {
		$m = $this->fx( 'be-b2c-rounding' );
		$this->assertSame( 1, $m['totals']['rounding'] );
		$this->assertSame( 1500, $m['totals']['inclusive'] + $m['totals']['rounding'] );
	}

	public function test_large_difference_is_not_hidden_as_rounding() {
		$raw                         = paperwing_fixtures()['be-b2c-rounding'];
		$raw['expected_total_cents'] = 2000;
		$m                           = Model::finalize( $raw );
		$this->assertSame( 0, $m['totals']['rounding'] );
	}

	public function test_paid_order_has_nothing_due() {
		$m = $this->fx( 'de-fr-intra-community' );
		$this->assertSame( 0, $m['totals']['payable'] );
		$this->assertSame( $m['totals']['inclusive'], $m['totals']['prepaid'] );
	}

	public function test_exempt_categories_carry_reason_codes() {
		$m = $this->fx( 'de-fr-intra-community' );
		$this->assertSame( 'K', $m['breakdown'][0]['category'] );
		$this->assertSame( 0, $m['breakdown'][0]['tax'] );
		$this->assertSame( 'VATEX-EU-IC', $m['breakdown'][0]['reason_code'] );
		$ae = $this->fx( 'be-nl-reverse-charge' );
		$this->assertSame( 'VATEX-EU-AE', $ae['breakdown'][0]['reason_code'] );
		$g = $this->fx( 'de-ch-export' );
		$this->assertSame( 'VATEX-EU-G', $g['breakdown'][0]['reason_code'] );
	}

	public function test_check_flags_missing_data() {
		$raw                     = paperwing_fixtures()['be-nl-reverse-charge'];
		$raw['buyer']['vat_id']  = '';
		$raw['seller']['name']   = '';
		$rules                   = array_column( Model::check( Model::finalize( $raw ), 'peppol' ), 'rule' );
		$this->assertContains( 'BR-AE-02', $rules );
		$this->assertContains( 'BR-06', $rules );
	}

	public function test_check_passes_on_valid_fixtures() {
		foreach ( array( 'be-b2b-mixed-rates', 'de-b2g-xrechnung', 'be-credit-note' ) as $name ) {
			$errors = array_filter(
				Model::check( $this->fx( $name ), 'peppol' ),
				function ( $c ) {
					return 'error' === $c['level'];
				}
			);
			$this->assertSame( array(), array_values( $errors ), $name );
		}
	}
}
