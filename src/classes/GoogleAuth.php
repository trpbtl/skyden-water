<?php
/*
 * AI declaration: AI-assisted about 70% · done independently by me (Eyram Awoye) about 30%.
 * AI-assisted: drafted with Claude from my plan (based on the Google sign-in I built for my Packe project), then debugged together.
 * Mine: the sign-up flow (Google, then only a WhatsApp number), testing with real and forged sign-ins.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * GoogleAuth
 * "Continue with Google" (OAuth 2.0 / OpenID Connect, authorization code flow).
 *
 * 1. start(): send the person to Google with a random `state` (stops forged callbacks) and `nonce`.
 * 2. Google sends them back to /google-callback.php with a one-time `code`.
 * 3. finish(): the server swaps the code for an ID token at Google's token endpoint (using the
 *    client secret), then checks the token is for this app, from Google, not expired, and carries our nonce.
 * The token comes straight from Google over HTTPS, so its signature does not need checking again
 * (OpenID Connect Core 3.1.3.7).
 *
 * Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET (Google Cloud Console -> APIs & Services -> Credentials).
 * The button only shows when both are set.
 */

declare(strict_types=1);

final class GoogleAuth
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    public static function isEnabled(): bool
    {
        return (string) env('GOOGLE_CLIENT_ID', '') !== '' && (string) env('GOOGLE_CLIENT_SECRET', '') !== '';
    }

    /** Must match an "Authorized redirect URI" in Google Cloud Console exactly. */
    public static function redirectUri(): string
    {
        return absolute_url('/google-callback.php');
    }

    /** Remember state + nonce in the session and return Google's sign-in address. */
    public static function start(string $return): string
    {
        $state = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));
        $_SESSION['google_oauth'] = ['state' => $state, 'nonce' => $nonce, 'time' => time(), 'return' => $return];
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => env('GOOGLE_CLIENT_ID'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'prompt' => 'select_account',
        ]);
    }

    /**
     * Check Google's answer. Returns ['ok' => true, 'who' => [sub, email, email_verified, name], 'return' => path]
     * or ['ok' => false, 'error' => message].
     */
    public static function finish(array $query): array
    {
        $saved = $_SESSION['google_oauth'] ?? null;
        unset($_SESSION['google_oauth']);   // each attempt can be used once

        if (isset($query['error'])) {
            return ['ok' => false, 'error' => 'Google sign-in was cancelled.'];
        }
        if (!$saved || time() - $saved['time'] > 600 || !hash_equals($saved['state'], (string) ($query['state'] ?? ''))) {
            return ['ok' => false, 'error' => 'That Google sign-in link has expired. Please try again.'];
        }
        $code = (string) ($query['code'] ?? '');
        if ($code === '' || strlen($code) > 512) {
            return ['ok' => false, 'error' => 'Google did not send a sign-in code. Please try again.'];
        }

        $token = self::postForm(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => env('GOOGLE_CLIENT_ID'),
            'client_secret' => env('GOOGLE_CLIENT_SECRET'),
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
        ]);
        $claims = isset($token['id_token']) ? self::jwtPayload((string) $token['id_token']) : null;
        if (!$claims) {
            error_log('[Skyden] Google token exchange failed: ' . ($token['error'] ?? 'no answer'));
            return ['ok' => false, 'error' => 'We could not confirm your Google sign-in. Please try again.'];
        }

        $aud = (array) ($claims['aud'] ?? []);
        if (!in_array($claims['iss'] ?? '', self::ISSUERS, true)
            || !in_array(env('GOOGLE_CLIENT_ID'), $aud, true)
            || (int) ($claims['exp'] ?? 0) < time()
            || !hash_equals($saved['nonce'], (string) ($claims['nonce'] ?? ''))
            || empty($claims['sub'])) {
            error_log('[Skyden] Google ID token rejected.');
            return ['ok' => false, 'error' => 'We could not confirm your Google sign-in. Please try again.'];
        }

        return ['ok' => true, 'return' => $saved['return'] ?? '/shop.php', 'who' => [
            'sub' => substr((string) $claims['sub'], 0, 64),
            'email' => mb_strtolower(trim((string) ($claims['email'] ?? ''))),
            'email_verified' => ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? '') === 'true',
            'name' => trim((string) ($claims['name'] ?? '')),
        ]];
    }

    /**
     * Who is this Google account on Skyden? The account already linked to it, or an account with
     * the same email when Google says that email is verified (then the two are linked). Null = new person.
     */
    public static function findUser(array $who): ?int
    {
        $id = Database::value('SELECT id FROM users WHERE google_sub = ?', [$who['sub']]);
        if ($id) {
            return (int) $id;
        }
        if ($who['email'] !== '' && $who['email_verified']) {
            $id = Database::value('SELECT id FROM users WHERE email = ? AND google_sub IS NULL', [$who['email']]);
            if ($id) {
                Database::run('UPDATE users SET google_sub = ? WHERE id = ?', [$who['sub'], $id]);
                return (int) $id;
            }
        }
        return null;
    }

    /** The middle part of a JWT, decoded. */
    private static function jwtPayload(string $jwt): ?array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }
        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);
        return is_array($data) ? $data : null;
    }

    /** HTTPS POST of a form, JSON answer (curl when PHP has it, otherwise PHP's own HTTPS streams). */
    private static function postForm(string $url, array $fields): ?array
    {
        $body = http_build_query($fields);
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
                CURLOPT_TIMEOUT => 20,
            ]);
            $res = curl_exec($ch);
            curl_close($ch);
        } else {
            $res = @file_get_contents($url, false, stream_context_create(['http' => [
                'method' => 'POST', 'header' => 'Content-Type: application/x-www-form-urlencoded',
                'content' => $body, 'timeout' => 20, 'ignore_errors' => true,
            ]]));
        }
        $json = is_string($res) ? json_decode($res, true) : null;
        return is_array($json) ? $json : null;
    }
}
