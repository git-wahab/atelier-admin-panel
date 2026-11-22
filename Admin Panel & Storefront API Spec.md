# Admin Panel & Storefront API Spec

Laravel + Blade admin with a public JSON API for the Next.js storefront.

Nov 22, 2026 · @Abdul Wahab Shahid

## Scope and locked decisions

The Laravel app owns all commercial data and exposes a public JSON API that the Next.js storefront reads; the storefront keeps its own page design and marketing copy in code. Orders are recorded without taking payment, and stock is tracked per size.

### In scope

Products and their per-size variants, collections, prices, stock, FAQ entries, store settings, orders, contact messages, newsletter subscribers and discount codes. The admin panel is server-rendered Blade, used by staff on a desktop browser.

### Out of scope

Hero headlines, the craft section and the artwork-to-sleeve sequence stay hardcoded in `app/page.tsx`. They are page design, not commercial data, and turning them into database fields would buy editing freedom nobody asked for at the cost of a page builder. The side-by-side comparison is a partial exception: the rows that read the same for every piece move into settings, so that section stops depending on there being exactly two products.

Also excluded for now: online card payment, customer accounts, multi-currency, multi-language, shipping zones and returns processing.

### Decisions taken

| Decision | Choice | What follows from it |
| --- | --- | --- |
| API scope | Products, variants, prices, stock, FAQ and settings come from the API | `lib/products.ts`, `lib/config.ts` and `lib/faq.ts` become fetches; marketing copy stays in the repo |
| Payment | None online yet | Orders open at `awaiting_payment`; staff mark them paid by hand; no payment keys, no webhooks |
| Stock | Per size | A `product_variants` row per product-size pair; sold-out sizes are disabled in the picker, not hidden |
| Admin modules | Products, collections, orders, contact messages, newsletter, discounts, settings | Seven modules plus a dashboard; one staff role to begin with |
| Catalogue scale | Built for a growing catalogue, not for two products | Collections, related products and an `is_featured` flag; paginated list endpoints with a card payload; a `/products` route on the storefront |

Deferring payment is the decision that most shapes the rest. Because no provider confirms anything, the order record is the single source of truth and every status change is a deliberate staff action. The order model is built so a payment provider can be added later without altering the schema, only by adding statuses and a webhook.

### The catalogue will grow

The storefront was built around two designs, and in a few places that number is baked in rather than inferred. The schema and API described here assume the opposite: that the catalogue grows, and that nothing should need a migration or a redesign when it does.

Three structures carry that. `is_featured` lets the homepage show a chosen handful rather than everything. `collections` and its pivot let products be grouped and browsed, with an order per collection. `related_products` lets a product page suggest something chosen instead of "the other one". Alongside them, paginated list endpoints and the split between a card payload and a full one keep response size flat as the row count rises.

What none of that does is make the page design elastic by itself. The homepage, the comparison section and `otherProduct()` each hold a two-product assumption in code, and the test suite pins all three deliberately so they fail loudly. They are listed with their fixes under [The two-product assumptions break](#mkrt2v34r24.51159), and they should be addressed before the admin panel goes live — because the panel is what turns adding a third product into a one-minute job.

### Guest checkout is permanent

There are no customer accounts and none are planned. That is a constraint on the design, not a feature yet to build, and it has consequences worth stating plainly:

- **There is no `customers` table.** Identity is the email address recorded on each order. Two orders from the same person are related only by that string.
- **Every order carries a full address snapshot.** Nothing is looked up from a profile, so a later address change must never rewrite a past order.
- **Order lookup replaces order history.** A visitor finds an order with its number plus the email it was placed under. No password, no magic link.
- **The cart stays in the browser.** `localStorage` under `luxCart` remains the only cart store, so a cart cannot be recovered on another device, and the server never sees it until checkout.
- **Repeat customers are visible only to staff.** Admin can group orders by email, which is enough for support but is not a loyalty feature.
- **Abuse protection carries more weight.** An unauthenticated endpoint that creates orders and decrements stock is open to anyone, so rate limiting and the stock transaction are load-bearing rather than defensive extras.
- **Data deletion needs a path by email.** With no account to delete, a removal request has to be served by an admin action that finds orders by address and anonymises them.

## Architecture and deployment

Two deployables. The Laravel application serves both the Blade admin and the public API from one codebase; the Next.js storefront is the only thing the public browser talks to.

&#91;embedded content: architecture · 2 applications, 6 paths\]

Reads go straight from Next.js server components to the API, because they are public, cacheable and better off without an extra hop. Writes take the longer path through a route handler so the shared secret stays on a server.

### Deployment

| Piece | Runs on | Notes |
| --- | --- | --- |
| Next.js storefront | Vercel, or Node behind nginx | `shop.example.com` |
| Laravel app | A VPS or managed PHP host | `admin.example.com`, serving both admin and API |
| MySQL 8 | Alongside Laravel | One database, no replicas needed at this size |
| Object storage | S3-compatible, with a CDN | Product images; `public/images` is only a fallback |
| Queue worker | Supervisor on the Laravel host | Mail and revalidation calls |
| Scheduler | Cron, one minute | Only housekeeping; nothing in the order path depends on it |

Separate subdomains rather than a path split. The two applications have different runtimes, deploy on different cadences, and putting the admin behind its own hostname means a storefront rebuild can never take the order queue down with it.

### CORS

The API allows only the storefront origins, one list per environment, named explicitly. No wildcard, because these endpoints create orders.

In practice CORS matters less here than it looks: with writes proxied through Next.js route handlers, the only browser-originating requests are the cached `GET`s. If every read also moved server-side, the allowlist would protect nothing that is not already public — keep it anyway, as the cost is a config line.

### Caching and revalidation

The API sends `Cache-Control: public, max-age=300` on products and `900` on FAQs and settings; Next.js mirrors those as `revalidate` windows. Write endpoints send `no-store`.

Saving a product in the admin fires a queued job that calls the storefront's revalidation route with `REVALIDATE_SECRET`, so a price change is live in seconds. Without it, staff change a price, reload the shop, see the old figure and reasonably conclude the save failed — then change it again.

The job is queued rather than inline so that a storefront that is down, redeploying or slow cannot make saving a product fail in the admin.

### Environments

Three: local, staging, production. Staging runs the same pair against its own database and a mail catcher, and is where the storefront cutover is rehearsed before it is done for real.

The one rule worth stating: staging must never point at the production API. A seeded staging storefront that quietly reads live products will show stale or wrong data for weeks before anyone works out why.

## Data model

Fourteen tables. Two conventions run through all of them, and both exist to protect order history.

**Money is stored as integer minor units.** Every amount is an unsigned integer of cents in a `*_minor` column, never a float or decimal. The storefront's `money()` helper formats with `toFixed(2)`, which carries binary-float artefacts — `1.005` renders as `$1.00`. Keeping the server in integers means those artefacts never accumulate in a stored total.

**Order rows snapshot what they reference.** An order item copies the product name, slug, size and unit price at the moment of purchase. Editing a product's name or price later must not silently rewrite what a customer was charged, and with no customer account there is no second record of the transaction to fall back on.

### products

One row per design. Carries the product's own copy, which moves out of `lib/products.ts`.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigIncrements |  |
| `slug` | string(120), unique | URL key; `whispering-crane-bird` |
| `name` | string(160) | Full display name |
| `name_lead` | string(120) | Name minus its last words |
| `name_tail` | string(60), nullable | Set in bronze italic by the heading |
| `number` | string(8), unique | Design number, `01`; zero-padded |
| `fleece` | string(60) | `Ivory`, `Charcoal` |
| `dot_hex` | char(7) | Thread swatch; validated `/^#[0-9A-Fa-f]{6}$/` |
| `threads` | string(160) | `Blue, silver, copper-rose` |
| `price_minor` | unsignedInteger | Base price; a variant may override |
| `short` | string(400) | Card copy and meta description |
| `description` | text | Buy-panel paragraph |
| `motif` | string(120) | Facts strip value |
| `motif_note` | string(255) | Facts strip note |
| `art_heading_lead` | string(120) |  |
| `art_heading_tail` | string(120) |  |
| `story` | text | Artwork section body |
| `close_heading_lead` | string(120) |  |
| `close_heading_tail` | string(120) |  |
| `position` | smallInteger, default 0 | Order within a listing |
| `is_active` | boolean, default true | False hides it from the API |
| `is_featured` | boolean, default false | Picks the design out for the homepage |
| `published_at` | timestamp, nullable | Null means never published |
| `created_at` / `updated_at` | timestamps |  |
| `deleted_at` | softDeletes | Never hard-delete a product with orders |

Indexes: unique on `slug` and `number`; composite `(is_active, position)` for an ordered listing, and `(is_active, is_featured, position)` for the homepage pick. Add `(is_active, published_at)` once the catalogue is large enough to want a newest-first sort.

`is_featured` is separate from `position` because order and prominence are different questions. With two designs the homepage showed both and the question never came up; with forty it shows a chosen handful, and `position` alone cannot say which. Keep the featured set small — that layout is built for a few large plates, not a grid — and enforce the ceiling in the admin rather than in the schema, so the number can change without a migration.

### product\_variants

One row per product-size pair. This is the unit that holds stock and the unit an order item points at.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigIncrements |  |
| `product_id` | foreignId, cascade on delete |  |
| `size` | string(8) | `XS` to `XL` |
| `sku` | string(64), unique, nullable | For your own fulfilment records |
| `stock` | unsignedInteger, default 0 | Units on hand; see the stock section |
| `price_minor` | unsignedInteger, nullable | Null inherits `products.price_minor` |
| `is_active` | boolean, default true | False removes the size from the picker |
| `position` | smallInteger | Picker order, so `XS` precedes `S` |
| `created_at` / `updated_at` | timestamps |  |

Indexes: unique `(product_id, size)`, which makes the pair the natural key the cart resolves against.

### product\_images

Every image a product page renders, distinguished by `role` rather than by separate columns on `products`.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigIncrements |  |
| `product_id` | foreignId, cascade on delete |  |
| `role` | enum | `hoodie`, `pair`, `gallery`, `figure` |
| `path` | string(255) | Storage path, served from `public/storage` or a CDN |
| `alt` | string(255) | Required unless the image is decorative |
| `caption` | string(120), nullable | `figure` only; `1 · The artwork` |
| `note` | string(255), nullable | `figure` only |
| `ratio` | enum, nullable | `3/4`, `1/1`, `4/5` |
| `focal_position` | string(16), nullable | CSS pair, `50% 20%` |
| `is_plain` | boolean, default false | White-ground artwork on a light panel |
| `width` / `height` | unsignedSmallInteger, nullable | Intrinsic size, so `next/image` reserves space |
| `position` | smallInteger | Order within its role |
| `created_at` / `updated_at` | timestamps |  |

Indexes: `(product_id, role, position)`. Validation enforces exactly one `hoodie` and one `pair` per product, and `caption` plus `note` present on every `figure`.

### collections

Optional until the catalogue outgrows a single page, but worth putting in the schema from the start: retrofitting a pivot table onto a live product table is far more disruptive than shipping one that sits empty for a while.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigIncrements |  |
| `slug` | string(120), unique | URL key; `winter-capsule` |
| `name` | string(160) | Full display name |
| `name_lead` | string(120) | Name minus its last words |
| `name_tail` | string(60), nullable | Set in bronze italic by the heading |
| `short` | string(400) | Index-card copy and meta description |
| `description` | text, nullable | Body above the grid |
| `hero_image_path` | string(255), nullable | Banner; falls back to the first member product's hoodie shot |
| `position` | smallInteger, default 0 | Order in the nav and on the collection index |
| `is_active` | boolean, default true | False hides it from the API |
| `published_at` | timestamp, nullable | Null means never published |
| `created_at` / `updated_at` | timestamps |  |
| `deleted_at` | softDeletes |  |

Indexes: unique on `slug`; composite `(is_active, position)`.

### collection\_product

| Column | Type | Notes |
| --- | --- | --- |
| `collection_id` | foreignId, cascade on delete |  |
| `product_id` | foreignId, cascade on delete |  |
| `position` | smallInteger, default 0 | Order within this collection |

Primary key `(collection_id, product_id)`; index `(collection_id, position)`. A product may sit in several collections, and `position` here is per-collection — which is why the product's own `position` column stays: it orders the full catalogue listing, where no collection is in play.

### related\_products

This table is what replaces `otherProduct()`. The current helper returns the first design that is not the one on screen, which is exactly right for two products and arbitrary for twenty.

| Column | Type | Notes |
| --- | --- | --- |
| `product_id` | foreignId, cascade on delete | The product being viewed |
| `related_product_id` | foreignId, cascade on delete | What to show beneath it |
| `position` | smallInteger, default 0 | Order of the suggestions |

Primary key `(product_id, related_product_id)`; index `(product_id, position)`. A model-level guard should reject `product_id = related_product_id`.

Relations are deliberately one-way: an editor often wants A to point at B without B pointing back. Where a product has no rows here, the API falls back to other active products in the same collection, then to the most recently published active products — so a product page always has something to show beneath it and nobody has to fill this table in before launch.

### orders

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigIncrements |  |
| `order_number` | string(16), unique | Customer-facing; `AT-7F3K2Q` |
| `status` | string(32), indexed | See the lifecycle section |
| `email` | string(190), indexed | The only identity a guest order has |
| `first_name` / `last_name` | string(80) |  |
| `phone` | string(40), nullable |  |
| `address_line1` | string(190) |  |
| `address_line2` | string(190), nullable |  |
| `city` | string(120) |  |
| `postcode` | string(32) |  |
| `country` | string(80) | Free text, matching the storefront's input |
| `subtotal_minor` | unsignedInteger | Sum of line totals |
| `discount_minor` | unsignedInteger, default 0 |  |
| `shipping_minor` | unsignedInteger, default 0 |  |
| `tax_minor` | unsignedInteger, default 0 |  |
| `total_minor` | unsignedInteger | Stored, not computed on read |
| `currency` | char(3), default `USD` |  |
| `discount_code_id` | foreignId, nullable, null on delete |  |
| `discount_code` | string(40), nullable | Snapshot of the code as typed |
| `customer_note` | text, nullable |  |
| `admin_note` | text, nullable | Staff only, never returned by the API |
| `paid_at` | timestamp, nullable | Set when staff mark it paid |
| `shipped_at` | timestamp, nullable |  |
| `cancelled_at` | timestamp, nullable |  |
| `tracking_carrier` | string(60), nullable |  |
| `tracking_number` | string(80), nullable |  |
| `ip_hash` | char(64), nullable | SHA-256 of the IP, for rate limiting and abuse review |
| `user_agent` | string(255), nullable |  |
| `created_at` / `updated_at` | timestamps |  |

Indexes: unique on `order_number`; `(email, created_at)` for the lookup endpoint and for grouping a repeat customer's orders; `(status, created_at)` for the admin queue.

### order\_items

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigIncrements |  |
| `order_id` | foreignId, cascade on delete |  |
| `product_variant_id` | foreignId, nullable, null on delete | Null if the variant is later removed |
| `product_slug` | string(120) | Snapshot |
| `product_name` | string(160) | Snapshot |
| `size` | string(8) | Snapshot |
| `unit_price_minor` | unsignedInteger | Snapshot of the price charged |
| `qty` | unsignedSmallInteger | At least 1 |
| `line_total_minor` | unsignedInteger | `unit_price_minor * qty` |
| `created_at` / `updated_at` | timestamps |  |

Indexes: `(order_id)`, plus `(product_variant_id)` for a per-variant sales report.

### discount\_codes

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigIncrements |  |
| `code` | string(40), unique | Stored uppercase, compared case-insensitively |
| `type` | enum | `percent` or `fixed` |
| `value` | unsignedInteger | 1–100 for `percent`, minor units for `fixed` |
| `min_subtotal_minor` | unsignedInteger, nullable | Threshold before the code applies |
| `max_redemptions` | unsignedInteger, nullable | Null means unlimited |
| `times_redeemed` | unsignedInteger, default 0 | Incremented inside the order transaction |
| `starts_at` / `ends_at` | timestamp, nullable | Null ends are open |
| `is_active` | boolean, default true |  |
| `created_at` / `updated_at` | timestamps |  |

### faqs

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigIncrements |  |
| `question` | string(255) |  |
| `answer` | text |  |
| `position` | smallInteger |  |
| `is_active` | boolean, default true |  |
| `created_at` / `updated_at` | timestamps |  |

### contact\_messages

Mirrors the five fields the storefront's contact form already posts.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigIncrements |  |
| `name` | string(120) |  |
| `email` | string(190), indexed |  |
| `topic` | string(160) | The form's Subject field |
| `order_reference` | string(40), nullable | The form's optional order number |
| `message` | text |  |
| `status` | enum, default `new` | `new`, `handled` |
| `handled_at` | timestamp, nullable |  |
| `handled_by` | foreignId, nullable | References `admin_users` |
| `ip_hash` | char(64), nullable |  |
| `created_at` / `updated_at` | timestamps |  |

### newsletter\_subscribers

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigIncrements |  |
| `email` | string(190), unique |  |
| `status` | enum, default `subscribed` | `subscribed`, `unsubscribed` |
| `source` | string(40), nullable | `footer`, `homepage` |
| `subscribed_at` | timestamp |  |
| `unsubscribed_at` | timestamp, nullable |  |
| `ip_hash` | char(64), nullable |  |
| `created_at` / `updated_at` | timestamps |  |

Re-subscribing an unsubscribed address updates the existing row rather than inserting a duplicate.

### settings

Key-value, so a new setting needs no migration. Each key replaces a value currently hardcoded in `lib/config.ts`.

| Column | Type | Notes |
| --- | --- | --- |
| `key` | string(64), primary | `shipping_flat_minor` |
| `value` | text, nullable | Stored as a string, cast on read |
| `cast` | enum, default `string` | `string`, `integer`, `boolean`, `json` |
| `group` | string(32) | `commerce`, `notes`, `contact` |
| `updated_at` | timestamp |  |

Seeded keys: `brand_name`, `currency`, `shipping_flat_minor`, `tax_rate_bp` (basis points, so 8.5% is 850), `note_shipping`, `note_returns`, `note_fabric`, `note_fit`, `note_care`, `note_size_guide`, `note_delivery`, `note_delivery_methods`, `contact_email`, `contact_instagram`, `contact_other_social`, `contact_hours`, `contact_response_time`.

### admin\_users

Laravel's default `users` table, with registration routes removed and one column added.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigIncrements |  |
| `name` | string(120) |  |
| `email` | string(190), unique |  |
| `password` | string | Hashed |
| `is_active` | boolean, default true | False blocks sign-in without deleting history |
| `remember_token` | string(100), nullable |  |
| `created_at` / `updated_at` | timestamps |  |

## Product content model

The API returns each product in the exact shape of the existing `Product` type in `lib/products.ts`, camelCase and all. This is a deliberate constraint, not a coincidence: it means the type stays as written, every component keeps its current props, and the test suite's assertions against product fields keep passing. The only additions are `price` and `variants`, which the storefront does not have today.

Store in snake\_case, serialise in camelCase. A Laravel API Resource does the translation in one place.

### Field mapping

| `Product` field | Column | Notes |
| --- | --- | --- |
| `slug` | `products.slug` | Unchanged |
| `name` | `products.name` |  |
| `nameLead` | `products.name_lead` | Validation enforces `name_lead + ' ' + name_tail === name` |
| `nameTail` | `products.name_tail` |  |
| `number` | `products.number` |  |
| `fleece` | `products.fleece` |  |
| `dot` | `products.dot_hex` |  |
| `threads` | `products.threads` |  |
| `short` | `products.short` |  |
| `description` | `products.description` |  |
| `motif` | `products.motif` |  |
| `motifNote` | `products.motif_note` |  |
| `artHeading` | `art_heading_lead`, `art_heading_tail` | Serialised as a two-element array |
| `story` | `products.story` |  |
| `closeHeading` | `close_heading_lead`, `close_heading_tail` | Two-element array |
| `hoodie` | `product_images` where `role = 'hoodie'` | `{ src, alt }` |
| `pair` | `product_images` where `role = 'pair'` | A bare path string, as today |
| `gallery` | `product_images` where `role = 'gallery'` | Ordered by `position` |
| `figures` | `product_images` where `role = 'figure'` | Ordered by `position` |
| `price` *(new)* | `products.price_minor` | Sent as minor units; see below |
| `variants` *(new)* | `product_variants` | Replaces the global `sizes` array |

The two heading pairs are split into `_lead` and `_tail` columns rather than stored as JSON. They are always exactly two parts, the admin form wants two inputs, and a JSON column would make that validation harder than it needs to be.

### Image serialisation

`gallery` entries serialise as `Img`, `figures` as `Figure`, matching the current types:

| TypeScript field | Column | Applies to |
| --- | --- | --- |
| `src` | `path`, resolved to a full URL | All roles |
| `alt` | `alt` | All roles |
| `position` | `focal_position` | Omitted when null |
| `caption` | `caption` | `figure` only |
| `note` | `note` | `figure` only |
| `ratio` | `ratio` | `figure` only |
| `plain` | `is_plain` | Omitted when false |

`position` and `plain` are omitted from the JSON when unset rather than sent as `null`, because the current types declare them optional and the components already supply defaults: `Photo` falls back to `50% 25%`, and `ProductGallery` to `50% 25%` for its main image.

### Prices and variants

Price moves from the `prices` map in `lib/config.ts` onto the product, and sizes move from the global `sizes` array onto variants. The API sends:

```json
{
  "price": 12000,
  "currency": "USD",
  "variants": [
    { "size": "XS", "inStock": true,  "price": 12000 },
    { "size": "S",  "inStock": true,  "price": 12000 },
    { "size": "M",  "inStock": false, "price": 12000 },
    { "size": "L",  "inStock": true,  "price": 13000 },
    { "size": "XL", "inStock": true,  "price": 12000 }
  ]
}
```

Three things are deliberate here.

**Minor units cross the wire.** `price` is `12000`, not `120` or `"120.00"`. The storefront divides by 100 once, at the formatting boundary in `money()`. Sending a decimal invites a float to creep in before the total is calculated.

**Variants expose `inStock`, not `stock`.** A boolean is all the size picker needs, and publishing exact stock counts tells competitors your inventory and invites scraping. The real number stays in the admin panel.

**Every variant carries a resolved price.** The server has already applied any override, so the storefront never has to decide whether to use the variant price or fall back to the product price. One less branch to get wrong, and one less thing for the cart and the server to disagree about.

### Inactive products and variants

`is_active = false` or `published_at` in the future removes a product from every public endpoint, and its detail route returns 404. An inactive variant is omitted from `variants` entirely rather than sent with `inStock: false` — a size you have discontinued should disappear from the picker, while a size that is merely sold out should appear and be disabled.

## Order lifecycle

Five states. Every transition is a deliberate staff action, because no payment provider is confirming anything on its own.

&#91;embedded content: order states · 5 states, 6 transitions\]

An order is created directly in `awaiting_payment` with stock already decremented. There is no `pending` or `draft` state before it, since the order request is atomic.

### What each transition requires

The diagram shows which moves are legal. These are the conditions attached to them, which it cannot:

- **Mark paid** records `paid_at` and who marked it. It asks for a confirmation, because nothing downstream re-checks that money arrived and the shop will ship on the strength of this click alone.
- **Mark shipped** requires a carrier and a tracking number before it will save. A shipped order with no tracking is unanswerable when the customer asks where their parcel is.
- **Cancel** requires a reason from a fixed list (`customer_request`, `no_payment`, `out_of_stock`, `fraud_suspected`, `other`) and restocks in the same transaction.
- **Refund** records the amount and reason. It deliberately does not restock: a returned garment may not be resellable, so staff restock by hand if it is.

### Rules that hold for all of them

Illegal transitions are rejected at the model, not merely hidden in the interface. A state machine enforced only by which buttons render is not enforced at all — the second tab, the back button and a double submit all get past it.

Every transition writes an audit row: order, from-state, to-state, staff member, reason and timestamp. The order detail screen renders this as a timeline, and it is the only record of why an order was cancelled three weeks ago.

Transitions are idempotent by rejection rather than by repetition. Marking an already-paid order paid is an error, not a silent no-op, so a stuck click does not quietly produce two audit rows claiming different times.

### What is deliberately missing

There is no `delivered` state. Without carrier webhooks the shop cannot know when a parcel arrives, and a state that staff must guess at would be worse than no state. There is also no `partially_shipped`: an order with two lines ships together or not at all, which is right for a two-product catalogue and would need revisiting if the range grew.

When online payment is added, `awaiting_payment` is where it attaches: the provider's webhook performs the move to `paid` that staff do by hand today, and a `payment_failed` state joins the machine beside it. Nothing else in the diagram changes.

## Stock and overselling protection

Stock lives on `product_variants.stock` and is decremented inside the same database transaction that writes the order. Nothing else may write that column except an explicit admin adjustment.

### Deferring payment removes the hardest part

With a redirect-based payment provider you need a reservation: stock has to be held while the customer is away on the provider's page, and released if they never come back. That means a hold table, an expiry, and a scheduled job to sweep abandoned holds — and a decision about whether a held unit counts as available.

Because payment is deferred, none of that exists. Order creation is a single atomic request: validate, decrement, insert, commit. There is no window during which stock is promised but not yet taken, so there are no holds to expire and no sweeper to run. If online payment is added later, the reservation problem arrives with it, and the lifecycle section notes where it would attach.

### The order transaction

The cart sends `{ slug, size, qty }` per line, exactly the shape already in `localStorage`. The server resolves each pair to a variant itself; the client never learns or sends a variant id.

```php
return DB::transaction(function () use ($lines, $data) {
    // Resolve slug + size to variant ids first, unlocked.
    $ids = ProductVariant::query()
        ->join('products', 'products.id', '=', 'product_variants.product_id')
        ->where('products.is_active', true)
        ->where('product_variants.is_active', true)
        ->whereIn(DB::raw('(products.slug, product_variants.size)'), $lines->pluck('key'))
        ->pluck('product_variants.id');

    // Lock in a deterministic order so two concurrent orders for the same
    // two variants cannot deadlock by taking them in opposite sequences.
    $variants = ProductVariant::whereIn('id', $ids)
        ->orderBy('id')
        ->lockForUpdate()
        ->with('product')
        ->get()
        ->keyBy(fn ($v) => $v->product->slug . '|' . $v->size);

    $problems = [];
    foreach ($lines as $line) {
        $variant = $variants->get($line['key']);
        if (! $variant)                       $problems[] = [$line, 'unavailable'];
        elseif ($variant->stock < $line['qty']) $problems[] = [$line, 'insufficient_stock'];
    }
    if ($problems) throw new CartConflict($problems);

    // Decrement, then write the order and its snapshot items.
    foreach ($lines as $line) {
        $variants[$line['key']]->decrement('stock', $line['qty']);
    }

    return Order::createFromCart($lines, $variants, $data);
});
```

Four details matter in that block.

1. **`lockForUpdate()` with `orderBy('id')`.** The lock is pessimistic because the read and the write must not be separated. Ordering by id is what prevents deadlock: two simultaneous orders containing the same two variants would otherwise be able to grab them in opposite order and block each other.
2. **Validation happens after the lock, not before.** Checking stock and then locking leaves a gap in which another order can take the last unit. The check has to read the locked rows.
3. **All problems are collected before throwing.** A customer with three unavailable lines should be told about all three in one response, not discover them one request at a time.
4. **The transaction wraps the discount redemption too.** `times_redeemed` is incremented here, so a code with one use left cannot be claimed twice.

### Conflict response

When the transaction aborts, the endpoint answers `409 Conflict` and names every line that failed, so the storefront can correct the cart in place rather than show a dead end:

```json
{
  "message": "Some items are no longer available",
  "errors": [
    { "slug": "midnight-bloom", "size": "M", "reason": "insufficient_stock", "available": 1 },
    { "slug": "whispering-crane-bird", "size": "XS", "reason": "unavailable" }
  ]
}
```

`available` is included only for `insufficient_stock`, and only as the number needed to fix the cart. It is a correction, not an inventory feed.

### Restocking

Cancelling an order returns its units to stock, once. The restock is keyed on the transition rather than on the button, so a double-click or a repeated admin action cannot credit stock twice:

- Stock is returned only on the transition into `cancelled`, inside a transaction that also sets `cancelled_at`.
- An order already in `cancelled` is a no-op; the transition is rejected rather than reapplied.
- Items whose `product_variant_id` is now null (the variant was deleted) are skipped, and the skip is recorded in the order's audit trail so staff can see why a count did not move.
- `refunded` does **not** restock automatically. A returned garment may not be resellable, so staff restock it by hand through a stock adjustment.

### How sold-out sizes reach the picker

The product endpoint sends `inStock` per variant. `ProductBuy` disables a sold-out size button rather than hiding it, keeping the five-size row stable and telling the visitor the size exists but is gone. The button takes `disabled` and `aria-disabled`, so the existing accessibility tests that query by `aria-pressed` keep working.

This display is advisory. A page cached for five minutes can show a size as available after the last unit sells, which is why the authoritative check is the transaction above and not the picker.

### Admin stock adjustments

Staff edit `stock` directly on the variant form, and every change writes an audit row recording who changed it, the before and after values, and a required reason (`delivery`, `stocktake`, `damage`, `return`, `correction`). Without that trail, a stock number that disagrees with the shelf is unexplainable after the fact.

## Discount codes

A code is either a percentage of the subtotal or a fixed amount off it. The client never computes or sends a discount: it sends the code string, and the server returns what the code is worth.

### Validation order

Checks run in this sequence, and the first failure is the one reported. The order is chosen so the message a visitor sees is the most useful one rather than the first one that happens to fail.

| Check | Failure reason | Message to the visitor |
| --- | --- | --- |
| Code exists (case-insensitive) | `not_found` | This code is not recognised |
| `is_active` | `inactive` | This code is no longer available |
| `starts_at` has passed | `not_started` | This code is not active yet |
| `ends_at` has not passed | `expired` | This code has expired |
| `times_redeemed < max_redemptions` | `exhausted` | This code has been fully redeemed |
| `subtotal >= min_subtotal_minor` | `below_minimum` | Spend $X to use this code |

An invalid code never blocks checkout. The order is placed without it, and the visitor is told the code was not applied.

### Totals calculation

Computed server-side on every order, in this exact order:

1. `subtotal_minor` = sum of every line's `unit_price_minor × qty`.
2. `discount_minor` = the code's value, then clamped: `min(discount, subtotal)`.
   - `percent`: `round(subtotal × value / 100)`, half up, to the nearest cent.
   - `fixed`: `value` as given.
3. `taxable` = `subtotal_minor − discount_minor`.
4. `tax_minor` = `round(taxable × tax_rate_bp / 10000)`, half up.
5. `shipping_minor` = `shipping_flat_minor`, or `0` when the order has no lines.
6. `total_minor` = `taxable + tax_minor + shipping_minor`.

Four consequences of that order, each a decision rather than an accident:

**The discount applies to the subtotal only.** Not to shipping, and not after tax. Discounting a tax-inclusive total means the tax you remit no longer matches the tax you charged.

**The percentage is applied once to the subtotal, never per line.** Applying 15% to each line and summing produces a different figure from applying it to the whole, because each line rounds independently. One calculation means the stored `subtotal_minor`, `discount_minor` and line totals always reconcile.

**The clamp prevents a negative total.** A $50 fixed code on a $30 order discounts $30, not $50. Without the clamp a large code becomes a refund.

**Tax is charged on the discounted amount.** This is the usual treatment for a seller-funded discount, and `tax_rate_bp` defaults to `0` anyway while the `[TAX]` placeholder stands. Confirm it against your own jurisdiction before you charge tax at all.

### Redemption is counted in the order transaction

`times_redeemed` is incremented inside the same transaction that decrements stock, with the code row locked. Validating a code and incrementing it in two separate statements lets a code with one use left be claimed by two concurrent orders.

The validation endpoint that the cart calls while the visitor types is advisory only. It increments nothing, and its answer can go stale in the seconds before checkout, so the authoritative validation is the one inside the transaction. If a code is exhausted between the two, the order still succeeds — at full price, with `discount_code` null and a flag in the response so the storefront can say the code was no longer valid.

That choice is worth stating plainly: a failed discount must never fail an order. Losing the sale costs more than honouring the code would have.

## Public API reference

All endpoints sit under `/api/v1`. Collections answer `{ "data": [ … ] }`, single resources `{ "data": { … } }`, and failures Laravel's standard `{ "message": …, "errors": { field: [ … ] } }`. Every amount is integer minor units.

| Method | Path | Purpose | Cache |
| --- | --- | --- | --- |
| `GET` | `/products` | Collection listing | 5 min, public |
| `GET` | `/products/{slug}` | One product with variants and images | 5 min, public |
| `GET` | `/faqs` | Active FAQ entries, ordered | 15 min, public |
| `GET` | `/settings` | Public store settings | 15 min, public |
| `POST` | `/discounts/validate` | Advisory check while typing a code | None |
| `POST` | `/orders` | Place an order | None |
| `POST` | `/orders/lookup` | Find one order by number and email | None |
| `POST` | `/contact` | Contact form | None |
| `POST` | `/newsletter` | Newsletter sign-up | None |

Order lookup is a `POST` even though it only reads. The request carries an email address, and a query string lands in server logs, proxy logs and `Referer` headers. Personal data does not belong in a URL.

### GET /products

Returns active, published products ordered by `position`, paginated. Each entry carries only what a card needs — enough to render the collection grid, a collection page or the homepage pick, and nothing more.

The small payload is the point. With two products it was reasonable to return everything and let the homepage render from a single request; at forty it would ship most of a megabyte of story copy that the grid never displays, on every cold render. So there are two fixed shapes: the **card** shape below, and the **full** shape from `GET /products/{slug}`. `description`, `story`, `artHeading`, `closeHeading`, `pair`, `gallery`, `figures` and `variants` appear only in the full shape.

`inStock` is rolled up from the product's variants so a card can be marked sold out without carrying the variant array.

| Parameter | Default | Notes |
| --- | --- | --- |
| `page` | `1` |  |
| `per_page` | `24` | Capped at 60 |
| `collection` | — | Collection slug; orders by the pivot's `position` instead of the product's |
| `featured` | — | `1` returns only products with `is_featured` set |
| `sort` | `position` | Also `newest` (`published_at` descending), `price_asc`, `price_desc` |
| `q` | — | Matches `name`, `number`, `motif` and `threads` |

There is no `fields` parameter and no sparse-fieldset scheme. Two fixed shapes are easier to cache, easier to type in TypeScript and easier to reason about than an arbitrary projection; if a third shape is ever genuinely needed, add a third endpoint rather than a query language.

```json
{
  "data": [
    {
      "slug": "whispering-crane-bird",
      "name": "Whispering Crane Bird",
      "nameLead": "Whispering Crane",
      "nameTail": "Bird",
      "number": "01",
      "fleece": "Ivory",
      "dot": "#C98763",
      "threads": "Blue, silver, copper-rose",
      "short": "Two cranes in flight among cherry blossom…",
      "motif": "Cranes and blossom",
      "motifNote": "Two cranes, facing each other across the body.",
      "price": 12000,
      "currency": "USD",
      "isFeatured": true,
      "inStock": true,
      "hoodie": {
        "src": "https://cdn.example.com/products/crane-hoodie.jpg",
        "alt": "Whispering Crane Bird hoodie in ivory with embroidered sleeves",
        "width": 843,
        "height": 1264
      }
    }
  ],
  "meta": { "page": 1, "perPage": 24, "total": 37, "lastPage": 2 },
  "links": { "next": "https://admin.example.com/api/v1/products?page=2" }
}
```

### GET /products/{slug}

The card object plus every field the detail page uses: `description`, `story`, `artHeading`, `closeHeading`, `pair`, `gallery`, `figures`, `variants`, and the product's own `sizes` in picker order. It also carries `related` — already resolved, card-shaped — and the `collections` the product belongs to, so the page still needs exactly one request. Returns `404` for an unknown, inactive or unpublished slug, which is what `generateStaticParams` and `notFound()` already expect.

Every card field repeats here and is left out below for brevity; what follows is the delta.

```json
{
  "data": {
    "slug": "whispering-crane-bird",
    "description": "Two cranes in flight…",
    "story": "A pair of cranes lifts through branches…",
    "artHeading": ["Two cranes,", "mirrored."],
    "closeHeading": ["Every feather,", "in thread."],
    "pair": "https://…/crane-pair.webp",
    "sizes": ["XS", "S", "M", "L", "XL"],
    "variants": [
      { "size": "XS", "inStock": true,  "price": 12000 },
      { "size": "M",  "inStock": false, "price": 12000 }
    ],
    "gallery": [
      { "src": "https://…/crane-hoodie.jpg", "alt": "The hoodie, front" },
      { "src": "https://…/crane-sleeve-left.jpg", "alt": "Left sleeve embroidery" }
    ],
    "figures": [
      {
        "src": "https://…/crane-pair.webp",
        "alt": "Artwork, both sleeves",
        "caption": "1 · The artwork",
        "note": "Both sleeves, drawn flat.",
        "ratio": "3/4",
        "plain": true
      },
      {
        "src": "https://…/crane-sleeve-right.jpg",
        "alt": "Sleeve stitched",
        "caption": "2 · On the sleeve",
        "note": "The same cranes in thread, from cuff to shoulder.",
        "ratio": "3/4",
        "position": "50% 20%"
      }
    ],
    "collections": [
      { "slug": "winter-capsule", "name": "Winter Capsule" }
    ],
    "related": [
      {
        "slug": "midnight-bloom",
        "name": "Midnight Bloom",
        "nameLead": "Midnight",
        "nameTail": "Bloom",
        "short": "Peonies opening across the shoulders…",
        "price": 12000,
        "inStock": true,
        "hoodie": { "src": "https://…/bloom-hoodie.jpg", "alt": "…", "width": 843, "height": 1264 }
      }
    ]
  }
}
```

### GET /collections

Active, published collections ordered by `position`. Card-shaped, with no member products: the nav and the collection index need names, links and a count, nothing else.

```json
{
  "data": [
    {
      "slug": "winter-capsule",
      "name": "Winter Capsule",
      "nameLead": "Winter",
      "nameTail": "Capsule",
      "short": "Six designs in a heavier fleece…",
      "heroImage": { "src": "https://…/winter-hero.jpg", "alt": "…", "width": 1600, "height": 900 },
      "productCount": 6
    }
  ]
}
```

### GET /collections/{slug}

The collection's own copy plus its products in pivot order, card-shaped, paginated on the same `page` and `per_page` parameters as `GET /products`. It is equivalent to `GET /products?collection={slug}` with the collection's heading and description attached, which saves the storefront a second request when rendering a collection page. `404` for an unknown, inactive or unpublished slug.

### GET /settings

Only keys in the public groups. Admin-only settings are never serialised.

```json
{
  "data": {
    "brandName": "Atelier",
    "currency": "USD",
    "currencySymbol": "$",
    "shippingFlat": 0,
    "taxRateBp": 0,
    "sizes": ["XS", "S", "M", "L", "XL"],
    "notes": {
      "shipping": "Free delivery on all orders",
      "returns": "30-day returns",
      "fabric": "380gsm cotton-blend fleece",
      "fit": "Relaxed; size down for a closer fit",
      "care": "Wash cold, inside out",
      "sizeGuide": "…",
      "delivery": "…",
      "deliveryMethods": "…"
    },
    "contact": {
      "email": "hello@example.com",
      "instagram": "@atelier",
      "otherSocial": "…",
      "hours": "Mon–Fri, 9–5",
      "responseTime": "We reply within one working day"
    }
  }
}
```

`sizes` is the union of active variant sizes across all products, in picker order. That union was unambiguous while every design ran XS–XL; across a larger catalogue it stops describing any particular product, and a picker built from it will offer sizes the product on screen does not come in. So treat the global value as two narrower things: the default set the admin pre-fills for a new product, and the column order of the variant matrix. Anything a shopper sees — the picker on the product page, the size guide — reads the product's own `sizes` from `GET /products/{slug}`. The key keeps its name and shape so the current `sizes` export has somewhere to point during the migration, but the storefront should stop reading it for availability.

### POST /orders

The one endpoint that matters most. The body mirrors the cart and the checkout form exactly as they already exist.

```json
{
  "items": [
    { "slug": "whispering-crane-bird", "size": "M", "qty": 1 },
    { "slug": "midnight-bloom", "size": "S", "qty": 2 }
  ],
  "email": "ada@example.com",
  "firstName": "Ada",
  "lastName": "Lovelace",
  "address1": "1 Analytical Way",
  "address2": null,
  "city": "London",
  "postcode": "W1 1AA",
  "country": "United Kingdom",
  "phone": null,
  "discountCode": "WELCOME10",
  "customerNote": null
}
```

Validation:

| Field | Rules |
| --- | --- |
| `items` | required, array, 1–20 entries |
| `items.*.slug` | required, string, must resolve to an active product |
| `items.*.size` | required, string, must resolve to an active variant of that product |
| `items.*.qty` | required, integer, 1–10 |
| `email` | required, email (RFC + DNS), max 190 |
| `firstName`, `lastName` | required, string, max 80 |
| `address1` | required, string, max 190 |
| `address2` | nullable, string, max 190 |
| `city` | required, string, max 120 |
| `postcode` | required, string, max 32 |
| `country` | required, string, max 80 |
| `phone` | nullable, string, max 40 |
| `discountCode` | nullable, string, max 40 |
| `customerNote` | nullable, string, max 1000 |

No total, price or discount amount is accepted from the client. Everything is recomputed server-side. A client-supplied total is an invitation to buy a hoodie for one cent.

Duplicate `slug` and `size` pairs are merged by summing `qty` before validation, matching how the cart already dedupes.

**`201 Created`** on success:

```json
{
  "data": {
    "orderNumber": "AT-7F3K2Q",
    "status": "awaiting_payment",
    "email": "ada@example.com",
    "subtotal": 36000,
    "discount": 3600,
    "shipping": 0,
    "tax": 0,
    "total": 32400,
    "currency": "USD",
    "discountApplied": true,
    "items": [
      { "slug": "whispering-crane-bird", "name": "Whispering Crane Bird",
        "size": "M", "qty": 1, "unitPrice": 12000, "lineTotal": 12000 }
    ],
    "paymentInstructions": "We will email you payment details within one working day.",
    "createdAt": "2026-11-22T09:14:03Z"
  }
}
```

`paymentInstructions` comes from a setting, and exists because the order confirmation has to tell the visitor what happens next. Without online payment, a thank-you page that says nothing about paying reads as a broken checkout.

`discountApplied` is `false` when a code was sent but could not be honoured, so the storefront can say so without comparing totals itself.

Failures: `422` for validation, `409` for a stock conflict with the per-line body shown in the stock section, `429` when rate limited.

### POST /orders/lookup

```json
{ "orderNumber": "AT-7F3K2Q", "email": "ada@example.com" }
```

Both must match the same order. Returns the same object as order creation, plus `shippedAt` and tracking fields when present. A mismatch returns `404` with a single generic message — never "no such order" versus "wrong email", which would turn the endpoint into an order-number oracle.

### POST /discounts/validate

```json
{ "code": "WELCOME10", "subtotal": 36000 }
```

`subtotal` is sent so the minimum-spend rule can be checked, and is used for this calculation only; it is never trusted at order time. Responds `200` either way:

```json
{ "data": { "valid": true, "code": "WELCOME10", "type": "percent",
             "discount": 3600, "message": "10% off applied" } }
```

```json
{ "data": { "valid": false, "reason": "expired",
             "message": "This code has expired" } }
```

### POST /contact

The fields the existing form already sends, so `ContactForm` needs only a changed URL.

| Field | Rules |
| --- | --- |
| `name` | required, string, max 120 |
| `email` | required, email, max 190 |
| `topic` | required, string, max 160 |
| `order` | nullable, string, max 40 |
| `message` | required, string, 10–5000 |

Responds `{ "ok": true }` on success, keeping the shape `ContactForm` already checks with `if (!res.ok)`.

### POST /newsletter

```json
{ "email": "ada@example.com", "source": "footer" }
```

Always responds `{ "ok": true }`, including for an address already subscribed. Telling a caller whether an address is on the list makes the endpoint a membership oracle for any email you care to test.

### Versioning and CORS

`/api/v1` is fixed in the path. A breaking change to a response shape means `/api/v2` alongside it, not an edit in place — a deployed Next.js build may be fetching the old shape at the moment you deploy.

CORS allows only the storefront origins, listed explicitly per environment. No wildcard: these endpoints create orders. Credentials are not used, since there are no cookies on the public API.

## Authentication, order lookup and rate limiting

There are two populations and they are protected differently. Staff authenticate with a session; the public does not authenticate at all, so rate limiting and unguessable identifiers do the work that a login would otherwise do.

### Admin authentication

Laravel Breeze with the Blade stack, session cookies, and the registration routes deleted rather than hidden. An admin account is created by `php artisan admin:create` or by an existing admin, never by self-service.

- `is_active = false` blocks sign-in while keeping the account's history, so a departing staff member is deactivated rather than deleted and their name survives on the records they touched.
- Password reset is available to staff by email, with the standard signed, expiring link.
- Two-factor via Fortify is worth switching on before the panel handles real orders. It is the only thing standing between a leaked password and every customer address you hold.
- Session cookies are `secure`, `httpOnly` and `SameSite=Lax`; sessions idle out after two hours.
- One role to begin with. Every authenticated staff member can do everything, which is honest for a small team and avoids a permission system nobody has asked for. Policies are still written per model, so adding a read-only role later is a change in one layer.

The admin panel is server-rendered Blade over session auth. There is no admin JSON API, so no admin capability is reachable from the public surface.

### Why the public API carries no key

The storefront is a browser application. Any key it sends is in the bundle, in DevTools and in the network tab, so an API key on the public endpoints would be security theatre: it would not stop an attacker and it would complicate every fetch.

What actually protects the write endpoints:

- **Rate limits keyed on IP**, which bound the damage from any single source.
- **An origin allowlist** through CORS, which stops casual browser-based abuse from other sites, though not a direct HTTP client.
- **Server-side validation of everything that matters.** No price, total or discount is accepted from the client, so the worst a crafted request achieves is an order at the correct price.
- **The stock transaction**, which means a flood of concurrent orders cannot oversell.

If the storefront later gains server-side-only calls, those can carry a shared secret, because a secret held by the Next.js server is genuinely secret. Anything the browser sends cannot be.

### Order numbers must not be guessable

The order number is half of the lookup credential, so it cannot be derived from the primary key. `AT-1`, `AT-2` and an email address would let anyone walk the order book.

Format: `AT-` followed by six characters from Crockford base32 with the ambiguous glyphs removed, drawn from `random_bytes()`. That is about 1.07 billion combinations, and a unique index with a retry on collision guarantees uniqueness rather than hoping for it.

```
AT-7F3K2Q
AT-9B4XTM
```

The alphabet excludes `I`, `L`, `O` and `U`, so a number read aloud over the phone or copied off a printed invoice does not turn into a different one.

### Order lookup

A visitor supplies the order number and the email it was placed under. Both must match the same record.

The failure response is one generic `404` with a single message for every cause: wrong number, wrong email, or both. Distinguishing them turns the endpoint into an oracle — "wrong email" confirms the order number exists, which is exactly the signal an attacker enumerating numbers needs.

Lookups are rate limited on two keys at once: the requesting IP, and the submitted order number. The second limit matters more. Without it, a botnet spread across many addresses could brute-force the email for one known order number while every individual IP stayed under its own limit.

### Rate limits

Applied with named limiters in `AppServiceProvider`, keyed on a hash of the IP rather than the raw address, so the limiter store holds no personal data.

| Endpoint | Limit | Keyed on |
| --- | --- | --- |
| `POST /orders` | 5 per minute, 20 per hour | IP hash |
| `POST /orders/lookup` | 10 per minute, 30 per hour | IP hash, and order number |
| `POST /contact` | 3 per minute, 10 per hour | IP hash |
| `POST /newsletter` | 3 per minute, 10 per hour | IP hash |
| `POST /discounts/validate` | 20 per minute | IP hash |
| All `GET` endpoints | 120 per minute | IP hash |

A `429` carries `Retry-After`. The storefront shows the wait rather than a generic failure, because a customer who has just filled in a full address deserves better than "something went wrong".

### Bot protection on the public forms

The contact and newsletter endpoints are the ones that attract spam; the order endpoint attracts it less because a fake order costs the sender nothing but gains them nothing either. Three layers, cheapest first:

1. **A honeypot field** rendered hidden and expected to stay empty. Submissions that fill it are accepted with `{ "ok": true }` and silently discarded, so the bot learns nothing from the response.
2. **A minimum completion time.** A signed timestamp issued with the form; a submission arriving under two seconds later is treated as automated. Keep the threshold low, since a fast typist with autofill is not a bot.
3. **A challenge widget** (Turnstile or hCaptcha) added only if the first two prove insufficient. It costs real users friction, so it is a response to observed abuse rather than a precaution.

None of these defend the order endpoint against someone determined to place fake orders. The real defence there is that orders start at `awaiting_payment` and nothing ships until a human marks them paid — a fake order wastes staff attention, not stock.

### Transport and headers

HTTPS only, HSTS on both apps. The API sends `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY` and a `Content-Security-Policy` on the Blade admin. Customer addresses are the most sensitive data here, and there is no account system to compromise, so the perimeter is the admin session and the API.

## Admin panel screens

Server-rendered Blade, no SPA. Tailwind for styling, and Alpine.js only where a form genuinely needs local state — the variant rows, the image sorter. Nine screens.

Every listing paginates at 25, every destructive action confirms, and every form redirects back with a flash message rather than rendering a result page.

### Dashboard

The landing screen answers one question: what needs attention today.

- Counts needing action: orders `awaiting_payment`, orders `paid` not yet shipped, contact messages `new`.
- Variants at or below a low-stock threshold, as a list with links straight to the variant.
- Orders placed in the last 7 days, and revenue over the same window from `paid` orders only.
- The ten most recent orders, with number, email, total and status.

No charts in the first version. Four honest counts and a short list are more useful than a graph of a fortnight's data.

### Products

**Index** — columns: thumbnail, number, name, fleece, price, total stock across variants, featured flag, active flag, position. Paginated at 50, with every filter held in the query string so a filtered view is a URL someone can send to a colleague. Filters: active or inactive, featured, collection, in stock or out of stock, and a search box matching `name`, `slug`, `number` and `motif`.

Drag-to-reorder stays, but scoped: it reorders rows within the current page, and is disabled whenever a search or a sort other than `position` is active, because dragging the third row of a filtered list has no defined meaning. For longer moves `position` is also editable as a number in the row. The same control appears on a collection's edit screen, where it writes the pivot's `position` instead of the product's.

Bulk actions, applied to checked rows: activate, deactivate, feature, unfeature, add to collection, remove from collection. Each of the six is reversible, which is what makes it safe to apply to forty rows at once; delete is deliberately not among them.

Featuring is where the homepage's ceiling is enforced. Feature a product while the limit is already met and the screen asks which one to drop, rather than quietly making the homepage twice as long as it was designed to be.

**Create and edit** — one form in four fieldsets, matching how the product data is actually grouped:

| Fieldset | Fields |
| --- | --- |
| Identity | `slug`, `name`, `name_lead`, `name_tail`, `number`, `position`, `is_active`, `published_at` |
| Commerce | `price_minor` (entered as a decimal, stored as minor units) |
| Materials | `fleece`, `dot_hex` with a colour picker, `threads` |
| Copy | `short`, `description`, `motif`, `motif_note`, `art_heading_lead`/`_tail`, `story`, `close_heading_lead`/`_tail` |
| Placement | `is_featured`, collection membership (multi-select, each with its own position), related products (an ordered picker that excludes the product itself) |

Two validations deserve to be inline rather than discovered on save. `name_lead` plus a space plus `name_tail` must equal `name`, shown as a live preview of the rendered heading with the tail in italic. And `slug` is locked after the first save, with a warning that changing it breaks the live URL and every link to it.

**Variants** — edited on the product form as a repeating row, not a separate screen. One row per size: `size`, `sku`, `stock`, `price_minor` override, `is_active`, `position`. A "generate standard sizes" button creates XS through XL in one click, since that is the normal case.

Changing `stock` here requires a reason from the fixed list, and writes an audit row. The field is read-only until a reason is picked, which makes the audit trail unavoidable rather than optional.

**Images** — upload with drag-to-sort, grouped by role. Per image: `alt`, and for figures `caption`, `note`, `ratio`, `focal_position`, `is_plain`. The focal position offers a nine-point grid rather than asking anyone to type `50% 20%`.

Uploads are converted to WebP and stored at two widths. `width` and `height` are read from the file on upload, never typed, because they exist to let `next/image` reserve layout space and a wrong value causes visible shift.

### Collections

**Index** — name, slug, product count, position, active flag. Drag to reorder; short enough a list that it needs no pagination.

**Create and edit** — the identity and copy fields mirror a product's: `slug`, `name`, `name_lead`, `name_tail`, `short`, `description`, `hero_image_path`, `position`, `is_active`, `published_at`. `slug` locks after the first save for the same reason it does on a product. Below them sits the member list: a searchable product picker that writes `collection_product`, ordered by drag.

Membership is edited from both ends — here, and from a product's Placement fieldset — because both are natural depending on what someone sat down to do. They write the same pivot table, so neither is the authoritative one.

Removing a product from a collection drops a pivot row and nothing else; the product is untouched and may still belong to other collections. Deleting a collection likewise only drops its pivot rows, so it carries no warning about losing product data.

### Orders

**Index** — columns: number, date, customer name, email, item count, total, status. Filters: status, date range, search by number or email. Default sort newest first, default filter `awaiting_payment`, because that is the queue that needs work.

**Detail** — the screen staff spend the most time in. Four regions:

1. **Header**: number, status badge, placed-at, and the transition buttons the current status allows. No button appears for a transition that is not legal from here.
2. **Items**: the snapshot rows as charged, with a note that these are historical values and not live product data.
3. **Totals**: subtotal, discount with the code, shipping, tax, total.
4. **Customer and delivery**: email as a `mailto:` link, full address with a copy button, phone, customer note. Below it, other orders from the same email address — the only form of customer history guest checkout allows, and genuinely useful in support.

Actions: mark paid, mark shipped with carrier and tracking, cancel with a reason, refund, edit the admin note, resend the confirmation email, print a packing slip.

The status history is shown as a timeline of who did what and when, read from the audit table.

### Contact messages

**Index** — columns: received, name, email, topic, order reference, status. Default filter `new`. Unread rows in bold, since this is an inbox and that is the convention people expect.

**Detail** — the full message, a `mailto:` reply link pre-filled with the subject and a quote of the original, and a "mark handled" action recording who handled it and when. Replies are sent from the staff member's own mail client; building a reply feature inside the panel means owning deliverability, threading and a sent-items store for no gain at this size.

### Newsletter

**Index** — columns: email, status, source, subscribed date. Filter by status, search by address. Actions: export the subscribed list as CSV, unsubscribe an address by hand on request.

No sending. This is a list to feed a mailing provider, not a mailing tool.

### Discounts

**Index** — columns: code, type, value, redemptions as used against limit, window, active flag. Filters: active, expired, exhausted.

**Create and edit** — `code` (uppercased on save), `type`, `value` with the unit switching between percent and currency as the type changes, `min_subtotal_minor`, `max_redemptions`, `starts_at`, `ends_at`, `is_active`.

`times_redeemed` is displayed but never editable. It is derived from orders, and a hand-edited counter would stop matching them.

### FAQ

Index with drag-to-sort, inline edit of question and answer, and an active toggle. The storefront shows the first four on the homepage and all of them on the help page, so the list order is editorial and worth getting right — the form says so beside the sort handle.

### Settings

One screen, grouped by the `group` column, with a field type per `cast`: text input, number, toggle, textarea. Each field shows the key name beneath it, so a developer reading the Next.js code can find the setting that produced a value on the page.

The commerce group holds `shipping_flat_minor` and `tax_rate_bp`. Both carry a warning that they affect every new order's total immediately on save, and neither alters an order already placed.

### Staff

Index of admin users with name, email, active flag, last sign-in. Actions: invite by email, deactivate, reactivate. No delete: deactivation preserves the audit trail, and a deleted staff member would leave orphaned references on the records they touched.

## Next.js integration and migration

The `Product`, `Img` and `Figure` types stay exactly as written. Because the API returns their shape field for field, most components need no change at all — the work concentrates in the four data modules, the homepage, and the tests that read the catalogue directly.

### File by file

| File | Change | Size |
| --- | --- | --- |
| `lib/products.ts` | Keep the types, delete the array. `getProduct` becomes an async fetch; `otherProduct` is reworked | Large |
| `lib/config.ts` | `prices` and `sizes` leave entirely. `money()` now takes minor units. Notes and contact move to a settings fetch | Large |
| `lib/faq.ts` | Keep the `Faq` type, delete the array, add a fetch | Small |
| `lib/cart.tsx` | Shape unchanged. Gains a reconcile step against live product data | Medium |
| `app/page.tsx` | Becomes `async`. The two-product assumptions must go | Large |
| `app/products/[slug]/page.tsx` | Becomes `async`; `generateStaticParams` and `generateMetadata` fetch | Medium |
| `app/help/page.tsx` | Becomes `async` for FAQs and contact settings | Small |
| `app/cart/page.tsx` | No change | None |
| `app/layout.tsx` | No change | None |
| `components/ProductBuy.tsx` | Takes `variants`, disables sold-out sizes, reads price from the product | Medium |
| `components/CartView.tsx` | Resolves lines against fetched products, handles `409` | Large |
| `components/ContactForm.tsx` | Changed URL only | Trivial |
| `components/Newsletter.tsx` | `onSubmit` wired to the API | Small |
| `components/SiteFooter.tsx`, `SiteHeader.tsx` | Contact details and product links from fetched data | Small |
| `app/api/contact/route.ts` | Becomes a proxy, or is deleted — see below | Medium |
| Presentational components | `Photo`, `Heading`, `FactsStrip`, `LogoMark`, `ProductGallery`, `FaqList` unchanged | None |

Six components need no edit because they already take their data as props. That is a dividend of the current structure, and worth preserving: resist the temptation to let any of them fetch for themselves.

### Route handlers as a write proxy

The recommended arrangement is that the browser never calls Laravel directly for writes. Each write goes to a Next.js route handler, which forwards it server-to-server:

```
Browser → POST /api/orders (Next.js route handler)
        → POST https://admin.example.com/api/v1/orders (with a shared secret)
```

Three things this buys, which the earlier note on API keys could not:

- **The shared secret is genuinely secret**, because it lives in the Next.js server's environment and never reaches the bundle.
- **CORS stops mattering** for writes. The only browser-facing origin is the storefront's own.
- **The real client IP is forwarded deliberately**, via a header the Laravel app trusts only from the proxy, so rate limiting keys on the visitor rather than on one server address.

The cost is an extra hop and a second place where request shapes are declared. For reads, call Laravel directly from server components — they are public, cacheable data and a proxy would only add latency.

This also settles `app/api/contact/route.ts`: it stays, with its validation intact as a cheap first filter, and forwards to Laravel instead of logging. Its 23 existing tests keep their value.

### Fetching and revalidation

Products, FAQs and settings are read in server components with `fetch` and a revalidation window matching the `Cache-Control` the API sends:

```ts
const res = await fetch(`${API}/products`, { next: { revalidate: 300 } });
```

`generateStaticParams` fetches the slug list at build time, so the API must be reachable from the build environment. If a build runs where it is not, the product pages need `dynamicParams` and on-demand rendering instead — decide this before the first deploy, not during it.

At a few dozen products, pre-rendering every page at build time stays comfortable and is the right default. Past a few hundred it stops paying for itself: set `dynamicParams: true`, return only the featured and best-selling slugs from `generateStaticParams`, and let the rest render on first request and then sit in the cache. The route code is unchanged either way — only what `generateStaticParams` returns — so this is a switch that can be thrown later without a rewrite.

Add an on-demand revalidation route the admin panel calls after a product is saved, so a price change appears in seconds rather than after the window expires. Without it, staff will edit a price, reload the storefront, see the old one, and reasonably conclude the save failed.

### The stale cart problem

`localStorage` holds `{ slug, size, qty }` and nothing else. That shape is worth keeping, but once products come from the API it means a saved cart can reference things that no longer exist: a deleted product, a discontinued size, or a price that has changed since.

Today `CartView` handles the first case accidentally — it maps lines through `getProduct` and filters on `!!l.product`, so an unknown slug silently vanishes. That stops being accidental and becomes a contract:

1. On mounting the cart, fetch the products referenced by the saved lines.
2. Drop lines whose product or size no longer resolves, and tell the visitor which, rather than silently shrinking their cart.
3. Show the current price, and flag any line whose price changed since it was added.
4. Cap `qty` at the available stock, and say so on the line.

Step 2 is the behaviour change that matters. A cart that quietly loses an item is worse than one that explains itself, and the current silent filter is only acceptable while the catalogue cannot change underneath it.

### The two-product assumptions break

Three places assume the catalogue has exactly two entries. With products arriving from an API, all three become live bugs rather than latent ones.

| Location | Assumption | Fix |
| --- | --- | --- |
| `app/page.tsx:12` | `const [crane, bloom] = products` | Map over the collection; no destructuring |
| `app/page.tsx` `compareRows` | A fixed two-column comparison table | Splits into a shared spec panel; see below |
| `lib/products.ts` `otherProduct()` | Returns the first non-matching product | Return a related set from the API, or the next by `position` |

The comparison table needs a decision rather than a refactor, and its current rows make it. Of the six, three hold the same value in both columns — Embroidery ("Both sleeves, shoulder to cuff"), Fabric (`notes.fabric`) and Price — and the three that do differ, fleece, motif and thread, already appear on each card and again in the product page's facts strip. Side by side is a tool for choosing between near-identical options; these are different pieces of artwork, and the artwork is what a shopper is comparing.

So: it does not grow a column per product, and it is not hidden once there are three. It splits in two. The rows that never differ become a single "what every piece has in common" panel, fed from settings rather than from any product, which is both truer to what they are and immune to catalogue size. The rows that do differ stay where they already are, on the cards and the facts strip. This removes the N-column problem rather than solving it, and leaves a section that still earns its place at forty products.

The current test suite pins all three, so they will fail loudly rather than silently — `tests/products.test.ts` asserts `otherProduct()` only ever returns the first non-matching design precisely so this moment is visible.

### The catalogue needs a page of its own

Right now every product is reachable only from the homepage, which happens to list all of them. That is a complete navigation model for two products and no model at all for forty, so growth adds routes as well as rows.

| Route | What it renders | Reads |
| --- | --- | --- |
| `/products` | The full catalogue, card-shaped, paginated | `GET /products` |
| `/collections` | The collection index | `GET /collections` |
| `/collections/[slug]` | One collection's products | `GET /collections/{slug}` |

The homepage then stops being the catalogue and becomes a front door: the featured designs from `GET /products?featured=1`, the craft and artwork sections it already has, and a link onward into `/products`. `SiteHeader` gains that link, and a short collection list once collections are populated.

Pagination should be ordinary links — `/products?page=2` — rather than infinite scroll. The pages are server-rendered and cacheable that way, and both a crawler and a shopper who wants to send someone a link are better served. Keep `per_page` out of the URL so the cache has one shape per page rather than one per visitor's preference.

### Effect on the test suite

309 tests across 19 files. They divide cleanly by how they get their data.

**Survive untouched (about 110 tests).** Every component that takes data as props: `presentational.test.tsx`, `faq-list.test.tsx`, `product-gallery.test.tsx`, `newsletter.test.tsx`, `layout.test.tsx`. Pass a fixture instead of the real catalogue and they do not notice.

**Need the fetch mocked (about 130 tests).** `pages.test.tsx`, `product-page.test.tsx`, `cart-view.test.tsx`, `site-header.test.tsx`, `site-footer.test.tsx`, `product-buy.test.tsx`. These import `products` or `contact` from `lib/`. The modules become async, so the fix is one shared fixture plus a mocked fetch layer — MSW is worth the setup here, since the same handlers then serve both tests and local development.

**Move to the Laravel side (about 30 tests).** The data-integrity tests have no meaning in the storefront once the data is in a database:

- `tests/products.test.ts` asserting every image path exists in `public/` becomes a Laravel test asserting every `product_images.path` exists in storage.
- Its uniqueness and format assertions (unique slugs, two-digit numbers, hex colours, `name_lead + name_tail === name`) become database constraints and form-request rules, tested there.
- `tests/config.test.ts` asserting the price map covers every product becomes a `products.price_minor` not-null constraint.

That migration is a gain, not a loss. A uniqueness rule enforced by a unique index cannot be violated; the same rule asserted in a storefront test only catches a developer editing a file by hand.

**One test gets simpler.** `tests/contact-route.test.ts` keeps its 23 cases. The route still validates, so every malformed-payload and missing-field case stands; only the final log assertion becomes a forwarded-request assertion.

### Environment variables

| Variable | Where | Notes |
| --- | --- | --- |
| `API_BASE_URL` | Next.js server | Server-side reads and the write proxy |
| `NEXT_PUBLIC_API_BASE_URL` | Next.js client | Only if any client component reads directly |
| `STOREFRONT_API_SECRET` | Both | Shared secret for proxied writes; never `NEXT_PUBLIC_` |
| `REVALIDATE_SECRET` | Both | Authenticates the admin panel's revalidation calls |
| `STOREFRONT_ORIGINS` | Laravel | CORS allowlist, comma-separated per environment |

The third row is the one to watch. A secret prefixed `NEXT_PUBLIC_` is compiled into the browser bundle, which would undo the entire reason for the proxy.

## Email notifications

Without customer accounts, the confirmation email is the only record the customer has. That raises the stakes on every mail this system sends, and it changes two design decisions.

### The emails

| Trigger | To | Contains |
| --- | --- | --- |
| Order placed | Customer | Order number, items, totals, delivery address, and how to pay |
| Order placed | Staff | Order number, total, item list, link to the admin detail screen |
| Marked paid | Customer | Payment received, what happens next |
| Marked shipped | Customer | Carrier, tracking number, tracking link |
| Cancelled | Customer | What was cancelled and why |
| Contact form received | Staff | The message, with a `mailto:` reply link |

All are queued jobs, not sent inline. A mail provider timing out must not fail an order that has already taken stock, and the customer should not wait on an SMTP handshake to see their confirmation.

### The order number cannot live only in email

It is half the lookup credential, so a confirmation email that does not arrive leaves the customer with no route back to their order. Two consequences:

**The thank-you page shows the order number prominently**, with a copy button and a line telling the visitor to keep it. `CartView` currently clears the cart and shows a thank-you with no identifier at all; that has to change, because right now there is nothing to show and after this there will be.

**Order confirmation must be resendable.** The admin order screen carries a resend action, because the single most common support request a guest-checkout shop receives is "I never got a confirmation".

### Payment instructions are part of the confirmation

With no online payment, the confirmation email has a job the usual one does not: telling the customer how to pay. It carries the `paymentInstructions` setting — bank details, or that an invoice follows, or that payment is on delivery.

This text is the most important setting in the panel. An order confirmation that does not say how to pay produces a customer who thinks they have paid and a shop waiting for money, and neither party finds out for days.

### Provider and deliverability

A transactional provider with a real reputation — Postmark or Resend — rather than SMTP from the application server. Transactional mail from a fresh IP lands in spam, and a confirmation in spam is the same as no confirmation.

- SPF, DKIM and DMARC on the sending domain before the first real order.
- A single `MAIL_FROM` on your own domain, with `Reply-To` set to the contact address.
- Plain-text alternative on every mail. Order confirmations are forwarded, printed and read in clients that strip HTML.
- Webhook the provider's bounce and complaint events, and record them on the order.

That last point is the one usually skipped. A bounced confirmation means the address is wrong, which means the shipping address is probably unverifiable too — and with no account to log into, a bounce is the only signal you will ever get. The admin order screen shows a delivery-failed badge so staff can act on it before shipping, and the newsletter module marks a hard-bounced address `unsubscribed` rather than retrying it forever.

### Testing

Mailpit or `MAIL_MAILER=log` locally, and Laravel's `Mail::fake()` in tests. The assertions worth writing: a confirmation is queued on order creation, it carries the right order number, it is not sent twice when the create endpoint is retried, and the shipped mail includes the tracking number when one is set.

## Rollout and open questions

Six phases. Three of them can run at once, which matters if more than one person is building.

&#91;embedded content: rollout · 6 phases, 3 parallel\]

No dates here, because none were given. The gates are what each phase must prove before the next one leans on it, and they are deliberately observable rather than a judgement about whether something feels done.

### Seeding the two existing products

Phase 1 ends with both designs in the database, and the fastest honest route is a seeder written from the current `lib/products.ts`, not hand-entry through the new admin forms.

- Transcribe both product records into a `ProductSeeder`, field for field using the mapping table above.
- Copy the twelve files from `public/images/` into object storage, and create a `product_images` row per file with the `role`, `caption`, `note`, `ratio` and `position` values the current arrays already carry.
- Create five variants per product from the `sizes` array, priced from the `prices` map at `12000` minor units each, with stock set to whatever is actually on the shelf.
- Seed the six FAQ entries and every `settings` key from `lib/config.ts`, placeholders included. Keeping `[SHIPPING NOTE]` as the seeded value is better than inventing copy: the brackets are a visible reminder, and the storefront already renders them.

Then use the admin to edit a seeded product and confirm the result matches what the seeder wrote. That exercise finds mapping mistakes faster than reading the migration does.

### Keeping the storefront working throughout

Phases 1 to 3 change nothing the public can see. The storefront keeps serving its hardcoded data while the admin and API are built behind it, and only phase 4 switches the source over.

Do that switch one module at a time, not in one commit: FAQs first, because `lib/faq.ts` has the smallest surface and `FaqList` already takes its items as props. Settings next, then products last, since products are what the homepage's two-product assumptions are tangled in. Each step is independently revertable, which the single-commit version is not.

### Open questions

Three decisions are deferred rather than made. Each is cheap now and expensive later, so they are worth a view before phase 1 rather than during phase 4.

**When does online payment arrive?** The order model is built to accept it, and the lifecycle section marks where it attaches. The thing that changes is stock: a redirect to a payment provider reintroduces the reservation problem that deferring payment removed.

**What is the tax treatment?** `tax_rate_bp` is scaffolding, defaulting to zero, and the `[TAX]` row still shows a placeholder. A single flat rate works for one jurisdiction and breaks the moment you ship across a border.

**Who holds the customer data obligations?** Addresses and emails accumulate with no account system to manage them, so a deletion request has to be served by an admin action. Worth building in phase 5 rather than the week someone asks for it.

### Deliberately not built

Customer accounts, wishlists, product reviews, multi-currency, shipping zones, returns processing, abandoned-cart email, analytics dashboards. Each is a reasonable thing for a shop to have, and none is needed to take an order for a hoodie.
