# Simple Billing

**Lightweight, self-hosted GST invoicing for WordPress.**

![Version](https://img.shields.io/badge/version-1.1.0-blue)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4)
![Platform](https://img.shields.io/badge/platform-WordPress-21759B)
![PDF](https://img.shields.io/badge/PDF-custom%20engine-167D68)
![Developer](https://img.shields.io/badge/Developer-Sourabh%20Singh-555555)

**Developed by Sourabh Singh.**

[![Buy Me a Coffee](https://img.shields.io/badge/Buy%20Me%20a%20Coffee-FFDD00?style=for-the-badge&logo=buymeacoffee&logoColor=black)](https://buymeacoffee.com/inkorithm53)

Simple Billing is a compact WordPress plugin for freelancers, agencies, consultants and small businesses that need to create, manage and share GST invoices without installing WooCommerce or relying on an external billing service.

Create invoices, maintain customer and item records, calculate CGST and SGST, and generate branded PDFs directly from the WordPress administration panel. The packaged plugin is approximately 20 KB and includes a custom PHP PDF writer without bundled third-party libraries.

## Screenshots

A visual overview of Simple Billing.

![Simple Billing screenshot 1](screenshots/Screenshot%202026-12-10%20174619.png)

![Simple Billing screenshot 2](screenshots/Screenshot%202026-12-10%20174654.png)

![Simple Billing screenshot 3](screenshots/Screenshot%202026-12-10%20174728.png)

![Simple Billing screenshot 4](screenshots/Screenshot%202026-12-10%20174752.png)

![Simple Billing screenshot 5](screenshots/Screenshot%202026-12-10%20174814.png)

![Simple Billing screenshot 6](screenshots/Screenshot%202026-12-10%20174832.png)

![Simple Billing screenshot 7](screenshots/Screenshot%202026-12-10%20174851.png)

![Simple Billing screenshot 8](screenshots/Screenshot%202026-12-10%20cc174654.png)

## Features

- Separate product and service invoice sequences with configurable prefixes and counters (e.g. `PRD-0001` and `SRV-0001`).
- Customer records with email, phone, GSTIN, state, billing address and shipping address.
- Reusable product and service catalog with rates, descriptions and GST percentages.
- Editable invoice line items, automatic customer and item field population, live totals and invoice-level discounts.
- Configurable GST rates and automatic CGST/SGST splitting.
- Business logo, signature image, currency symbol, notes, terms and due dates.
- Draft, sent and paid status, plus overdue indicators in the admin list.
- Server-generated multipage A4 PDF invoices, token-protected online invoice links and print-friendly layouts.
- Invoice email delivery through WordPress, with PDF attachment when temporary file creation succeeds.

## Technology stack

| Layer | Technology |
| --- | --- |
| Backend | PHP 7.4+ |
| Platform | WordPress Plugin API, hooks and filters |
| Data storage | WordPress custom post types, post metadata and Options API; MySQL or MariaDB through WordPress |
| Admin interface | WordPress meta boxes, HTML, CSS, JavaScript and bundled WordPress jQuery |
| Media | WordPress Media Library; PHP GD for PDF logo and signature images |
| PDF generation | Custom PHP PDF 1.4 writer with A4 pages, Helvetica fonts and JPEG image embedding |
| Email | WordPress `wp_mail()` |
| Access controls | WordPress capabilities, nonces, input sanitization, output escaping and invoice access tokens |

## Installation
[![Download Plugin](https://img.shields.io/badge/Download-Simple%20Billing-238636?style=for-the-badge&logo=wordpress)](https://github.com/inkorithm53/simple-billing/releases/download/v1.1.0/simple-billing.zip)

1. Download or package the `simple-billing` plugin directory as `simple-billing.zip`.
2. Open **WordPress Dashboard > Plugins > Add New Plugin > Upload Plugin**.
3. Upload the ZIP, install and activate it.
4. Open **Billing > Settings** and configure business details, GST rates, invoice prefixes, branding and payment terms.
5. Add customers and items under **Billing**, then create and publish an invoice.
6. Open the invoice to download its PDF, view or print it, or email it to the customer.

An existing WordPress installation with PHP 7.4 or later is required. PHP GD is needed for image embedding in PDFs. Email depends on the site's mail configuration and writable temporary storage for attachments. Use HTTPS and review caching rules for invoice URLs.

## Example invoice calculation

| Description | Amount |
| --- | ---: |
| Subtotal | INR 10,000.00 |
| Discount | INR 1,000.00 |
| Taxable amount | INR 9,000.00 |
| CGST (9%) | INR 810.00 |
| SGST (9%) | INR 810.00 |
| Total | INR 10,620.00 |

## Project structure

```text
simple-billing/
  simple-billing.php     Main plugin, billing logic, storage, UI and email
  includes/
    pdf.php              Custom PDF writer
  assets/
    admin.js             Live totals, dynamic rows and media picker
    admin.css            Admin interface styling
  screenshots/           Project screenshots
  .github/
    FUNDING.yml          Funding configuration
  README.md              Project documentation
```

## Current scope and limitations

Version 1.1.0 is an invoicing plugin, not a complete accounting or GST filing system. Tax calculations always split GST equally between CGST and SGST; IGST and automated place-of-supply tax determination are not implemented. HSN/SAC fields, GST return exports, e-invoicing/IRN, payment gateways, inventory and recurring invoices are not included. Payment status is manually managed. The PDF writer uses Windows-1252 text encoding; full Unicode and Indian-script rendering are not supported.

Invoice links are bearer-token links, so anyone with a valid link may view the corresponding invoice. Review public routes, caching and sitemap exposure before deploying with real customer data. Business settings and some customer fields are read live, so historical invoice immutability is not guaranteed. Invoice counters do not have an atomic concurrency lock.

This version has not been independently security-audited or certified for GST compliance. Verify applicable invoice requirements before using it for statutory billing.

## Proposed roadmap

- IGST support, tax jurisdiction rules and HSN/SAC fields.
- Immutable issued invoices and concurrency-safe invoice numbering.
- Dedicated billing permissions and improved private invoice access.
- CSV exports, reporting and financial-year numbering options.
- Unicode PDF support and automated tests.
- Optional payment integration and reminders.

## Contributing

Bug reports, feature suggestions and pull requests are welcome. For bug reports, include WordPress and PHP versions, steps to reproduce the issue and expected behavior. Never include real customer data, GSTINs or private invoice links in public issues.

## Developer

**Sourabh Singh**

## Support the development

Simple Billing is independently developed by Sourabh Singh. If the plugin is useful to you, consider starring the repository, reporting issues, sharing suggestions or supporting its continued development.

[![Buy Me a Coffee](https://img.shields.io/badge/Buy%20Me%20a%20Coffee-FFDD00?style=for-the-badge&logo=buymeacoffee&logoColor=black)](https://buymeacoffee.com/inkorithm53)

[Support on Buy Me a Coffee](https://buymeacoffee.com/inkorithm53)

## License

## License

Simple Billing is licensed under the GNU General
Public License v2.0 or later (GPL-2.0-or-later).

Copyright (c) 2026 Sourabh Singh.

See the [LICENSE](LICENSE) file for details.
