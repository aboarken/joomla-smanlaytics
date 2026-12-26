<?php

/**
 * TEST FIXTURE ONLY: lets the test script inspect and manipulate the stub's state.
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

$op = $_GET['op'] ?? 'stats';

$result = stub_state(function (array &$s) use ($op) {
    switch ($op) {
        case 'reset':
            $s = stub_empty_state();
            break;

        case 'expire_access':
            foreach ($s['access'] as $k => $t) {
                if ($t['account'] === null) {
                    $s['access'][$k]['expires'] = time() - 10;
                }
            }
            break;

        case 'fail':
            // e.g. control.php?op=fail&api=daily&status=429&retry_after=120; after=1 lets one call through first
            $s['fail'][] = [
                'op'          => (string) ($_GET['api'] ?? ''),
                'status'      => (int) ($_GET['status'] ?? 500),
                'retry_after' => isset($_GET['retry_after']) ? (int) $_GET['retry_after'] : null,
                'after'       => (int) ($_GET['after'] ?? 0),
            ];
            break;

        case 'no_accounts':
            // The next sign-ins offer no account (like a user who manages no page); op=reset ends it.
            $s['no_accounts'] = true;
            break;

        case 'reset_posts':
            unset($s['many_posts']);
            break;

        case 'many_posts':
            // Posts then come as eight pages of one post each (q1 newest), to test reading in several runs.
            $s['many_posts'] = true;
            break;

        case 'revoke_all':
            foreach (['access', 'refresh'] as $type) {
                foreach ($s[$type] as $k => $t) {
                    $s[$type][$k]['revoked'] = true;
                }
            }
            break;
    }

    return $s['stats'] + [
        'active_access'  => \count(array_filter($s['access'], static fn ($t) => !$t['revoked'] && $t['expires'] > time())),
        'active_refresh' => \count(array_filter($s['refresh'], static fn ($t) => !$t['revoked'])),
        'all_tokens'     => array_merge(array_keys($s['access']), array_keys($s['refresh'])),
    ];
});

stub_json(200, $result);
