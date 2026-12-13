# 📡 VBAT-WEBSITE API Contract v2.0

> **Project:** VBAT-PONSEL Backend
> **Maintainer:** Solkhan (mohamadsolkhannawawi)
> **Branch:** `dev/solkhan-room`
> **Last Updated:** 24 September 2026
> **Base URL:** `{APP_URL}/api/v1`

---

## 1. Global Conventions

### 1.1 Response Envelope

All API responses use a standard JSON envelope:

```json
{
  "success": true,
  "data": { },
  "meta": { },
  "message": null
}
```

- `success`: boolean
- `data`: payload object/array or `null`
- `meta`: pagination/cursor/insertion metadata or `null`
- `message`: human-readable message or `null`

### 1.2 Error Envelope

```json
{
  "success": false,
  "data": null,
  "errors": { "field": ["message"] },
  "message": "Validation failed"
}
```

HTTP status codes:

| Status | Meaning |
|--------|---------|
| 200    | Success |
| 201    | Created |
| 400    | Bad request / validation failed |
| 401    | Unauthenticated |
| 403    | Forbidden (role/ownership) |
| 404    | Not found |
| 422    | Unprocessable entity |
| 500    | Server error |
| 503    | Service unavailable (health check) |

### 1.3 Authentication

- Public endpoints: no token required
- Auth endpoints: `Authorization: Bearer <token>`
- Token mechanism: Laravel Sanctum (configured in Phase 4)
- Admin endpoints: require `role:super_admin` (via `EnsureUserHasRole` middleware)
- Ownership: server-side from `auth()->id()` — never from client body

### 1.4 Pagination

Cursor-based pagination for feed endpoints:

```json
{
  "meta": {
    "next_cursor": "base64_encoded_last_item_key",
    "has_more": true,
    "per_page": 20
  }
}
```

Request query: `?cursor=<cursor>&per_page=<number>`

---

## 2. Public Endpoints

### 2.1 Health Check

```
GET /api/v1/health
```

Response:

```json
{
  "success": true,
  "data": {
    "status": "ok",
    "service": "vbat-website-api",
    "version": "1.0.0",
    "environment": "local",
    "timestamp": "2026-09-24T00:00:00+07:00",
    "checks": {
      "database": { "status": "ok", "driver": "sqlite" },
      "storage": { "status": "ok", "default_disk": "local", "public_disk_writable": true },
      "cache": { "status": "ok", "driver": "database" }
    }
  },
  "meta": null,
  "message": "Service healthy"
}
```

### 2.2 Banners & Sponsor Promotions

| Method | Endpoint | Description | Status |
|--------|----------|-------------|--------|
| GET    | `/api/v1/banners/hero` | Hero slider campaigns | Existing |
| GET    | `/api/v1/banners/shop-horizontal` | Horizontal banners for shop feed | Existing |
| GET    | `/api/v1/banners/cards` | Card sliders | Existing |
| GET    | `/api/v1/banners/card` | Alias of cards | Existing |
| GET    | `/api/v1/banners/popup` | Popup CTA campaigns | Existing |
| GET    | `/api/v1/sponsors/partners` | Brand partners list | Existing |
| GET    | `/api/v1/shop/products` | All active products | Existing |
| GET    | `/api/v1/shop/best-deals` | Best deal products | Existing |
| GET    | `/api/v1/shop/events/active` | Active global discount event | Existing |

#### 2.2.1 Active Event Price on `/api/v1/products` (BUG-013)

Every product item returned by `GET /api/v1/products` (list) and `GET /api/v1/products/{id}` (detail) carries four extra fields:

| Field | Type | Description |
|-------|------|-------------|
| `event_id` | integer \| null | ID of the newest active discount event containing the product |
| `event_price` | number \| null | Product price during that event (percentage: `round(price * (1 - value/100))`; nominal: `max(0, price - value)`) |
| `event_starts_at` | string \| null | Event start, ISO 8601 |
| `event_ends_at` | string \| null | Event end, ISO 8601 |

All four are `null` when no active event (`is_active`, started, not ended) contains the product. When several active events contain the product, the most recently created event wins. Per-product pivot overrides (`custom_discount_type/value`) are not applied.

### 2.3 Feed Endpoints (Phase 7 / REQ-SF-01)

| Method | Endpoint | Description | Status |
|--------|----------|-------------|--------|
| GET    | `/api/v1/feed/shop` | Product-only feed with cursor pagination + banner insertion | Implemented |
| GET    | `/api/v1/feed/home` | Mixed feed (product + material + banner) with cursor pagination | Implemented |

**Public endpoint** — no authentication required.

#### 2.3.1 Common Query Parameters

| Parameter | Type | Default | Range | Description |
|-----------|------|---------|-------|-------------|
| `cursor` | string | `null` | base64-encoded JSON | Pagination cursor returned from a previous `meta.next_cursor` |
| `per_page` | integer | `20` | `1..50` | Number of content items per page; capped at `50` by the API |

#### 2.3.2 Cursor Format

The cursor is a base64-encoded JSON object carrying the last item seen on the previous page:

```json
{ "created_at": "2026-09-24T10:00:00", "id": 42 }
```

It is opaque to clients — pass the value of `meta.next_cursor` verbatim into the next request as `?cursor=<value>`.

#### 2.3.3 Content Type Values

| `content_type` | Source | Available in |
|----------------|--------|--------------|
| `product` | Active `sponsor_products` joined to active `sponsors` | `shop`, `home` |
| `material` | `learning_materials` with `status = published` | `home` only |
| `banner` | Active `campaigns` matching the feed's placement type | `shop`, `home` |

#### 2.3.4 Meta Envelope

Every feed response includes:

```json
{
  "meta": {
    "next_cursor": "eyJjcm...Mn0=",
    "has_more": true,
    "per_page": 20
  }
}
```

| Field | Meaning |
|-------|---------|
| `next_cursor` | Cursor for the next page; `null` when no more pages |
| `has_more` | `true` when at least one additional item exists after the current page |
| `per_page` | Items requested, capped at `50` |

> **Note:** Banners are inserted into the `data` array client-side and do **not** affect cursor calculations. They are pulled from `campaigns` by `placement_type` (`shop_horizontal` for shop feed, `hero_slider` for home feed) every `feed_configs.insertion_interval` items (default `12` for shop, `8` for home).

---

#### 2.3.5 `GET /api/v1/feed/shop`

Product-only feed.

**Success response:**

```json
{
  "success": true,
  "data": [
    {
      "content_type": "product",
      "id": 42,
      "name": "Product Name",
      "description": "Product description",
      "price": 99000.00,
      "discount_price": 79000.00,
      "image": "https://example.com/storage/products/42.png",
      "shopee_url": "https://shopee.co.id/...",
      "tokopedia_url": "https://tokopedia.com/...",
      "rating": "4.80",
      "sold": "250+",
      "sponsor": {
        "id": 3,
        "name": "Sponsor",
        "tier": "GOLD"
      },
      "created_at": "2026-09-24T10:00:00+07:00"
    },
    {
      "content_type": "banner",
      "id": 5,
      "title": "Promo Banner",
      "description": "...",
      "media_path": "https://example.com/storage/banners/5.png",
      "media_type": "image",
      "target_url": "https://...",
      "placement_type": "shop_horizontal",
      "sponsor_name": "Sponsor",
      "tier": "GOLD"
    }
  ],
  "meta": {
    "next_cursor": "eyJjcm...Mn0=",
    "has_more": true,
    "per_page": 20
  },
  "message": null
}
```

**Empty response:**

```json
{
  "success": true,
  "data": [],
  "meta": {
    "next_cursor": null,
    "has_more": false,
    "per_page": 20
  },
  "message": null
}
```

---

#### 2.3.6 `GET /api/v1/feed/home`

Mixed feed of products, learning materials, and banners. Sorted by `created_at DESC, id DESC` across types (in-memory merge, SQLite-safe).

**Success response:**

```json
{
  "success": true,
  "data": [
    {
      "content_type": "product",
      "id": 42,
      "name": "Product Name",
      "description": "...",
      "price": 99000.00,
      "discount_price": 79000.00,
      "image": "https://example.com/storage/products/42.png",
      "shopee_url": "https://shopee.co.id/...",
      "tokopedia_url": "https://tokopedia.com/...",
      "rating": null,
      "sold": null,
      "sponsor": {
        "id": 3,
        "name": "Sponsor",
        "tier": "GOLD"
      },
      "created_at": "2026-09-24T10:00:00+07:00"
    },
    {
      "content_type": "material",
      "id": 7,
      "title": "Learning Material Title",
      "description": "...",
      "material_type": "video",
      "thumbnail": "https://example.com/storage/thumbs/7.png",
      "youtube_url": "https://youtube.com/watch?v=...",
      "pdf_path": null,
      "external_url": null,
      "duration_seconds": 600,
      "created_at": "2026-09-24T09:00:00+07:00"
    },
    {
      "content_type": "banner",
      "id": 5,
      "title": "Promo Banner",
      "description": "...",
      "media_path": "https://example.com/storage/banners/5.png",
      "media_type": "image",
      "target_url": "https://...",
      "placement_type": "hero_slider",
      "sponsor_name": "Sponsor",
      "tier": "GOLD"
    }
  ],
  "meta": {
    "next_cursor": "eyJjcm...Mn0=",
    "has_more": true,
    "per_page": 20
  },
  "message": null
}
```

**Error response (invalid cursor):**

```json
{
  "success": false,
  "data": null,
  "errors": {
    "cursor": ["The provided cursor is invalid."]
  },
  "message": "Invalid cursor"
}
```

HTTP status: `400` (or `200` with empty `data` in tolerant mode depending on client handling).

> **Behavior:**
> - Home feed merges active products + published learning materials, sorted by `created_at DESC, id DESC` (in-memory merge — no SQL UNION, SQLite-safe).
> - Inactive products, draft materials, and inactive sponsors are filtered out.
> - `next_cursor` is `null` on the last page.

### 2.3.7 Feed Config (admin-tunable)

`feed_configs` table controls banner insertion per feed type:

| Field | Type | Description |
|-------|------|-------------|
| `feed_type` | string | `shop` or `home` |
| `insertion_interval` | int | Insert a banner after every N items (default 12) |
| `banner_type` | string | Placement type to pull banners from (`shop_horizontal`, `hero_slider`, ...) |
| `is_active` | bool | Only one active config per feed type |

### 2.4 Placement Endpoints (Phase 3 / REQ-SF-03)

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET    | `/api/v1/placements/{type}` | Probabilistic campaign selection for placement type (`hero_slider`, `card`, `popup`, `horizontal`) | public |
| GET    | `/api/v1/placements/best-deal` | Best deal products (manual override + weighted selection) | public |
| POST   | `/api/v1/placements/track-click` | Track click on placement (creates campaign log) | public |

### 2.5 Tracking

| Method | Endpoint | Description | Status |
|--------|----------|-------------|--------|
|| POST   | `/api/v1/track` | Log impression/click/wishlist event | Existing |
|| POST   | `/api/v1/track/outbound` | Log outbound marketplace click | Phase 2 |
|| POST   | `/api/v1/events` | Batch analytics event ingestion (max 100 per request, `auth:sanctum`) | Phase 5 |

### 2.6 Storage Proxy

```
GET /api/v1/storage/{path}
```

Serves file from storage with explicit CORS headers.

### 2.7 Membership Verification

```
GET /api/v1/membership/verify/{membershipNumber}
```

Public, throttled at 30 requests/minute per IP (`429` when exceeded). `404` when the number is unknown.
`user_name` is masked: first word plus the initial of the last word (`"Andi Budi Tanuwijaya"` -> `"Andi T."`); a single-word name becomes its initial plus `***` (`"Andi"` -> `"A***"`).

```json
{
  "success": true,
  "data": {
    "membership_number": "VBAT-202612-A1B2C3",
    "user_name": "Andi T.",
    "status": "active",
    "is_active": true,
    "issued_at": "2026-12-01T00:00:00.000000Z",
    "expires_at": null,
    "is_permanent": true
  }
}
```

---

## 3. Auth-Required Endpoints

### 3.0 Authentication (Phase 6 / TASK-BE-06)

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| POST   | `/api/v1/auth/login` | Issue Bearer token (email + password) | public |
| POST   | `/api/v1/auth/logout` | Revoke current token | `auth:sanctum` |
| GET    | `/api/v1/auth/me` | Get authenticated user profile | `auth:sanctum` |

**Login request body:**
```json
{ "email": "user@example.com", "password": "secret" }
```

**Login response:**
```json
{
  "success": true,
  "data": {
    "user": { "id": 1, "name": "User", "email": "user@example.com", "role": "student" },
    "token": "1|plainTextSanctumToken...",
    "type": "Bearer"
  }
}
```

> Invalid credentials → `422` with `errors.email`. Missing/expired token → `401`.

#### Forgot / reset password (BUG-041)

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| POST   | `/api/v1/auth/forgot-password` | Email a one-time 6-digit code | public |
| POST   | `/api/v1/auth/reset-password` | Set a new password with the code | public |

**Forgot request:** `{ "email": "user@example.com" }`

**Forgot response** (always the same, whether or not the email is registered):
```json
{ "success": true, "message": "Jika email terdaftar, kode verifikasi telah dikirim ke email tersebut." }
```

**Reset request:**
```json
{ "email": "user@example.com", "code": "123456", "password": "new-secret", "password_confirmation": "new-secret" }
```

**Reset response:** `200` `{ "success": true, "message": "Password berhasil diubah. Silakan login dengan password baru." }`

Rules:
- The code is valid for 15 minutes and works once. Only its hash is stored (`password_reset_codes` table).
- A new forgot request replaces the previous code.
- Each reset check spends one attempt. After 5 wrong attempts the code is dead; request a new one.
- At most 5 reset checks per user per 15 minutes, counted across re-requested codes (a new code does not give new guesses inside the window). Past the cap the answer is the same `422 errors.code`.
- Wrong, expired, used or unknown-email code → `422` with `errors.code`. Bad `code` format or a weak/unconfirmed password → `422` with `errors.code` / `errors.password` (this does not spend an attempt).
- `password` follows `Password::defaults()` (production: min 12, mixed case, numbers, symbols, not in a known breach).
- On success every Sanctum token of the user is revoked, the remember token is rotated and the user's web sessions (`sessions` table) are deleted; the app must log in again.
- Email lookup is case-insensitive.
- Throttle: forgot and reset 10/min per IP each → `429`. Forgot also sends at most 3 codes per user per 15 minutes; extra requests still get the same `200` but no mail.
- Server requirement: mail must be configured (`MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`). With `MAIL_MAILER=log` the code only goes to the log. The mail is a queued notification, so a queue worker must run (`php artisan queue:work`) unless `QUEUE_CONNECTION=sync`.

### 3.1 Demographics

| Method | Endpoint | Description | Status |
|--------|----------|-------------|--------|
| POST   | `/api/v1/user/demographics` | Update user demographics | Existing |
| GET    | `/api/v1/regions/provinces` | List provinces | Existing |
| GET    | `/api/v1/regions/cities/{provinceId}` | Cities by province | Existing |

### 3.2 User Notifications (Phase 5 / REQ-ANA-02)

| Method | Endpoint | Description | Status |
|--------|----------|-------------|--------|
| GET    | `/api/v1/user/notifications` | List own notifications (paginated, filter: `?unread_only=1`) | Phase 5 |
| POST   | `/api/v1/user/notifications/{id}/read` | Mark notification read (ownership enforced) | Phase 5 |
| POST   | `/api/v1/user/notifications/read-all` | Mark all own notifications as read | Phase 5 |

### 3.3 Sponsor Portal (Phase 2–4)

| Method | Endpoint | Description | Role |
|--------|----------|-------------|------|
| GET    | `/api/v1/sponsor/products` | List own products | sponsor |
| POST   | `/api/v1/sponsor/products` | Create product | sponsor |
| PUT    | `/api/v1/sponsor/products/{id}` | Edit own product | sponsor |
| DELETE | `/api/v1/sponsor/products/{id}` | Delete own product | sponsor |
| GET    | `/api/v1/sponsor/campaigns` | List own campaigns | sponsor |
| POST   | `/api/v1/sponsor/campaigns` | Create campaign | sponsor |
| PUT    | `/api/v1/sponsor/campaigns/{id}` | Edit own campaign | sponsor |
| DELETE | `/api/v1/sponsor/campaigns/{id}` | Delete own campaign | sponsor |

> Sponsor endpoints are scoped to `auth()->user()->sponsor`.

> Product links (`POST`/`PUT /api/v1/products`, BUG-040): `shopee_url`/`tokopedia_url` must be `https://` on `shopee.co.id` or `tokopedia.com` (or a subdomain), else `422` with `errors.<field>`. `image_path` must be a relative storage path (e.g. `sponsor/products/a.png`) or an `https://` URL.

### 3.4 Learning Materials (Phase 2)

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET    | `/api/v1/learning-materials` | List materials (published default) | optional |
| POST   | `/api/v1/learning-materials` | Create material | auth |
| GET    | `/api/v1/learning-materials/{id}` | Show material detail | optional |
| PUT    | `/api/v1/learning-materials/{id}` | Update material | auth |
| DELETE | `/api/v1/learning-materials/{id}` | Delete (soft) material | auth |
| POST   | `/api/v1/learning-materials/{id}/thumbnail` | Upload thumbnail | auth |
| POST   | `/api/v1/learning-materials/validate-youtube` | Validate YouTube URL + unlisted check | auth |
| POST   | `/api/v1/learning-materials/{id}/progress` | Submit view progress | auth |
| POST   | `/api/v1/learning-materials/bulk-import` | Bulk import materials from XLSX/CSV file (max 5MB) | admin |
| GET    | `/api/v1/learning-materials/{id}/analytics` | Get views & completion rate | admin |

**Bulk import** (`POST /api/v1/learning-materials/bulk-import`):
- Multipart body: `file` (`.xlsx`, `.xls`, `.csv`, max 5 MB)
- Required columns: `lesson_id`, `unit_code`, `unit_title`, `title`
- Optional columns: `material_type`, `description`, `external_url`, `youtube_url`, `content_text`, `thumbnail_path`, `duration_seconds`, `sort_order`, `is_required`, `quiz_required`, `status`
- Response includes `imported`, `failed`, and per-row `errors` (row number + messages). Import is transactional; invalid rows are reported without aborting valid ones.

**Filters**: `lesson_id`, `material_type`, `status`, `is_required`, `search`, `sort_by`, `sort_direction`.

#### 3.4.1 LMS text & external-link completion (BUG-003)

Applies only to materials with `material_type` `text_content` or `external_link`. Auth: `auth:sanctum`, rate limit `throttle:lms-reading` (60/min/user). Identity comes from the token only.

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET    | `/api/v1/lms/materials/{id}/content` | Material body + current `source_hash` + student progress |
| POST   | `/api/v1/lms/materials/{id}/complete` | Record a completion step (idempotent) |

`GET .../content` response `data`:
```json
{ "id": 12, "material_type": "text_content", "title": "Bacaan", "source_hash": "<sha256 hex>",
  "progress": { "reached_end": false, "completed": false },
  "content_text": "Isi materi…", "external_url": null }
```
`content_text` is set only for `text_content`, `external_url` only for `external_link`; the other is `null`.

`POST .../complete` body: `{ "step": "reached_end" | "confirm", "source_hash": "<source_hash from GET content>" }`
- `reached_end`: text scrolled to the end, or link opened.
- `confirm`: student taps "Tandai selesai" (requires `reached_end` first).
- Response `data`: same as GET content without `content_text`/`external_url`.

`source_hash = sha256(material_type + "|" + (content_text | external_url))`. When an admin changes the text or URL the hash changes and the student must complete the material again.

Errors:
| Status | When | `message` |
|--------|------|-----------|
| 422 | material type is not text/link | `Materi ini tidak memakai penanda selesai manual.` |
| 422 | invalid `step` / missing `source_hash` | validation errors |
| 403 | no course access (entitlement) or material/module unpublished | — |
| 403 | earlier required activity not finished | `Selesaikan aktivitas wajib sebelumnya terlebih dahulu.` |
| 409 | `source_hash` differs from current content | `Materi sudah diperbarui, muat ulang.` |
| 422 | `confirm` before `reached_end` | `Baca sampai akhir atau buka tautan sebelum menandai selesai.` |

Once `completed` is true, `GET /api/v1/lms/courses/{id}` reports the activity `progress.completed = true`, the course progress counts it, and an `after_material` quiz attached to it becomes `can_open`.

### 3.5 Placements (Phase 3)

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET    | `/api/v1/placements/{type}` | Probabilistic selection for placement slot (`hero_slider`, `card`, `popup`, `ho...[truncated]

---

## 4. Admin Endpoints

All admin endpoints require `Authorization: Bearer <token>` + `role:super_admin`.

### 4.1 Notifications (Phase 4 / REQ-ADM-02)

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET    | `/api/v1/admin/notifications` | List notifications (filter: `?unread_only=1`, `?type=`, `?per_page=`) |
| GET    | `/api/v1/admin/notifications/unread-count` | Get unread count for badge |
| POST   | `/api/v1/admin/notifications/{id}/read` | Mark single notification as read |
| POST   | `/api/v1/admin/notifications/{id}/read-all` | Mark all unread as read |

Response envelope includes `meta.unread_count`.

### 4.2 Sponsor Override (Phase 4 / REQ-ADM-02)

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST   | `/api/v1/admin/sponsors/{sponsor}/benefit-overrides` | Override sponsor benefit value |
| PUT    | `/api/v1/admin/sponsors/{sponsor}/tier` | Change sponsor tier |

**Benefit override request body:**
```json
{
  "benefit_category_id": 1,
  "value": "custom_value",
  "label": "Custom Label",
  "reason": "Override reason"
}
```

**Tier change request body:**
```json
{
  "tier_id": 2,
  "reason": "Upgrade to gold"
}
```

### 4.3 Campaign & Product Override (Phase 4 / REQ-ADM-02)

| Method | Endpoint | Description |
|--------|----------|-------------|
| PUT    | `/api/v1/admin/campaigns/{campaign}` | Override campaign status (active/paused/deleted) |
| DELETE | `/api/v1/admin/products/{product}` | Admin soft-delete any product |

### 4.4 Best Deal Management (Phase 4 / REQ-ADM-02)

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET    | `/api/v1/admin/best-deals` | List best deals (with sponsor, products) |
| POST   | `/api/v1/admin/best-deals` | Manually select products for best deal |
| DELETE | `/api/v1/admin/best-deals/{bestDeal}` | Remove from best deal |

### 4.5 Audit Log (Phase 4 / REQ-ADM-02)

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET    | `/api/v1/admin/audit-logs` | List audit logs (filter: `?action=`, `?target_type=`, `?target_id=`, `?per_page=`) |

Every admin override action is automatically logged to `admin_audit_logs`.

### 4.6 Analytics (Phase 5 / REQ-ANA-01)

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET    | `/api/v1/admin/analytics/dashboard` | Aggregated dashboard metrics (filter: `?start_date=`, `?end_date=`, `?event_type=`) |
| GET    | `/api/v1/admin/analytics/export` | Generate CSV export of events (required: `?from=`, `?to=` as `Y-m-d`; optional `?event_type=`). Returns `data.download_url` and `data.filename` (`analytics_{uuid}.csv`) |
| GET    | `/api/v1/admin/analytics/exports/{file}` | Download a generated export (super_admin only, `Content-Disposition: attachment`). Files are stored on the private disk; unknown or malformed names return 404 |

> Sponsor role is **blocked** from all analytics endpoints (D-004).

**Dashboard response:**
```json
{
  "success": true,
  "data": {
    "totals": {
      "events": 1234,
      "unique_actors": 87,
      "unique_sessions": 142
    },
    "by_event_type": [
      { "event_type": "impression", "count": 800 },
      { "event_type": "click",      "count": 320 }
    ],
    "by_target_type": [
      { "target_type": "product", "count": 540 },
      { "target_type": "campaign", "count": 200 }
    ],
    "daily_trend": [
      { "date": "2026-09-20", "count": 120 },
      { "date": "2026-09-21", "count": 145 }
    ]
  }
}
```

**Batch event ingestion (`POST /api/v1/events`):**
```json
{
  "events": [
    {
      "event_type": "impression",
      "session_id": "abc123",
      "target_type": "product",
      "target_id": 42,
      "context": { "placement": "hero_slider" }
    }
  ]
}
```
Response: `{ "success": true, "data": { "ingested": 1 } }`

---

## 4.x Gap Closing Endpoints (v2.0)

### 4.x.1 POST `/api/v1/sponsors/{id}/co-branding`

**Auth:** `auth:sanctum` (sponsor who owns this sponsor record only; Diamond tier only)

Upload co-branding assets (header banner & splash logo) for Diamond-tier sponsors.

**Request (multipart/form-data):**

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `header_banner` | file (image/jpeg, image/png) | One of two | Header banner image |
| `splash_logo` | file (image/jpeg, image/png) | One of two | Splash screen logo |

**Response 200:**

```json
{
  "success": true,
  "data": {
    "co_branding_header_url": "https://...",
    "co_branding_splash_url": null
  },
  "message": "Co-branding assets uploaded successfully."
}
```

**Errors:** 403 (non-Diamond tier or non-owner), 422 (no file provided, non-image file)

---

### 4.x.2 GET `/api/v1/sponsors/{id}/storefront`

**Auth:** Public (no token)

Dedicated sponsor storefront page — returns sponsor profile, tier info, badge, and paginated product list.

**Query Parameters:**

| Param | Default | Description |
|-------|---------|-------------|
| `per_page` | 20 | Items per page (max 50) |
| `page` | 1 | Page number |

**Response 200:**

```json
{
  "success": true,
  "data": {
    "sponsor": { "id": 1, "name": "...", "slug": "...", "logo_url": "...", "description": "..." },
    "tier_info": { "name": "Diamond", "badge_label": "Diamond Partner", "badge_color": "#B9F2FF" },
    "badge": { "label": "Diamond Partner", "color": "#B9F2FF", "icon_url": null },
    "products": [ { "id": 1, "name": "...", "price": 500000, "image_url": "..." } ]
  },
  "meta": { "total_products": 25, "current_page": 1, "per_page": 20, "last_page": 2 }
}
```

**Errors:** 404 (inactive or non-existent sponsor)

---

### 4.x.3 POST `/api/v1/admin/push-broadcast`

**Auth:** `auth:sanctum` + `role:super_admin`

Create and log a push broadcast notification.

**Request (JSON):**

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `title` | string (max 200) | Yes | Broadcast title |
| `body` | string (max 1000) | Yes | Broadcast message body |
| `target_role` | string (all, student, sponsor) | No (default: all) | Target audience |
| `deep_link_type` | string (max 64) | No | Deep link type for mobile |
| `deep_link_id` | integer | No | Deep link target ID |

**Response 201:**

```json
{
  "success": true,
  "data": {
    "id": 1,
    "title": "New Feature Available",
    "target_role": "all",
    "status": "sent",
    "sent_at": "2026-09-24T17:27:39+00:00"
  },
  "message": "Push broadcast created and logged successfully."
}
```

**Errors:** 401 (not authenticated), 403 (not admin), 422 (validation)

---

### 4.x.4 Hero Slider Max 6 Validation

Enforced inside `PUT /api/v1/admin/campaigns/{id}` and campaign activation flow. If a sponsor/admin attempts to activate a `hero_slider` type campaign when 6 are already active, returns HTTP 422:

```json
{
  "success": false,
  "message": "Maximum of 6 active hero_slider campaigns are allowed. Please deactivate one before activating a new one."
}
```

---

### 4.x.5 Tier Badge Metadata in Sponsor Responses

`GET /api/v1/sponsors` and `GET /api/v1/sponsors/{id}` now include `tier_badge` object:

```json
{
  "tier_badge": {
    "label": "Diamond Partner",
    "color": "#B9F2FF",
    "icon_url": null
  }
}
```

`GET /api/v1/sponsors/tiers` now includes `badge_color` and `icon_url` fields per tier.

---

## 5. Changelog

| Version | Date | Endpoint / Change | Description |
|---------|------|-------------------|-------------|
| v1.0    | 2026-09-24 | Baseline | Existing endpoints documented |
| v1.1    | 2026-09-24 | `GET /api/v1/health` | Added health check endpoint |
| v1.2    | 2026-09-24 | `/api/v1/sponsors`, `/api/v1/products` | Sponsor & Product CRUD + tier system |
| v1.3    | 2026-09-24 | `/api/v1/learning-materials` | Learning Material CRUD + YouTube validation + progress + analytics |
| v1.4    | 2026-09-24 | `/api/v1/placements/{type}`, `/api/v1/placements/best-deal` | Probabilistic placement selection + best_deal override (REQ-SF-03) |
| v1.5    | 2026-09-24 | `/api/v1/admin/notifications`, `/api/v1/admin/sponsors/{id}/benefit-overrides`, `/api/v1/admin/sponsors/{id}/tier`, `/api/v1/admin/campaigns/{id}`, `/api/v1/admin/products/{id}`, `/api/v1/admin/best-deals`, `/api/v1/admin/audit-logs` | Admin Override & Notification System (REQ-ADM-02) |
| v1.6    | 2026-09-24 | `/api/v1/events`, `/api/v1/user/notifications`, `/api/v1/admin/analytics/dashboard`, `/api/v1/admin/analytics/export` | Analytics event ingestion, user notifications, admin dashboard, CSV export (REQ-ANA-01/02) |
| v1.7    | 2026-09-24 | `/api/v1/auth/login`, `/api/v1/auth/logout`, `/api/v1/auth/me` | Auth token issuance, logout, profile — Sanctum Bearer tokens (TASK-BE-06) |
| v1.8    | 2026-09-24 | `/api/v1/feed/shop`, `/api/v1/feed/home` | Dynamic feed with cursor pagination, mixed content merge, banner insertion (REQ-SF-01) |
| v1.9    | 2026-09-24 | `POST /api/v1/learning-materials/bulk-import`, auth hardening on core routes, marketplace URL validation | Bulk XLSX/CSV import, auth on POST/PUT/DELETE endpoints, ownership server-side, Shopee/Tokopedia domain validation, analytics export URL fix (Independent Review fixes) |
| v2.0    | 2026-09-24 | **Gap Closing: C1 Co-Branding, M1 Storefront, m1 Hero Slider Max 6, M2 Push Broadcast, M3 SoV Algorithm, m2 Tier Badge** | 4 new endpoints (73 total), 3 new migrations, SoV-weighted placement selection, Diamond co-branding upload, sponsor storefront with paginated products, admin push broadcast creation, tier badge metadata in sponsor responses |
| v2.1    | 2026-12-13 | `GET /api/v1/products`, `GET /api/v1/products/{id}` | Added `event_id`, `event_price`, `event_starts_at`, `event_ends_at` (active discount event price, BUG-013) |
| v2.2    | 2026-12-13 | `GET /api/v1/membership/verify/{n}`, `POST /api/v1/auth/register` | Throttled at 30/min per IP; verify masks `user_name` (BUG-044) |
| v2.3    | 2026-12-13 | `POST /api/v1/auth/forgot-password`, `POST /api/v1/auth/reset-password` | Password reset with a 6-digit emailed code (BUG-041) |

---

## 6. Handoff Notes

- This contract is shared with Mobile team (Daffa). Any API change requires a version bump and changelog update.
- Ownership and role enforcement are server-side; mobile clients must only attach Bearer token.
- See `CORS_CONFIG.md` for cross-origin details.
- See `STORAGE_STRUCTURE.md` for file URL conventions.