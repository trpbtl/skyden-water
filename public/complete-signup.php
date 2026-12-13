<?php
/*
 * AI declaration: AI-assisted about 70% · done independently by me (Eyram Awoye) about 30%.
 * AI-assisted: drafted with Claude as part of Google sign-in.
 * Mine: what the page asks for and why; testing.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Finish creating an account after "Continue with Google". Google has already confirmed the
 * person's name and email, so we only ask for what a water order needs: a WhatsApp number
 * (and optionally the shop's name). Then they are signed in: Google was their way in.
 */
require dirname(__DIR__) . '/src/bootstrap.php';

$pending = $_SESSION['google_pending'] ?? null;
if (!$pending || time() - $pending['time'] > 1800) {
    unset($_SESSION['google_pending']);
    flash('error', 'Please continue with Google again to create your account.');
    redirect('/login.php');
}
$fixedEmail = $pending['email_verified'] && $pending['email'] !== '' ? $pending['email'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $in = $_POST;
    if ($fixedEmail !== null) {
        $in['email'] = $fixedEmail;   // a verified Google email can't be changed here
    }
    $v = (new Validator($in))
        ->personName('full_name', 'Full name')
        ->text('business_name', 'Shop or business name', 2, 100, false)
        ->email('email')
        ->phone('phone');
    $data = $v->clean();
    if (!isset($v->errors()['email']) && Auth::emailExists($data['email'])) {
        $v->addError('email', 'That email already has a Skyden account. Log in with your password first.');
    }
    if (empty($_POST['agree'])) {
        $v->addError('agree', 'Please accept the terms to create an account.');
    }
    if ($v->fails()) {
        keep_form_state($v->errors(), $_POST);
        flash('error', $v->summary());
        redirect('/complete-signup.php');
    }

    $id = Auth::registerWithGoogle($data, $pending['sub']);
    unset($_SESSION['google_pending']);
    Auth::loginAs($id);
    flash('success', 'Welcome to ' . Settings::get('store_name') . ', ' . explode(' ', $data['full_name'])[0] . '! Your account is ready.');
    redirect(safe_return_path($pending['return'] ?? null, '/shop.php'));
}

ob_start(); ?>
<section class="container section auth-page">
  <div class="card auth-card">
    <h1>One last step</h1>
    <p class="muted">You're signing up with Google<?= $fixedEmail ? ' as <strong>' . h($fixedEmail) . '</strong>' : '' ?>. We just need a WhatsApp number to confirm your orders.</p>
    <form action="<?= h(url('/complete-signup.php')) ?>" method="post" data-validate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="full_name">Full name</label>
        <input id="full_name" name="full_name" type="text" autocomplete="name" required minlength="2" maxlength="80" data-label="Full name" data-rule="name"
               value="<?= old('full_name', $pending['name']) ?>"<?= invalid_attr('full_name') ?>>
        <?= error_html('full_name') ?>
      </div>
      <div class="field">
        <label for="business_name">Shop or business name <span class="muted">(optional)</span></label>
        <input id="business_name" name="business_name" type="text" autocomplete="organization" maxlength="100" data-label="Business name"
               value="<?= old('business_name') ?>"<?= invalid_attr('business_name') ?>>
        <?= error_html('business_name') ?>
      </div>
      <?php if ($fixedEmail === null): ?>
        <div class="field">
          <label for="email">Email</label>
          <input id="email" name="email" type="email" autocomplete="email" required maxlength="120" data-label="Email" data-rule="email"
                 value="<?= old('email', $pending['email']) ?>"<?= invalid_attr('email') ?>>
          <?= error_html('email') ?>
        </div>
      <?php endif; ?>
      <div class="field">
        <label for="phone">Phone (WhatsApp)</label>
        <input id="phone" name="phone" type="tel" autocomplete="tel" required maxlength="16" placeholder="024 123 4567"
               pattern="\s*(\+?233|0)[\s\-]*[2-5]\d([\s\-]*\d){7}\s*" data-label="Phone number" data-rule="phone"
               value="<?= old('phone') ?>"<?= invalid_attr('phone') ?>>
        <p class="hint">We send your order confirmations here.</p>
        <?= error_html('phone') ?>
      </div>
      <label class="check">
        <input type="checkbox" name="agree" value="1" required data-label="Terms"<?= old('agree') ? ' checked' : '' ?>>
        I agree that my phone number is used to confirm orders on WhatsApp.
      </label>
      <?= error_html('agree') ?>
      <button class="btn btn-block btn-large" type="submit" data-loading-text="Creating account…">Create my account</button>
    </form>
  </div>
</section>
<?php render_page('layout', 'Finish signing up', (string) ob_get_clean());
