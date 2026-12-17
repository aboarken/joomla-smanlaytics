<?php

/**
 * TEST FIXTURE ONLY: token endpoint.
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    stub_reject('method');
}

if (($_POST['client_id'] ?? '') !== STUB_CLIENT_ID || !hash_equals(STUB_CLIENT_SECRET, (string) ($_POST['client_secret'] ?? ''))) {
    stub_reject('client authentication failed', 401, 'invalid_client');
}

$grant = $_POST['grant_type'] ?? '';

if ($grant === 'authorization_code') {
    $result = stub_state(function (array &$s) {
        $code = (string) ($_POST['code'] ?? '');
        $c    = $s['codes'][$code] ?? null;

        if ($c === null || $c['used'] || $c['created'] < time() - 300) {
            return 'unknown, used or expired code';
        }

        $s['codes'][$code]['used'] = true;

        if (($_POST['redirect_uri'] ?? '') !== $c['redirect_uri']) {
            return 'redirect_uri mismatch';
        }

        if (!hash_equals($c['challenge'], stub_b64url(hash('sha256', (string) ($_POST['code_verifier'] ?? ''), true)))) {
            return 'PKCE verification failed';
        }

        $s['stats']['codes_redeemed']++;

        return stub_issue_tokens($s, $c['user']);
    });

    \is_array($result) ? stub_json(200, $result) : stub_reject($result, 400, 'invalid_grant');
}

if ($grant === 'refresh_token') {
    $result = stub_state(function (array &$s) {
        $rt = (string) ($_POST['refresh_token'] ?? '');
        $r  = $s['refresh'][$rt] ?? null;

        if ($r === null || $r['revoked']) {
            return 'refresh token revoked or unknown';
        }

        // Rotate: the old refresh token stops working.
        $s['refresh'][$rt]['revoked'] = true;
        $s['stats']['refresh_grants']++;

        return stub_issue_tokens($s, $r['user']);
    });

    \is_array($result) ? stub_json(200, $result) : stub_reject($result, 400, 'invalid_grant');
}

stub_reject('unsupported grant_type', 400, 'unsupported_grant_type');
