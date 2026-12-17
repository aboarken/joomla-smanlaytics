# Reddit integration: on hold

**Status: not built.** Reddit's current API documentation could not be read from the development environment:

- `www.reddit.com/dev/api` (the endpoint and permission reference) and the Data API Terms on redditinc.com refused automated access;
- the Reddit Help articles on Data API access returned HTTP 403;
- the only readable official sources are Reddit's **archived** GitHub wiki pages (OAuth2 and API rules, last edited 2015–2016).

Those archived pages describe the OAuth flow (authorize at `www.reddit.com/api/v1/authorize` with `duration=permanent`, token and revoke endpoints with HTTP Basic authentication, API calls to `oauth.reddit.com`, a descriptive User-Agent, and 60 requests per minute). They do **not** state which permission each endpoint needs, which fields the endpoints return, or Reddit's current terms for commercial and analytics use.

Building the integration from that would mean guessing APIs and permissions, which this project does not do. To continue, one of these is needed:

1. the current pages of https://www.reddit.com/dev/api (OAuth section) and the Data API Terms, provided as files or text; or
2. a developer with Reddit API access who runs the checks in a browser.

The Platforms screen lists Reddit as "plugin not installed" until then.
