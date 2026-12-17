<?php

/**
 * TEST FIXTURE ONLY: a minimal OAuth 2.0 authorization server for the automated tests.
 * It implements just enough of RFC 6749 / 7636 / 7009 to exercise the component's flows.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

const STUB_CLIENT_ID     = 'stub-client-id';
const STUB_CLIENT_SECRET = 'stub-client-secret-DO-NOT-LEAK';
const STUB_STATE_FILE    = '/tmp/oauthstub/state.json';

const STUB_USERS = [
    'stubuser1' => ['name' => 'Stub User One'],
    'stubuser2' => ['name' => 'Stub User Two'],
];

function stub_accounts(string $user): array
{
    return [
        ['id' => $user . '-acct-A', 'type' => 'page', 'name' => 'Stub Page A (' . $user . ')', 'handle' => '@page-a'],
        ['id' => $user . '-acct-B', 'type' => 'channel', 'name' => 'Stub Channel <b>B</b>', 'handle' => '@channel-b'],
    ];
}

/**
 * Runs $fn with the state locked; $fn receives the state by reference.
 */
function stub_state(callable $fn): mixed
{
    @mkdir(\dirname(STUB_STATE_FILE), 0777, true);
    $fh = fopen(STUB_STATE_FILE, 'c+');
    flock($fh, LOCK_EX);
    $raw   = stream_get_contents($fh);
    $state = $raw ? json_decode($raw, true) : null;
    $state = \is_array($state) ? $state : stub_empty_state();

    $result = $fn($state);

    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($state, JSON_PRETTY_PRINT));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);

    return $result;
}

function stub_empty_state(): array
{
    return [
        'codes'   => [],
        'access'  => [],
        'refresh' => [],
        'stats'   => ['codes_issued' => 0, 'codes_redeemed' => 0, 'refresh_grants' => 0, 'revocations' => 0, 'rejected' => [], 'redirect_uris' => [], 'api_calls' => []],
        // Injected failures: list of ['op' => …, 'status' => …, 'body' => […], 'retry_after' => …], consumed in order.
        'fail'    => [],
    ];
}

function stub_json(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

function stub_reject(string $reason, int $status = 400, string $error = 'invalid_request'): never
{
    stub_state(function (array &$s) use ($reason) {
        $s['stats']['rejected'][] = $reason;
    });

    stub_json($status, ['error' => $error, 'error_description' => $reason]);
}

function stub_b64url(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function stub_issue_tokens(array &$state, string $user): array
{
    $access  = 'stub-at-' . bin2hex(random_bytes(12));
    $refresh = 'stub-rt-' . bin2hex(random_bytes(12));

    $state['access'][$access]   = ['user' => $user, 'expires' => time() + 3600, 'revoked' => false, 'account' => null];
    $state['refresh'][$refresh] = ['user' => $user, 'revoked' => false];

    return ['access_token' => $access, 'refresh_token' => $refresh, 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'stats.read profile.read'];
}

function stub_bearer(): ?array
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

    if (!preg_match('/^Bearer\s+(\S+)$/', $header, $m)) {
        return null;
    }

    return stub_state(function (array &$s) use ($m) {
        $t = $s['access'][$m[1]] ?? null;

        if ($t === null || $t['revoked'] || $t['expires'] < time()) {
            return null;
        }

        return $t + ['token' => $m[1]];
    });
}
