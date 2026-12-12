# Product browsing & creation — review and recommendations

Assessment of how shoppers discover products on WhatsApp and how merchants
manage the catalogue, with prioritized upgrades. Written 2026-12-12 against
the current implementation (coupons, variants, CSV import, analytics all live).

---

## 1. How it works today

**Merchant side**

- Single dashboard page: Add-product form, CSV import, per-product Edit
  panels, coupons, analytics.
- Products: name (≤24 chars), type (physical/digital), price, stock, image,
  digital file, visibility toggle. Physical products can have variants
  (option name, own price/stock/visibility) managed inside the Edit panel.
- Hard cap: 20 products per store (variants count toward it).

**Shopper side (WhatsApp)**

- `MENU` → interactive list message, 9 rows per page, "More products" paging.
- Row = product/variant name + `type · price` description. No image, no
  description, no category.
- Tapping a row adds it to the cart immediately (no detail step) and sends
  the product photo as a captioned image *after* the add.
- Cart commands: `CART`, `REMOVE/LESS/MORE <name>`, `CHECKOUT`, `COUPON`.
- No way to find a product by typing its name — text that isn't a command
  gets the generic "Send MENU…" reply.

---

## 2. Honest critique

### Shopper experience

| Gap | Impact |
|---|---|
| **No text search.** A customer who knows what they want ("shoes", "the red one") must scroll the list and tap blindly. On WhatsApp, typing is the natural behaviour — the app ignores it. | High — this is the #1 navigation gap |
| **No product detail before adding.** Tapping a row adds immediately. Shoppers can't check price variants, see a bigger photo, or read what they're buying before committing. The photo arrives *after* it's in the cart. | High — causes wrong-item orders and returns |
| **No descriptions.** Products have no description field at all. The merchant cannot tell shoppers size, material, what's included. | High for physical goods |
| **Flat list, no categories.** At 20 products it's manageable; the moment a store uses variants well (5 products × 4 options = 20 rows), the list becomes a wall of "Shirt — Red/M", "Shirt — Blue/L"… | Medium — variants make this worse, not better |
| **Paging is linear.** "More products" only goes forward; no page numbers, no jump back, page state isn't shown. | Low-medium |
| **No stock urgency.** "Only 2 left" is a proven conversion driver and it's free — the data exists. | Low effort, real gain |
| **Add is one-tap with no confirmation of options.** With variants, tapping "Shirt — Red/M" is correct, but there's no summary ("Red/M · ₦5,000 · In stock?") before it lands in the cart. | Low |

### Merchant experience

| Gap | Impact |
|---|---|
| **20-product cap is tight with variants.** 5 products × 3 variants = 20 rows — the cap is consumed fast. Either raise it or count only top-level products. | Medium — will block real stores |
| **No duplicate product.** "Same dress, new photo/price" requires re-typing everything or CSV round-trip. | Medium |
| **No bulk stock/price edit.** End-of-season sale = edit 20 products one by one. CSV re-import doesn't update existing rows (it only inserts). | Medium |
| **Variant management is per-parent only.** No cross-product view ("all Red variants out of stock?"). Analytics top-products shows composed names, which is fine. | Low |
| **No product ordering.** `orderBy('id')` — the list shows oldest first. Merchants can't pin bestsellers. | Medium — cheap fix, real merchandising value |

---

## 3. Recommendations — prioritized

### P0 — do these first (high impact, moderate effort)

> **Status 2026-12-12:** 3.1, 3.2 and 3.3 shipped — non-command text is a
> product search; menu/search rows now open a detail card (photo, name,
> description, price, stock hint) with Add to cart / Back / Menu buttons;
> `products.description` exists (forms + optional CSV column). "Back"
> returns to the previous list via conversation state. Also fixed: the
> previously undefined `sendImage()` that would have fataled on any
> product photo. Covered by `ProductVariantsTest` (11 tests).
>
> **Status 2026-12-12:** 3.4 also shipped — `products.category` (free text,
> ≤30 chars) groups MENU and search results into WhatsApp list sections;
> variants inherit their parent's category, uncategorised items land in
> "Other". Merchant side: category field in Add/Edit forms (with
> autocomplete of existing categories), optional CSV column, catalogue
> filter via `?cat=`, category shown on product rows.
>
> **Status 2026-12-12:** 3.1 shipped — non-command text (≥2 chars) is treated as a product search, matching product names, variant option names and variant parent names; replies reuse the interactive list format. Covered by `ProductVariantsTest` search tests.

**3.1 Product search by text.** Let shoppers type a product name.

- In `Commerce::message()`, before the generic fallback: if input isn't a
  command, treat it as a search — match product/variant names
  (case-insensitive substring, same rules as REMOVE matching).
- Reply with the same interactive list format, filtered to matches
  (max 9 + paging if needed). Zero matches → "No products match X — send
  MENU to browse."
- This is ~40 lines in one method and transforms the browsing experience.
  Every competitor WhatsApp shop has this.

**3.2 Product detail step before adding.** Replace instant-add with
view-then-add.

- List row tap sends a detail card instead: image (if set), name,
  description, price, stock hint ("In stock" / "Only N left"), and variant
  options if the tapped item is a parent.
- Buttons/replies: `ADD` (adds the tapped/default variant), `BACK` (re-send
  menu page), `OPTIONS` if variants exist → sends variant list.
- Implementation: reuse the interactive `list_reply` id channel —
  `view:{id}` rows, `addv:{variantId}` for variant picks. Conversation
  state already exists; add a `pending_product` key.
- This also fixes the variant UX properly: today a parent isn't in the
  menu at all, so shoppers can't see "Shirt comes in 4 options" — with a
  detail step, tapping the parent shows its variants as a sub-list.

**3.3 Product description field.** Add `products.description`
(nullable string ≤200 chars).

- Merchant: textarea in Add/Edit forms.
- Shopper: shown in the detail card (3.2) and appended to the list-row
  description when space allows (72-char Meta limit — truncate smartly).
- Also useful in CSV import as an optional 5th column.

### P1 — merchandising & catalogue health

**3.4 Categories.** Add `products.category` (nullable string ≤30, or a
per-store `categories` table if you want management UI).

- WhatsApp list messages support multiple titled sections — group menu
  rows as `CLOTHING`, `ACCESSORIES`… This is the native WhatsApp way and
  needs no new UI patterns.
- Merchant: category field in forms + CSV column + a filter on the
  catalogue table.
- Start with free-text category (simplest); promote to managed list later.

**3.5 Product ordering / featuring.** ✅ Shipped: `products.featured`
boolean (migration 000009). Featured items sort first in MENU and
search results (`orderByDesc('featured')->orderBy('id')`), then oldest
first within each group. Merchant UI: "Feature" checkbox in Add product,
Edit product, and Edit variant; a "Featured" badge shows in the catalogue.
Free-text `sort_order` was skipped — the flag covers the merchandising
use case (pin bestsellers/promos) without drag-and-drop UI.

**3.6 Product cap policy.** ✅ Shipped: the 20-product cap now counts
**top-level products only** — variants are free (a store can have 20
parents plus unlimited variants). Rationale: search + categories (3.1,
3.4) keep large catalogues navigable, and variants are meaningless
without their parent anyway. The catalogue header, Add form gate, CSV
import slots and `productTotal` all use the top-level count.

### P2 — merchant efficiency — all shipped

**3.7 Duplicate product.** ✅ `POST /merchant/products/{id}/duplicate` +
"Copy" button in the catalogue table and mobile cards. Clones name
("X (copy)", ≤24 chars), description, category, type, price, stock,
visibility, featured — **not** image or file (per-product for safety;
digital copies import hidden since they have no file). Variants are
cloned under the new parent. Cap-checked for top-level products.

**3.8 CSV update mode.** ✅ "Update existing products" checkbox on the
import form. Rows whose name matches an existing top-level product
(case-insensitive) update price, stock (physical↔physical only),
description and category — blank description/category cells leave
existing values alone. Unmatched rows insert as before within the cap.
Result message reports "N imported, M updated".

**3.9 Stock alerts.** ✅ Dashboard notice ("N products low on stock")
when any physical product has `stock <= 5`, plus a "Low stock" badge in
the catalogue table Stock column and mobile cards.

### P3 — polish (only if the above land)

- **Variant images** — currently inherit parent's; allow per-variant
  override (column exists, UI doesn't expose it).
- **Digital product variants** — probably never needed; skip.
- **"Only N left" on list rows** — append to description when stock ≤5.
- **Recent/popular section** — "Customers also bought" needs order
  analytics per product; the data's in `store_orders.items` JSON.
- **Product reviews/ratings** — not recommended now; adds moderation
  burden with no clear demand on WhatsApp.

---

## 4. What I'd deliberately NOT do

- **Interactive product carousels / catalogs inside WhatsApp** — Meta's
  Commerce Manager catalog is a different product (requires business
  verification, and this app is deliberately webhook-light). The list
  message is the right tool.
- **More than ~50 products per store** — browsing degrades; the cap is a
  feature, not a bug. Multi-location/inventory is out of scope.
- **Customer accounts/order tracking login** — `/track` + order number +
  STATUS already covers it; accounts add friction WhatsApp users won't
  tolerate.
- **Per-variant digital files** — digital goods don't have meaningful
  variants; keep variants physical-only.

---

## 5. Suggested build order

| Step | Item | Effort | Why first |
|---|---|---|---|
| 1 | 3.1 Text search | ~half day | Biggest navigation win, smallest change |
| 2 | 3.3 Description field | ~half day | Prerequisite for a useful detail card |
| 3 | 3.2 Detail step + variant picker | 1–2 days | The real UX upgrade; needs conversation-state care |
| 4 | 3.4 Categories | ~1 day | Needs the detail/menu rework to pay off |
| ~~5~~ | ~~3.5 Sort/feature~~ ✅ shipped | ~half day | Merchandising control |
| ~~6~~ | ~~3.6 Cap policy~~ ✅ shipped (top-level only) | decision + small change | Done after 3.1/3.4 so bigger catalogues stay navigable |
| ~~7~~ | ~~3.7–3.9~~ ✅ shipped | ~1 day total | Merchant efficiency batch |

Steps 1–3 turn "scroll and hope" into "search → inspect → choose option →
add", which is the best-practice WhatsApp commerce flow within Meta's
messaging constraints.
