# WhatsApp Order-Update Template — Merchant Setup Guide

SabiCart can message customers **outside the 24-hour service window** (e.g. "your order is ready", "your order was dispatched") — but only through an **approved message template** created in your WhatsApp Business Account. This guide walks you through creating it. It takes about 10 minutes.

---

## What the template does

When you click **Send WhatsApp update** on a paid order in your dashboard, SabiCart sends your customer a message built from this template:

- `{{1}}` is replaced with the **order reference** (e.g. `ordabc123…`)
- `{{2}}` is replaced with the **current fulfillment status** (New, Packing, Ready, Dispatched, Fulfilled)

Anything else in the template is fixed text you write once.

---

## Step 1 — Open WhatsApp Manager

1. Go to **Meta Business Suite** → **WhatsApp Manager**
   (or https://business.facebook.com → your business → **WhatsApp Manager**)
2. Select the **WhatsApp Business Account (WABA)** connected to your store's phone number — the same number customers message.
3. In the left menu, open **Message templates** → **Create template** (or **New template**).

> If you do not see WhatsApp Manager, your number may be registered through a different provider. The template must exist on the WABA that owns the phone number ID configured in your SabiCart store settings.

---

## Step 2 — Fill in the template details

| Field | Value |
|---|---|
| **Name** | `order_update` *(or any lowercase name using only letters, numbers and underscores — you will paste this exact name into SabiCart Settings)* |
| **Category** | **Utility** ← important. Do NOT pick Marketing; utility templates are cheaper and approve faster. |
| **Language** | **English** |

---

## Step 3 — Write the message body

The body **must contain exactly two variables, in this order**:

- `{{1}}` → order reference
- `{{2}}` → fulfillment status

**Recommended body (copy this):**

```
Update on your order {{1}} from our store: status is now {{2}}.

If you have any questions, just reply to this message.
```

When sent, a customer sees something like:

```
Update on your order ordk2f9x... from our store: status is now Ready.

If you have any questions, just reply to this message.
```

### Rules Meta enforces

- Variables must be numbered `{{1}}`, `{{2}}` — no gaps, no `{{3}}` unless you also send a third value (SabiCart only sends two, so **do not add `{{3}}`** or sends will fail).
- No promotional content, discounts, or "buy now" language — that gets the template rejected or re-categorized as Marketing.
- Keep it factual: order reference + status is exactly what utility templates are for.
- You may add a greeting line, your store name, and a closing line — just keep `{{1}}` and `{{2}}` present.

---

## Step 4 — Submit and wait for approval

1. Click **Submit** / **Create template**.
2. Status shows **In review** → usually approved within **minutes to a few hours** (occasionally up to 48h).
3. You will see the status change to **Approved** (green) in the same Message templates list.

> You can create the template *before* customers order — approval is per-template, not per-message.

---

## Step 5 — Connect it to SabiCart

1. In your SabiCart dashboard, open **Settings**.
2. In **Order-update WhatsApp template**, enter the template **name exactly as created** — e.g. `order_update` (lowercase, underscores; no spaces).
3. **Save settings**.

---

## Step 6 — Test it

1. Open any **paid** order → click **Send WhatsApp update**.
2. The customer receives the template message on WhatsApp with their order reference and current status.
3. If you see an error instead, see troubleshooting below.

---

## Troubleshooting

| Symptom | Likely cause | Fix |
|---|---|---|
| "No order-update template configured" | Settings field is empty | Enter the template name in Settings and save |
| Meta error mentioning the template name | Name typo, or template not approved yet | Check spelling; confirm status is **Approved** in WhatsApp Manager |
| "template does not exist" / parameter errors | Body variables don't match | Body must have `{{1}}` and `{{2}}` in that order and no others |
| Message rejected as Marketing | Body contains promo language | Rewrite factually and resubmit |
| Works for some customers, fails for others | Those customers are outside allowed regions or have not messaged the business | Templates can be sent to any customer, but Meta may restrict by country/quality rating |

---

## Good to know

- **Cost:** utility template messages are billed per conversation by Meta (usually cheaper than marketing). Check your WABA pricing.
- **Quality rating:** if customers block or report your template messages, Meta can downgrade your quality rating and pause templates. Only send updates customers expect (status changes), not promotions.
- **One template is enough** — the same template serves every order; the variables change per order.
- You can update the template's wording later in WhatsApp Manager, but the `{{1}}`/`{{2}}` variables must stay in the same positions.
