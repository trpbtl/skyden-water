<?php
/*
 * AI declaration: AI-assisted about 70% · done independently by me (Eyram Awoye) about 30%.
 * AI-assisted: drafted with Claude as part of Google sign-in; debugged the redirect address with Claude.
 * Mine: the flow and testing.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Google sends the person back here after they sign in. This exact address must be listed under
 * "Authorized redirect URIs" in Google Cloud Console (https://<your-site>/google-callback.php).
 */
require dirname(__DIR__) . '/src/bootstrap.php';

if (!GoogleAuth::isEnabled()) {
    redirect('/login.php');
}
$google = GoogleAuth::finish($_GET);
if (!$google['ok']) {
    flash('error', $google['error']);
    redirect('/login.php');
}
$return = safe_return_path($google['return'], '/shop.php');

$userId = GoogleAuth::findUser($google['who']);
if ($userId !== null) {
    // A known Google account, or a Skyden account with the same verified email (now linked).
    Auth::loginAs($userId);
    $user = Auth::user();
    flash('success', 'Welcome back, ' . explode(' ', $user['full_name'])[0] . '!');
    redirect(($home = Auth::adminHome()) && $return === '/shop.php' ? $home : $return);
}

// New to Skyden: Google gave us the name and email; we still need a WhatsApp number.
$_SESSION['google_pending'] = $google['who'] + ['time' => time(), 'return' => $return];
redirect('/complete-signup.php');
