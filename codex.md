# SabiCart codebase review

Reviewed 21 December 2026. This is a static review of application flows, UI, data handling and maintainability. No live provider transactions or browser sessions were run.

## Overall assessment

The core journey is coherent. An administrator creates a merchant, the merchant activates and completes setup, chooses billing, manages a catalog, and shoppers browse on the storefront or WhatsApp. Verified payment feeds fulfillment and reporting. Shared catalog rules, integer money amounts, order snapshots and operational status pages are useful foundations.

The biggest gaps concern money and lifecycle transitions. Advertising is presented as prepaid without a connected payment flow. Orders can expire while payment is still possible. Offline settlement has no recorded settlement lifecycle. Address these before increasing live traffic.

## Flow map

| Flow | Current path | Assessment |
| --- | --- | --- |
| Setup | /setup → administrator → /admin | Clear first-run path. Deployment depends on database, mail, scheduler and provider setup. |
| Merchant entry | Admin creates store and owner → activation → onboarding → billing | Clear sequence. Legacy stores can skip onboarding. Pending verification allows onboarding completion. |
| Billing | Subscription checkout or 3% commission agreement → active store | Both models exist. Provider renewal and cancellation need staging validation. |
| Catalog | Create, import, edit, duplicate, variants, photos and digital files | Good breadth. File lifecycle needs stronger handling for existing purchases. |
| Discovery | Storefront or WhatsApp menu/search → details → cart | Shared purchase rules help consistency. Storefront has a fixed result limit. |
| Checkout | Storefront handoff → WhatsApp → pickup/delivery → email/address → order → Paystack | One shared checkout path. Late payments need an explicit resolution policy. |
| Fulfillment | Verified payment → receipt → merchant status, tracking and proof → public tracking/download | Paid-only delivery is a good foundation. File replacement can break earlier orders. |
| Finance | Paid totals and commission → offline merchant settlement | Totals are visible. A payout ledger and reconciliation workflow are missing. |
| Advertising | Merchant draft → admin approval → intended display and rewards | Prepayment, placement and shipping-credit integration are incomplete. |
| Operations | Cron/worker → events, messages, reminders, reconciliation → health/digest | Useful visibility exists. Retry scheduling and reconciliation need refinement. |

## Priority findings

### P0 — Advertising approval can activate an unpaid campaign

In app/Services/Ad.php:33–99, a draft stores a declared fee and approval changes its status to active. AdController::create accepts the amount from the form. There is no payment initialization or verified charge associated with the campaign in this path, although the UI describes the fee as prepaid.

**Recommendation** — Add a campaign payment state and reference, verify amount and currency, and require both payment and moderation approval before activation. Show pending payment, paid and rejected states. If billing is manual, record the external receipt and make that process explicit.

### P0 — Cancellation can race with a completed or late payment

Worker.php:64–70 automatically cancels pending orders after the configured age, default 25 hours. OrderCancel.php releases stock and coupon usage. Cancellation does not first reconcile the provider transaction. Worker::confirmOrder only accepts pending orders. A payment completed before cancellation but not yet processed, or through an old link afterward, can remain cancelled locally.

**Recommendation** — Verify before expiry and define a late-payment exception state. Coordinate cancellation and payment confirmation around the locked order state. If a provider cannot invalidate an old checkout, send late payments to a visible refund or fulfillment decision queue. Tell customers when a link expires and avoid claiming no charge was made until confirmed.

### P1 — Digital file updates can invalidate earlier purchases

DashboardController.php:733–747 deletes the old file when a merchant replaces or removes it. Orders snapshot the old path in Commerce.php:765. WebhookController.php:124–129 requires that file to exist for download.

**Recommendation** — Retain immutable file versions while paid orders reference them. Show which version new purchases receive and define an update policy for previous customers. Clean up only unreferenced files.

### P1 — Coupon usage can be consumed without an order

Commerce.php:789–806 increments coupon usage before checking the minimum payment amount. The enclosing message transaction returns normally when the total is too low, so the increment can commit without an order.

**Recommendation** — Calculate and validate the final amount first. Lock the coupon row while checking its limit and increment only with successful order creation. Verify minimum-total and concurrent-last-use cases.

### P1 — Advertising rewards have incomplete accounting and UI

Ad.php:199–239 updates or inserts preferences while resetting existing balance and opt-in fields. The reward budget is read but is never incremented in this service. The amount awarded is the entire configured percentage of the campaign fee for each qualifying click. applyRewardToOrder has no checkout call site, and selectForDisplay and recordImpression have no application call sites. The credit endpoint is separate from payment confirmation.

**Recommendation** — Define reward units, caps and eligibility. Use a transactional reward ledger with one entry per qualifying event and order, preserve preferences and balances, and reserve budget atomically. Connect redemption to the paid-order lifecycle. Add placement and opt-in controls when the full journey works. The fee input is labelled NGN but accepts kobo directly, so display naira and convert explicitly.

### P1 — Offline settlement has no settlement record

DashboardController::paidTotals and the admin balance queries aggregate paid orders and commission. The documented settlement process happens outside the application. The reviewed schema has no settlement transaction.

**Recommendation** — Record settlement batches, included orders, amount, currency, external reference, operator and date. Show outstanding versus settled balances and adjustments for refunds and disputes. Reconcile provider receipts before marking a batch settled.

### P1 — Pending verification can advance to billing

OnboardingController.php:259–281 sets onboarded_at for any outcome except failed, including pending. EnsureOnboarded checks only onboarded_at, and Billing::active checks store status and billing. Manual approval exists in DashboardController::storeApproveVerification.

**Decision needed** — If manual review is asynchronous, show that status prominently and specify which actions are allowed while pending. If approval is required to sell, enforce it at activation and checkout. Avoid charging merchants before revealing a review delay.

### P2 — Reconciliation favors newer orders

Worker.php:200–204 limits pending orders in descending ID order. Repeated runs may revisit the newest unpaid orders and leave older ones unchecked under sustained traffic.

**Recommendation** — Track last verification time and process fairly with bounded retry timing. Record outcomes and expose the oldest unchecked payment in health.

### P2 — Storefront PWA cache lifecycle is inconsistent

StorefrontController.php:276–303 uses a fixed per-store cache name, caches navigation responses and deletes every other cache on activation. Multiple stores share the origin. The worker precaches CSS without the layout's file modification version.

**Recommendation** — Restrict cleanup to the app's own cache prefix and store, version assets from their modification time, and define which pages may be served offline. Mark offline prices and stock as potentially stale. Check two stores on one origin and a stylesheet update.

### P2 — Storefront result limits need clearer navigation

StorefrontController.php:42–44 limits results to 40 without pagination. Product creation caps top-level products at 20, so this matters chiefly for imported or future larger catalogs. Search covers names and descriptions, while category filtering is separate.

**Recommendation** — Add pagination when increasing the catalog limit. Preserve filters and show result counts and useful empty states. Align search behavior across WhatsApp and storefront where practical.

## Other improvements by area

### Onboarding and account

- Show progress across activation, store profile, verification and billing. Pending review should identify the next action and owner.
- Activation resend currently requires an administrator. Consider controlled self-service resend and delivery status for owners who miss the first message.
- Account deletion is a manual request. Add request tracking, ownership and completion status if support volume warrants it.
- Keep setup and operating instructions aligned with commission billing and verification behavior.

### Billing and payments

- BillingController::cancel calls Paystack before recording cancellation locally. A timeout can leave an uncertain remote outcome. Provide a reconciliation state and provider-status refresh.
- Admin force-cancel is local only (DashboardController.php:179–188). Make the remaining provider action a tracked task with a completion state.
- Validate first payment, renewal, failed renewal, cancellation, plan switch, duplicate events and refund/dispute transitions with provider test accounts.
- The subscription callback can say payment was received while verification remains pending. Show a pending state with the reference and a refresh path.

### Orders and inventory

- Centralize allowed payment, fulfillment, cancellation, dispute and refund transitions, including stock and coupon effects.
- Show a merchant-facing reason for failed checkout initialization after five attempts. Provide a recovery action with an audit trail.
- Sendbox quote failure falls back to a flat fee (Commerce.php:298–305). Explain the fallback and decide whether an unavailable quote should pause delivery checkout.
- Stock is reserved before payment. Display reservation expiry and check concurrent purchases of the last item.
- Duplication excludes images and digital files by design. The success message explains this. A direct edit link to the new item would shorten the workflow.

### Reporting and support

- DashboardController::topProducts uses only the newest 200 paid orders. Label the sample scope or aggregate over the requested reporting period.
- Separate gross sales, discounts, delivery, commission, refunds and actual settlements. Use the same definitions in exports and screens.
- Consider a support case linked to the order reference, with status, owner and notes. Public tracking and admin read-only views provide a starting point.
- Extend Health::issues with exhausted initialization attempts, late-payment exceptions and unsettled amounts.

### Maintainability and operations

- DashboardController.php is about 1,200 lines and combines admin, catalog, reporting, fulfillment and settings. Split along existing responsibilities as changes are made.
- Commerce.php combines conversation parsing, cart rules, shipping quotes and order creation. Extract order placement and explicit conversation transitions while preserving the WhatsApp UI.
- Worker.php combines several queues. Give each queue explicit retry timing, attempt history and bounded processing. Track pending age alongside counts.
- Centralize repeated state checks and transaction boundaries before expanding features.
- The repo disallows committed test files. Use temporary checks for changes and remove them afterward. Keep a repeatable acceptance checklist in documentation.
- README conflicts with implementation. It says there is no automatic order expiry, while the worker defaults to 25 hours. It describes no courier integration despite Sendbox quotes, and subscription-only access despite commission billing. Update the flow documentation and production checklist together.

## Suggested delivery order

1. Resolve campaign payment status and late-payment handling. Decide the verification approval policy.
2. Fix coupon consumption and digital file version retention. Add settlement records and reconciliation.
3. Complete or hide unfinished advertising placements and rewards until the full journey works.
4. Improve queue fairness, operational recovery and PWA cache behavior.
5. Split large controllers and services incrementally and update documentation.

## Acceptance checks for the next change

- Complete a new merchant journey through both billing models, including pending verification.
- Buy the last physical item concurrently, abandon checkout, and simulate payment around cancellation.
- Purchase a digital item, replace its file, and confirm the original purchase remains fulfillable.
- Apply a coupon that takes an order below the minimum and confirm usage does not change.
- Approve an unpaid ad and confirm it cannot display. Complete payment, qualify a reward and redeem it once.
- Record a settlement and verify gross, commission, refunds and outstanding amounts reconcile.
- Exercise two storefront PWAs on one origin and refresh after a CSS change.

These are proposed acceptance scenarios. They were not executed during this review.

## Verification performed

The route-list smoke check completed successfully with 114 routes. The local PHP runtime emitted spl_object_hash deprecation warnings from Laravel framework code under PHP 8.6. Check the supported PHP/framework versions before deployment. No PHP files were changed, so PHP lint was not applicable.
