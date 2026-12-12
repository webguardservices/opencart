# Report Export 3.2.11 for OpenCart 3

Export your OpenCart admin lists to Excel or CSV, and build reusable sales, order, customer and product reports. Free: no account, no activation key and no paid features.

By WebGuard Services. Guides, FAQ and changelog: https://webguardservices.com/extensions/report-export

## What you need

- OpenCart 3.0.2.0 to 3.0.5.1. Every version in that range is tested. It is not for OpenCart 2.x or 4.x.
- PHP 7.4 or later with the mbstring extension. It is tested with PHP 7.4 and 8.1 and MySQL 8.0. Other PHP versions are not verified yet.

## Install

1. Back up your store files and database.
2. Extensions > Installer: upload `Report-Export-3.2.11.ocmod.zip`.
3. Extensions > Modifications: click Refresh.
4. Extensions > Extensions > Modules: install **Report Export**, then Edit, set Status to Enabled and Save.
5. Open Reports > Report Export.

## Update

Back up first. Download the new version from your OpenCart.com account, upload it in Extensions > Installer and refresh Modifications. Your settings and saved reports are kept. The extension never updates itself. On OpenCart 3.0.3.3 or older, also press the gear button on the dashboard and refresh the theme cache. Those OpenCart versions keep showing the earlier pages until then.

## What it does

**Export admin lists.** One click exports Products, Orders, Customers and other standard admin lists to Excel (.xlsx) or CSV. The export collects every filtered page, not only the page on screen. Excel files keep IDs as text and numbers as numbers, with a frozen header row and filters.

**Build reports.** Under Reports > Report Export, choose Sales, Orders, Customers or Products, pick rows and totals, filter by date, order status and search, and compare with the previous period. Ready-made reports cover low stock, in-stock products with no sales and repeat customers. Save the reports you use often as favourites, and choose which fields you see.

## Good to know

- Sales revenue is item price plus tax, multiplied by quantity. Shipping and order-level discounts are not included, so totals can differ from order totals.
- Orders with no status (abandoned checkouts) are not counted.
- In a multi-store setup, reports cover all stores together.
- Check figures before relying on them for accounting or tax.

## Who can use it

Access follows OpenCart user groups (System > Users > User Groups). To let other staff use it, give their group access to:

- `extension/module/report_export` for the export button on admin lists;
- `report/report` and `extension/report/report_builder` for the reports.

Anyone with report access can see store-wide order and customer data, so give it to trusted staff only.

## New-version notice

The settings page tells you when a newer version exists. To do that, your browser reads one public file from webguardservices.com that holds the latest version number, at most once a day, and compares it in the page. No cookies, store address or other information about your store is sent, and nothing is downloaded or installed. Switch it off under General > Tell me about new versions. Apart from that file, the extension makes no network requests.

## Uninstall

Extensions > Extensions > Modules: uninstall Report Export, then remove the modification and refresh Modifications. Saved favourites are kept if you install it again.

## Support

Email support@webguardservices.com with your OpenCart version, PHP version, the steps you took and any error message. Please do not send passwords, admin links or customer data. The support terms are in SUPPORT.md.

## License

Copyright (C) 2026 WebGuard Services. Free software under the GNU General Public License, version 3 only. See LICENSE.txt and COPYRIGHT.md.

## Changelog

- 3.2.11 (November 2026): the page under Reports now also tells you when a newer version exists (the same switch as before turns it off), and it carries a short note for first users with a button to rate the extension.
- 3.2.10 (November 2026): on OpenCart 3.0.3.3 and older some words on the pages ran together. They read right there now.
- 3.2.9 (November 2026): first public release.
