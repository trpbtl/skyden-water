<?php
/*
 * AI declaration: AI-assisted about 70% · done independently by me (Eyram Awoye) about 30%.
 * AI-assisted: drafted with Claude as part of Google sign-in.
 * Mine: the flow and testing.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** "Continue with Google": send the person to Google's sign-in page. */
require dirname(__DIR__) . '/src/bootstrap.php';

$return = safe_return_path($_GET['return'] ?? null, '/shop.php');
if (Auth::check()) {
    redirect($return);
}
if (!GoogleAuth::isEnabled()) {
    flash('error', 'Sign in with Google is not set up yet. Please use your email and password.');
    redirect('/login.php', ['return' => $return]);
}
header('Location: ' . GoogleAuth::start($return));
exit;
