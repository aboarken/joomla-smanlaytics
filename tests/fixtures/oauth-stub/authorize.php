<?php

/**
 * TEST FIXTURE ONLY: consent screen.
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

$q = $_GET;

if (($q['client_id'] ?? '') !== STUB_CLIENT_ID || ($q['response_type'] ?? '') !== 'code') {
    http_response_code(400);
    echo 'Invalid client_id or response_type';
    exit;
}

$redirect = (string) ($q['redirect_uri'] ?? '');

if (!preg_match('#^https?://[^/]+/administrator/index\.php\?option=com_smanlaytics&task=oauth\.callback$#', $redirect)) {
    http_response_code(400);
    echo 'Unregistered redirect_uri';
    exit;
}

if (($q['code_challenge_method'] ?? '') !== 'S256' || \strlen((string) ($q['code_challenge'] ?? '')) < 43) {
    http_response_code(400);
    echo 'PKCE S256 required';
    exit;
}

$sep = str_contains($redirect, '?') ? '&' : '?';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $decision = $_POST['decision'] ?? 'deny';

    if ($decision === 'deny') {
        header('Location: ' . $redirect . $sep . http_build_query(['error' => 'access_denied', 'state' => $q['state'] ?? '']));
        exit;
    }

    $user = isset(STUB_USERS[$decision]) ? $decision : 'stubuser1';
    $code = 'stub-code-' . bin2hex(random_bytes(10));

    stub_state(function (array &$s) use ($code, $q, $user, $redirect) {
        $s['codes'][$code] = [
            'user'         => $user,
            'challenge'    => $q['code_challenge'],
            'redirect_uri' => $redirect,
            'used'         => false,
            'created'      => time(),
        ];
        $s['stats']['codes_issued']++;
        $s['stats']['redirect_uris'][] = $redirect;
    });

    header('Location: ' . $redirect . $sep . http_build_query(['code' => $code, 'state' => $q['state'] ?? '']));
    exit;
}

$h = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Stub Platform - Authorize</title></head>
<body>
<h1 id="stub-consent">Stub Platform: authorize access</h1>
<p>Scopes requested: <code id="stub-scopes"><?php echo $h((string) ($q['scope'] ?? '')); ?></code></p>
<form method="post">
    <button type="submit" name="decision" value="stubuser1" id="approve-user1">Approve as Stub User One</button>
    <button type="submit" name="decision" value="stubuser2" id="approve-user2">Approve as Stub User Two</button>
    <button type="submit" name="decision" value="deny" id="deny">Deny</button>
</form>
</body>
</html>
