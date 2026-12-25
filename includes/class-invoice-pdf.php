<?php
/**
 * The readable invoice: lays the model out on A4 and embeds the Factur-X (EN 16931) XML, which
 * makes the file a ZUGFeRD 2 / Factur-X hybrid invoice.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Invoice PDF.
 */
class Invoice_Pdf {

	const INK    = '#0E1433';
	const MUTED  = '#454C6B';
	const NAVY   = '#16215C';
	const RULE   = '#C9CEE6';
	const TINT   = '#F4F6FC';
	const LEFT   = 48;
	const RIGHT  = 547.28;
	const BOTTOM = 770;

	/**
	 * Document.
	 *
	 * @var Pdf
	 */
	private $pdf;

	/**
	 * Model.
	 *
	 * @var array
	 */
	private $m;

	/**
	 * Cursor from the top.
	 *
	 * @var float
	 */
	private $y = 0;

	/**
	 * Render the PDF/A-3 invoice with its XML.
	 *
	 * @param array $m Finalized model.
	 * @return string PDF bytes.
	 */
	public static function render( array $m ) {
		$r = new self();
		return $r->build( $m );
	}

	/**
	 * Amount for display.
	 *
	 * @param int $cents Cents.
	 * @return string
	 */
	private function money( $cents ) {
		$d = isset( $this->m['display'] ) ? $this->m['display'] : array();
		$n = number_format( $cents / 100, 2, isset( $d['decimal'] ) ? $d['decimal'] : '.', isset( $d['thousand'] ) ? $d['thousand'] : ',' );
		return $n . ' ' . $this->m['currency'];
	}

	/**
	 * Date for display.
	 *
	 * @param string $ymd Y-m-d.
	 * @return string
	 */
	private function date( $ymd ) {
		if ( '' === (string) $ymd ) {
			return '';
		}
		$fmt = isset( $this->m['display']['date_format'] ) ? $this->m['display']['date_format'] : 'Y-m-d';
		$ts  = strtotime( $ymd . ' 12:00:00 UTC' );
		if ( false === $ts ) {
			return '';
		}
		return function_exists( 'date_i18n' ) ? date_i18n( $fmt, $ts ) : gmdate( $fmt, $ts );
	}

	/**
	 * Build.
	 *
	 * @param array $m Model.
	 * @return string
	 */
	private function build( array $m ) {
		$this->m   = $m;
		$dir       = PAPERWING_DIR . 'assets/fonts/';
		$this->pdf = new Pdf(
			array(
				'regular' => $dir . 'Inter-Regular.ttf',
				'bold'    => $dir . 'Inter-Bold.ttf',
			)
		);
		$credit    = Model::CREDIT_NOTE === $m['type'];
		$title     = $credit ? __( 'Credit note', 'paperwing' ) : __( 'Invoice', 'paperwing' );

		$this->pdf->meta = array(
			'title'   => $title . ' ' . $m['number'],
			'author'  => $m['seller']['name'],
			'subject' => '',
			'created' => isset( $m['created'] ) ? (int) $m['created'] : strtotime( $m['issue_date'] . ' 12:00:00 UTC' ),
		);
		$this->pdf->add_page();
		$this->header( $title );
		$this->lines();
		$this->totals();
		$this->notes();
		$this->footers();

		$this->pdf->attach(
			'factur-x.xml',
			Cii::write( $m, 'facturx' ),
			array(
				'type'        => 'INVOICE',
				'version'     => '1.0',
				'conformance' => 'EN 16931',
			)
		);
		return $this->pdf->output( PAPERWING_DIR . 'assets/icc/sRGB-v2-micro.icc' );
	}

	/**
	 * New page if the next block would not fit.
	 *
	 * @param float $need Height needed.
	 * @return bool Whether a page was added.
	 */
	private function room( $need ) {
		if ( $this->y + $need <= self::BOTTOM ) {
			return false;
		}
		$this->pdf->add_page();
		$this->y = 60;
		return true;
	}

	/**
	 * Address lines of a party.
	 *
	 * @param array $p Party.
	 * @return string[]
	 */
	private static function address_lines( array $p ) {
		$a     = $p['address'];
		$lines = array_filter( array( $a['line1'], $a['line2'], trim( $a['postcode'] . ' ' . $a['city'] ), trim( $a['region'] . ' ' . $a['country'] ) ) );
		return array_values( $lines );
	}

	/**
	 * Seller block, title, meta and buyer.
	 *
	 * @param string $title Title.
	 */
	private function header( $title ) {
		$p = $this->pdf;
		$m = $this->m;
		$s = $m['seller'];

		$p->rect( 0, 0, Pdf::W, 6, self::NAVY );
		$y = 58;
		$p->text( self::LEFT, $y, '' !== $s['trading_name'] ? $s['trading_name'] : $s['name'], 'bold', 15, self::NAVY );
		$y += 16;
		if ( '' !== $s['trading_name'] && $s['trading_name'] !== $s['name'] ) {
			$p->text( self::LEFT, $y, $s['name'], 'regular', 8.5, self::MUTED );
			$y += 12;
		}
		foreach ( self::address_lines( $s ) as $l ) {
			$p->text( self::LEFT, $y, $l, 'regular', 8.5, self::MUTED );
			$y += 12;
		}
		foreach ( array( $s['contact']['email'], $s['contact']['phone'] ) as $l ) {
			if ( '' !== $l ) {
				$p->text( self::LEFT, $y, $l, 'regular', 8.5, self::MUTED );
				$y += 12;
			}
		}

		$p->text( self::RIGHT, 62, $title, 'bold', 22, self::INK, 'right' );
		$meta = array(
			( Model::CREDIT_NOTE === $m['type'] ? __( 'Credit note number', 'paperwing' ) : __( 'Invoice number', 'paperwing' ) ) => $m['number'],
			__( 'Date', 'paperwing' )             => $this->date( $m['issue_date'] ),
			__( 'Due date', 'paperwing' )         => Model::CREDIT_NOTE === $m['type'] ? '' : $this->date( $m['due_date'] ),
			__( 'Delivery date', 'paperwing' )    => $this->date( $m['delivery']['date'] ),
			__( 'Order', 'paperwing' )            => isset( $m['order_number'] ) ? (string) $m['order_number'] : '',
			__( 'Buyer reference', 'paperwing' )  => ( isset( $m['order_number'] ) ? (string) $m['order_number'] : '' ) !== $m['buyer_reference'] ? $m['buyer_reference'] : '',
			__( 'Corrects invoice', 'paperwing' ) => ! empty( $m['preceding']['number'] ) ? $m['preceding']['number'] : '',
		);
		$my   = 84;
		foreach ( $meta as $label => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			$p->text( 430, $my, $label, 'regular', 8.5, self::MUTED, 'right' );
			$p->text( self::RIGHT, $my, $value, 'bold', 8.5, self::INK, 'right' );
			$my += 13;
		}

		$y = max( $y, $my ) + 18;
		$b = $m['buyer'];
		$p->text( self::LEFT, $y, Model::CREDIT_NOTE === $m['type'] ? __( 'Credited to', 'paperwing' ) : __( 'Bill to', 'paperwing' ), 'bold', 8, self::MUTED );
		$y += 14;
		$p->text( self::LEFT, $y, $b['name'], 'bold', 10.5, self::INK );
		$y += 14;
		foreach ( self::address_lines( $b ) as $l ) {
			$p->text( self::LEFT, $y, $l, 'regular', 9, self::INK );
			$y += 12.5;
		}
		if ( '' !== $b['vat_id'] ) {
			/* translators: %s: VAT ID. */
			$p->text( self::LEFT, $y, sprintf( __( 'VAT ID: %s', 'paperwing' ), $b['vat_id'] ), 'regular', 9, self::INK );
			$y += 12.5;
		}

		$d = $m['delivery'];
		if ( ! empty( $d['address']['country'] ) ) {
			$dy = $y - 12.5 * ( count( self::address_lines( $b ) ) + ( '' !== $b['vat_id'] ? 1 : 0 ) ) - 28;
			$p->text( 300, $dy, __( 'Deliver to', 'paperwing' ), 'bold', 8, self::MUTED );
			$dy += 14;
			if ( '' !== $d['name'] ) {
				$p->text( 300, $dy, $d['name'], 'bold', 10.5, self::INK );
			}
			$dy += 14;
			foreach ( self::address_lines( array( 'address' => $d['address'] ) ) as $l ) {
				$p->text( 300, $dy, $l, 'regular', 9, self::INK );
				$dy += 12.5;
			}
			$y = max( $y, $dy );
		}
		$this->y = $y + 22;
	}

	/**
	 * Column x positions (right edges for numbers).
	 *
	 * @return array
	 */
	private static function cols() {
		return array(
			'desc'  => self::LEFT + 8,
			'qty'   => 340,
			'price' => 410,
			'vat'   => 462,
			'net'   => self::RIGHT - 8,
		);
	}

	/**
	 * Table header row.
	 */
	private function table_head() {
		$p = $this->pdf;
		$c = self::cols();
		$p->rect( self::LEFT, $this->y, self::RIGHT - self::LEFT, 22, self::TINT );
		$ty = $this->y + 14.5;
		$p->text( $c['desc'], $ty, __( 'Description', 'paperwing' ), 'bold', 8, self::MUTED );
		$p->text( $c['qty'], $ty, __( 'Qty', 'paperwing' ), 'bold', 8, self::MUTED, 'right' );
		$p->text( $c['price'], $ty, __( 'Unit price', 'paperwing' ), 'bold', 8, self::MUTED, 'right' );
		$p->text( $c['vat'], $ty, __( 'VAT', 'paperwing' ), 'bold', 8, self::MUTED, 'right' );
		$p->text( $c['net'], $ty, __( 'Net amount', 'paperwing' ), 'bold', 8, self::MUTED, 'right' );
		$this->y += 22;
	}

	/**
	 * VAT label for a line.
	 *
	 * @param string $cat  Category.
	 * @param float  $rate Rate.
	 * @return string
	 */
	private static function vat_label( $cat, $rate ) {
		if ( 'S' === $cat ) {
			return Model::decimal( $rate, 2 ) . '%';
		}
		return 'Z' === $cat ? '0%' : $cat;
	}

	/**
	 * Invoice lines.
	 */
	private function lines() {
		$p = $this->pdf;
		$c = self::cols();
		$this->table_head();
		foreach ( $this->m['lines'] as $l ) {
			$name  = $p->wrap( $l['name'], 'regular', 9, $c['qty'] - $c['desc'] - 50 );
			$extra = array();
			if ( '' !== (string) $l['sku'] ) {
				/* translators: %s: product SKU. */
				$extra[] = sprintf( __( 'SKU %s', 'paperwing' ), $l['sku'] );
			}
			if ( '' !== (string) $l['description'] ) {
				$extra = array_merge( $extra, $p->wrap( $l['description'], 'regular', 7.5, $c['qty'] - $c['desc'] - 50 ) );
			}
			$h = 10 + 12 * count( $name ) + 10 * count( $extra ) + 4;
			if ( $this->room( $h ) ) {
				$this->table_head();
			}
			$ty = $this->y + 15;
			foreach ( $name as $i => $t ) {
				$p->text( $c['desc'], $ty + 12 * $i, $t, 'regular', 9, self::INK );
			}
			$ey = $ty + 12 * count( $name ) - 1;
			foreach ( $extra as $i => $t ) {
				$p->text( $c['desc'], $ey + 10 * $i, $t, 'regular', 7.5, self::MUTED );
			}
			$p->text( $c['qty'], $ty, Model::decimal( $l['quantity'] ), 'regular', 9, self::INK, 'right' );
			$p->text( $c['price'], $ty, $this->money( (int) round( (float) $l['unit_price'] * 100 ) ), 'regular', 9, self::INK, 'right' );
			$p->text( $c['vat'], $ty, self::vat_label( $l['category'], $l['rate'] ), 'regular', 9, self::INK, 'right' );
			$p->text( $c['net'], $ty, $this->money( $l['net_cents'] ), 'regular', 9, self::INK, 'right' );
			$this->y += $h;
			$p->hline( self::LEFT, self::RIGHT, $this->y );
		}
		$this->y += 14;
	}

	/**
	 * One totals row.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param bool   $bold  Bold.
	 */
	private function total_row( $label, $value, $bold = false ) {
		$this->room( 16 );
		$size = $bold ? 10.5 : 9;
		$this->pdf->text( 430, $this->y + 10, $label, $bold ? 'bold' : 'regular', $size, $bold ? self::INK : self::MUTED, 'right' );
		$this->pdf->text( self::RIGHT - 8, $this->y + 10, $value, $bold ? 'bold' : 'regular', $size, self::INK, 'right' );
		$this->y += $bold ? 18 : 14;
	}

	/**
	 * Allowances, charges, VAT breakdown and totals.
	 */
	private function totals() {
		$m = $this->m;
		$t = $m['totals'];
		$this->total_row( __( 'Sum of lines', 'paperwing' ), $this->money( $t['lines'] ) );
		foreach ( $m['allowances'] as $a ) {
			$this->total_row( ( '' !== $a['reason'] ? $a['reason'] : __( 'Discount', 'paperwing' ) ) . ' (' . self::vat_label( $a['category'], $a['rate'] ) . ')', '-' . $this->money( $a['amount_cents'] ) );
		}
		foreach ( $m['charges'] as $c ) {
			$this->total_row( ( '' !== $c['reason'] ? $c['reason'] : __( 'Charge', 'paperwing' ) ) . ' (' . self::vat_label( $c['category'], $c['rate'] ) . ')', $this->money( $c['amount_cents'] ) );
		}
		$this->total_row( __( 'Total without VAT', 'paperwing' ), $this->money( $t['exclusive'] ) );
		foreach ( $m['breakdown'] as $g ) {
			if ( 'S' === $g['category'] ) {
				/* translators: 1: VAT rate, 2: taxable amount. */
				$label = sprintf( __( 'VAT %1$s of %2$s', 'paperwing' ), Model::decimal( $g['rate'], 2 ) . '%', $this->money( $g['taxable'] ) );
			} else {
				/* translators: 1: VAT category code, 2: taxable amount. */
				$label = sprintf( __( 'VAT %1$s on %2$s', 'paperwing' ), self::vat_label( $g['category'], 0 ), $this->money( $g['taxable'] ) );
			}
			$this->total_row( $label, $this->money( $g['tax'] ) );
		}
		if ( $t['rounding'] ) {
			$this->total_row( __( 'Rounding', 'paperwing' ), $this->money( $t['rounding'] ) );
		}
		$this->room( 26 );
		$this->pdf->hline( 300, self::RIGHT, $this->y + 2, self::INK, 0.8 );
		$this->y += 6;
		$this->total_row( __( 'Total', 'paperwing' ), $this->money( $t['inclusive'] + $t['rounding'] ), true );
		if ( $t['prepaid'] ) {
			$this->total_row( __( 'Paid', 'paperwing' ), '-' . $this->money( $t['prepaid'] ) );
			$this->total_row( __( 'Amount due', 'paperwing' ), $this->money( $t['payable'] ), true );
		}
		$this->y += 10;
	}

	/**
	 * Exemption reasons, payment details and notes.
	 */
	private function notes() {
		$p     = $this->pdf;
		$m     = $this->m;
		$block = array();
		foreach ( $m['breakdown'] as $g ) {
			if ( '' !== $g['reason'] ) {
				$block[] = $g['category'] . ': ' . $g['reason'];
			}
		}
		$pay = $m['payment'];
		if ( '' !== $pay['iban'] && $m['totals']['payable'] > 0 ) {
			/* translators: 1: IBAN, 2: BIC. */
			$block[] = trim( sprintf( __( 'Bank transfer to IBAN %1$s %2$s', 'paperwing' ), chunk_split( str_replace( ' ', '', $pay['iban'] ), 4, ' ' ), '' !== $pay['bic'] ? '(BIC ' . $pay['bic'] . ')' : '' ) );
			/* translators: %s: payment reference. */
			$block[] = sprintf( __( 'Payment reference: %s', 'paperwing' ), $pay['reference'] );
		}
		if ( '' !== $m['payment_terms'] ) {
			$block[] = $m['payment_terms'];
		}
		if ( '' !== $m['note'] ) {
			$block[] = $m['note'];
		}
		foreach ( $block as $text ) {
			foreach ( $p->wrap( $text, 'regular', 8.5, self::RIGHT - self::LEFT ) as $l ) {
				$this->room( 12 );
				$p->text( self::LEFT, $this->y + 9, $l, 'regular', 8.5, self::INK );
				$this->y += 12;
			}
			$this->y += 3;
		}
	}

	/**
	 * Footer on every page: legal details, page number, a note about the embedded data.
	 */
	private function footers() {
		$p     = $this->pdf;
		$s     = $this->m['seller'];
		$legal = array_filter(
			array(
				$s['name'],
				'' !== $s['vat_id'] ? sprintf( /* translators: %s: VAT ID. */ __( 'VAT ID %s', 'paperwing' ), $s['vat_id'] ) : '',
				'' !== $s['tax_number'] ? sprintf( /* translators: %s: tax number. */ __( 'Tax number %s', 'paperwing' ), $s['tax_number'] ) : '',
				'' !== $s['legal_id'] && '' === $s['legal_info'] ? sprintf( /* translators: %s: company registration number. */ __( 'Company number %s', 'paperwing' ), $s['legal_id'] ) : '',
			)
		);
		$lines = $p->wrap( implode( ' · ', $legal ), 'regular', 7.5, 400 );
		if ( '' !== $s['legal_info'] ) {
			$lines = array_merge( $lines, $p->wrap( $s['legal_info'], 'regular', 7.5, 400 ) );
		}
		$lines[] = __( 'This PDF carries the invoice data as Factur-X / ZUGFeRD (EN 16931).', 'paperwing' );
		$n       = $p->page_count();
		for ( $i = 0; $i < $n; $i++ ) {
			$p->set_page( $i );
			$p->hline( self::LEFT, self::RIGHT, 790, self::RULE );
			$y = 802;
			foreach ( array_slice( $lines, 0, 3 ) as $l ) {
				$p->text( self::LEFT, $y, $l, 'regular', 7.5, self::MUTED );
				$y += 10;
			}
			/* translators: 1: page number, 2: number of pages. */
			$p->text( self::RIGHT, 802, sprintf( __( 'Page %1$d of %2$d', 'paperwing' ), $i + 1, $n ), 'regular', 7.5, self::MUTED, 'right' );
		}
	}
}
