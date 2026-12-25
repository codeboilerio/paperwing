<?php
/**
 * UBL 2.1 writer: Peppol BIS Billing 3.0 and XRechnung 3.0 (UBL syntax), invoices and credit notes.
 * Written from the OASIS UBL 2.1 schema, EN 16931-3-2 and the Peppol BIS Billing 3.0 specification.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * UBL writer.
 */
class Ubl {

	const PEPPOL_CUSTOMIZATION    = 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0';
	const XRECHNUNG_CUSTOMIZATION = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';
	const PROFILE                 = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';

	/**
	 * Builder.
	 *
	 * @var Xml
	 */
	private $x;

	/**
	 * Model.
	 *
	 * @var array
	 */
	private $m;

	/**
	 * Write a document.
	 *
	 * @param array  $m       Finalized model.
	 * @param string $profile peppol or xrechnung.
	 * @return string XML.
	 */
	public static function write( array $m, $profile = 'peppol' ) {
		$w = new self();
		return $w->build( $m, $profile );
	}

	/**
	 * Build.
	 *
	 * @param array  $m       Model.
	 * @param string $profile Profile.
	 * @return string
	 */
	private function build( array $m, $profile ) {
		$this->m = $m;
		$credit  = Model::CREDIT_NOTE === $m['type'];
		$root_ns = $credit ? 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2' : 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
		$this->x = new Xml(
			array(
				''    => $root_ns,
				'cac' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
				'cbc' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
			)
		);
		$x       = $this->x;
		$r       = $x->root( $credit ? 'CreditNote' : 'Invoice' );
		$cur     = $m['currency'];

		$x->add( $r, 'cbc:CustomizationID', 'xrechnung' === $profile ? self::XRECHNUNG_CUSTOMIZATION : self::PEPPOL_CUSTOMIZATION );
		$x->add( $r, 'cbc:ProfileID', self::PROFILE );
		$x->add( $r, 'cbc:ID', $m['number'] );
		$x->add( $r, 'cbc:IssueDate', $m['issue_date'] );
		if ( ! $credit ) {
			$x->add( $r, 'cbc:DueDate', $m['due_date'] );
		}
		$x->add( $r, $credit ? 'cbc:CreditNoteTypeCode' : 'cbc:InvoiceTypeCode', $m['type'] );
		$x->add( $r, 'cbc:Note', $m['note'] );
		$x->add( $r, 'cbc:DocumentCurrencyCode', $cur );
		$x->add( $r, 'cbc:BuyerReference', $m['buyer_reference'] );
		if ( '' !== (string) $m['order_reference'] ) {
			$o = $x->add( $r, 'cac:OrderReference' );
			$x->add( $o, 'cbc:ID', $m['order_reference'] );
		}
		if ( ! empty( $m['preceding']['number'] ) ) {
			$b  = $x->add( $r, 'cac:BillingReference' );
			$id = $x->add( $b, 'cac:InvoiceDocumentReference' );
			$x->add( $id, 'cbc:ID', $m['preceding']['number'] );
			$x->add( $id, 'cbc:IssueDate', isset( $m['preceding']['date'] ) ? $m['preceding']['date'] : '' );
		}

		$this->party( $x->add( $r, 'cac:AccountingSupplierParty' ), $m['seller'], true );
		$this->party( $x->add( $r, 'cac:AccountingCustomerParty' ), $m['buyer'], false );

		$d = $m['delivery'];
		if ( '' !== $d['date'] || ! empty( $d['address']['country'] ) ) {
			$del = $x->add( $r, 'cac:Delivery' );
			$x->add( $del, 'cbc:ActualDeliveryDate', $d['date'] );
			if ( ! empty( $d['address']['country'] ) ) {
				$loc = $x->add( $del, 'cac:DeliveryLocation' );
				$this->address( $x->add( $loc, 'cac:Address' ), $d['address'] );
				if ( '' !== $d['name'] ) {
					$dp = $x->add( $del, 'cac:DeliveryParty' );
					$pn = $x->add( $dp, 'cac:PartyName' );
					$x->add( $pn, 'cbc:Name', $d['name'] );
				}
			}
		}

		$p  = $m['payment'];
		$pm = $x->add( $r, 'cac:PaymentMeans' );
		$x->add( $pm, 'cbc:PaymentMeansCode', $p['code'] );
		if ( $credit && '' !== $m['due_date'] ) {
			$x->add( $pm, 'cbc:PaymentDueDate', $m['due_date'] );
		}
		$x->add( $pm, 'cbc:PaymentID', $p['reference'] );
		if ( '' !== $p['iban'] ) {
			$acc = $x->add( $pm, 'cac:PayeeFinancialAccount' );
			$x->add( $acc, 'cbc:ID', str_replace( ' ', '', strtoupper( $p['iban'] ) ) );
			$x->add( $acc, 'cbc:Name', $p['account_name'] );
			if ( '' !== $p['bic'] ) {
				$br = $x->add( $acc, 'cac:FinancialInstitutionBranch' );
				$x->add( $br, 'cbc:ID', strtoupper( $p['bic'] ) );
			}
		}
		if ( '' !== $m['payment_terms'] ) {
			$pt = $x->add( $r, 'cac:PaymentTerms' );
			$x->add( $pt, 'cbc:Note', $m['payment_terms'] );
		}

		foreach ( array(
			'allowances' => 'false',
			'charges'    => 'true',
		) as $key => $flag ) {
			foreach ( $m[ $key ] as $ac ) {
				$a = $x->add( $r, 'cac:AllowanceCharge' );
				$x->add( $a, 'cbc:ChargeIndicator', $flag );
				$x->add( $a, 'cbc:AllowanceChargeReason', '' !== $ac['reason'] ? $ac['reason'] : ( 'true' === $flag ? 'Charge' : 'Discount' ) );
				$x->add( $a, 'cbc:Amount', Model::money( $ac['amount_cents'] ), array( 'currencyID' => $cur ) );
				$this->category( $a, 'cac:TaxCategory', $ac['category'], $ac['rate'] );
			}
		}

		$tt = $x->add( $r, 'cac:TaxTotal' );
		$x->add( $tt, 'cbc:TaxAmount', Model::money( $m['totals']['vat'] ), array( 'currencyID' => $cur ) );
		foreach ( $m['breakdown'] as $g ) {
			$st = $x->add( $tt, 'cac:TaxSubtotal' );
			$x->add( $st, 'cbc:TaxableAmount', Model::money( $g['taxable'] ), array( 'currencyID' => $cur ) );
			$x->add( $st, 'cbc:TaxAmount', Model::money( $g['tax'] ), array( 'currencyID' => $cur ) );
			$this->category( $st, 'cac:TaxCategory', $g['category'], $g['rate'], $g['reason_code'], $g['reason'] );
		}

		$t   = $m['totals'];
		$lmt = $x->add( $r, 'cac:LegalMonetaryTotal' );
		$x->add( $lmt, 'cbc:LineExtensionAmount', Model::money( $t['lines'] ), array( 'currencyID' => $cur ) );
		$x->add( $lmt, 'cbc:TaxExclusiveAmount', Model::money( $t['exclusive'] ), array( 'currencyID' => $cur ) );
		$x->add( $lmt, 'cbc:TaxInclusiveAmount', Model::money( $t['inclusive'] ), array( 'currencyID' => $cur ) );
		if ( $t['allowances'] ) {
			$x->add( $lmt, 'cbc:AllowanceTotalAmount', Model::money( $t['allowances'] ), array( 'currencyID' => $cur ) );
		}
		if ( $t['charges'] ) {
			$x->add( $lmt, 'cbc:ChargeTotalAmount', Model::money( $t['charges'] ), array( 'currencyID' => $cur ) );
		}
		if ( $t['prepaid'] ) {
			$x->add( $lmt, 'cbc:PrepaidAmount', Model::money( $t['prepaid'] ), array( 'currencyID' => $cur ) );
		}
		if ( $t['rounding'] ) {
			$x->add( $lmt, 'cbc:PayableRoundingAmount', Model::money( $t['rounding'] ), array( 'currencyID' => $cur ) );
		}
		$x->add( $lmt, 'cbc:PayableAmount', Model::money( $t['payable'] ), array( 'currencyID' => $cur ) );

		foreach ( $m['lines'] as $l ) {
			$line = $x->add( $r, $credit ? 'cac:CreditNoteLine' : 'cac:InvoiceLine' );
			$x->add( $line, 'cbc:ID', $l['id'] );
			$x->add( $line, $credit ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity', Model::decimal( $l['quantity'] ), array( 'unitCode' => $l['unit_code'] ) );
			$x->add( $line, 'cbc:LineExtensionAmount', Model::money( $l['net_cents'] ), array( 'currencyID' => $cur ) );
			$item = $x->add( $line, 'cac:Item' );
			$x->add( $item, 'cbc:Description', $l['description'] );
			$x->add( $item, 'cbc:Name', '' !== $l['name'] ? $l['name'] : 'Item' );
			if ( '' !== (string) $l['sku'] ) {
				$si = $x->add( $item, 'cac:SellersItemIdentification' );
				$x->add( $si, 'cbc:ID', $l['sku'] );
			}
			$this->category( $item, 'cac:ClassifiedTaxCategory', $l['category'], $l['rate'] );
			$price = $x->add( $line, 'cac:Price' );
			$x->add( $price, 'cbc:PriceAmount', $l['unit_price'], array( 'currencyID' => $cur ) );
		}

		return $x->save();
	}

	/**
	 * A tax category element.
	 *
	 * @param \DOMElement $node  Parent.
	 * @param string      $name    Element name.
	 * @param string      $cat     Category code.
	 * @param float       $rate    Rate.
	 * @param string      $ex_code Exemption reason code.
	 * @param string      $ex_text Exemption reason.
	 */
	private function category( \DOMElement $node, $name, $cat, $rate, $ex_code = '', $ex_text = '' ) {
		$x = $this->x;
		$c = $x->add( $node, $name );
		$x->add( $c, 'cbc:ID', $cat );
		if ( 'O' !== $cat ) {
			$x->add( $c, 'cbc:Percent', Model::decimal( $rate, 2 ) );
		}
		$x->add( $c, 'cbc:TaxExemptionReasonCode', $ex_code );
		$x->add( $c, 'cbc:TaxExemptionReason', $ex_text );
		$ts = $x->add( $c, 'cac:TaxScheme' );
		$x->add( $ts, 'cbc:ID', 'VAT' );
	}

	/**
	 * Postal address children.
	 *
	 * @param \DOMElement $el Address element.
	 * @param array       $a  Address.
	 */
	private function address( \DOMElement $el, array $a ) {
		$x = $this->x;
		$x->add( $el, 'cbc:StreetName', $a['line1'] );
		$x->add( $el, 'cbc:AdditionalStreetName', $a['line2'] );
		$x->add( $el, 'cbc:CityName', $a['city'] );
		$x->add( $el, 'cbc:PostalZone', $a['postcode'] );
		$x->add( $el, 'cbc:CountrySubentity', $a['region'] );
		$c = $x->add( $el, 'cac:Country' );
		$x->add( $c, 'cbc:IdentificationCode', $a['country'] );
	}

	/**
	 * Seller or buyer party.
	 *
	 * @param \DOMElement $wrap   AccountingSupplierParty or AccountingCustomerParty.
	 * @param array       $p      Party.
	 * @param bool        $seller Whether this is the seller.
	 */
	private function party( \DOMElement $wrap, array $p, $seller ) {
		$x     = $this->x;
		$party = $x->add( $wrap, 'cac:Party' );
		$x->add( $party, 'cbc:EndpointID', $p['endpoint_id'], array( 'schemeID' => $p['endpoint_scheme'] ) );
		if ( '' !== $p['legal_id'] && '' !== $p['legal_scheme'] && $seller ) {
			$pi = $x->add( $party, 'cac:PartyIdentification' );
			$x->add( $pi, 'cbc:ID', $p['legal_id'], array( 'schemeID' => $p['legal_scheme'] ) );
		}
		if ( '' !== $p['trading_name'] ) {
			$pn = $x->add( $party, 'cac:PartyName' );
			$x->add( $pn, 'cbc:Name', $p['trading_name'] );
		}
		$this->address( $x->add( $party, 'cac:PostalAddress' ), $p['address'] );
		if ( '' !== $p['vat_id'] ) {
			$pts = $x->add( $party, 'cac:PartyTaxScheme' );
			$x->add( $pts, 'cbc:CompanyID', $p['vat_id'] );
			$ts = $x->add( $pts, 'cac:TaxScheme' );
			$x->add( $ts, 'cbc:ID', 'VAT' );
		}
		if ( $seller && '' !== $p['tax_number'] ) {
			$pts = $x->add( $party, 'cac:PartyTaxScheme' );
			$x->add( $pts, 'cbc:CompanyID', $p['tax_number'] );
			$ts = $x->add( $pts, 'cac:TaxScheme' );
			$x->add( $ts, 'cbc:ID', 'FC' );
		}
		$le = $x->add( $party, 'cac:PartyLegalEntity' );
		$x->add( $le, 'cbc:RegistrationName', $p['name'] );
		$x->add( $le, 'cbc:CompanyID', $p['legal_id'], array( 'schemeID' => $p['legal_scheme'] ) );
		if ( $seller ) {
			$x->add( $le, 'cbc:CompanyLegalForm', $p['legal_info'] );
		}
		$c = $p['contact'];
		if ( '' !== $c['name'] || '' !== $c['phone'] || '' !== $c['email'] ) {
			$ct = $x->add( $party, 'cac:Contact' );
			$x->add( $ct, 'cbc:Name', $c['name'] );
			$x->add( $ct, 'cbc:Telephone', $c['phone'] );
			$x->add( $ct, 'cbc:ElectronicMail', $c['email'] );
		}
	}
}
