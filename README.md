# Lodge Website Template

A complete lodge website — public pages, a members hub, an officers'
portal, and a dinner sign-up board — built as plain HTML, CSS,
JavaScript, and PHP with no build step. Everything that differs from
lodge to lodge lives in one file: `site.config.json`.

**Start with [TEMPLATE-SETUP.md](TEMPLATE-SETUP.md)** — a step-by-step
checklist written for a non-technical webmaster.

## Lodge Shop

The shop page (`shop.html`) renders your Fourthwall store from the
Storefront API. Put your store's public Storefront API token in
`site.config.json` under `shop.storefrontToken`, your storefront domain
under `shop.domain`, and your store's web address under `shopUrl`. The
Storefront token is Fourthwall's public client-side token: it is
designed to be embedded in browser code and grants no admin access to
the store. If the token is blank, the shop page simply links out to the
store instead of rendering products.

## District calendar

`scripts/refresh-district-events.py` pulls your district's events from
the Grand Lodge of Florida public calendar feed and regenerates
`assets/district3-events.json` and the subscribable `.ics` file. Set
`DISTRICT` and `LODGE_NUMBERS` at the top of the script, and fill in the
lodge table on `district-lodges.html` (the script reads addresses from
that table). Run it weekly from a cron job — see TEMPLATE-SETUP.md. If
a pull fails, the script leaves the last good data in place and exits
with an error.

## Security

Read `DEPLOY-SECURITY.md` before going live. The short version: the
members folder is protected by the server (cPanel Directory Privacy),
never by anything written in a page; portal accounts live in a database
with hashed passwords; and no credentials are stored in code.

## Origin

This template is the live website of Omega Lodge No. 380, F. & A.M. of
Fort Walton Beach, Florida (https://380fm.com), generalized so any lodge
can adopt it: every lodge-specific fact was replaced with a placeholder
or moved into `site.config.json`. It is offered freely for other lodges
to build on.
