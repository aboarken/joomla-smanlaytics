# Pinterest integration (`plg_smanlaytics_pinterest`)

**Status: Experimental.** It is implemented against Pinterest's official OpenAPI description (**API v5.32.0**, github.com/pinterest/api-description) and the developers.pinterest.com guides. It is tested with constructed responses in the documented formats and has **not yet been validated against the live API**.

The developer site renders its pages with JavaScript, so the facts below were taken from the official OpenAPI file and from the guides rendered in a headless browser, on 2026-12-17.

## Requirements

- A Pinterest app with **Trial** access (1,000 requests per day) or **Standard** access. Analytics endpoints are not available in Pinterest's sandbox.
- Permissions: `user_accounts:read`, `boards:read`, `pins:read`. All are read-only.

## Tokens

- **Token request.** `POST https://api.pinterest.com/v5/oauth/token` with **HTTP Basic** client authentication.
- **Refresh.** Access tokens last **30 days**. The **continuous refresh token** lasts 60 days, can be refreshed indefinitely, and is replaced on every refresh. Apps created before 25 September 2025 must ask for it with `continuous_refresh=true`, which this integration always sends. The legacy 365-day refresh token is no longer supported.
- **Refresh timing.** Tokens are refreshed 3 days before they expire.
- **Revocation.** Disconnecting revokes both the refresh and the access token (`POST /v5/oauth/token/revoke`). Pinterest requires **two-factor authentication on the account that owns the app** for this. If revocation fails, the local tokens are deleted anyway and the failure is logged.
- **No PKCE.** It is not described in Pinterest's authorization guide.

## Metrics

Daily account analytics (`GET /v5/user_account/analytics`, `content_type=ORGANIC`):

| Pinterest metric | Stored as | Kind |
|---|---|---|
| `IMPRESSION` | `core.impressions` | counter |
| `ENGAGEMENT` | `core.engagements` | counter (**Pinterest's definition**) |
| `PIN_CLICK` | `pinterest.pin_clicks` | counter |
| `OUTBOUND_CLICK` | `core.clicks` | counter |
| `SAVE` | `core.saves` | counter |
| `ENGAGEMENT_RATE` | `pinterest.engagement_rate` | ratio |

- **Final days only.** Only days with `data_status` **READY** are stored. Days still marked `PROCESSING` or `ESTIMATE` are fetched again on the next synchronisation.
- **Account values.** `follower_count` is stored as `core.followers`, alongside `following_count`, `monthly_views` and `pin_count` (all gauges).
- **Pins.** `GET /v5/pins` returns 250 per page. Lifetime metrics per Pin come from `pin_metrics=true`: impressions, Pin clicks, clickthroughs, saves, reactions and comments. Pinterest notes that for Pins created before 20 March 2023 lifetime metrics exist only for Video and Idea Pins.

## Limits

- **Date range.** Dates are in **UTC**. Start dates can be at most **90 days back**, and one request covers at most 90 days.
- **Audience insights.** In API v5 they are offered for ad accounts only, so no organic audience data is collected.
- **Rate limits.** Trial: 1,000 requests per day. Standard: per category; analytics endpoints are in `org_analytics`.

## Validation checklist

Step-by-step instructions, including the developer app setup and what to compare: [docs/validation/pinterest-live.md](../validation/pinterest-live.md).

1. Connect a business account, then run Test Connection.
2. Compare impressions, engagements, Pin clicks, outbound clicks and saves for one UTC day with Pinterest Analytics.
3. Check that the follower count and the Pin list (paging past 250) are correct, and that lifetime Pin metrics match.
4. Refresh: set `expires_at` within 3 days and run Test Connection. Confirm that both tokens are replaced.
5. Revocation: disconnect, then use Pinterest's Token Debugger to confirm the token is logged out.

## Sources

- OpenAPI description v5.32.0: https://github.com/pinterest/api-description (v5/openapi.json)
- Authentication and authorization: https://developers.pinterest.com/docs/getting-started/set-up-authentication-and-authorization/
- Rate limits: https://developers.pinterest.com/docs/reference/rate-limits/
