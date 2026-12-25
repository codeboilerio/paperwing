<?php
/**
 * UN/CEFACT Cross Industry Invoice (D16B) writer: XRechnung 3.0 (CII syntax) and the
 * ZUGFeRD 2 / Factur-X EN 16931 profile. Written from EN 16931-3-3 and the Factur-X specification.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * CII writer.
 */
class Cii {

	const FACTURX_GUIDELINE   = 'urn:cen.eu:en16931:2017';
	const XRECHNUNG_GUIDELINE = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';

	/**
	 * Builder.
	 *
	 * @var Xml
	 */
	private $x;

	/**
	 * Write a document.
	 *
	 * @param array  $m       Finalized model.
	 * @param string $profile facturx or xrechnung.
	 * @return string XML.
	 */
	public static function write( array $m, $profile = 'facturx' ) {
		$w = new self();
		return $w->build( $m, $profile );
	}

	/**
	 * Date in format 102 (CCYYMMDD).
	 *
	 * @param string $ymd Y-m-d.
	 * @return string
	 */
	private static function d( $ymd ) {
		return str_replace( '-', '', (string) $ymd );
	}

	/**
	 * Build.
	 *
	 * @param array  $m       Model.
	 * @param string $profile Profile.
	 * @return string
	 */
	private function build( array $m, $profile ) {
		$this->x = new Xml(
			array(
				'rsm' => 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100',
				'ram' => 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100',
				'qdt' => 'urn:un:unece:uncefact:data:standard:QualifiedDataType:100',
				'udt' => 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100',
			)
		);
		$x       = $this->x;
		$cur     = $m['currency'];
		$r       = $x->root( 'rsm:CrossIndustryInvoice' );

		$ctx = $x->add( $r, 'rsm:ExchangedDocumentContext' );
		$bp  = $x->add( $ctx, 'ram:BusinessProcessSpecifiedDocumentContextParameter' );
		$x->add( $bp, 'ram:ID', Ubl::PROFILE );
		$gl = $x->add( $ctx, 'ram:GuidelineSpecifiedDocumentContextParameter' );
		$x->add( $gl, 'ram:ID', 'xrechnung' === $profile ? self::XRECHNUNG_GUIDELINE : self::FACTURX_GUIDELINE );

		$doc = $x->add( $r, 'rsm:ExchangedDocument' );
		$x->add( $doc, 'ram:ID', $m['number'] );
		$x->add( $doc, 'ram:TypeCode', $m['type'] );
		$idt = $x->add( $doc, 'ram:IssueDateTime' );
		$x->add( $idt, 'udt:DateTimeString', self::d( $m['issue_date'] ), array( 'format' => '102' ) );
		if ( '' !== $m['note'] ) {
			$n = $x->add( $doc, 'ram:IncludedNote' );
			$x->add( $n, 'ram:Content', $m['note'] );
		}

		$tx = $x->add( $r, 'rsm:SupplyChainTradeTransaction' );

		foreach ( $m['lines'] as $l ) {
			$li = $x->add( $tx, 'ram:IncludedSupplyChainTradeLineItem' );
			$ad = $x->add( $li, 'ram:AssociatedDocumentLineDocument' );
			$x->add( $ad, 'ram:LineID', $l['id'] );
			$pr = $x->add( $li, 'ram:SpecifiedTradeProduct' );
			$x->add( $pr, 'ram:SellerAssignedID', $l['sku'] );
			$x->add( $pr, 'ram:Name', '' !== $l['name'] ? $l['name'] : 'Item' );
			$x->add( $pr, 'ram:Description', $l['description'] );
			$ag = $x->add( $li, 'ram:SpecifiedLineTradeAgreement' );
			$np = $x->add( $ag, 'ram:NetPriceProductTradePrice' );
			$x->add( $np, 'ram:ChargeAmount', $l['unit_price'] );
			$dl = $x->add( $li, 'ram:SpecifiedLineTradeDelivery' );
			$x->add( $dl, 'ram:BilledQuantity', Model::decimal( $l['quantity'] ), array( 'unitCode' => $l['unit_code'] ) );
			$st = $x->add( $li, 'ram:SpecifiedLineTradeSettlement' );
			$tt = $x->add( $st, 'ram:ApplicableTradeTax' );
			$x->add( $tt, 'ram:TypeCode', 'VAT' );
			$x->add( $tt, 'ram:CategoryCode', $l['category'] );
			if ( 'O' !== $l['category'] ) {
				$x->add( $tt, 'ram:RateApplicablePercent', Model::decimal( $l['rate'], 2 ) );
			}
			$sm = $x->add( $st, 'ram:SpecifiedTradeSettlementLineMonetarySummation' );
			$x->add( $sm, 'ram:LineTotalAmount', Model::money( $l['net_cents'] ) );
		}

		$ag = $x->add( $tx, 'ram:ApplicableHeaderTradeAgreement' );
		$x->add( $ag, 'ram:BuyerReference', $m['buyer_reference'] );
		$this->party( $x->add( $ag, 'ram:SellerTradeParty' ), $m['seller'], true );
		$this->party( $x->add( $ag, 'ram:BuyerTradeParty' ), $m['buyer'], false );
		if ( '' !== (string) $m['order_reference'] ) {
			$or = $x->add( $ag, 'ram:BuyerOrderReferencedDocument' );
			$x->add( $or, 'ram:IssuerAssignedID', $m['order_reference'] );
		}

		$de = $x->add( $tx, 'ram:ApplicableHeaderTradeDelivery' );
		$d  = $m['delivery'];
		if ( ! empty( $d['address']['country'] ) ) {
			$sh = $x->add( $de, 'ram:ShipToTradeParty' );
			$x->add( $sh, 'ram:Name', $d['name'] );
			$this->address( $x->add( $sh, 'ram:PostalTradeAddress' ), $d['address'] );
		}
		if ( '' !== $d['date'] ) {
			$ev = $x->add( $de, 'ram:ActualDeliverySupplyChainEvent' );
			$oc = $x->add( $ev, 'ram:OccurrenceDateTime' );
			$x->add( $oc, 'udt:DateTimeString', self::d( $d['date'] ), array( 'format' => '102' ) );
		}

		$se = $x->add( $tx, 'ram:ApplicableHeaderTradeSettlement' );
		$p  = $m['payment'];
		$x->add( $se, 'ram:PaymentReference', $p['reference'] );
		$x->add( $se, 'ram:InvoiceCurrencyCode', $cur );
		$pm = $x->add( $se, 'ram:SpecifiedTradeSettlementPaymentMeans' );
		$x->add( $pm, 'ram:TypeCode', $p['code'] );
		if ( '' !== $p['iban'] ) {
			$acc = $x->add( $pm, 'ram:PayeePartyCreditorFinancialAccount' );
			$x->add( $acc, 'ram:IBANID', str_replace( ' ', '', strtoupper( $p['iban'] ) ) );
			$x->add( $acc, 'ram:AccountName', $p['account_name'] );
			if ( '' !== $p['bic'] ) {
				$fi = $x->add( $pm, 'ram:PayeeSpecifiedCreditorFinancialInstitution' );
				$x->add( $fi, 'ram:BICID', strtoupper( $p['bic'] ) );
			}
		}
		foreach ( $m['breakdown'] as $g ) {
			$t = $x->add( $se, 'ram:ApplicableTradeTax' );
			$x->add( $t, 'ram:CalculatedAmount', Model::money( $g['tax'] ) );
			$x->add( $t, 'ram:TypeCode', 'VAT' );
			$x->add( $t, 'ram:ExemptionReason', $g['reason'] );
			$x->add( $t, 'ram:BasisAmount', Model::money( $g['taxable'] ) );
			$x->add( $t, 'ram:CategoryCode', $g['category'] );
			$x->add( $t, 'ram:ExemptionReasonCode', $g['reason_code'] );
			if ( 'O' !== $g['category'] ) {
				$x->add( $t, 'ram:RateApplicablePercent', Model::decimal( $g['rate'], 2 ) );
			}
		}
		foreach ( array(
			'allowances' => 'false',
			'charges'    => 'true',
		) as $key => $flag ) {
			foreach ( $m[ $key ] as $ac ) {
				$a  = $x->add( $se, 'ram:SpecifiedTradeAllowanceCharge' );
				$ci = $x->add( $a, 'ram:ChargeIndicator' );
				$x->add( $ci, 'udt:Indicator', $flag );
				$x->add( $a, 'ram:ActualAmount', Model::money( $ac['amount_cents'] ) );
				$x->add( $a, 'ram:Reason', '' !== $ac['reason'] ? $ac['reason'] : ( 'true' === $flag ? 'Charge' : 'Discount' ) );
				$ct = $x->add( $a, 'ram:CategoryTradeTax' );
				$x->add( $ct, 'ram:TypeCode', 'VAT' );
				$x->add( $ct, 'ram:CategoryCode', $ac['category'] );
				if ( 'O' !== $ac['category'] ) {
					$x->add( $ct, 'ram:RateApplicablePercent', Model::decimal( $ac['rate'], 2 ) );
				}
			}
		}
		if ( '' !== $m['payment_terms'] || ( '' !== $m['due_date'] && Model::CREDIT_NOTE !== $m['type'] ) ) {
			$pt = $x->add( $se, 'ram:SpecifiedTradePaymentTerms' );
			$x->add( $pt, 'ram:Description', $m['payment_terms'] );
			if ( '' !== $m['due_date'] && Model::CREDIT_NOTE !== $m['type'] ) {
				$dd = $x->add( $pt, 'ram:DueDateDateTime' );
				$x->add( $dd, 'udt:DateTimeString', self::d( $m['due_date'] ), array( 'format' => '102' ) );
			}
		}
		$t  = $m['totals'];
		$ms = $x->add( $se, 'ram:SpecifiedTradeSettlementHeaderMonetarySummation' );
		$x->add( $ms, 'ram:LineTotalAmount', Model::money( $t['lines'] ) );
		$x->add( $ms, 'ram:ChargeTotalAmount', Model::money( $t['charges'] ) );
		$x->add( $ms, 'ram:AllowanceTotalAmount', Model::money( $t['allowances'] ) );
		$x->add( $ms, 'ram:TaxBasisTotalAmount', Model::money( $t['exclusive'] ) );
		$x->add( $ms, 'ram:TaxTotalAmount', Model::money( $t['vat'] ), array( 'currencyID' => $cur ) );
		if ( $t['rounding'] ) {
			$x->add( $ms, 'ram:RoundingAmount', Model::money( $t['rounding'] ) );
		}
		$x->add( $ms, 'ram:GrandTotalAmount', Model::money( $t['inclusive'] ) );
		$x->add( $ms, 'ram:TotalPrepaidAmount', Model::money( $t['prepaid'] ) );
		$x->add( $ms, 'ram:DuePayableAmount', Model::money( $t['payable'] ) );
		if ( ! empty( $m['preceding']['number'] ) ) {
			$ir = $x->add( $se, 'ram:InvoiceReferencedDocument' );
			$x->add( $ir, 'ram:IssuerAssignedID', $m['preceding']['number'] );
			if ( ! empty( $m['preceding']['date'] ) ) {
				$fd = $x->add( $ir, 'ram:FormattedIssueDateTime' );
				$x->add( $fd, 'qdt:DateTimeString', self::d( $m['preceding']['date'] ), array( 'format' => '102' ) );
			}
		}

		return $x->save();
	}

	/**
	 * Postal address.
	 *
	 * @param \DOMElement $el Element.
	 * @param array       $a  Address.
	 */
	private function address( \DOMElement $el, array $a ) {
		$x = $this->x;
		$x->add( $el, 'ram:PostcodeCode', $a['postcode'] );
		$x->add( $el, 'ram:LineOne', $a['line1'] );
		$x->add( $el, 'ram:LineTwo', $a['line2'] );
		$x->add( $el, 'ram:CityName', $a['city'] );
		$x->add( $el, 'ram:CountryID', $a['country'] );
		$x->add( $el, 'ram:CountrySubDivisionName', $a['region'] );
	}

	/**
	 * Trade party.
	 *
	 * @param \DOMElement $el     Element.
	 * @param array       $p      Party.
	 * @param bool        $seller Seller.
	 */
	private function party( \DOMElement $el, array $p, $seller ) {
		$x = $this->x;
		$x->add( $el, 'ram:Name', $p['name'] );
		if ( $seller ) {
			$x->add( $el, 'ram:Description', $p['legal_info'] );
		}
		if ( '' !== $p['legal_id'] || '' !== $p['trading_name'] ) {
			$lo = $x->add( $el, 'ram:SpecifiedLegalOrganization' );
			$x->add( $lo, 'ram:ID', $p['legal_id'], array( 'schemeID' => $p['legal_scheme'] ) );
			$x->add( $lo, 'ram:TradingBusinessName', $p['trading_name'] );
		}
		$c = $p['contact'];
		if ( '' !== $c['name'] || '' !== $c['phone'] || '' !== $c['email'] ) {
			$ct = $x->add( $el, 'ram:DefinedTradeContact' );
			$x->add( $ct, 'ram:PersonName', $c['name'] );
			if ( '' !== $c['phone'] ) {
				$tel = $x->add( $ct, 'ram:TelephoneUniversalCommunication' );
				$x->add( $tel, 'ram:CompleteNumber', $c['phone'] );
			}
			if ( '' !== $c['email'] ) {
				$em = $x->add( $ct, 'ram:EmailURIUniversalCommunication' );
				$x->add( $em, 'ram:URIID', $c['email'] );
			}
		}
		$this->address( $x->add( $el, 'ram:PostalTradeAddress' ), $p['address'] );
		if ( '' !== $p['endpoint_id'] ) {
			$uc = $x->add( $el, 'ram:URIUniversalCommunication' );
			$x->add( $uc, 'ram:URIID', $p['endpoint_id'], array( 'schemeID' => $p['endpoint_scheme'] ) );
		}
		if ( '' !== $p['vat_id'] ) {
			$tr = $x->add( $el, 'ram:SpecifiedTaxRegistration' );
			$x->add( $tr, 'ram:ID', $p['vat_id'], array( 'schemeID' => 'VA' ) );
		}
		if ( $seller && '' !== $p['tax_number'] ) {
			$tr = $x->add( $el, 'ram:SpecifiedTaxRegistration' );
			$x->add( $tr, 'ram:ID', $p['tax_number'], array( 'schemeID' => 'FC' ) );
		}
	}
}
