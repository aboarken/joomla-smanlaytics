<?php

/**
 * TEST FIXTURE ONLY: RFC 7009 revocation endpoint. Revokes the whole grant of the given token.
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

if (($_POST['client_id'] ?? '') !== STUB_CLIENT_ID || !hash_equals(STUB_CLIENT_SECRET, (string) ($_POST['client_secret'] ?? ''))) {
    stub_reject('client authentication failed', 401, 'invalid_client');
}

stub_state(function (array &$s) {
    $token = (string) ($_POST['token'] ?? '');
    $user  = $s['refresh'][$token]['user'] ?? $s['access'][$token]['user'] ?? null;

    if ($user !== null) {
        foreach (['access', 'refresh'] as $type) {
            foreach ($s[$type] as $k => $t) {
                if ($t['user'] === $user) {
                    $s[$type][$k]['revoked'] = true;
                }
            }
        }
    }

    $s['stats']['revocations']++;
});

stub_json(200, []);
