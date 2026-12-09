# Lodge Website Template — Setup Checklist

This package is a complete lodge website: public pages, a members hub, an
officers' portal, and a dinner sign-up board. It runs on ordinary cPanel
hosting with PHP — no build step, nothing to compile. Work through the
boxes in order. You will need: a hosting account with cPanel, and a
domain name for the lodge.

## 1. Hosting and domain

- [ ] Create the hosting account for the lodge (any cPanel host works).
- [ ] Point the lodge's domain at the hosting: set the domain's A record
  to the hosting server's IP address (your host shows it in cPanel), or
  point the domain's nameservers at the host if they tell you to.
- [ ] In cPanel, open **SSL/TLS Status** and run AutoSSL so the site gets
  its free security certificate (the padlock in the browser address bar).

## 2. Put the site on the hosting

- [ ] In cPanel, open **File Manager**, go into the `public_html` folder.
- [ ] Upload the template zip file, select it, and choose **Extract**.
  The site's files should now sit directly inside `public_html`
  (you should see `index.html` and `site.config.json` there).
- [ ] Instead of the zip, you can pull the template from GitHub
  (https://github.com/camwiththecamera/lodge-website-template) and use
  cPanel's **Git Version Control** to deploy it: the package includes a
  `.cpanel.yml` for that — set its `DEPLOYPATH` line to your account's
  `public_html` path first.

## 3. Fill in your lodge's facts — one file

Everything that differs from lodge to lodge lives in **`site.config.json`**
(open it from File Manager with **Edit**). Replace every bracketed
placeholder. The fields, in plain words:

- [ ] **lodgeName** and **lodgeNameFull** — your lodge's name, short form
  and full form (with "F. & A.M.").
- [ ] **tagline** — a one-line motto shown under the lodge name.
- [ ] **addressStreet, city, state, zip** — where the lodge meets, in
  pieces; and **address** — the same address written out in one line.
- [ ] **phone** — the lodge's phone number.
- [ ] **lodgeEmail** and **secretaryEmail** — the lodge's mailboxes. Every
  form on the website (joining questions, messages to the Secretary,
  sickness reports) is delivered to the Secretary's address, so this one
  matters most.
- [ ] **lodgeEmailUrl** — the webmail sign-in address, usually
  `https://YOUR-DOMAIN:2096/` with your real domain in place of
  YOUR-DOMAIN.
- [ ] **charteredDate, charterMembers, parentLodge** — when your lodge
  was chartered, how many charter members it began with, and the lodge
  most of them came from. These feed the History page.
- [ ] **meetingInfo** — your stated meeting nights, dinner time, meeting
  time, and the dress code for guests.
- [ ] **events** — your next public events. Each one has a title, date,
  time, and place; the home page, Events page, and members hub all read
  from here.
- [ ] **shop.storefrontToken, shop.domain, shopUrl** — your Fourthwall
  store (the online shop for lodge shirts and goods). The Storefront
  token is in your Fourthwall dashboard's API settings; it is the public
  token, made to be shown on a website — it cannot change your store.
  Leave all three blank if your lodge has no shop.
- [ ] **analytics.measurementId** — a Google Analytics ID (it starts with
  "G-") if you want visitor counts. Leave blank for none.
- [ ] **marketing** — optional committee links: your Facebook page, a
  leads spreadsheet, and similar. Leave blank whatever you don't use.
- [ ] **grandLodge** and **petitionUrl** — Grand Lodge of Florida links,
  already filled in. Change them only if your lodge works under a
  different Grand Lodge.
- [ ] **colors** — the site's colors. Change them only if you want a
  different look.

Then fill in the pages that carry bracketed placeholders —
`history.html`, `past-masters.html`, `district-lodges.html`,
`organizations.html`, and `misconceptions.html`. In the district lodges
table, list every lodge in your district **including your own**, keeping
the "Name No. 000" format and a full address for each: the calendar
script in step 7 reads that table.

## 4. Drop in your lodge seal

- [ ] The `assets` folder holds grey placeholder seal pictures: three
  full-size files (cream for dark backgrounds, gold for formal use, navy
  for light backgrounds) and a smaller `-280` web copy of each, which is
  what the pages actually display. Replace all six files with your own
  seal in each color, keeping the same file names — or use your own file
  names and update the three **seals** lines in `site.config.json` to
  match (the small copies are then made by resizing yours to 280×280).

## 5. Lock the members area

The members hub and library must sit behind a password. This is set on
the server, not in any page:

- [ ] In cPanel, open **Directory Privacy** (under Files).
- [ ] Find the **members** folder, open it, and tick **Password protect
  this directory**. Name it (for example, "Members").
- [ ] Create a user: one username and a strong password. That single
  shared login is what you hand to your members for the hub and library.

## 6. Set up the officers' portal

- [ ] In your browser, go to `https://YOUR-DOMAIN/portal/install.php`
  (your real domain). Create the first administrator account — your own
  username and a strong password. The installer page locks itself
  forever as soon as that account exists.
- [ ] Sign in at `https://YOUR-DOMAIN/portal/` and open **Users**. Add
  the Secretary's account and set its role to **secretary**.
- [ ] Have the Secretary sign in and add their email address under
  **Account** — password-reset links and dinner-board notifications are
  sent to the email on each account.
- [ ] Members can ask for their own portal account at
  `https://YOUR-DOMAIN/portal/request.php` — approve or decline each
  request under **Users**. An approved member gets an email with a link
  to set their password.
- [ ] Admins can also edit the wording of the home, visit, and FAQ pages
  in the portal under **Pages**, and post announcements and lodge events
  there — no file editing needed.
- [ ] Note: day-to-day facts (phone, emails, meeting times) can later be
  edited in the portal under **Settings** without touching the file.

## 7. Turn on the two automatic jobs

Two small jobs run themselves once set. In cPanel, open **Cron Jobs**
(under Advanced). First, one bit of preparation:

- [ ] Open `scripts/refresh-district-events.py` and set the two lines
  near the top marked **SET THIS**: your district number, and the lodge
  numbers of every lodge in your district. They must match the district
  lodges table from step 3.

Then add both jobs (replace `[USERNAME]` with your hosting account name):

- [ ] **Weekly district events refresh** — schedule: once a week.
  Command:
  `/usr/bin/python3 /home/[USERNAME]/public_html/scripts/refresh-district-events.py`
  This pulls your district's events from the Grand Lodge of Florida
  public calendar and updates the District Lodges page and the phone
  calendar file. If a pull ever fails, it leaves the last good data
  alone and emails you the error.
- [ ] **Weekly portal database backup** — schedule: once a week.
  Command:
  `mkdir -p /home/[USERNAME]/backups && cp /home/[USERNAME]/public_html/portal/data/portal.sqlite /home/[USERNAME]/backups/portal-$(date +\%Y-\%m-\%d).sqlite && find /home/[USERNAME]/backups -name 'portal-*.sqlite' -mtime +90 -delete`
  This copies the portal's database (accounts, inbox, dinner claims) to
  a private folder outside the website, keeping 90 days of copies.

## 8. Stock the Member Library

- [ ] Sign in to the portal and open **Library**. Upload each book or
  document (PDF or Word, up to 25 MB each) — the Digest, floor work,
  and whatever your lodge keeps for members.
- [ ] On the Members Hub (`members/index.html`), copy one of the
  placeholder book cards on the library shelf for each upload: set its
  link to `library/` plus the exact file name, and write the book's
  title and a plain one-line description.
- [ ] Controlled material (floor work and anything your Grand Lodge
  restricts) belongs **only** in this library, behind the members
  login — never on a public page.

## 9. Go-live checks

- [ ] Open the home page on a phone. Your lodge's name, address, and
  meeting nights show, and no page still shows a bracketed placeholder
  (open each page and look for "[").
- [ ] Open the Dinner Board (`https://YOUR-DOMAIN/dinner/`), claim a
  slot with a test name, then release it.
- [ ] Sign in to the Members Hub (`https://YOUR-DOMAIN/members/`) with
  the shared login from step 5, and open a library book.
- [ ] Sign in to the portal and open the **Inbox** and **Dinners** pages.
- [ ] Send the "Ask about joining" form on the home page once, and
  confirm it arrives in the portal Inbox and at the Secretary's email.

Done — your lodge is on the web.
