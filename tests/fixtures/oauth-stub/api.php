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

if ($op === 'me') {
    stub_json(200, ['id' => $user, 'name' => STUB_USERS[$user]['name']]);
}

if ($op === 'accounts') {
    // Account B comes with its own account-level token (like a Facebook Page token).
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
