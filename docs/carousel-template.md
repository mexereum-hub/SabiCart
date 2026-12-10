# WhatsApp product carousel template

SabiCart sends an approved **marketing media-card carousel template** when `META_CAROUSEL_TEMPLATE` is set. WhatsApp does not allow free-form carousels, and an approved template always sends exactly the number of cards it was created with.

Create the template **once per merchant WABA**, with the same name and language on every WABA. `META_CAROUSEL_CARDS` must equal the card count below.

## Shape the app expects

- Category: `marketing`
- Body: static text (no variables), e.g.
  `Choose an item to add. Tap Select on a card, or send CART or CHECKOUT.`
- Cards: **exactly N** cards (`META_CAROUSEL_CARDS`, 2–10). Every card must have the same components:
  - header: `image`
  - body: exactly two text variables — `{{1}}` product name / card title, `{{2}}` price or description
  - buttons: one `quick_reply` button labelled `Select`

The app fills the image (HTTPS link), the two body variables, and the button payload (`add:<id>`, `page:<n>`, `checkout`, `cart`) at send time.

Recommended: **3 cards** (2 products per page + 1 navigation card). It works for any catalogue size; larger templates need fuller pages or the interactive list is used instead.

## Create it in WhatsApp Manager (no API calls)

1. WhatsApp Manager → **Account tools → Message templates → Create template**.
2. Category **Marketing**, name e.g. `product_carousel_3`, language `English (US)`.
3. Body: paste the static text above.
4. Add a **Carousel**, choose the card count (3), and for each card:
   - Header: an image.
   - Body: `{{1}}` on the first line and `{{2}}` on the second.
   - Button: **Quick reply**, label `Select`.
5. Submit for review. Once approved, set in `.env`:

```dotenv
META_CAROUSEL_TEMPLATE=product_carousel_3
META_CAROUSEL_LANGUAGE=en_US
META_CAROUSEL_CARDS=3
```

Repeat the template on every merchant's WABA (same name and language), then run `php artisan config:clear`.

## Create it with the API

Sample images for each card must be uploaded first with the [Resumable Upload API](https://developers.facebook.com/docs/graph-api/guides/upload); use each returned handle as `<CARD_HEADER_ASSET_HANDLE>`. Then:

```bash
curl -X POST "https://graph.facebook.com/v24.0/<WABA_ID>/message_templates" \
  -H "Authorization: Bearer <TOKEN>" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "product_carousel_3",
    "language": "en_US",
    "category": "marketing",
    "components": [
      {
        "type": "body",
        "text": "Choose an item to add. Tap Select on a card, or send CART or CHECKOUT."
      },
      {
        "type": "carousel",
        "cards": [
          {
            "components": [
              { "type": "header", "format": "image", "example": { "header_handle": ["<CARD_1_HEADER_HANDLE>"] } },
              { "type": "body", "text": "{{1}}\n{{2}}" },
              { "type": "buttons", "buttons": [{ "type": "quick_reply", "text": "Select" }] }
            ]
          },
          {
            "components": [
              { "type": "header", "format": "image", "example": { "header_handle": ["<CARD_2_HEADER_HANDLE>"] } },
              { "type": "body", "text": "{{1}}\n{{2}}" },
              { "type": "buttons", "buttons": [{ "type": "quick_reply", "text": "Select" }] }
            ]
          },
          {
            "components": [
              { "type": "header", "format": "image", "example": { "header_handle": ["<CARD_3_HEADER_HANDLE>"] } },
              { "type": "body", "text": "{{1}}\n{{2}}" },
              { "type": "buttons", "buttons": [{ "type": "quick_reply", "text": "Select" }] }
            ]
          }
        ]
      }
    ]
  }'
```

## What the app sends

For a 3-card template with two products, the queued payload is:

```json
{
  "type": "template",
  "template": {
    "name": "product_carousel_3",
    "language": { "code": "en_US" },
    "components": [
      {
        "type": "carousel",
        "cards": [
          {
            "card_index": 0,
            "components": [
              { "type": "header", "parameters": [{ "type": "image", "image": { "link": "https://your-domain/media/products/1/photo.jpg" } }] },
              { "type": "body", "parameters": [{ "type": "text", "text": "Sample mug" }, { "type": "text", "text": "physical · NGN 2,500.00" }] },
              { "type": "button", "sub_type": "quick_reply", "index": 0, "parameters": [{ "type": "payload", "payload": "add:2" }] }
            ]
          },
          {
            "card_index": 1,
            "components": [
              { "type": "header", "parameters": [{ "type": "image", "image": { "link": "https://your-domain/branding/carousel-placeholder.png" } }] },
              { "type": "body", "parameters": [{ "type": "text", "text": "More products" }, { "type": "text", "text": "Tap Select to see the next items." }] },
              { "type": "button", "sub_type": "quick_reply", "index": 0, "parameters": [{ "type": "payload", "payload": "page:1" }] }
            ]
          },
          {
            "card_index": 2,
            "components": [
              { "type": "header", "parameters": [{ "type": "image", "image": { "link": "https://your-domain/branding/carousel-placeholder.png" } }] },
              { "type": "body", "parameters": [{ "type": "text", "text": "Checkout" }, { "type": "text", "text": "Tap Select to pay for your cart." }] },
              { "type": "button", "sub_type": "quick_reply", "index": 0, "parameters": [{ "type": "payload", "payload": "checkout" }] }
            ]
          }
        ]
      }
    ]
  }
}
```

Notes:

- Marketing templates are subject to Meta's opt-in, quality and per-user marketing limits, even when sent in reply to `MENU`.
- Image links must be public HTTPS. The app serves product images from `/media/products/...`; `APP_URL` must be the public HTTPS domain.
- If no template is configured, or a page cannot fill the exact card count, the interactive list is sent instead.
