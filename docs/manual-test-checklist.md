# Vape Circuit — Manual Test Checklist

**Complete step-by-step verification guide**  
**Application:** Vape Circuit  
**Demo environment:** `http://localhost:8100`  
**Email capture (manual check):** use the configured local test mailbox (Mailpit is included in the Docker stack).  
**Admin sign-in:** Provided separately  

> **How to use this checklist:** Work through the sections in order, ticking each box once the action and its expected result are confirmed. Note any problem beside the step and record it in the Issues Log at the end. Every test in the system is included here. Section 10 is a shorter end-to-end demo path if time is limited.

> **Demo environment defaults:** The built-in test payment provider, flat-rate delivery and log-only SMS are active locally. Africa's Talking sandbox SMS requires your sandbox API key in **Admin → Settings → SMS & offers**. Paystack test keys can also be entered there. Never paste secret keys into chat or tickets.

| Field | Details |
| --- | --- |
| Tester |  |
| Date |  |
| Build / environment |  |
| Overall result | Pass / Needs attention |

---

## 1. Auth, staff and access control

### 1.1 Customer accounts

- [ ] Register a new customer account → verification email arrives in the test mailbox → open the verification link → account is verified.
- [ ] Log out and log back in with the new account; then try a wrong password and confirm the exact first error is shown clearly.
- [ ] Forgot password → enter the account email → reset email arrives → open the reset link → set a new password → login succeeds with the new password.
- [ ] Account → Profile: update name and email; changing email triggers re-verification and shows the unverified notice.
- [ ] Change password from Account → Profile; confirm a wrong current password is rejected clearly.
- [ ] Add a passkey on Account → Profile, log out, sign in with the passkey, then remove the passkey.
- [ ] Account → Addresses: add an address, edit it, set another as default, then delete one. Confirm only one default remains.
- [ ] As a guest, open `/admin` → redirected to login.

### 1.2 Roles and permissions

- [ ] As a logged-in customer, open `/admin` → access is denied cleanly.
- [ ] As admin, open Admin → Staff and create a new **staff** user.
- [ ] Log out and log in as that staff user. Confirm the following are accessible: dashboard, products, categories, attributes, orders, customers and enquiries.
- [ ] As staff, confirm Content & SEO, Imports, Settings, SMS & offers, Operations, Activity and Staff are **not** visible.
- [ ] As staff, open direct URLs for the admin-only areas (`/admin/content/pages`, `/admin/imports`, `/admin/settings`, `/admin/sms`, `/admin/operations`, `/admin/activity`, `/admin/staff`) → each returns 403.
- [ ] As admin, confirm all **18 permissions** and all admin modules are visible, including Customers, Activity and Operations.

**Look for:** clear permission errors, no leaked admin navigation for staff, exact validation messages, and no way for a customer to reach admin pages.

---

## 2. Storefront and catalogue

### 2.1 Homepage and shop

- [ ] Homepage loads the hero, trust strip, category cards, featured products carousel, promotion and rich text sections; all images render with no broken links.
- [ ] Featured carousel: advance and rewind slides on phone, tablet and desktop; confirm controls are visible and usable.
- [ ] Header shows a **Sign up** link when logged out; logged-in customers see their name/Profile linking to the account panel, and admins see the admin link.
- [ ] Open `/shop` → published catalogue shows **35 products** with pagination; the **2 draft products** are absent.
- [ ] Shop cards have a quick **Add to cart** action that adds the product/variant without opening the detail page; confirm the toast and cart count update.
- [ ] Search for `Caliburn` → relevant Caliburn products appear.
- [ ] Search for `mango` → relevant mango flavour products appear.
- [ ] Search for SKU `VC-XROS4-BLK` → the matching product appears.
- [ ] Filter by category, price and brand/flavour where available; try each sort option; confirm filters survive pagination and can be cleared.
- [ ] Visit `/shop/devices` and `/shop/devices/pod-systems`; check breadcrumbs, category image and category content.

### 2.2 Product variants and gallery

- [ ] Open **Caliburn A3** (colour variants): price, compare-at price, stock state and selected variant update correctly when switching colour.
- [ ] Open **Vaporesso XROS 4** (two option groups): test Colour + Bundle combinations and confirm each produces the correct variant, SKU and price.
- [ ] On **Vaporesso XROS 4**, confirm out-of-stock Forest Green “Device only” cannot be added to the cart.
- [ ] Open **OXVA Xlim Pro 2**: Navy Blue is out of stock and cannot be added.
- [ ] Open **SMOK Novo 5**: the inactive Gold variant is hidden from the selector.
- [ ] On a product with multiple images: primary image loads, second and third images are selectable, alt text is present.

### 2.3 Cart, SEO and contact

- [ ] Add multiple products/variants to the cart from product pages; check header cart count and cart drawer update.
- [ ] Cart page: increase and decrease quantity, remove an item, clear the cart, refresh to confirm persistence, and verify totals after each change.
- [ ] Cart page shows **Continue shopping** and it returns to `/shop`.
- [ ] Open `/sitemap` (HTML) and `/sitemap.xml`; confirm links work and drafts are absent. Tracking is linked from navigation/footer.
- [ ] Visit a draft product URL → returns 404.
- [ ] Open `/robots.txt` and `/sitemap.xml` → published products appear; drafts do not.
- [ ] Open `/contact`, submit an enquiry → success toast appears; check admin Enquiries and the captured email in the test mailbox.
- [ ] Open footer and header links; visit an unknown URL → branded 404 page appears.

**Look for:** consistent prices and stock states across catalogue, product page, cart and search; no draft content anywhere on the storefront.

---

## 3. Checkout, delivery, payment and order lifecycle

### 3.1 Checkout and delivery

- [ ] Add an item and open checkout from the cart.
- [ ] Submit with empty/invalid fields → validation errors appear and the first server error is shown verbatim.
- [ ] Enter a valid Kenyan delivery address → delivery quote/ETA appears; try two different drop-off locations and confirm quotes respond to the selected location.
- [ ] Use the map/address picker to set a drop-off location; longitude/latitude and address populate correctly.
- [ ] Change the delivery address → delivery quote recalculates.
- [ ] If delivery is disabled in admin settings, checkout offers pickup only and still places orders.
- [ ] Switch to **Pickup** → pickup name, address and phone are shown, the delivery fee becomes zero, and the order can be placed without a delivery address if allowed.
- [ ] Add delivery notes and place the order.

### 3.2 Payment and confirmation

- [ ] Checkout offers payment options: **M-Pesa**, **Card (Paystack)** and **Cash on delivery** (COD shown only when enabled in settings).
- [ ] Test guest checkout: place an order without signing in and confirm the customer record is created/updated with name, email and phone. Then create an account with the same email and confirm the guest order history is claimed.
- [ ] Confirm card/M-Pesa checkout redirects to the payment provider/fake page; complete payment successfully.
- [ ] Place a COD order: order is created as processing with a pending COD payment; confirm it appears in admin orders.
- [ ] Confirm the order confirmation page shows items, totals, delivery method, payment status and timeline.
- [ ] Confirm order status moves from **Awaiting payment** to **Paid**; stock is reduced and a stock movement exists.
- [ ] Confirm the customer receipt email and admin paid alert email arrive in the test mailbox; SMS is skipped until configured.
- [ ] Try a failed/cancelled fake payment path → order remains unpaid and the customer can retry payment from the order page.

### 3.3 Fulfilment, cancellation and invoice

- [ ] As admin, open the order, add an internal note, then move it to **Processing**.
- [ ] Move the order to **Dispatched** with courier and tracking details, then to **Delivered**.
- [ ] Confirm status emails/SMS include courier and tracking details on dispatch.
- [ ] Cancel a paid order as admin and verify restock and status changes.
- [ ] If the paid order is refundable, test full and partial refund recording and confirm the refund status is shown.
- [ ] Account → Order history → order detail → print invoice; verify the invoice opens and prints correctly.
- [ ] Test a product/order with stock 0 after the order to confirm out-of-stock handling.

**Look for:** totals, stock levels, payment status and timeline staying consistent after every transition.

---

## 4. Admin catalogue, images, stock and import

### 4.1 Product list and creation

- [ ] Admin → Products: search, filter by status/category/stock, use pagination and confirm product thumbnails render.
- [ ] Create a new product with brand/flavour attributes, an option group, multiple variants, compare-at price and initial stock → saves and appears in the storefront if published.
- [ ] Trigger validation errors one at a time: duplicate SKU, duplicate option combination, compare-at price lower than price, missing option value.

### 4.2 Editing, stock, images and categories

- [ ] Edit a product: change price and stock; confirm stock movement history records initial/manual adjustments with a note.
- [ ] Images: upload multiple images at once (up to 10), leave alt text blank or set shared alt text, choose which upload is primary, then reorder up/down, replace alt text and delete an image; confirm the next image becomes primary when deleting the primary.
- [ ] Variants section: confirm example/helper text explains option groups and variants; create a product with Strength and Flavour options → variants generate with clear labels/placeholders.
- [ ] Try uploading an unsupported file/oversized image → exact validation error is shown and no partial files remain.
- [ ] Categories: create/edit a category, move positions, then try deleting a category with products or children → blocked with a clear message.
- [ ] Attributes: create a number, boolean and text attribute; verify each appears in the product editor and on the product page.

### 4.3 CSV import and drafts

- [ ] Open Imports, download the CSV template, preview a valid row and an invalid row, run the import, and inspect the error report and import history.
- [ ] Confirm draft products can be edited in admin but do not appear on the storefront, search or sitemap.

**Look for:** validation errors name the exact field and reason; draft or rejected data never leaks to the storefront.

---

## 5. Admin orders, fulfilment and notifications

- [ ] Admin → Orders: search by order number, phone and email; filter by status and payment; test pagination.
- [ ] Order detail shows customer, items, totals, delivery/pickup details, payment, timeline, notes and available actions.
- [ ] Test manual status transitions; confirm invalid transitions are unavailable.
- [ ] Use the quick action modal from the orders table: confirm it shows pickup, destination and delivery price before dispatching; confirm delivered status can be recorded after dispatch and COD settles.
- [ ] Add internal notes; verify author and timestamp.
- [ ] Test the cancel flow (with restock choice) and refund flow (amount and note); verify timeline and status counts update.
- [ ] Verify each customer notification produces the expected email/SMS copy: placed, paid, processing, dispatched, delivered, cancelled, refunded and payment review.
- [ ] Run `php artisan ops-check` and check queue health; confirm queued jobs process and retry a failed job if one exists.

**Look for:** every order action gives a clear toast and leaves a visible timeline or audit record.

---

## 6. Content CMS, navigation and SEO

### 6.1 Pages and homepage

- [ ] Admin → Content → Pages: create a page, publish it, toggle show in header/footer; verify it appears on the storefront and `/pages/{slug}` renders.
- [ ] Edit page meta title and description; check browser title, meta description and canonical tag.
- [ ] Unpublish the page → returns 404; test a future `published_at` date.
- [ ] Homepage editor: reorder sections, toggle active, edit title/body/image, add/reorder/remove items; verify the homepage updates after reload/cache flush.
- [ ] Navigation editor: update header/footer links; verify the storefront header and footer.

### 6.2 SEO and enquiries

- [ ] SEO & analytics: set homepage meta title/description, GA4 ID and GSC verification; verify tags appear in page source and invalid values are rejected.
- [ ] Check Product JSON-LD, breadcrumb JSON-LD, canonical and Open Graph tags on a published product.
- [ ] Enquiries: open an enquiry, change status, send a reply → captured reply email arrives; verify toast and updated status.

**Look for:** draft, inactive or future content never appears on the live storefront or sitemap.

---

## 7. Settings, delivery, payments and SMS

### 7.1 Store, delivery and payments

- [ ] Settings → Store contact/pickup/delivery: change the details, save and reload; confirm storefront footer/contact and checkout pickup reflect the changes.
- [ ] Set pickup longitude/latitude and toggle delivery on/off; verify checkout pickup origin and delivery availability change.
- [ ] Settings → Payments: toggle Cash on Delivery on/off and verify checkout shows/hides the option.
- [ ] Switch delivery provider between flat rate and own drivers; verify the fee and ETA change. Uber Direct should show a credentials/coverage warning if not configured.
- [ ] Payment settings: fake provider works. Enter Paystack **test** public/secret keys, save, and confirm keys are masked/encrypted and never shown in full.
- [ ] Confirm the public HTTPS webhook URL is shown and copies correctly (set `APP_PUBLIC_URL` to your ngrok/Cloudflare tunnel URL); removing a stored key works.

### 7.2 SMS settings

- [ ] Log-only provider works locally and is rejected in production.
- [ ] Select Africa's Talking → Sandbox; confirm the username is forced to `sandbox`.
- [ ] Paste your sandbox API key, save and reload; confirm the key is masked/encrypted and never shown in full.
- [ ] Open the simulator at `https://simulator.africastalking.com:1517/`, create a simulated number, then send a test SMS from `/admin/sms` or `php artisan app:sms-test +254...`; verify it arrives in the simulator.
- [ ] Toggle order SMS notifications off and on; verify new orders/payment/status changes respect the toggles.

### 7.3 Bulk campaigns

- [ ] Bulk campaign to **Eligible customers**: confirm the eligible-customer count excludes cancelled, expired, pending and payment-review orders; send and verify per-recipient statuses.
- [ ] Manual campaign: paste formatted numbers (`0712 345 678`, `+254 712 345 678`), a duplicate and an invalid token; confirm the preview correctly separates valid and invalid entries.
- [ ] Campaign detail: verify progress, sent/failed counts and pagination; retry failed messages when failures exist.
- [ ] Check the message length/segment counter and confirm over-limit messages are blocked.

**Look for:** no secret key is ever displayed after saving; warnings are clear before going live; SMS statuses match the simulator/log.

---

## 8. Admin workflow tools

### 8.1 Customer management

- [ ] Admin → Customers lists registered and guest customers grouped by email with order count, lifetime value, last order and an account/guest indicator.
- [ ] Search by name, email, phone and order number; clearing search restores the full list.
- [ ] Open a customer → contact details, order count, lifetime value and order history load correctly.
- [ ] Add an internal note → appears with author and timestamp and persists after reload.
- [ ] Click **New order for customer** → manual order form opens prefilled; after saving, the order appears in the customer’s history and lifetime value updates.
- [ ] Click **Resend latest receipt** → clear toast appears and a new receipt entry is added to the order communication log.
- [ ] Open a customer with no orders → page fails gracefully with a readable message.
- [ ] Log in as staff and confirm customers, notes and receipt resend remain accessible.

**Look for:** counts and lifetime value match real orders; the guest vs account badge is clear.

### 8.2 Fulfilment queue, batch actions and packing slips

- [ ] Orders page shows queue tabs **Awaiting packing**, **Dispatch today**, **In transit** and **Delivered** with accurate counts.
- [ ] Queue filters work together with search and status/payment filters; clearing returns to all orders.
- [ ] Select multiple orders and bulk-mark them **processing/packing**, then **dispatched** (with courier, tracking/reference and optional note), then **delivered**; status and timeline update on each order.
- [ ] Try an invalid transition or an empty selection → blocked clearly.
- [ ] Confirm valid bulk changes write an audit entry and send the expected notifications.
- [ ] Open a printable **Packing slip** → includes order number, customer, SKUs/quantities, delivery or pickup details, and prints cleanly.

**Look for:** toasts state how many orders changed; the packing slip is clean when printed.

### 8.3 Low-stock alerts, reserved stock and bulk editing

- [ ] Set a per-variant **low stock threshold** (for example 3); save and reload to confirm it persists.
- [ ] With stock reserved by an active order, reduce a variant to a positive value at or below its threshold → dashboard **Low-stock & reorder alerts** shows stock, threshold and reserved quantity.
- [ ] Reduce a variant to 0 → it appears as out of stock, not low stock.
- [ ] Products filters **Low stock** and **Out of stock** return the correct products and counts.
- [ ] Open `/admin/products/bulk`: filter variants, edit price, stock and threshold for multiple rows, and save.
- [ ] Confirm stock movements and audit details show the bulk update with per-variant before/after values.
- [ ] Save with no changes → shows **No variant changes to save.**
- [ ] Submit invalid values or more than 100 rows → rejected clearly.

**Look for:** dashboard, product filters and bulk editor agree on low/out counts; bulk table fits on tablet width.

### 8.4 First-run setup and health checklist

- [ ] Dashboard setup/health card lists **Email delivery**, **Payments**, **Delivery**, **SMS**, **File storage** and **Queue worker** with status and summary counts.
- [ ] Fake payment and log-only SMS show warnings; missing Paystack/Uber credentials show failures; ready mail, storage and queue show OK.
- [ ] Click **Send test email** → toast appears, email arrives in the test mailbox, and an audit entry is recorded.
- [ ] Click **Send test SMS** → opens the SMS console; send a test message and confirm the result/log.
- [ ] Change a setting and reload → the relevant health item updates.
- [ ] Confirm each health item links to the correct settings or console page.

**Look for:** no secrets are displayed; status matches the actual configuration.

### 8.5 SMS compliance, segments, templates and scheduling

- [ ] Audience selector offers all customers, inactive 30/60/90 days, e-liquid buyers, device buyers and a manual list; recipient count updates.
- [ ] Opted-out numbers are excluded from segment and manual campaigns.
- [ ] Recipient, SMS segment and estimated cost values update as the message changes.
- [ ] Manual list accepts formatted numbers, removes duplicates and lists invalid entries; empty, invalid or fully opted-out lists show the exact first error verbatim.
- [ ] Save a template, select it to populate the composer, then delete it.
- [ ] Add an opt-out number: campaigns exclude it. Remove it: eligibility returns. Invalid numbers are rejected.
- [ ] Schedule a campaign 2–3 minutes ahead → appears as **Scheduled**, dispatches on time, and progress updates from scheduled to sending/sent.
- [ ] Scheduling in the past is rejected clearly.
- [ ] Campaign retry re-queues only failed recipients.

**Look for:** opt-out changes appear in the audit log; scheduled campaigns never send early.

### 8.6 Per-order communication log

- [ ] Open an order → **Communication log** lists emails and SMS with channel/type, recipient, status, timestamp and any error.
- [ ] Place, pay and dispatch the order → new rows appear and update status.
- [ ] Click **Resend receipt** and **Resend status** → clear toasts appear and new log entries are added; resent emails arrive in the test mailbox.
- [ ] Failed sends show the provider error clearly; a later successful resend appears as a separate sent entry.

**Look for:** entries are chronological and readable on mobile.

### 8.7 Admin audit trail

- [ ] Activity is visible to admin only; a staff direct URL returns 403.
- [ ] Perform changes: bulk price/stock edit, order status change, refund, manual payment, settings save, customer note, SMS opt-out/template change, and failed-job retry/delete.
- [ ] Each change appears in `/admin/activity` with actor, action, summary, timestamp, IP and expandable properties.
- [ ] Filter by action and search by actor/summary/subject; pagination preserves the filters.
- [ ] Bulk updates show understandable per-variant before/after details.
- [ ] API keys, passwords and tokens never appear in summaries or properties.

**Look for:** summaries name the record, field and reason clearly.

### 8.8 Content previews and broken-link checker

- [ ] Create or edit a draft page and open **Preview** → draft renders admin-only with `noindex`; live `/pages/{slug}` stays 404 until published.
- [ ] Add an inactive or future-scheduled homepage section → homepage preview includes it marked inactive/not live with `noindex`; the live homepage excludes it.
- [ ] As staff, open the preview routes → 403.
- [ ] Open `/admin/content/links` → **Run check** shows total, ok, broken and external counts with source, label, href, status and reason.
- [ ] Add broken internal links in a page body, a homepage section, navigation and the announcement bar; rerun and confirm each is flagged broken.
- [ ] Fix one broken link, rerun, and confirm it becomes ok.

**Look for:** preview source contains `noindex`; report timestamp updates after each run.

### 8.9 Manual/phone orders, manual payments and customer linking

- [ ] Open **New order** from Orders and **New order for customer** from a customer page.
- [ ] Add variants and quantities, customer details, delivery or pickup, delivery fee and notes.
- [ ] Create an **Unpaid** order → manual order shows correct totals and timeline; a registered email auto-links the account; a stock movement is recorded.
- [ ] Create a **Paid now** order using each method: cash, M-Pesa, bank transfer, card and other; reference and optional M-Pesa code save correctly.
- [ ] Trigger validation errors: missing product/customer details, invalid quantity/fee, inactive or out-of-stock variant; confirm the first error is shown verbatim.
- [ ] Record a manual payment later → payment row, status, timeline and communication log update; invalid or over-balance amounts are rejected.
- [ ] For a guest order, use **Link customer** with a registered email → attaches the order, updates customer lifetime value and hides the link action.
- [ ] Linking an unknown email shows a clear error.

**Look for:** pickup orders show zero delivery fee; the page works at phone width.

### 8.10 Operations monitoring

- [ ] `/admin/operations` is admin-only and shows queue connection/backlog, failed jobs, backup status and the restore runbook.
- [ ] A failed job shows its name, error, attempts and timestamp.
- [ ] Click **Retry** → job re-queues, disappears from failed jobs, toast appears and an audit entry is written.
- [ ] Click **Delete** on a failed job → removes it after confirmation and writes an audit entry.
- [ ] With no backups, the backup card shows a clear empty state and the expected folder layout.
- [ ] Add a valid `backups/backup-YYYYMMDD-HHMMSS/` folder containing `database.dump`, `uploads.tar.gz` and manifest/checksums → reload and confirm backup status shows healthy with details.
- [ ] Remove or corrupt a backup file → status reports the missing or invalid piece.
- [ ] The restore runbook displays the overwrite warning and ordered steps.

**Look for:** failed-job details do not expose secrets; retry/delete controls remain visible on mobile.

---

## 9. Responsive, accessibility and polish

- [ ] Test at **~375px phone**, **~768px tablet** and **1280–1440px desktop**: home, shop, product, cart, checkout, account, reports, stock, admin dashboard, products, product editor, bulk editor, orders, order create, customers, content preview/links, activity, operations, settings and SMS pages have **no horizontal overflow**.
- [ ] Tables collapse or scroll cleanly on mobile; key actions remain visible.
- [ ] Keyboard-only pass through header, mobile menu, cart drawer, dialogs, variant selector, order bulk controls, SMS composer and checkout forms; focus rings are visible.
- [ ] Form pass: every input has a label, errors are associated, dialogs have titles, and reduced-motion preference is respected.
- [ ] Toasts name the record, field and reason clearly; error toasts surface the first server error.
- [ ] Confirm 403, 404, 500 and 419 pages use the branded error layout.

**Look for:** no clipped controls or page-level horizontal scrolling at any breakpoint.

---

## 10. Essential demo path (if time is limited)

1. Home → Shop → search/filter → product with variants → add to cart → checkout → pickup/delivery quote → place order → fake payment success.
2. Confirm the confirmation page, receipt email, admin order and stock decrement.
3. Admin Orders queue tabs → select orders → bulk mark processing/dispatched (courier + tracking) → print packing slip → deliver.
4. Customer page: search, add note, resend receipt, start a manual order.
5. Manual unpaid order → record manual payment → link a guest order to a registered customer.
6. Set a low-stock threshold and bulk-edit price/stock; check the dashboard alert plus stock movement and audit entries.
7. Dashboard health checklist → Send test email → confirm the test mailbox; check `/admin/operations` failed-job retry and backup card.
8. `/admin/sms`: add an opt-out, save a template, send or schedule a campaign after entering your Africa's Talking key.
9. Content draft preview → run broken-link check → fix a flagged link → confirm changes appear in the audit trail.
10. Account → order detail → invoice.

---

## 11. Feedback sweep verification

### 11.1 Tracking, sitemap and guest records

- [ ] Open `/track`; choose lookup by email or phone (as configured in admin settings), enter an order's email or phone, and confirm the order and status appear.
- [ ] Try an unknown email/phone → clear empty state, no server error.
- [ ] Open `/sitemap` from the footer; verify categories, products and content links work and draft products are absent.
- [ ] Guest checkout: after placing an order, create an account with the same email and confirm the order appears under Account → Orders.
- [ ] As an admin, open Orders and confirm guest/customer details show and customer records are updated.

### 11.2 Admin order dispatch/deliver modal and status changes

- [ ] From the orders table, click the quick status action → a designed modal opens (not a browser confirm), showing pickup location, destination and delivery price.
- [ ] Confirm dispatch from the modal → status becomes Dispatched and the customer receives the dispatched notification.
- [ ] Confirm delivery from the modal on a dispatched order (enter delivered-to name) → status becomes Delivered; COD payment settles to successful.
- [ ] Change status inline from the orders table and verify the timeline/audit trail updates.
- [ ] Test invalid transitions (e.g. deliver before dispatch) → option unavailable or clear error.
- [ ] Test deleting a record anywhere in admin (product image, SMS template, page, category, attribute, homepage item, operations job) → custom styled confirmation modal appears and Cancel leaves data untouched.

### 11.3 Multi-image upload and variants UX

- [ ] Product editor → upload 3–10 images in one submission, choose primary index, verify order and primary selection.
- [ ] Reorder, edit alt text, delete primary → next image promotes to primary.
- [ ] Confirm variant help text/example makes option groups and variant rows understandable before creating variants.

### 11.4 Reports and stock management

- [ ] Admin → Reports loads summary cards (revenue, paid orders, AOV, new customers), revenue chart/list, top products, payment and status breakdowns, low-stock watchlist.
- [ ] Change date range and use presets 7/30/90 days; confirm data refreshes.
- [ ] Open low-stock link → `/admin/stock?state=low` shows matching variants.
- [ ] Admin → Stock lists variants with stock, reserved and threshold; adjust stock with a note → stock movement and audit trail record it; invalid input shows the first error.
- [ ] As staff without `reports.view` / `stock.adjust`, confirm the nav items and URLs are forbidden.

### 11.5 Branded exports and emails

- [ ] Open a table with an Export menu (orders, products, categories, attributes, customers, stock, reports, enquiries, activity, pages, SMS, staff, imports) and download XLSX, PDF and CSV.
- [ ] Confirm XLSX opens with branded headers and current filters applied; CSV opens cleanly; PDF is well designed with branding and readable tables.
- [ ] Confirm reports export respects the selected from/to date range.
- [ ] Confirm staff export permissions: staff can export orders but not staff/activity; guests are redirected to login.
- [ ] Trigger verification, password reset and test email → all use the branded Vape Circuit layout (no missing logo/plain unbranded copy).

### 11.6 Settings, delivery, payments and env notes

- [ ] Set pickup location + longitude/latitude; customer picks drop-off on the map; confirm quotes vary by distance/location and only quotes are shown.
- [ ] Toggle delivery off → checkout is pickup only.
- [ ] Toggle COD on → checkout shows Cash on delivery; toggle off → hidden.
- [ ] Set `APP_PUBLIC_URL` in `.env` (tunnel URL for local webhook testing) and verify the admin webhook URL reflects it.
- [ ] Save settings even when Uber credentials are blank; confirm unrelated settings still save without Uber validation blocking.

---

## Appendix A — Seeded demo reference

| Area | Seeded test cases |
| --- | --- |
| Catalogue | 12 categories (4 parents, 8 subcategories), 37 products (35 published, 2 drafts, 6 featured), 77 variants |
| Colour variants | **Caliburn A3** |
| Two-group variants | **Vaporesso XROS 4** — Forest Green “Device only” is out of stock |
| Out-of-stock variant | **OXVA Xlim Pro 2** — Navy Blue |
| Hidden inactive variant | **SMOK Novo 5** — Gold |
| Search samples | `Caliburn`, `mango`, SKU `VC-XROS4-BLK` |
| Images | 80 processed images with 480/960 JPEG and WebP derivatives |
| Defaults | Payment provider `fake` plus Card/M-Pesa via Paystack and COD toggle, delivery `flat_rate` (KES 300), tracking lookup mode configurable, SMS sandbox not configured until key is entered |

---

## Appendix B — Issues log

| Section / step | What happened | Expected result | Severity | Status |
| --- | --- | --- | --- | --- |
|  |  |  |  |  |
|  |  |  |  |  |
|  |  |  |  |  |
|  |  |  |  |  |
|  |  |  |  |  |

---

*End of checklist.*
