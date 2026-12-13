<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Csrf
 * Every POST form carries a secret token tied to the session. A page on another
 * site cannot read it, so it cannot submit forms on the user's behalf.
 *
 * "Once" tokens are used for checkout: each one can be spent a single time,
 * so a double-click or a browser refresh cannot place the same order twice.
 */

declare(strict_types=1);

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /** Stop the request if the token is missing or wrong. */
    public static function check(): void
    {
        $sent = $_POST['csrf_token'] ?? '';
        if (!is_string($sent) || !hash_equals(self::token(), $sent)) {
            flash('error', 'Your session expired or the form was changed. Please try again.');
            redirect(back_path());
        }
    }

    /** A single-use token for one form (e.g. one checkout). */
    public static function onceToken(string $form): string
    {
        $token = bin2hex(random_bytes(16));
        $_SESSION['once'][$form] = $token;
        return $token;
    }

    /** True the first time a valid single-use token is presented; false afterwards. */
    public static function spendOnce(string $form, mixed $token): bool
    {
        $expected = $_SESSION['once'][$form] ?? null;
        if (!is_string($token) || $expected === null || !hash_equals($expected, $token)) {
            return false;
        }
        unset($_SESSION['once'][$form]);
        return true;
    }
}
