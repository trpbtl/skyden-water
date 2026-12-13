<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Log in. The only way into an account (registration sends people here).
 * Repeated wrong passwords are slowed down (see Auth::isThrottled).
 * After login the guest cart is merged and the user returns to where they were.
 */
require dirname(__DIR__) . '/src/bootstrap.php';

$return = safe_return_path($_GET['return'] ?? $_POST['return'] ?? null, '/shop.php');
if (Auth::check()) {
    redirect(Auth::adminHome() ?? $return);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $email = mb_strtolower(Validator::cleanLine($_POST['email'] ?? ''));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    $errors = [];
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter the email address you registered with.';
    }
    if ($password === '') {
        $errors['password'] = 'Enter your password.';
    }

    if (!$errors && Auth::isThrottled($email)) {
        flash('error', 'Too many wrong attempts. Please wait 15 minutes and try again.');
        keep_form_state([], $_POST);
        redirect('/login.php', ['return' => $return]);
    }
    if (!$errors && !Auth::attempt($email, $password)) {
        // Same message whether the email or the password was wrong, so attackers can't learn which emails exist.
        $errors['password'] = 'The email or password is not correct.';
    }

    if ($errors) {
        keep_form_state($errors, $_POST);
        flash('error', count($errors) === 1 ? reset($errors) : 'Please fill in both fields.');
        redirect('/login.php', ['return' => $return]);
    }

    $user = Auth::user();
    flash('success', 'Welcome back, ' . explode(' ', $user['full_name'])[0] . '!');
    redirect(($home = Auth::adminHome()) && $return === '/shop.php' ? $home : $return);
}

$prefill = $_SESSION['last_registered_email'] ?? '';
unset($_SESSION['last_registered_email']);

// Demo mode (on unless DEMO_MODE=0): show the test logins so the store can be shown and marked
// without looking up passwords. Turn it off on the real store.
$demoLogins = env('DEMO_MODE', '1') === '1' ? [
    ['Owner (admin)', env('ADMIN_EMAIL', 'admin@skyden.com'), env('ADMIN_PASSWORD', 'Skyden@2026'), 'Dashboard, orders, stock, deliveries'],
    ['Customer (retailer)', 'ama.demo@gmail.com', 'Customer@2026', 'Shop, cart, checkout with map'],
] : [];

ob_start(); ?>
<section class="container section auth-page">
  <div class="card auth-card">
    <h1>Log in</h1>
    <?php if (Cart::count() > 0): ?>
      <p class="notice">You have <?= Cart::count() ?> packs in your cart. They'll still be there after you log in.</p>
    <?php endif; ?>
    <?php require APP_ROOT . '/templates/partials/google_button.php'; ?>
    <form action="<?= h(url('/login.php')) ?>" method="post" data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="return" value="<?= h($return) ?>">
      <div class="field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" autocomplete="email" required maxlength="120" data-label="Email" data-rule="email"
               value="<?= old('email', $prefill) ?>"<?= invalid_attr('email') ?>>
        <?= error_html('email') ?>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required maxlength="72" data-label="Password"<?= invalid_attr('password') ?>>
        <?= error_html('password') ?>
      </div>
      <button class="btn btn-block btn-large" type="submit" data-loading-text="Logging in…">Log in</button>
    </form>
    <p class="center">New here? <a href="<?= h(url('/register.php', ['return' => $return])) ?>">Create an account</a></p>
  </div>

  <?php if ($demoLogins): ?>
    <aside class="demo-logins" aria-label="Demo logins">
      <p class="eyebrow">Demo logins</p>
      <?php foreach ($demoLogins as [$role, $email, $pass, $what]): ?>
        <div class="demo-login">
          <div>
            <p><strong><?= h($role) ?></strong> <span class="muted small">· <?= h($what) ?></span></p>
            <p class="mono small"><?= h($email) ?><br><?= h($pass) ?></p>
          </div>
          <button type="button" class="btn btn-ghost btn-small" data-demo-email="<?= h($email) ?>" data-demo-password="<?= h($pass) ?>">Use this login</button>
        </div>
      <?php endforeach; ?>
    </aside>
  <?php endif; ?>
</section>
<?php render_page('layout', 'Log in', (string) ob_get_clean());
