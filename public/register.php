<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Create a customer account.
 * After a successful registration the user is NOT signed in: they are sent to
 * the login page (one door in). Their guest cart stays in the session and is
 * merged into the account when they log in.
 */
require dirname(__DIR__) . '/src/bootstrap.php';

if (Auth::check()) {
    redirect('/account.php');
}
$return = safe_return_path($_GET['return'] ?? $_POST['return'] ?? null, '/shop.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $v = (new Validator($_POST))
        ->personName('full_name', 'Full name')
        ->text('business_name', 'Shop or business name', 2, 100, false)
        ->email('email')
        ->phone('phone')
        ->password('password', 'password_confirm');

    $data = $v->clean();
    if (!isset($v->errors()['email']) && Auth::emailExists($data['email'])) {
        $v->addError('email', 'An account with this email already exists. Try logging in instead.');
    }
    if (empty($_POST['agree'])) {
        $v->addError('agree', 'Please accept the terms to create an account.');
    }

    if ($v->fails()) {
        keep_form_state($v->errors(), $_POST);
        flash('error', $v->summary());
        redirect('/register.php', ['return' => $return]);
    }

    Auth::register($data);
    flash('success', 'Account created. Please log in with your email and password' . (Cart::count() ? ' — your cart has been kept.' : '.'));
    $_SESSION['last_registered_email'] = $data['email'];
    redirect('/login.php', ['return' => $return]);
}

ob_start(); ?>
<section class="container section auth-page">
  <div class="card auth-card">
    <h1>Create your account</h1>
    <p class="muted">For shop owners and retailers buying water packs.</p>
    <?php require APP_ROOT . '/templates/partials/google_button.php'; ?>
    <form action="<?= h(url('/register.php')) ?>" method="post" data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="return" value="<?= h($return) ?>">

      <div class="field">
        <label for="full_name">Full name</label>
        <input id="full_name" name="full_name" type="text" autocomplete="name" required minlength="2" maxlength="80"
               data-label="Full name" data-rule="name"
               value="<?= old('full_name') ?>"<?= invalid_attr('full_name') ?>>
        <?= error_html('full_name') ?>
      </div>

      <div class="field">
        <label for="business_name">Shop or business name <span class="muted">(optional)</span></label>
        <input id="business_name" name="business_name" type="text" autocomplete="organization" maxlength="100" data-label="Business name"
               value="<?= old('business_name') ?>"<?= invalid_attr('business_name') ?>>
        <?= error_html('business_name') ?>
      </div>

      <div class="field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" autocomplete="email" required maxlength="120" data-label="Email" data-rule="email"
               value="<?= old('email') ?>"<?= invalid_attr('email') ?>>
        <?= error_html('email') ?>
      </div>

      <div class="field">
        <label for="phone">Phone (WhatsApp)</label>
        <input id="phone" name="phone" type="tel" autocomplete="tel" required maxlength="16" placeholder="024 123 4567"
               pattern="\s*(\+?233|0)[\s\-]*[2-5]\d([\s\-]*\d){7}\s*" data-label="Phone number" data-rule="phone"
               value="<?= old('phone') ?>"<?= invalid_attr('phone') ?>>
        <p class="hint">We send your order confirmations here.</p>
        <?= error_html('phone') ?>
      </div>

      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8" maxlength="72"
               data-label="Password" data-rule="password"<?= invalid_attr('password') ?>>
        <p class="hint">At least 8 characters, with a letter and a number.</p>
        <?= error_html('password') ?>
      </div>

      <div class="field">
        <label for="password_confirm">Confirm password</label>
        <input id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" required maxlength="72"
               data-label="Password confirmation" data-match="password"<?= invalid_attr('password_confirm') ?>>
        <?= error_html('password_confirm') ?>
      </div>

      <label class="check">
        <input type="checkbox" name="agree" value="1" required data-label="Terms"<?= old('agree') ? ' checked' : '' ?>>
        I agree that my phone number is used to confirm orders on WhatsApp.
      </label>
      <?= error_html('agree') ?>

      <button class="btn btn-block btn-large" type="submit" data-loading-text="Creating account…">Create account</button>
    </form>
    <p class="center">Already have an account? <a href="<?= h(url('/login.php', ['return' => $return])) ?>">Log in</a></p>
  </div>
</section>
<?php render_page('layout', 'Create account', (string) ob_get_clean());
