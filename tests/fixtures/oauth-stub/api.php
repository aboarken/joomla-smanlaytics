<?php

/**
 * TEST FIXTURE ONLY: resource API.
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

$token = stub_bearer();

if ($token === null) {
    stub_json(401, ['error' => 'invalid_token', 'error_description' => 'The access token is invalid or has expired.']);
}

$op   = $_GET['op'] ?? '';
$user = $token['user'];

// Record the call and apply an injected failure for this operation, if one is queued.
$failure = stub_state(function (array &$s) use ($op) {
    $s['stats']['api_calls'][] = $op;

    foreach ($s['fail'] ?? [] as $i => $f) {
        if ($f['op'] === $op) {
            if (($f['after'] ?? 0) > 0) {
                $s['fail'][$i]['after']--;

                return null;
            }

            unset($s['fail'][$i]);
            $s['fail'] = array_values($s['fail']);

            return $f;
        }
    }

    return null;
});

if ($failure !== null) {
    if ($failure['retry_after'] !== null) {
        header('Retry-After: ' . $failure['retry_after']);
    }

    $error = match ($failure['status']) {
        401     => ['error' => 'invalid_token', 'error_description' => 'The access token was revoked.'],
        403     => ['error' => ['code' => 403, 'message' => 'Missing permission for this metric']],
        429     => ['error' => 'rate_limited', 'error_description' => 'Too many requests'],
        default => ['error' => 'server_error', 'error_description' => 'Temporary failure'],
    };

    stub_json($failure['status'], $error);
}

/*
 * Analytics. All values are FIXTURE values computed from the date, so tests can predict them:
 * impressions = 1000 + day of month, engagements = day of month (left out on the 15th to check
 * that a missing value is not stored as 0).
 */
if ($op === 'snapshot') {
    stub_json(200, ['followers' => 4321]);
}

if ($op === 'daily') {
    $start = new DateTimeImmutable((string) ($_GET['since'] ?? 'now'), new DateTimeZone('UTC'));
    $end   = new DateTimeImmutable((string) ($_GET['until'] ?? 'now'), new DateTimeZone('UTC'));
    $days  = [];

    for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
        $day  = (int) $d->format('j');
        $row  = ['date' => $d->format('Y-m-d'), 'impressions' => 1000 + $day];

        if ($day !== 15) {
            $row['engagements'] = $day;
        }

        $days[] = $row;
    }

    stub_json(200, ['days' => $days]);
}

if ($op === 'posts') {
    // Two pages: p1, p2 (page 1) and p3 (page 2), newest first.
    $page  = (int) ($_GET['page'] ?? 1);

    if (stub_state(static fn (array &$s): bool => !empty($s['many_posts']))) {
        $post = ['id' => 'q' . $page, 'title' => 'Fixture post q' . $page, 'published' => gmdate('Y-m-d\TH:i:s\Z', time() - $page * 86400)];
        stub_json(200, ['posts' => $page <= 8 ? [$post] : [], 'next' => $page < 8 ? $page + 1 : null]);
    }
    $posts = $page === 1
        ? [['id' => 'p1', 'title' => 'Fixture post <b>one</b>', 'days_ago' => 1], ['id' => 'p2', 'title' => 'Fixture post two', 'days_ago' => 3]]
        : [['id' => 'p3', 'title' => 'Fixture post three', 'days_ago' => 10]];

    foreach ($posts as &$post) {
        $post['published'] = gmdate('Y-m-d\TH:i:s\Z', time() - $post['days_ago'] * 86400);
        unset($post['days_ago']);
    }

    stub_json(200, ['posts' => $posts, 'next' => $page === 1 ? 2 : null]);
}

if ($op === 'postmetrics') {
    $values = ['p1' => 150, 'p2' => 90, 'p3' => 40];
    $out    = [];

    foreach (explode(',', (string) ($_GET['ids'] ?? '')) as $id) {
        if (isset($values[$id])) {
            $out[] = ['id' => $id, 'views' => $values[$id], 'likes' => intdiv($values[$id], 10)];
        }
    }

    stub_json(200, ['metrics' => $out]);
}

if ($op === 'audience') {
    stub_json(200, ['countries' => [['code' => 'DE', 'share' => 60], ['code' => 'FR', 'share' => 40]]]);
}

if ($op === 'me') {
    stub_json(200, ['id' => $user, 'name' => STUB_USERS[$user]['name']]);
}

if ($op === 'accounts') {
    // Account B comes with its own account-level token (like a Facebook Page token).
    if (stub_state(static fn (array &$s): bool => !empty($s['no_accounts']))) {
        stub_json(200, ['accounts' => []]);
    }

    $accounts = stub_accounts($user);
    $pt       = 'stub-pt-' . bin2hex(random_bytes(10));

    stub_state(function (array &$s) use ($pt, $user) {
        $s['access'][$pt] = ['user' => $user, 'expires' => time() + 86400 * 365, 'revoked' => false, 'account' => $user . '-acct-B'];
    });

    $accounts[1]['account_token'] = $pt;

    stub_json(200, ['accounts' => $accounts]);
}

if ($op === 'account') {
    $id = (string) ($_GET['id'] ?? '');

    foreach (stub_accounts($user) as $account) {
        if ($account['id'] === $id && ($token['account'] === null || $token['account'] === $id)) {
            stub_json(200, ['id' => $id, 'name' => $account['name']]);
        }
    }

    stub_json(403, ['error' => ['code' => 403, 'message' => 'No access to this account']]);
}

stub_json(404, ['error' => 'not_found']);
