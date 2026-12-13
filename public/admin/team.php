<?php
/*
 * AI declaration: AI-assisted about 70% · done independently by me (Eyram Awoye) about 30%.
 * AI-assisted: drafted with Claude from my request for staff privileges.
 * Mine: which privileges exist, the presets for my client's helpers, and the safety rules; testing.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Team & access (owner only): give staff an admin login with only the privileges they need,
 * change those privileges, or take access away.
 *
 * - The owner (role "admin") can do everything. Staff (role "staff") only see and open the
 *   admin pages their privileges allow; every admin page checks with Auth::requirePermission().
 * - A team member first creates a normal account (email or Google); the owner then adds them here by email.
 * - Nobody can change their own access, and the last owner can't be removed, so the store can't be locked out.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
$me = Auth::requireAdmin();

$perms = Auth::PERMISSIONS;
$presets = [
    'attendant' => ['Shop attendant', ['orders', 'stock']],
    'stock'     => ['Stock keeper', ['stock']],
    'manager'   => ['Manager', ['overview', 'orders', 'stock', 'catalog', 'delivery']],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = $_POST['action'] ?? '';
    $chosen = array_values(array_intersect(array_keys($perms), (array) ($_POST['perms'] ?? [])));
    $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'staff';

    if ($action === 'add') {
        $v = (new Validator($_POST))->email('email');
        if ($v->fails()) {
            keep_form_state($v->errors(), $_POST);
            flash('error', $v->summary());
            redirect('/admin/team.php');
        }
        $email = $v->clean()['email'];
        $person = Database::one('SELECT id, full_name, role FROM users WHERE email = ?', [$email]);
        if ($person === null) {
            keep_form_state(['email' => 'No account uses this email yet.'], $_POST);
            flash('error', "No account uses $email yet. Ask them to create one on the store (or continue with Google), then add them here.");
            redirect('/admin/team.php');
        }
        if ($person['role'] !== 'customer') {
            flash('error', "{$person['full_name']} is already on the team. Change their access below.");
            redirect('/admin/team.php');
        }
        if ($role === 'staff' && !$chosen) {
            keep_form_state(['perms' => 'Tick at least one privilege.'], $_POST);
            flash('error', 'Tick at least one privilege for a staff member.');
            redirect('/admin/team.php');
        }
        Database::run('UPDATE users SET role = ?, permissions = ? WHERE id = ?', [$role, $role === 'staff' ? implode(',', $chosen) : null, $person['id']]);
        flash('success', $role === 'admin' ? "{$person['full_name']} is now an owner with full access." : "{$person['full_name']} can now open the admin area with the privileges you ticked.");
        redirect('/admin/team.php');
    }

    $id = input_id($_POST, 'user_id');
    $person = $id ? Database::one('SELECT id, full_name, role FROM users WHERE id = ? AND role IN ("admin","staff")', [$id]) : null;
    if ($person === null) {
        flash('error', 'That team member no longer exists.');
        redirect('/admin/team.php');
    }
    if ((int) $person['id'] === (int) $me['id']) {
        flash('error', 'You cannot change your own access. Ask another owner to do it.');
        redirect('/admin/team.php');
    }
    $owners = (int) Database::value('SELECT COUNT(*) FROM users WHERE role = "admin"');
    $wasLastOwner = $person['role'] === 'admin' && $owners <= 1;

    if ($action === 'update') {
        if ($role === 'staff' && !$chosen) {
            flash('error', "Tick at least one privilege for {$person['full_name']}, or remove their access instead.");
        } elseif ($role === 'staff' && $wasLastOwner) {
            flash('error', 'The store needs at least one owner.');
        } else {
            Database::run('UPDATE users SET role = ?, permissions = ? WHERE id = ?', [$role, $role === 'staff' ? implode(',', $chosen) : null, $person['id']]);
            flash('success', "Access for {$person['full_name']} saved. It applies from their next click.");
        }
    } elseif ($action === 'remove') {
        if ($wasLastOwner) {
            flash('error', 'The store needs at least one owner.');
        } else {
            Database::run('UPDATE users SET role = "customer", permissions = NULL WHERE id = ?', [$person['id']]);
            flash('success', "{$person['full_name']} no longer has admin access. Their customer account and orders are kept.");
        }
    } else {
        flash('error', 'Unknown action.');
    }
    redirect('/admin/team.php');
}

$team = Database::all('SELECT id, full_name, email, role, permissions, google_sub, created_at FROM users WHERE role IN ("admin","staff") ORDER BY role = "staff", full_name');
$old = form_state()['old'];
$oldPerms = (array) ($old['perms'] ?? ['orders', 'stock']);

ob_start(); ?>
<div class="page-head"><h1>Team &amp; access</h1><p class="muted">Give shop attendants and helpers their own login, with only the pages they need. You stay the owner with full access.</p></div>

<section class="card">
  <h2 class="h3">Who can do what</h2>
  <div class="table-wrap">
    <table class="table access-matrix">
      <caption class="visually-hidden">Privileges of each team member</caption>
      <thead><tr><th scope="col">Person</th><?php foreach ($perms as [$label]): ?><th scope="col" class="center"><?= h($label) ?></th><?php endforeach; ?><th scope="col" class="center">Team &amp; access</th></tr></thead>
      <tbody>
      <?php foreach ($team as $t): $has = Auth::permissions($t); ?>
        <tr>
          <th scope="row"><?= h($t['full_name']) ?> <span class="badge <?= $t['role'] === 'admin' ? 'badge-confirmed' : '' ?>"><?= $t['role'] === 'admin' ? 'Owner' : 'Staff' ?></span></th>
          <?php foreach ($perms as $key => $_): $yes = in_array($key, $has, true); ?>
            <td class="center"><span class="tick <?= $yes ? 'yes' : 'no' ?>" aria-label="<?= $yes ? 'Yes' : 'No' ?>"><?= $yes ? '✓' : '–' ?></span></td>
          <?php endforeach; ?>
          <td class="center"><span class="tick <?= $t['role'] === 'admin' ? 'yes' : 'no' ?>" aria-label="<?= $t['role'] === 'admin' ? 'Yes' : 'No' ?>"><?= $t['role'] === 'admin' ? '✓' : '–' ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<div class="team-grid">
<?php foreach ($team as $t): $has = Auth::permissions($t); $self = (int) $t['id'] === (int) $me['id']; ?>
  <section class="card team-card">
    <div class="team-head">
      <span class="avatar" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($t['full_name'], 0, 1))) ?></span>
      <div>
        <h2 class="h3"><?= h($t['full_name']) ?><?= $self ? ' <span class="muted small">(you)</span>' : '' ?></h2>
        <p class="muted small"><?= h($t['email']) ?><?= $t['google_sub'] ? ' · signs in with Google' : '' ?></p>
      </div>
      <span class="badge <?= $t['role'] === 'admin' ? 'badge-confirmed' : '' ?>"><?= $t['role'] === 'admin' ? 'Owner' : 'Staff' ?></span>
    </div>

    <?php if ($self): ?>
      <p class="muted small">You have full access. Another owner can change your access.</p>
    <?php else: ?>
      <form method="post" action="<?= h(url('/admin/team.php')) ?>" class="perm-form" data-perm-form>
        <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="user_id" value="<?= (int) $t['id'] ?>">
        <fieldset class="role-pick">
          <legend class="visually-hidden">Role</legend>
          <label><input type="radio" name="role" value="staff"<?= $t['role'] === 'staff' ? ' checked' : '' ?> data-role-pick> Staff</label>
          <label><input type="radio" name="role" value="admin"<?= $t['role'] === 'admin' ? ' checked' : '' ?> data-role-pick> Owner (full access)</label>
        </fieldset>
        <fieldset class="perm-list" data-perm-list>
          <legend class="label">Privileges</legend>
          <?php foreach ($perms as $key => [$label, $desc]): ?>
            <label class="perm">
              <input type="checkbox" name="perms[]" value="<?= $key ?>"<?= in_array($key, $has, true) ? ' checked' : '' ?>>
              <span><strong><?= h($label) ?></strong><span class="muted small"><?= h($desc) ?></span></span>
            </label>
          <?php endforeach; ?>
        </fieldset>
        <div class="team-actions">
          <button class="btn btn-small" type="submit">Save access</button>
        </div>
      </form>
      <form method="post" action="<?= h(url('/admin/team.php')) ?>" class="team-remove">
        <?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="user_id" value="<?= (int) $t['id'] ?>">
        <button class="link-btn danger" type="submit" data-confirm="Remove admin access for <?= h($t['full_name']) ?>? Their customer account stays.">Remove access</button>
      </form>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
</div>

<section class="card" id="add">
  <h2 class="h3">Add a team member</h2>
  <p class="muted small">They first create an account on the store with their own email or with Google. Then enter that email here.</p>
  <form method="post" action="<?= h(url('/admin/team.php')) ?>" class="perm-form" data-perm-form data-validate>
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="field">
      <label for="email">Their account email</label>
      <input id="email" name="email" type="email" required maxlength="120" data-label="Email" data-rule="email" value="<?= old('email') ?>"<?= invalid_attr('email') ?>>
      <?= error_html('email') ?>
    </div>
    <fieldset class="role-pick">
      <legend class="label">Role</legend>
      <label><input type="radio" name="role" value="staff"<?= ($old['role'] ?? 'staff') !== 'admin' ? ' checked' : '' ?> data-role-pick> Staff</label>
      <label><input type="radio" name="role" value="admin"<?= ($old['role'] ?? '') === 'admin' ? ' checked' : '' ?> data-role-pick> Owner (full access)</label>
    </fieldset>
    <div class="preset-row" data-presets>
      <span class="label">Quick pick</span>
      <?php foreach ($presets as $key => [$label, $list]): ?>
        <button type="button" class="brand-pill" data-preset="<?= h(implode(',', $list)) ?>"><?= h($label) ?></button>
      <?php endforeach; ?>
    </div>
    <fieldset class="perm-list" data-perm-list>
      <legend class="label">Privileges</legend>
      <?php foreach ($perms as $key => [$label, $desc]): ?>
        <label class="perm">
          <input type="checkbox" name="perms[]" value="<?= $key ?>"<?= in_array($key, $oldPerms, true) ? ' checked' : '' ?>>
          <span><strong><?= h($label) ?></strong><span class="muted small"><?= h($desc) ?></span></span>
        </label>
      <?php endforeach; ?>
      <?= error_html('perms') ?>
    </fieldset>
    <button class="btn" type="submit">Give access</button>
  </form>
</section>
<?php page_asset('js', asset('/assets/js/team.js'));
render_page('admin_layout', 'Team & access', (string) ob_get_clean());
