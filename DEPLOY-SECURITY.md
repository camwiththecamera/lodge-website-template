# Your Lodge Name — Deploy Security Checklist

**Read this before the site goes anywhere public.** Severity-ranked. Nothing
marked Critical or High is optional. Verify each item as a logged-out
visitor (private/incognito window), not from the deployer's session.

The blunt summary: this is a static site. A static site has **no** security
of its own — every file in the web root is public to anyone who asks for
it, including by direct URL, whether or not any page links to it. All real
protection below is done by the hosting server (cPanel), not by the HTML.

---

## CRITICAL

### C-1. The members "gate" in the HTML protects nothing. Server auth is the gate.
Any client-side password check (including the placeholder stub that used to
sit in the members page) can be bypassed by viewing the page source, reading
the page with JavaScript off, or fetching the file URL directly. It also
cannot protect the library PDFs at all — they are separate files with
their own URLs.
- [ ] Protect the **whole `members/` folder** with server-side
      authentication: cPanel → Directory Privacy (HTTP Basic auth /
      `.htpasswd`). The restructure this item used to recommend is
      **already done in the package** (Dec 6, 2026): the members page is
      `members/index.html` and the library is `members/library/`, so one
      Directory Privacy rule on `members/` protects the page and every
      library document at once. (Manual equivalent if not using cPanel:
      the commented auth snippet in the root `.htaccess` goes in a
      `members/.htaccess` file; `members/library/.htaccess.TEMPLATE`
      covers the library alone as a fallback.)
- [ ] One shared lodge password is acceptable for a lodge members area;
      use a long one, share it in lodge only, and **change it when a
      member demits/suspends or the password leaks** — Basic auth has no
      per-user revocation.
- [ ] The password file (`.htpasswd`) must live **outside** `public_html`.
- [ ] Verify logged-out: the `members/` page and **every**
      `members/library/` URL demand a login (401) in an incognito window.
      Test the PDFs by direct URL, not by clicking through the hub.

### C-2. Controlled documents must never sit in a public folder.
`members/library/florida-floorwork-manual-2025.pdf` is controlled material
under the Digest of Masonic Law, Ch. 38 (instruction at lodge practice
only). `members/library/digest-of-masonic-law-florida-part-1-table-of-contents.pdf`
is shelved with it and gets the same placement.
- [ ] These two files exist on the server **only inside the
      auth-protected library directory** (C-1). Nowhere else: no copies in
      the public root, no copies in the GitHub Pages / preview / staging
      area, no "temporary" unprotected upload left behind.
- [ ] They must **not** be in the hosted preview artifact at all — the
      current preview build contains no library files (verified Dec 6,
      2026); keep it that way. Never rebuild a preview from the full
      package folder without excluding `members/library/`.
- [ ] GitHub repo: **PRIVATE, no exceptions** (see C-3). Preferred: the
      two controlled PDFs are not committed at all (`.gitignore` covers
      them); upload them at deploy time directly into the protected
      directory via cPanel File Manager / SFTP.

### C-3. GitHub repo must be private.
A public repo publishes every file in it — including the controlled PDFs
and this checklist — to anyone, forever (forks and clones do not come
back). 
- [ ] Create the repo **private**; double-check visibility in repo
      Settings before the first push, not after.
- [ ] If the controlled PDFs were ever pushed to a public repo, treat it
      as a disclosure: notify the Worshipful Master / Secretary, rotate
      nothing (a PDF cannot be rotated) — the exposure stands; prevention
      is the only real control.
- [ ] cPanel Git deployment must check out **outside** or be copied into
      `public_html` excluding `.git/` — verify `https://<site>/.git/config`
      returns 403/404 after deploy. A reachable `.git/` hands out the
      whole repo, file by file.

## HIGH

### H-1. HTTPS everywhere, before anything else goes live.
Basic-auth passwords and form submissions cross the network in the clear
on plain HTTP.
- [ ] Install the SSL certificate (cPanel AutoSSL / Let's Encrypt),
      confirm the site loads over `https://` with no warnings, then
      uncomment the HTTPS redirect block in the root `.htaccess`.
- [ ] Confirm the members page and forms are never served over `http://`.

### H-2. `site.config.json` is a public file — and it carries members-only links.
`assets/config.js` fetches `site.config.json` on **every** page, including
public ones, so everything in it is world-readable in production: that
includes `marketing.leadsTrackerUrl` (a long token-bearing app URL —
treat the suffix as a bearer secret) and `marketing.leadsSheetUrl`.
- [ ] Decide before launch: either (a) accept that anyone can read those
      two links and confirm the tracker app / Google Sheet still require
      their own sign-in and are **not** set to "anyone with the link can
      view/edit"; or (b) split the marketing values into a second config
      file loaded only by the protected members page. Do not launch on
      assumption — open both links in an incognito window and record what
      a stranger actually gets.
- [ ] The Google Sheet holds prospective members' names and contact
      details: sharing must be named-people-only, never link-sharing.
- [ ] If either link leaks or is posted publicly, rotate/replace it
      (new tracker link, re-share the sheet) and update the config.

### H-3. Secretary / Sickness & Distress forms — endpoint rules.
The forms in `members/index.html` are specs; they send nothing today. At deploy:
- [ ] Use **one** endpoint only: a small PHP form-to-email handler in the
      protected members area (cPanel shared hosting runs PHP), or a
      reputable form service. Do not use an unknown free CGI script.
- [ ] **No file uploads.** The Secretary form spec's attachment field was
      removed Dec 6, 2026: an upload field on shared hosting is the
      classic route to malware hosting and server compromise. Documents
      move by hand or by ordinary email, as the spec now says.
- [ ] Spam/abuse controls, all of them: honeypot field, server-side rate
      limit (e.g. max a handful of submissions per IP per hour), and a
      CAPTCHA only if spam actually arrives (CAPTCHAs cost real members
      more than they cost bots at this scale; the form sits behind the
      members login, which is already the strongest spam control here).
- [ ] Validate and length-cap every field server-side; send the
      submission as plain-text email to the Secretary only; store nothing
      in a database or web-readable log; never echo a submission back
      into a page (injection/XSS).
- [ ] Sickness & Distress carries health-adjacent information about third
      parties: keep fields minimal (the spec now warns against diagnoses,
      medications, and unconsented detail), send to the Secretary only —
      never to a list — and remind officers that email is not a
      confidential channel. The Secretary should phone for detail.
- [ ] The Secretary mailbox (`secretary@example.com`) and lodge
      mailbox need strong passwords + 2-step verification; a form that
      delivers to a compromised mailbox delivers everything to a stranger.

### H-4. Indexing control for members + library.
- [ ] Ship the provided `robots.txt` (disallows `/members/`, which
      covers the members page and the library inside it).
- [ ] The `X-Robots-Tag: noindex` headers in the auth templates do the
      real work for the PDFs; after deploy, search the lodge name +
      "floor work" / a library filename and confirm nothing surfaces.
- [ ] Note: `robots.txt` is advisory only — it is not access control.

## MEDIUM

### M-1. Dinner Board — open admin mode, accepted with conditions.
The board (Muse-hosted app) lets anyone with the link assign brothers to
dinner slots; there is no login. Data at risk is low (first names + food
items) and the worst realistic outcome is vandalism of a dinner list, not
disclosure. Proportionate ruling: **accept as-is**, provided:
- [ ] The board link is published **only** inside the auth-protected
      members hub — never on a public page, post, or email blast.
      (Note: it also appears in the hosted preview — see report; keep the
      preview link itself unshared beyond reviewers.)
- [ ] If the link leaks or the board is vandalised, replace/rotate the
      board (new space/link) and update `members/index.html`; treat
      link rotation as the incident response, not a PIN retrofit.
- An app-level PIN was considered and **not** recommended: it adds
  friction for every brother at every dinner in exchange for protecting a
  bring-list. Revisit only if vandalism actually happens.

### M-2. External dependencies — know what breaks or betrays you if one goes.
- Fourthwall shop: payments and customer data live with Fourthwall; if the
  shop account is compromised, the site happily links members to a hostile
  store. Keep 2FA on the Fourthwall account; re-verify the shop URL in
  `site.config.json` after any shop change.
- Grand Lodge links: link **only** to `grandlodgefl.com`. The lookalike
  domain `grandlodgeofflorida.org` is **dead/lapsed** — a lapsed
  lookalike is exactly what a phisher re-registers. Never print or link
  it; add one line to member education: "Grand Lodge email asking for
  dues, passwords, or payment is a scam — the real domain is
  grandlodgefl.com; call the Secretary."
- Petition PDF (GL-601) is hot-linked from grandlodgefl.com: if the Grand
  Lodge moves it, the join path breaks silently. Check it quarterly.
- Amity, Google Play, Scottish Rite, podcast links: third-party content
  can change under the same URL. Annual link review.
- Link hygiene in the markup: no link in the package uses
  `target="_blank"`, so there is no reverse-tabnabbing exposure today.
  If `target="_blank"` is ever added, it must ship with
  `rel="noopener noreferrer"` in the same edit.
- Muse-hosted apps (Dinner Board, Leads Tracker): if the hosting account
  is compromised or a space is deleted, the hub links die or point at
  altered content. Keep the account's 2FA on; the Secretary should know
  these links are conveniences, not records — the leads sheet (H-2) is
  the underlying data.

### M-3. Public contact details are scraped — plan for it.
The Secretary's email, lodge email, and phone are printed in plain text on
public pages and in `site.config.json`. That is a deliberate public-contact
choice, but it guarantees spam and phishing attempts against those
mailboxes. Mitigations are account-side: 2-step verification, spam
filtering, and the member-education line in M-2. Do not "fix" this by
obfuscating the address in JavaScript — it breaks the config system and
stops nothing.

### M-4. The hosted preview is a public-ish copy of the members hub.
The preview artifact shows the full members-hub content — Secretary email,
Marketing Committee links including the leads spreadsheet link, Dinner
Board link — to anyone who has the preview URL, with no gate. It contains
**no** library files (verified), so the controlled PDFs are not exposed
through it, but everything the hub *says* is.
- [ ] Treat the preview URL as internal: share it only with reviewers,
      and retire/rebuild the preview once production is live.
- [ ] Never rebuild the preview from the raw package folder in a way that
      copies `members/library/` into it (see C-2).

## LOW

### L-1. Copyrighted excerpts in the library.
The Hodapp excerpt and the de Hoyos excerpt are copyrighted works shelved
as excerpts. Keeping them behind the members auth (C-1) limits exposure;
do not move them to any public page, and do not expand the excerpts.

### L-2. Placeholder hygiene.
`[TO CONFIRM: …]` placeholders (e.g. the Lodge Email sign-in card, whose
href is a literal placeholder string) must be resolved or the card removed
before launch — a placeholder href is a dead/broken link, and a guessed
replacement could send members to a lookalike sign-in page. Only the
Secretary confirms the real sign-in URL, typed from the provider, never
from an email link.

### L-3. Housekeeping files on the server.
The root `.htaccess` denies web access to `*.md` and `*.TEMPLATE` files;
still, prefer deploying without `README.md` / this checklist in
`public_html` at all. Defence in depth, not a substitute for C-1/C-2.

### L-4. Backups and recovery.
Keep an offline copy of the site package and the library PDFs with the
Secretary. Shared hosting accounts get suspended and compromised; the
lodge should be able to re-deploy from its own copy, and the members
password (C-1) should be changed after any hosting incident.

---
*Prepared Dec 6, 2026 — security architecture pass. Companion files shipped
with this checklist: root `.htaccess`, `members/library/.htaccess.TEMPLATE`,
`robots.txt`, `.gitignore`. Updated Dec 6, 2026: members-area restructure
applied to the package (members page → `members/index.html`, library →
`members/library/`); Grand Lodge links rewired to direct destinations.*
