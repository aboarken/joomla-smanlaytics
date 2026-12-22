<?php

/**
 * Live API probe: sends every request of each integration to the REAL platform API, with
 * deliberately invalid credentials, and reports what the platform answered and how the integration
 * classified it.
 *
 * It proves, without any account or credential:
 * - that every endpoint the integration calls exists (a wrong path answers 404, a right one rejects
 *   the fake credential);
 * - that the platform accepts the shape of our sign-in requests (it rejects the fake app or code
 *   with its own documented error, not with a format error);
 * - that the integration reads the platform's real error answers correctly (an invalid token must
 *   become an authorization error, which marks the account "Reauthorisation required").
 *
 * It cannot prove that real data is read correctly; that needs a real account (docs/validation/).
 *
 * Usage:  JOOMLA_ROOT=/path/to/joomla6 php tests/live/api-probe.php [provider ...] [--ca=/path/ca.pem]
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use Joomla\Http\Http;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AbstractOAuth2Provider;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SettingsFormInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClient;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;

$ca = null;
$only = [];

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--ca=')) {
        $ca = substr($arg, 5);
    } else {
        $only[] = $arg;
    }
}

$providers = [
    'youtube'   => [Smanlaytics\Plugin\Smanlaytics\Youtube\Provider\YoutubeProvider::class, 'channel', 'UCabcdefghijklmnopqrstuv'],
    'facebook'  => [Smanlaytics\Plugin\Smanlaytics\Facebook\Provider\FacebookProvider::class, 'page', '100000000000001'],
    'instagram' => [Smanlaytics\Plugin\Smanlaytics\Instagram\Provider\InstagramProvider::class, 'business', '17841400000000001'],
    'threads'   => [Smanlaytics\Plugin\Smanlaytics\Threads\Provider\ThreadsProvider::class, 'profile', '1000000000000001'],
    'linkedin'  => [Smanlaytics\Plugin\Smanlaytics\Linkedin\Provider\LinkedinProvider::class, 'organization', '1000001'],
    'pinterest' => [Smanlaytics\Plugin\Smanlaytics\Pinterest\Provider\PinterestProvider::class, 'business', '1000000000000001'],
    'tiktok'    => [Smanlaytics\Plugin\Smanlaytics\Tiktok\Provider\TiktokProvider::class, 'account', '-000fake-open-id'],
    'x'         => [Smanlaytics\Plugin\Smanlaytics\X\Provider\XProvider::class, 'account', '1000000000000000001'],
    'snapchat'  => [Smanlaytics\Plugin\Smanlaytics\Snapchat\Provider\SnapchatProvider::class, 'ad_account', '00000000-0000-4000-8000-000000000001'],
    'metaads'     => [Smanlaytics\Plugin\Smanlaytics\Metaads\Provider\MetaadsProvider::class, 'ad_account', 'act_1000000000000001:facebook'],
    'linkedinads' => [Smanlaytics\Plugin\Smanlaytics\Linkedinads\Provider\LinkedinadsProvider::class, 'ad_account', '500000001'],
    'tiktokads'   => [Smanlaytics\Plugin\Smanlaytics\Tiktokads\Provider\TiktokadsProvider::class, 'ad_account', '7000000000000000001'],
    'pinterestads' => [Smanlaytics\Plugin\Smanlaytics\Pinterestads\Provider\PinterestadsProvider::class, 'ad_account', '549755885175'],
    'xads'        => [Smanlaytics\Plugin\Smanlaytics\Xads\Provider\XadsProvider::class, 'ad_account', '18ce54d4x5t'],
    'googleads'   => [Smanlaytics\Plugin\Smanlaytics\Googleads\Provider\GoogleadsProvider::class, 'ad_account', '1234567890'],
];

$curl = [CURLOPT_FOLLOWLOCATION => false];

if ($ca !== null) {
    $curl[CURLOPT_CAINFO] = $ca;
}

$http      = static fn (): Http => new Http(['transport.curl' => $curl, 'userAgent' => 'Smanlaytics-ApiProbe/1.0']);
$sanitizer = new LogSanitizer();
$app       = new AppCredentials('probe-invalid-client-id', 'probe-invalid-client-secret', 'https://example.invalid/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
$token     = new TokenSet('probe-invalid-access-token', 'probe-invalid-refresh-token', time() + 3600);
$range     = new DateRange(new DateTimeImmutable('-8 days'), new DateTimeImmutable('-2 days'));

/**
 * Runs one call and describes the outcome.
 *
 * @return  array{result: string, category: string, http: string, code: string, message: string}
 */
$run = static function (callable $call) use ($sanitizer): array {
    try {
        $value = $call();
        $what  = is_object($value) ? (new ReflectionClass($value))->getShortName() : gettype($value);

        if (is_array($value)) {
            $what = 'array(' . count($value) . ')';
        }

        return ['result' => 'returned ' . $what, 'category' => '', 'http' => '', 'code' => '', 'message' => ''];
    } catch (ApiException $e) {
        return [
            'result'   => 'ApiException',
            'category' => $e->category,
            'http'     => (string) $e->httpStatus,
            'code'     => $e->providerErrorCode,
            'message'  => $sanitizer->sanitizeText($e->getMessage(), 160),
        ];
    } catch (Throwable $e) {
        return ['result' => get_class($e), 'category' => '', 'http' => '', 'code' => '', 'message' => $sanitizer->sanitizeText($e->getMessage(), 160)];
    }
};

/**
 * GETs the consent page with the fake client ID, without following redirects.
 */
$authorize = static function (string $url) use ($http): array {
    try {
        $response = $http()->get($url, ['User-Agent' => 'Mozilla/5.0 (Smanlaytics ApiProbe)'], 20);
        $location = $response->getHeaderLine('Location');
        $body     = (string) $response->getBody();
        preg_match('#<title[^>]*>(.*?)</title>#is', $body, $m);
        $hint = $location !== '' ? 'redirect → ' . (parse_url($location, PHP_URL_HOST) ?? '') . (parse_url($location, PHP_URL_PATH) ?? '') : trim(html_entity_decode(strip_tags($m[1] ?? '')));

        if (preg_match('/(invalid_client|invalid client|client_id|redirect_uri|unauthorized_client|app id|application)/i', urldecode($location . ' ' . $body), $mm)) {
            $hint .= ' · mentions "' . strtolower($mm[1]) . '"';
        }

        return ['result' => 'HTTP ' . $response->getStatusCode(), 'category' => '', 'http' => (string) $response->getStatusCode(), 'code' => '', 'message' => mb_substr($hint, 0, 160)];
    } catch (Throwable $e) {
        return ['result' => get_class($e), 'category' => '', 'http' => '', 'code' => '', 'message' => mb_substr($e->getMessage(), 0, 160)];
    }
};

$report = [];

foreach ($providers as $key => [$class, $type, $externalId]) {
    if ($only && !in_array($key, $only, true)) {
        continue;
    }

    /** @var AbstractOAuth2Provider&AnalyticsProviderInterface $provider */
    $provider = new $class();
    $provider->setApiClient(new ApiClient($http(), $provider->getAllowedHosts(), $sanitizer, 25));
    $caps    = $provider->getCapabilities();
    $context = new AccountContext(1, $externalId, $type, $token, [], 'UTC');

    // The advertiser authorization URL exists only inside a real TikTok app.
    $ownUrl = $provider instanceof SettingsFormInterface;
    $calls  = [
        'consent page (authorize URL)' => fn () => $ownUrl ? null : $authorize($provider->getAuthorizationUrl($app, str_repeat('a', 64), 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM')),
        'token exchange (fake code)'    => fn () => $run(fn () => $provider->exchangeCode($app, 'probe-invalid-code', 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk')),
        'token refresh (fake token)'    => fn () => $caps->supportsRefresh ? $run(fn () => $provider->refreshToken($app, $token)) : null,
        'revoke (fake token)'           => fn () => $caps->supportsRevoke ? $run(fn () => $provider->revokeToken($app, $token)) : null,
        'identity'                      => fn () => $run(fn () => $provider->getIdentity($app, $token)),
        'account discovery'             => fn () => $run(fn () => $provider->discoverAccounts($app, $token)),
        'connection check'              => fn () => $run(fn () => $provider->validateConnection($app, $context)),
        'current values'                => fn () => $run(fn () => $provider->fetchAccountSnapshot($app, $context)),
        'daily metrics'                 => fn () => $run(fn () => $provider->fetchAccountMetrics($app, $context, $range)),
        'posts'                         => fn () => $run(fn () => $provider->fetchPosts($app, $context, null)),
        'post metrics'                  => fn () => $run(fn () => $provider->fetchPostMetrics($app, $context, [$key === 'linkedin' ? 'urn:li:share:7000000000000000001' : '1000000000000000001'])),
        'audience'                      => fn () => $run(fn () => $provider->fetchAudience($app, $context, $range)),
    ];

    foreach ($calls as $label => $call) {
        $outcome = $call();

        if ($outcome === null) {
            $outcome = ['result' => 'not applicable', 'category' => '', 'http' => '', 'code' => '', 'message' => ''];
        }

        $report[] = [$key, $label] + $outcome;
        fwrite(STDERR, '.');
        usleep(300000);
    }
}

fwrite(STDERR, "\n");

echo "| Platform | Call | Result | Category | HTTP | Platform code | Message |\n|---|---|---|---|---|---|---|\n";

foreach ($report as $r) {
    $cells = [$r[0], $r[1], $r['result'], $r['category'], $r['http'], $r['code'], str_replace('|', '/', $r['message'])];
    echo '| ' . implode(' | ', $cells) . " |\n";
}
