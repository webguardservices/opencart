# WebGuard Store Check for OpenCart 3

A check-up of your store: settings, products and pictures, with what to do about each finding.

## What you need

- OpenCart 3, from 3.0.2.0 to 3.0.5.1. Not for OpenCart 2 or 4.
- PHP 7.3 to 8.5, as each OpenCart version allows. Tested with MySQL 8.0.

## What it does

**Findings.** Each check says what is wrong, why it matters and where to change it. Urgent findings come first. What cannot be known for sure from inside the store is marked as such and never counted.

**Pictures.** Missing pictures, and pictures more than twice the size they are shown. Lighter copies can be made, and deleted again.

**Fix.** Products with a finding about price, stock, minimum, weight, date, model or category, one after another. Each change can be undone.

**History.** What changed between checks.

A weekly check runs in small pieces while visitors open pages, and urgent findings are sent by email.

**Your WebGuard account.** Off until you connect it under Settings. Then the findings go to your free account on webguardservices.com once a day, with the title, level and count of each. Never customers, orders, addresses or passwords. Disconnect in the tool or in your account at any time, and what came through the connection is deleted.

## Install

1. Back up your store files and database.
2. Extensions > Installer: upload the .ocmod.zip file.
3. Extensions > Extensions > Modules: install **WebGuard Store Check**.
4. Open it from the WebGuard menu in the admin.

## Update

Back up first, then upload the new version the same way. Your settings and what the tool has saved are kept. It never updates itself.

## Uninstall

Extensions > Extensions > Modules: uninstall. The last check, what you ignore and what you changed stay. Lighter pictures are deleted, the originals stay.

## Help

Every page has a Help button. It can download a support pack: versions, settings and counts, with no customers, orders, addresses, keys or passwords. Send it with your question to support@webguardservices.com, or ask for a free review of your store by a person at https://webguardservices.com.

Free. Works without an account or key. Licensed under the GNU General Public License version 3, see LICENSE.txt.

By WebGuard Services.
