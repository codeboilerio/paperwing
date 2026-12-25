<?php
/**
 * UBL, CII, endpoint and PDF writers. Full rule checks run with the official validators in CI.
 *
 * @package Paperwing
 */

use Paperwing\Cii;
use Paperwing\Endpoint;
use Paperwing\Invoice_Pdf;
use Paperwing\Model;
use Paperwing\Ubl;
use PHPUnit\Framework\TestCase;

class WritersTest extends TestCase {

	private function xp( $xml, array $ns ) {
		$d = new DOMDocument();
		$this->assertTrue( $d->loadXML( $xml ) );
		$x = new DOMXPath( $d );
		foreach ( $ns as $p => $u ) {
			$x->registerNamespace( $p, $u );
		}
		return $x;
	}

	private function ubl( $xml ) {
		return $this->xp(
			$xml,
			array(
				'i'   => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2',
				'cn'  => 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2',
				'cbc' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
				'cac' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
			)
		);
	}

	public function test_peppol_ubl_ids_and_totals() {
		$m = Model::finalize( paperwing_fixtures()['be-b2b-mixed-rates'] );
		$x = $this->ubl( Ubl::write( $m, 'peppol' ) );
		$this->assertSame( 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0', $x->evaluate( 'string(/i:Invoice/cbc:CustomizationID)' ) );
		$this->assertSame( 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0', $x->evaluate( 'string(/i:Invoice/cbc:ProfileID)' ) );
		$this->assertSame( '380', $x->evaluate( 'string(/i:Invoice/cbc:InvoiceTypeCode)' ) );
		$this->assertSame( Model::money( $m['totals']['payable'] ), $x->evaluate( 'string(//cac:LegalMonetaryTotal/cbc:PayableAmount)' ) );
		$this->assertSame( (float) count( $m['breakdown'] ), $x->evaluate( 'count(//cac:TaxTotal/cac:TaxSubtotal)' ) );
		$this->assertSame( '0208', $x->evaluate( 'string(//cac:AccountingSupplierParty//cbc:EndpointID/@schemeID)' ) );
	}

	public function test_xrechnung_ubl_customization() {
		$m = Model::finalize( paperwing_fixtures()['de-b2g-xrechnung'] );
		$x = $this->ubl( Ubl::write( $m, 'xrechnung' ) );
		$this->assertStringEndsWith( 'urn:xeinkauf.de:kosit:xrechnung_3.0', $x->evaluate( 'string(/i:Invoice/cbc:CustomizationID)' ) );
		$this->assertSame( '04011000-12345-34', $x->evaluate( 'string(/i:Invoice/cbc:BuyerReference)' ) );
	}

	public function test_credit_note_is_a_credit_note_document() {
		$m = Model::finalize( paperwing_fixtures()['be-credit-note'] );
		$x = $this->ubl( Ubl::write( $m, 'peppol' ) );
		$this->assertSame( 1.0, $x->evaluate( 'count(/cn:CreditNote)' ) );
		$this->assertSame( 'INV-2026-00017', $x->evaluate( 'string(//cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID)' ) );
		$this->assertSame( 0.0, $x->evaluate( 'count(//cbc:DueDate)' ) );
	}

	public function test_cii_guideline_and_grand_total() {
		$m = Model::finalize( paperwing_fixtures()['de-b2g-xrechnung'] );
		$x = $this->xp(
			Cii::write( $m, 'facturx' ),
			array(
				'rsm' => 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100',
				'ram' => 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100',
			)
		);
		$this->assertSame( 'urn:cen.eu:en16931:2017', $x->evaluate( 'string(//rsm:ExchangedDocumentContext/ram:GuidelineSpecifiedDocumentContextParameter/ram:ID)' ) );
		$this->assertSame( Model::money( $m['totals']['inclusive'] ), $x->evaluate( 'string(//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:GrandTotalAmount)' ) );
	}

	public function test_text_is_escaped() {
		$raw                        = paperwing_fixtures()['be-b2b-mixed-rates'];
		$raw['lines'][0]['name']    = 'Lamp <b>& "co"';
		$raw['note']                = "Line\x01 with control";
		$xml                        = Ubl::write( Model::finalize( $raw ), 'peppol' );
		$x                          = $this->ubl( $xml );
		$this->assertSame( 'Lamp <b>& "co"', $x->evaluate( 'string(//cac:InvoiceLine[1]/cac:Item/cbc:Name)' ) );
		$this->assertStringNotContainsString( "\x01", $xml );
	}

	public function test_endpoints_from_vat() {
		$this->assertSame( array( '0208', '0477472701' ), Endpoint::from_vat( 'BE 0477.472.701' ) );
		$this->assertSame( array( '9930', 'DE136695976' ), Endpoint::from_vat( 'de136695976' ) );
		$this->assertSame( array( '9957', 'FR40303265045' ), Endpoint::from_vat( 'FR40303265045' ) );
		$this->assertTrue( Endpoint::vat_format_ok( 'NL004495445B01' ) );
		$this->assertFalse( Endpoint::vat_format_ok( 'BE12' ) );
		$this->assertSame( array( '0106', '12345678' ), Endpoint::parse( ' 0106:12345678 ' ) );
		$this->assertFalse( Endpoint::is_peppol( 'EM' ) );
	}

	public function test_pdf_is_pdfa3_with_embedded_xml() {
		$m   = Model::finalize( paperwing_fixtures()['be-b2b-mixed-rates'] );
		$pdf = Invoice_Pdf::render( $m );
		$this->assertStringStartsWith( '%PDF-1.7', $pdf );
		$this->assertStringContainsString( '/AFRelationship /Alternative', $pdf );
		$this->assertStringContainsString( '(factur-x.xml)', $pdf );
		$this->assertStringContainsString( '<pdfaid:part>3</pdfaid:part>', $pdf );
		$this->assertStringEndsWith( "%%EOF\n", $pdf );
		$this->assertLessThan( 400000, strlen( $pdf ) );
	}
}
