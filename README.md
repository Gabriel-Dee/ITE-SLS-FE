# ITE SLS 2027 — Florida–Puerto Rico District

Vite + React + TypeScript landing for the Student Leadership Summit.

## UI source of truth

**This repo is the canonical app.** The Tesla redesign (showroom chapters, tokens, forms, interactions) lives in:

- `src/App.tsx` — full landing UI + interactions
- `src/index.css` — Tesla design tokens + component CSS
- `src/data.ts` / `src/galleryData.ts` / `src/types.ts` — content & types
- `src/assets/images/` — summit photography

Open Design prototypes were a visual lab only. Future UI work should be edited **here** (not only in the Open Design HTML dump).

## Run locally

```bash
npm install
npm run dev
```

App: http://localhost:4173

```bash
npm run lint    # tsc --noEmit
npm run build   # production build
```

## Admin

`https://ite.domains.unf.edu/admin/` (or `/admin/index.php`, which always works) is a small PHP admin (in `public/admin/`, deployed with the site). It manages sponsors (pick a tier, type the name, upload the logo, and the site shows it straight away, with no rebuild) and attendee tickets.

**One-time setup:** open `/admin/`, type a password (12+ characters) and press "Make config line". In cPanel File Manager, create `/home/eimlycmpstk/sls-admin-config.php` (next to `public_html`, not inside it) containing that one line. Reload `/admin/` and log in with the username `admin` and that password. To change the password, delete that file and do this again.

**Where the data lives:** `public_html/data/sponsors.json` and `public_html/uploads/sponsors/`. They exist only on the server: deploys never touch them (the upload doesn't delete), and they aren't in git, so download a copy now and then from File Manager. The admin is the only list of sponsors: the site shows none until that file exists. Logos can be PNG, JPG, WebP, or a PDF, which the admin turns into a PNG in the browser before uploading.

The admin opens on an **Overview** dashboard (sponsor count, dollars committed, charts by tier, recent sponsors); **Sponsors** lists them in a table, with adding and removing in pop-ups. Each row has icon buttons: the pencil edits the name, tier, website or logo (leave the logo empty to keep it), the eye hides a sponsor from the site (e.g. pledged but not paid yet; saved as `"hidden": true` and shown dimmed with a "Hidden" label) or shows it again, and the bin removes it. The Overview counts only sponsors on the site and lists hidden ones' dollars as "pledged". On the site every logo sits in the same size box, and white logo backgrounds blend into the section's grey. Styles are in `public/admin/admin.css`, using the site's colors. Tier prices and colors are repeated in `lib.php`, so change them there too if they change in `src/data.ts`.

**Tickets** (`tickets.php`, `tickets.js`): press **+ Make ticket**, type the attendee's name, pick Student or Professional (sponsors' guests are Professional), and optionally add their university or company and email. The admin gives them a unique 8-digit code and the PDF downloads straight away: the SLS ticket design with their name, code and QR filled in. Email it to them yourself. **Download PDF** on any row makes it again with the same code. The QR opens `/admin/index.php?action=checkin&t=<code>`. At the door, a volunteer logged in to the admin on an iPad or phone scans it with the camera app and taps **Check in**, or opens the **Check-in** page, which lists everyone A to Z: typing part of a name, organization or code narrows the list as you type, and **Scan ticket** reads the QR with the iPad camera right in the page (`checkin.js`, jsQR from jsDelivr). Then they tap **Check in** next to the right person. A second check-in shows "Already checked in". Removing a ticket makes its code stop working. Names are personal data, so the list lives in `/home/eimlycmpstk/sls-tickets.json`, next to the config file and outside `public_html`, and never in `data/`. Back it up from File Manager now and then. The blank designs are `public/admin/tickets/ticket-student.pdf` and `ticket-professional.pdf`. `ITE-SLS-Tickets/README.md` says how to remake them if the design changes. pdf-lib and qrcode load from jsDelivr, like pdf.js does for logos.

**Team** (`team.php`, only for you as `admin`): add team members with a name, username, password (you choose it and tell them) and role. **Managers** add and edit sponsors, make tickets and check people in. **Check-in volunteers** land on Check-in and see Overview, Sponsors and Tickets read-only. The pencil changes someone's role or sets a new password if they forget it; the bin removes them, which logs them out at once. Logins are stored as password hashes in `/home/eimlycmpstk/sls-users.json`, next to the config file. The rules are checked on the server in `index.php`, not just by hiding buttons.

**Adding a section:** write `public/admin/<thing>.php` with a `<thing>_page($isPost)` function (copy `sponsors.php`; `lib.php` has login, CSRF, flash messages, `read_json`/`write_json` and `save_image`), require it and add a `case` in `index.php`, and add an entry to `NAV` in `lib.php` for the sidebar. The site reads the new `data/<thing>.json` with `fetch`, as `App.tsx` does for sponsors.

## Stack

- Vite 6
- React 19
- TypeScript
- Tailwind 4 (available; Tesla styles are custom CSS tokens in `index.css`)
# ITE-SLS-FE
