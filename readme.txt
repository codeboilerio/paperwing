=== Paperwing – EU E-Invoices for WooCommerce ===
Contributors: codeboilerio
Tags: e-invoice, zugferd, xrechnung, peppol, factur-x
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn every WooCommerce order into an EU e-invoice: ZUGFeRD / Factur-X PDF, XRechnung and Peppol BIS Billing 3.0, checked against the official rules.

== Description ==

From 2025 Germany requires businesses to accept e-invoices, and Belgium requires Peppol e-invoices between businesses from 2026. France, Poland and others follow. A PDF made from a template is no longer an e-invoice: the buyer's software needs structured data in an agreed format.

Paperwing builds that data from your WooCommerce orders, following the European standard EN 16931, and writes it in the formats buyers ask for:

* **ZUGFeRD / Factur-X PDF** (EN 16931 profile): a readable PDF/A-3 invoice with the XML inside. Buyers can read it like any PDF, and their accounting software reads the data.
* **XRechnung 3.0**, as UBL or CII XML, for German public buyers and companies that ask for it.
* **Peppol BIS Billing 3.0** UBL XML, for Belgium and every country on the Peppol network.

Every format is tested against the official validators: the KoSIT validator with the XRechnung rules, the OpenPeppol schematrons, and veraPDF with Mustang for PDF/A-3 and Factur-X.

**What it handles**

* VAT per rate, including reduced rates such as Belgium's 6% and mixed rates on one invoice
* Intra-community supplies (K), reverse charge (AE), exports (G), exempt and zero-rated lines, and the small business exemption, with the exemption reason written into the invoice
* Coupons applied to the lines, shipping and fees as invoice lines, negative fees as allowances
* The few cents of difference when WooCommerce rounds tax per line, so the invoice total always equals what the customer paid
* Orders paid online shown as paid; bank transfer orders with your IBAN and a payment reference

**Invoice numbers**

Numbers are given when the invoice is issued, without gaps, even when two orders are paid at the same moment. Choose the format (e.g. `{year}-{number}`), the number of digits and a yearly restart. The invoice data is stored on the order, so a download next year gives the same invoice.

**At checkout**

Optional fields for the buyer's VAT ID, purchase order or Leitweg-ID, and Peppol ID. They work on the classic checkout and the block checkout, and the VAT ID is checked for the right format.

**Getting the files**

* Download every format from the order screen, with a list of anything still missing (for example a buyer's VAT ID for reverse charge)
* Attach the invoice to WooCommerce emails
* Customers download their invoices from My Account

**Paperwing Pro**

Paperwing Pro is a separate add-on that is not available yet. It will send invoices over the Peppol network through an access point you choose and pay per document, show the delivery status on each order, turn refunds into credit notes, export invoices in bulk and on a schedule, and add number series for more than one store. Everything to create valid e-invoices is in this free plugin.

**Not yet covered**

Spain's VeriFactu, Poland's KSeF and Italy's SdI are on the roadmap.

== Installation ==

1. Install and activate WooCommerce, then this plugin.
2. Go to WooCommerce > E-invoices and fill in your business details, VAT ID and bank details.
3. Choose when an invoice is issued (by default when an order is processing or completed).
4. Open an order to download its invoice, or wait for the next order.

== Frequently Asked Questions ==

= Which format should I send? =

Most buyers in Germany and France accept the ZUGFeRD / Factur-X PDF. German public buyers usually ask for XRechnung. Belgian businesses use Peppol. When in doubt, ask the buyer which format and address their software expects.

= Is the PDF a real e-invoice? =

Yes. It is a PDF/A-3 file with the EN 16931 XML embedded as factur-x.xml, the hybrid format defined by ZUGFeRD 2 and Factur-X.

= What is a Leitweg-ID? =

German public buyers give each supplier a Leitweg-ID that routes the invoice internally. Turn on the "Purchase order or Leitweg-ID" field and it is written as the buyer reference.

= Why is there no Peppol download for some orders? =

A Peppol invoice needs a Peppol address for you and for the buyer. Paperwing derives it from the VAT ID in most EU countries, or uses the Peppol ID the buyer enters.

= Does Paperwing send data to anyone? =

No. The free plugin creates the files on your server and sends nothing anywhere. Sending over Peppol will be part of Paperwing Pro, a separate add-on that is not available yet.

= Does it work with HPOS? =

Yes, with High-Performance Order Storage and with the classic order tables.

== Screenshots ==

1. Settings: your business details, payment, numbering and VAT choices.
2. The e-invoice box on an order, with every format and any missing data.
3. The ZUGFeRD / Factur-X PDF invoice.
4. Buyer fields on the block checkout.
5. Invoice downloads in My Account.

== Changelog ==

= 0.1.0 =
* First release: ZUGFeRD / Factur-X PDF/A-3, XRechnung 3.0 (UBL and CII) and Peppol BIS Billing 3.0 from WooCommerce orders.

== Third-party resources ==

* Inter typeface, version 4.1, by Rasmus Andersson, SIL Open Font License 1.1 (assets/fonts).
* sRGB v2 micro ICC profile from Compact-ICC-Profiles by Clinton Ingram, CC0 1.0 (assets/icc).
