<?php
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
