# SamajBook REST API v1

For the Android app. Every path below is relative to `https://<your-host>/api/v1`.

- [1. Basics](#1-basics)
- [2. Auth](#2-auth)
- [3. App data](#3-app-data)
- [4. Account](#4-account)
- [5. Biodata search and view](#5-biodata-search-and-view)
- [6. My biodata, photos, PDF, share](#6-my-biodata-photos-pdf-share)
- [7. Shortlist, interests, kundli, looking-for](#7-shortlist-interests-kundli-looking-for)
- [8. Feed](#8-feed)
- [9. Members and follow](#9-members-and-follow)
- [10. Events and news](#10-events-and-news)
- [11. Notifications](#11-notifications)
- [12. Android integration](#12-android-integration)
- [13. Server setup](#13-server-setup)
- [14. Not in v1](#14-not-in-v1)

## 1. Basics

### Headers

| Header | Value |
|---|---|
| `Authorization` | `Bearer <token>` on every endpoint not marked **Public** |
| `Content-Type` | `application/json`, or `multipart/form-data` for uploads |
| `Accept-Language` | `hi`, `en` or `mr`. Falls back to the member's saved language, then `hi` |

Responses are always JSON, except the photo, PDF and calendar downloads.

### Access levels

Each endpoint shows one of these:

| Tag | Who can call it |
|---|---|
| **Public** | No token needed |
| **Pending** | Members awaiting approval and approved members |
| **Active** | Approved members only |

`rejected` and `blocked` members can only log out. Staff accounts (admin, sub-admin, superadmin) cannot use this API.

Separately, `user.biodata_access` controls matrimonial content:

- `full`: the member has at least one submitted (non-draft) biodata and can browse others.
- `lite`: search returns counts only, and other people's biodata returns `404`. Show a "create your biodata" screen.

### Response shapes

One item:

```json
{ "data": { "id": 1 } }
```

A paginated list (`?page=2`):

```json
{
  "data": [],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "last_page": 4, "per_page": 12, "total": 40 }
}
```

Load the next page while `links.next` is not null. A few action endpoints return a flat object without `data`; those are shown as written.

Dates are ISO-8601 UTC (`2026-12-08T13:21:07.000000Z`). `dob` is `YYYY-MM-DD` and `birth_time` is `HH:mm`.

### Errors

```json
{ "message": "The phone field is required.", "errors": { "phone": ["The phone field is required."] } }
```

`errors` is present only for field validation failures.

| Code | Meaning | App should |
|---|---|---|
| 401 | Token missing, expired or revoked | Clear the token, open login |
| 403 | Not allowed (not approved, not the owner) | Show `message`; reload `GET /me` |
| 404 | Not found, or hidden from this member | Show "not available" |
| 422 | Validation or business rule failed | Show `errors` / `message` |
| 429 | Rate limited | Wait for the `Retry-After` seconds |
| 503 | Server cannot process photos | Show a placeholder |

### Rate limits (per minute)

General 120, biodata photos 600, login 30 (and 5 wrong passwords per phone), register 10, send interest 30, follow/unfollow 60, delete account 5, public data 60.

## 2. Auth

Tokens last **30 days**. Call `/auth/refresh` before `expires_at` to keep the member signed in.

### POST `/auth/register` — Public

| Field | Rules |
|---|---|
| `name` | required, max 100 |
| `phone` | required, 10-digit Indian mobile, unique. `+91` and spaces are accepted |
| `email` | optional, unique |
| `password`, `password_confirmation` | required, min 8 |
| `state`, `district` | required, a value from `/meta/options` |
| `city` | required, max 100 |
| `gotra`, `area` | optional |
| `ref1_name`, `ref1_phone`, `ref2_name`, `ref2_phone` | required. Two references from the community: 10-digit mobiles, different from each other and from `phone` |
| `consent` | required, `true` (terms and privacy) |
| `device_name` | required, e.g. `Pixel 8` |

`201`, same body as login. The new member is `pending`.

### POST `/auth/login` — Public

```json
{ "phone": "9876543210", "password": "secret123", "device_name": "Pixel 8" }
```

`200`:

```json
{
  "token": "12|AbC...",
  "token_type": "Bearer",
  "expires_at": "2027-01-07T13:21:07.000000Z",
  "user": {
    "id": 5, "name": "Asha Patil", "phone": "9876543210", "email": null,
    "role": "user", "status": "active", "language": "hi",
    "gotra": null, "state": "Maharashtra", "district": "Pune", "city": "Pune", "area": null,
    "avatar_url": null, "biodata_access": "lite"
  }
}
```

Errors: `422` wrong credentials, `403` blocked, rejected or staff account, `429` too many attempts.

### POST `/auth/refresh` — Pending

No body. Returns a new token (same body as login) and revokes the one you sent. Store the new one immediately.

### POST `/auth/logout` — any signed-in member

Revokes this device's token only. `204`.

## 3. App data

### GET `/bootstrap` — Pending

Everything needed right after sign-in, in one call.

```json
{
  "user": { "id": 5, "name": "Asha Patil", "status": "active", "biodata_access": "full" },
  "is_approved": true,
  "unread_notifications": 2,
  "options": { "data": {}, "districts_by_state": {}, "limits": {}, "pages": {} },
  "stats": { "posts": 1, "biodatas": 1, "unread_notifications": 2, "biodata_completeness": 80 },
  "posts": [],
  "news": [],
  "profiles": [],
  "events": [],
  "notifications": []
}
```

`user` has the same fields as `user` in the login response, `options` is the whole `/meta/options` response and `stats` is the `data` object of `/me/stats`. The feed arrays contain the first page from their matching list endpoints. Bootstrap also provides Android compatibility aliases: profile `shortlisted`, event `registration_open` and `registered`, and notification `message` and `unread`. The examples above are shortened. Pending members receive posts, news, and notifications; `stats` is null and profiles/events are empty while approval is pending.

### GET `/meta/options` — Public

All dropdown values, labelled in the `Accept-Language` language. Cache it; refetch when the language changes.

```json
{
  "data": { "genders": [ { "value": "male", "label": "..." } ] },
  "limits": { "max_biodatas": 5, "max_photos_per_biodata": 6 },
  "pages": { "about": "https://...", "faq": "https://...", "terms": "https://...", "privacy": "https://..." }
}
```

Lists in `data`: `genders`, `added_by`, `marital_statuses`, `complexions`, `blood_groups`, `education_levels`, `occupation_types`, `income_ranges`, `family_types`, `photo_privacies`, `states`, `districts`, `heights`, `rashis`, `nakshatras`, `looking_for_whom`, `notification_groups`.

The response also has `districts_by_state` (state value to district values); use it to narrow the district dropdown. Send `value` to the server and show `label`. `pages` are web pages to open in a Custom Tab.

### GET `/success-stories` — Public

`{ "data": [ { "id", "couple_names", "story", "image_url" } ] }` (latest 20).

## 4. Account

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/me` | Pending | The signed-in member (the `user` object above, under `data`) |
| POST | `/me` | Pending | Update profile, avatar or password |
| PUT | `/me/language` | Pending | `{ "language": "hi" }` (`hi`, `en`, `mr`) |
| DELETE | `/me` | Pending | `{ "password": "..." }`. Permanently deletes the account and data. `204` |
| GET | `/me/stats` | Active | Profile screen counters |

### POST `/me`

JSON, or `multipart/form-data` when sending an avatar. Send the **whole profile**, not only changed fields.

| Field | Rules |
|---|---|
| `name`, `state`, `district`, `city` | required |
| `email`, `gotra`, `area` | optional; omitted `email` is cleared |
| `avatar` | optional image (jpg, png, webp), max 2 MB |
| `password`, `password_confirmation`, `current_password` | only when changing the password |

A password change signs out all other devices. Phone number cannot be changed.

`GET /me/stats` returns `data` with `posts`, `biodatas`, `interests_received`, `interests_sent`, `interests_accepted`, `shortlist`, `unread_notifications`, `biodata_completeness` (0 to 100).

## 5. Biodata search and view

### GET `/biodatas` — Active

All query parameters are optional.

| Parameter | Values |
|---|---|
| `for` | `bride`, `groom`. Default: opposite of your own biodata |
| `sort` | `newest` (default), `age` (youngest first), `match` |
| `q` | searches name, area, village, occupation |
| `age_min`, `age_max` | 18 to 80 |
| `height_min`, `height_max` | cm, 100 to 230 |
| `education_level`, `occupation_type`, `marital_status`, `income_range` | from `/meta/options` |
| `manglik` | `1` or `0` |
| `state`, `district`, `current_city`, `area`, `gotra` | text |
| `ex_gotra` | **default `1`: hides your own gotra.** Send `0` to include it |
| `verified`, `with_photo` | `1` |
| `new_days` | `7` or `30` |
| `page` | 12 per page |

The response is a paginated list of summaries plus `access` and `for`:

```json
{
  "id": 21, "name": "Neha", "gender": "female", "age": 25, "height_cm": 160,
  "status": "approved", "verified": true, "district": "Pune", "current_city": "Pune",
  "education": "B.Com", "occupation": "Accountant", "marital_status": "never_married",
  "match_score": 74, "is_shortlisted": false,
  "primary_photo_path": "/api/v1/biodata-photos/9?size=thumb"
}
```

`match_score` is null when you have no approved biodata of the opposite gender. `primary_photo_path` is null or absent when there is no photo.

A `lite` member gets `data: []`, `access: "lite"` and `availability: { "brides": 120, "grooms": 140 }`.

### GET `/biodatas/{id}` — Active

The summary fields plus:

- Personal: `dob`, `weight_kg`, `complexion`, `blood_group`, `manglik`, `disability`, `birth_time`, `birth_place`
- Work: `education_level`, `occupation_type`, `company`, `income_range`
- Family: `father_name`, `father_occupation`, `mother_name`, `mother_occupation`, `brothers`, `brothers_married`, `sisters`, `sisters_married`, `family_type`, `mama_gotra`, `mama_village`
- Community and address: `gotra`, `upjati`, `village`, `tehsil`, `state`, `area`
- Text and preference: `added_by`, `about`, `expectation`, `pref_age_min`, `pref_age_max`, `pref_education_level`, `pref_district`
- State: `completeness`, `can_see_contact`, `contact_phone`, `pdf_path`, `photo_mode`, `photos`

`photos` is `[ { "id", "path", "is_primary" } ]`.

Privacy, enforced by the server:

| Field | Visible when |
|---|---|
| `contact_phone`, `pdf_path` | Your own biodata, or an interest was accepted (otherwise null) |
| `income_range` | Not marked private, or contact is visible |
| `rashi`, `nakshatra`, `nakshatra_pada` | Own, or accepted interest. **Keys are absent otherwise** |
| `income_private`, `photo_privacy`, `requests_to_parent`, `views` | Owner only (keys absent for others) |

`photo_mode` is `clear`, `blur` or `placeholder`. The image bytes are already blurred or replaced by the server.

### GET `/biodata-photos/{photoId}?size=thumb|full` — Active

Returns `image/jpeg`. **Needs the `Authorization` header** (see [section 12](#12-android-integration)). Photos of other members are watermarked with the viewer's name.

## 6. My biodata, photos, PDF, share

All **Active**. Only the owner can change a biodata.

| Method | Path | Purpose | Success |
|---|---|---|---|
| GET | `/biodatas/mine` | My biodata (summaries, not paginated) | 200 |
| POST | `/biodatas` | Create (max 5) | 201, detail |
| PUT | `/biodatas/{id}` | Replace all fields | 200, detail |
| DELETE | `/biodatas/{id}` | Delete with photos | 204 |
| POST | `/biodatas/{id}/status` | `{ "action": "pause" \| "resume" \| "married" }` | 200, detail |
| POST | `/biodatas/{id}/photos` | Upload photos | 201, detail |
| POST | `/biodata-photos/{photoId}/primary` | Make main photo | 200, detail |
| DELETE | `/biodata-photos/{photoId}` | Remove photo | 200, detail |
| GET | `/biodatas/{id}/pdf` | Download PDF; `?contact=0` hides phone | `application/pdf` |
| GET | `/biodatas/{id}/share` | Get share link | 200 |
| POST | `/biodatas/{id}/share/reset` | New link; old one stops working | 200 |
| POST | `/biodatas/{id}/share/toggle` | Turn link on or off | 200 |

### Create and update body

| Field | Rules |
|---|---|
| `added_by` | **required**, option `added_by` |
| `name` | **required**, max 100 |
| `gender` | **required**, `male` or `female` |
| `dob` | **required**. Minimum age 18 female, 21 male |
| `marital_status` | **required** |
| `photo_privacy` | **required** |
| `contact_phone` | **required unless draft**, 10 digits |
| `save_draft` | `true` keeps it as a draft |
| `income_private`, `requests_to_parent` | boolean, **false when omitted** |
| `manglik` | `true`, `false` or null |
| `height_cm` | 120 to 230 |
| `weight_kg` | 30 to 200 |
| `complexion`, `blood_group`, `education_level`, `occupation_type`, `income_range`, `family_type`, `rashi`, `nakshatra` | option values |
| `nakshatra_pada` | 1 to 4; needs `nakshatra`. Rashi is then derived by the server |
| `birth_time` | `HH:mm` |
| `brothers`, `sisters` | 0 to 15 |
| `brothers_married`, `sisters_married` | not more than the total |
| `pref_age_min`, `pref_age_max` | 18 to 70 |
| `pref_education_level` | option value |
| `about`, `expectation` | max 2000 |
| `disability`, `birth_place`, `education`, `occupation`, `company`, `father_name`, `father_occupation`, `mother_name`, `mother_occupation`, `mama_gotra`, `mama_village`, `gotra`, `upjati`, `village`, `tehsil`, `district`, `state`, `current_city`, `area`, `pref_district` | text, max 150 |

For update, pre-fill the form from the detail response and send everything back.

### Status flow

`draft` → (submit) → `pending` → admin approves → `approved`, or `rejected` → (edit and submit) → `pending`.

- Changing name, date of birth or gender of an approved biodata sends it back to `pending`.
- Adding a photo to an approved biodata also sends it back to `pending`.
- `pause` needs `approved`; `resume` needs `paused`; `married` needs `approved`, `paused` or `pending`.

### Photo upload

`multipart/form-data` with repeated `photos[]` parts. jpg, png or webp, max 4 MB each, 6 per biodata. Use `POST`, never `PUT`, for multipart.

### Share response

Sharing works only for `approved` biodata (`422` otherwise).

```json
{ "url": "https://host/b/Ab12...", "enabled": true, "message": "text ready to share", "pdf_path": "/api/v1/biodatas/21/pdf" }
```

## 7. Shortlist, interests, kundli, looking-for

All **Active**.

### Shortlist

| Method | Path | Response |
|---|---|---|
| GET | `/shortlist` | Paginated biodata summaries |
| PUT or POST | `/shortlist/{biodataId}` | `{ "shortlisted": true }` |
| DELETE | `/shortlist/{biodataId}` | `{ "shortlisted": false }` |

Both are safe to repeat.

### GET `/interests`

`?tab=received|sent|accepted` (omit for all), `page`.

```json
{
  "data": [ {
    "id": 8, "from_biodata_id": 3, "to_biodata_id": 21,
    "direction": "sent", "status": "accepted", "message": "Namaskar",
    "can_respond": false, "can_withdraw": false,
    "contact_phone": "9123456780",
    "other_biodata": { "id": 21, "name": "Neha" },
    "created_at": "...", "expires_at": "...", "responded_at": "..."
  } ],
  "links": {}, "meta": {},
  "counts": { "received": 0, "sent": 2, "accepted": 1 },
  "daily_limit": 10, "sent_today": 1
}
```

`status`: `sent`, `accepted`, `rejected`, `withdrawn`, `expired`. `contact_phone` is set only when accepted. `other_biodata` is a biodata summary.

### Interest actions

| Method | Path | Body | Notes |
|---|---|---|---|
| POST | `/interests` | `{ "from_biodata_id", "to_biodata_id", "message"? }` | `201`. Message max 300. Expires after 7 days |
| POST | `/interests/{id}/respond` | `{ "action": "accept" \| "reject" }` | Receiver only |
| POST | `/interests/{id}/withdraw` | none | Sender only, while `sent` |
| POST | `/interests/{id}/help` | none | Ask admin to help arrange a meeting; accepted only |

`from_biodata_id` must be your **approved** biodata of the opposite gender. Business rule failures (daily limit, already sent) are `422` with a readable `message`.

### GET `/interests/{id}/kundli`

Only for an accepted interest (`403` otherwise).

```json
{ "data": {
  "boy":  { "biodata_id": 3,  "name": "...", "rashi": "vrishabha", "nakshatra": "rohini", "pada": 2, "manglik": false },
  "girl": { "biodata_id": 21, "name": "...", "rashi": "kanya", "nakshatra": "hasta", "pada": 1, "manglik": false },
  "result": {
    "complete": true,
    "total": 25.5, "max": 36, "percentage": 70.8,
    "band": { "key": "good", "hi": "...", "en": "Good", "label": "...", "color": "emerald" },
    "kootas": { "varna": { "key": "varna", "name_hi": "...", "name_en": "...", "max": 1, "obtained": 1, "boy_value": "...", "girl_value": "...", "note": "..." } },
    "flags": { "nadi_dosha": false, "bhakoot_dosha": false, "gana_dosha": false, "manglik": { "status": "ok", "boy": false, "girl": false, "note": "..." } }
  }
} }
```

`kootas` is an object with `varna`, `vashya`, `tara`, `yoni`, `graha_maitri`, `gana`, `bhakoot`, `nadi`. If birth details are missing, `result` is only `{ "complete": false, "missing": { "boy": ["rashi"], "girl": [] } }`.

### Looking-for

Records who the member is searching for. It does **not** unlock biodata access.

| Method | Path | Notes |
|---|---|---|
| GET | `/looking-for` | `data` is null when not set |
| PUT | `/looking-for` | Create or update |
| DELETE | `/looking-for` | `204` |

Body: `for_whom` (required, option `looking_for_whom`), `looking_for` (required, `bride`/`groom`), `age_min`, `age_max`, `education_level`, `district`, `note` (max 500).

## 8. Feed

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/posts?tab=for-you\|following` | Pending | Feed, 10 per page |
| GET | `/posts/{id}` | Pending | One post |
| GET | `/posts/{id}/comments` | Pending | Newest first, 20 per page |
| POST | `/posts` | Active | Create |
| DELETE | `/posts/{id}` | Active | Own post |
| PUT or POST | `/posts/{id}/like` | Active | `{ "liked": true, "count": 4 }` |
| DELETE | `/posts/{id}/like` | Active | `{ "liked": false, "count": 3 }` |
| POST | `/posts/{id}/comments` | Active | `{ "body": "..." }` max 1000. `201` |
| DELETE | `/comments/{id}` | Active | Comment author or post owner. `204` |
| POST | `/reports` | Active | Report content |

Post:

```json
{
  "id": 1, "body": "Namaskar", "image_url": null, "visibility": "members",
  "user": { "id": 2, "name": "Asha", "city": "Pune", "avatar_url": null, "is_following": false },
  "likes_count": 4, "comments_count": 1, "liked_by_me": true, "is_mine": false,
  "created_at": "..."
}
```

Comment: `{ "id", "post_id", "body", "user", "can_delete", "created_at" }`.

**Create post:** `body` (max 1500; required without an image), `image` (jpg, png, webp, max 5 MB, multipart), `visibility` (required: `members` or `city`).

**Report:** `{ "target_type": "post|biodata|user|comment", "target_id": 1, "reason": "optional, max 500" }` returns `{ "ok": true, "duplicate": false, "message": "..." }`.

## 9. Members and follow

All **Active**. No phone or email is ever returned here.

| Method | Path | Response |
|---|---|---|
| GET | `/members/suggestions` | Up to 5 members to follow |
| GET | `/members/{id}` | Profile with `followers_count`, `following_count`, `posts_count`, `follows_me`, `is_me` |
| GET | `/members/{id}/posts` | Paginated posts |
| GET | `/members/{id}/followers` | Paginated members, 30 per page |
| GET | `/members/{id}/following` | Paginated members, 30 per page |
| PUT | `/members/{id}/follow` | `{ "following": true, "followers": 12 }` |
| DELETE | `/members/{id}/follow` | `{ "following": false, "followers": 11 }` |

Member: `{ "id", "name", "city", "avatar_url", "is_following" }`. Following yourself is `403`.

## 10. Events and news

### Events — Active

Only events for everyone or for the member's district or city are returned.

| Method | Path | Purpose |
|---|---|---|
| GET | `/events?tab=upcoming\|mine\|past` | List, 10 per page |
| GET | `/events/reminders` | `{ "register": event\|null, "join": event\|null }` for popups |
| GET | `/events/{id}` | Detail |
| POST | `/events/{id}/register` | Register; returns the event plus top-level `registered: true`. `422` if closed |
| DELETE | `/events/{id}/register` | Cancel; returns the event plus top-level `registered: false` |
| POST | `/events/{id}/join` | Marks attendance, returns `{ "join_url": "..." }` (may be null). `422` if not registered |
| GET | `/events/{id}/calendar` | `.ics` file |

Event: `id`, `title`, `description`, `place`, `area`, `image_url`, `starts_at`, `ends_at`, `is_over`, `accepts_registration`, `registrations_count`, `is_registered`, `joined_at`, `reminder_interval_min`, `calendar_path`.

### News — Pending

| Method | Path | Purpose |
|---|---|---|
| GET | `/news?type=news\|poster\|event` | List, 12 per page |
| GET | `/news/{id}` | Detail |

Item: `id`, `type`, `title`, `body`, `image_url`, `event_at`, `created_at`. Pending members never receive `event` items.

## 11. Notifications

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/notifications` | Pending | 30 per page, plus `unread_count` |
| GET | `/notifications/unread-count` | Pending | `{ "unread_count": 3 }` |
| POST | `/notifications/{id}/read` | Pending | Mark one read |
| POST | `/notifications/read-all` | Pending | `204` |
| GET | `/notification-preferences` | Active | `data` is a map of group to boolean |
| PUT | `/notification-preferences` | Active | `{ "preferences": { "like": false } }`; others unchanged |

Groups: `like`, `comment`, `interest`, `new_biodata_area`, `news`, `system`. A page can hold fewer than 30 items because muted groups are filtered out.

```json
{
  "id": "9c1f...uuid", "type": "like", "title": "...", "body": null,
  "target": { "screen": "post", "id": 1, "params": {} },
  "read_at": null, "created_at": "..."
}
```

| `target.screen` | Open |
|---|---|
| `post`, `member`, `biodata`, `event`, `news` | That item, using `id` |
| `events` | Events list |
| `biodata_search` | Search with `params` (`for`, `district`) |
| `interests` | Interests, tab `params.tab` |

`target` can be null. `type`: `like`, `comment`, `follow`, `interest_received`, `interest_accepted`, `interest_rejected`, `account_approved`, `account_rejected`, `biodata_approved`, `biodata_rejected`, `new_biodata_area`, `news`, `event`, `system`. Handle unknown values.

## 12. Android integration

Base URL: `https://<your-host>/api/v1/` (keep the trailing slash). From the emulator, a server on your PC is `http://10.0.2.2:8000/api/v1/`; plain HTTP needs a debug-only network security config.

```kotlin
class AuthInterceptor(private val token: () -> String?, private val language: () -> String) : Interceptor {
    override fun intercept(chain: Interceptor.Chain): Response {
        val request = chain.request().newBuilder()
            .header("Accept", "application/json")
            .header("Accept-Language", language())
        token()?.let { request.header("Authorization", "Bearer $it") }
        return chain.proceed(request.build())
    }
}
```

```kotlin
interface SamajApi {
    @POST("auth/login") suspend fun login(@Body body: LoginRequest): LoginResponse

    @GET("biodatas") suspend fun biodatas(@QueryMap filters: Map<String, String>): Page<BiodataSummary>

    @PUT("posts/{id}/like") suspend fun like(@Path("id") id: Long): LikeState

    @Multipart @POST("biodatas/{id}/photos")
    suspend fun upload(@Path("id") id: Long, @Part photos: List<MultipartBody.Part>): Envelope<BiodataDetail>

    @Streaming @GET("biodatas/{id}/pdf") suspend fun pdf(@Path("id") id: Long): ResponseBody

    // DELETE with a body
    @HTTP(method = "DELETE", path = "me", hasBody = true)
    suspend fun deleteAccount(@Body body: PasswordBody): retrofit2.Response<Unit>
}

data class Envelope<T>(val data: T)
data class Page<T>(val data: List<T>, val links: Links)
data class Links(val next: String?)
```

- Photo parts are named `photos[]`.
- Biodata photo paths start with `/api/v1/...`; prefix them with the host only. Give Coil or Glide the **same OkHttpClient** so the token is sent. Add the token only for your own host.
- `avatar_url` and `image_url` are full URLs and need no token.
- Store the token in encrypted storage (Android Keystore).
- Configure your JSON parser to ignore unknown keys, so new fields do not break old app versions.

## 13. Server setup

```bash
composer install --no-dev
php artisan migrate --force      # includes the Sanctum token table
php artisan storage:link         # needed for avatar_url and image_url
```

- PHP needs GD **with JPEG support** for uploads and photos.
- Run the scheduler (`php artisan schedule:run` every minute) so expired tokens and interests are cleaned up.
- Set `APP_URL` to the public HTTPS address.

## 14. Not in v1

- **Phone push notifications.** The website uses browser Web Push, which a native app cannot receive. Until Firebase Cloud Messaging is added, poll `/notifications/unread-count`.
- **OTP and forgot password.** The website has neither; an admin resets passwords.
- **Admin and superadmin panels.** Staff use the website.
