# LinkedIn Pages integration (`plg_smanlaytics_linkedin`)

**Status: Experimental.** It is implemented against Microsoft's LinkedIn documentation (Community Management API, **API version 202611**) and tested with constructed responses in the documented formats. It has **not yet been validated against the live API**.

Facts were checked on learn.microsoft.com on 2026-12-17. Sources are listed [at the end](#sources).

## Requirements

- A LinkedIn app with the **Community Management API** product and **Sign In with LinkedIn using OpenID Connect**. Approval starts at the *Development* tier (limited call volume); the *Standard* tier needs an upgrade with a screencast per use case.
- Permissions:
  - `openid`, `profile` for the member's ID (`/v2/userinfo`, `sub`).
  - `rw_organization_admin`, which the statistics pages name for follower, share and page statistics. LinkedIn's access-control page also mentions `r_organization_admin`, so the pages disagree. This integration makes **read requests only**.
  - `r_organization_social` for the organization's posts.
- **The administrator role** (`ADMINISTRATOR`, `APPROVED`) on each LinkedIn Page.

## Tokens

- **Access tokens** last **60 days**. **Refresh tokens** (365 days, *not* extended by refreshing) are issued only to approved Marketing Developer Platform partners. Without one, the Page must be **reauthorised every 60 days**.
- **No revocation.** No revocation endpoint is documented; members revoke access in their LinkedIn privacy settings.
- **No PKCE.** It is not documented for this flow.

## API version

Requests send `Linkedin-Version: 202611` and `X-Restli-Protocol-Version: 2.0.0`. LinkedIn supports each version for at least a year; version 202601 is sunset on 15 January 2027. If a version is no longer active (HTTP 426), the error message says so and the integration must be updated.

## Metrics

| LinkedIn data | Stored as | Kind | Notes |
|---|---|---|---|
| `impressionCount` | `core.impressions` | counter | Share statistics are **organic only** |
| `uniqueImpressionsCount` | `linkedin.unique_impressions` | unique | |
| `clickCount` | `core.clicks` | counter | |
| `likeCount` | `core.reactions` | counter | |
| `commentCount` | `core.comments` | counter | |
| `shareCount` | `core.shares` | counter | |
| `engagement` | `linkedin.engagement_rate` | ratio | LinkedIn's rate |
| (derived) | `core.engagements` | counter | This integration's definition: clicks + likes + comments + shares |
| `followerGains.organicFollowerGain` | `core.follower_change` | counter | |
| `followerGains.paidFollowerGain` | `linkedin.paid_follower_gain` | counter | **Paid**; excluded from organic totals |
| `networkSizes.firstDegreeSize` | `core.followers` | gauge | Current follower count |

- **Posts:** `GET /rest/posts?q=author`, 100 per page. Lifetime statistics per post come from share statistics with `shares=List(…)` or `ugcPosts=List(…)`.
- **Audience:** lifetime follower facets by country, job function, seniority, industry and company size, using `organicFollowerCount` and the top 100 per facet. Values are LinkedIn URNs, for example `urn:li:geo:…`.

## Limits

- **One year of storage.** LinkedIn allows its statistics to be kept for at most one year. The *Delete old data* task deletes older LinkedIn figures.
- **Share statistics:** a rolling **12-month** window.
- **Follower gains:** from 12 months back until **2 days before** the request date (UTC).
- **Days:** in **UTC**, as epoch-millisecond buckets with start included and end excluded.
- **Page views** (`organizationPageStatistics`) are documented, but the nesting of the daily response could not be confirmed, so they are not collected yet.
- **Rate limits:** daily, per app and per member, resetting at midnight UTC. Numbers are shown in the Developer Portal; Development-tier apps have low limits.

## Validation checklist

Step-by-step instructions, including the developer app setup and what to compare: [docs/validation/linkedin-live.md](../validation/linkedin-live.md).

1. Connect: only Pages you administer are offered, with correct names.
2. Test Connection succeeds.
3. Compare impressions, clicks, reactions, comments, shares and follower gains for one UTC day with the LinkedIn Page analytics.
4. The follower count matches the Page.
5. Posts and their statistics match.
6. Check whether `r_organization_admin` alone is enough (it is narrower than `rw_organization_admin`).
7. Check whether your app receives refresh tokens.

## Sources

- Authorization code flow: https://learn.microsoft.com/en-us/linkedin/shared/authentication/authorization-code-flow
- Programmatic refresh tokens: https://learn.microsoft.com/en-us/linkedin/shared/authentication/programmatic-refresh-tokens
- Community Management overview: https://learn.microsoft.com/en-us/linkedin/marketing/community-management/community-management-overview
- Versioning: https://learn.microsoft.com/en-us/linkedin/marketing/versioning
- Organization access control by role: https://learn.microsoft.com/en-us/linkedin/marketing/community-management/organizations/organization-access-control-by-role
- Organization lookup: https://learn.microsoft.com/en-us/linkedin/marketing/community-management/organizations/organization-lookup-api
- Follower statistics: https://learn.microsoft.com/en-us/linkedin/marketing/community-management/organizations/follower-statistics
- Share statistics: https://learn.microsoft.com/en-us/linkedin/marketing/community-management/organizations/share-statistics
- Page statistics: https://learn.microsoft.com/en-us/linkedin/marketing/community-management/organizations/page-statistics
- Posts API: https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api
- Sign In with LinkedIn (OpenID Connect): https://learn.microsoft.com/en-us/linkedin/consumer/integrations/self-serve/sign-in-with-linkedin-v2
- Rate limits: https://learn.microsoft.com/en-us/linkedin/shared/api-guide/concepts/rate-limits
- Error handling: https://learn.microsoft.com/en-us/linkedin/shared/api-guide/concepts/error-handling
