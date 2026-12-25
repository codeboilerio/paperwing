<?php
/**
 * Empty stored values never show up as 1 January 1970 or as an empty list entry.
 *
 * @package Paperwing
 */

use Paperwing\Admin_UI;
use PHPUnit\Framework\TestCase;

class AdminUiTest extends TestCase {

	public function test_empty_or_unreadable_date_is_empty_not_1970() {
		foreach ( array( '', '   ', null, false, array(), 'not a date' ) as $v ) {
			$this->assertSame( '', Admin_UI::date( $v ), var_export( $v, true ) );
		}
	}

	public function test_real_date_is_formatted() {
		$this->assertSame( 'December 11, 2026', Admin_UI::date( '2026-12-11' ) );
	}

	public function test_filled_drops_empty_entries() {
		$this->assertSame( array(), Admin_UI::filled( '' ) );
		$this->assertSame( array(), Admin_UI::filled( array( '' ) ) );
		$this->assertSame( array(), Admin_UI::filled( null ) );
		$this->assertSame( array( 'processing', 'completed' ), Admin_UI::filled( array( 'processing', '', 'completed' ) ) );
	}
}
