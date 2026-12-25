# Validators

Paperwing checks every format it writes against the official validators. They are not shipped in the
plugin (`/bin` is export-ignored); `bin/fetch-validators.sh` downloads these pinned versions in CI
and on a developer machine.

| Tool | Version | Checks | Licence |
|---|---|---|---|
| KoSIT validator | 1.6.3 | XRechnung UBL and CII (with the configuration below) | Apache-2.0 |
| XRechnung validator configuration | 3.0.2 (release 2026-08-31) | XRechnung 3.0 rules, EN 16931 rules | Apache-2.0 |
| OpenPeppol `peppol-bis-invoice-3` schematrons | 3.0.22 and 3.1.0 | Peppol BIS Billing 3.0 (CEN + PEPPOL rule sets) | CEN rules: EUPL-1.2 (stated in the `.sch` files). PEPPOL rules: no licence stated in the repository; used only to test, never redistributed |
| ISO Schematron skeleton (`Schematron/schematron`) | tag 2020-10-01 | compiles the Peppol `.sch` files to XSLT | MIT |
| Saxon-HE | 12.7 | runs the compiled schematron | MPL-2.0 |
| xmlresolver | 5.3.3 | Saxon dependency | Apache-2.0 |
| Mustang CLI (includes veraPDF) | 2.27.0 | PDF/A-3 conformance and Factur-X / ZUGFeRD XML | Apache-2.0 |

## Run

```bash
bin/fetch-validators.sh ../.validators
php bin/make-samples.php ../.samples
bin/validate.sh ../.samples ../.validators
```

`validate.sh` exits non-zero on any fatal Peppol assertion, any KoSIT reject, or any Mustang
result other than `valid`.

Last full local run: 2026-12-11, 33/33 checks passed (Peppol 3.0.22 and 3.1.0 for 5 cases, KoSIT
UBL and CII for 3 German cases, Mustang for 7 PDFs).
