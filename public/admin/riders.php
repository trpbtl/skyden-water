<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Delivery riders (her tricycle riders). Bolt/Uber/Yango trips are recorded
 * on each order instead.
 * Deleting a rider: blocked while they have a delivery in progress. Finished
 * orders keep working: their rider is set to empty (ON DELETE SET NULL).
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requirePermission('delivery');

$vehicles = ['tricycle' => 'Tricycle', 'motorbike' => 'Motorbike', 'car' => 'Car'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = $_POST['action'] ?? '';
    $id = input_id($_POST, 'rider_id');
    $rider = $id ? Database::one('SELECT * FROM riders WHERE id = ?', [$id]) : null;
    if ($action !== 'create' && $rider === null) {
        flash('error', 'That rider no longer exists.');
        redirect('/admin/riders.php');
    }

    if ($action === 'create') {
        $v = (new Validator($_POST))->personName('name', 'Rider name')->phone('phone')->oneOf('vehicle', 'vehicle', array_keys($vehicles));
        if ($v->fails()) {
            keep_form_state($v->errors(), $_POST);
            flash('error', $v->summary());
            redirect('/admin/riders.php');
        }
        $c = $v->clean();
        Database::run('INSERT INTO riders (name, phone, vehicle) VALUES (?, ?, ?)', [$c['name'], $c['phone'], $c['vehicle']]);
        flash('success', "{$c['name']} added as a rider.");
    } elseif ($action === 'toggle') {
        Database::run('UPDATE riders SET is_active = 1 - is_active WHERE id = ?', [$rider['id']]);
        flash('success', $rider['is_active'] ? "{$rider['name']} is now unavailable (hidden when assigning deliveries)." : "{$rider['name']} is available again.");
    } elseif ($action === 'delete') {
        $active = (int) Database::value('SELECT COUNT(*) FROM orders WHERE rider_id = ? AND status IN ("confirmed","out_for_delivery")', [$rider['id']]);
        if ($active) {
            flash('error', "{$rider['name']} has $active delivery(ies) in progress. Reassign or finish them first.");
        } else {
            $past = (int) Database::value('SELECT COUNT(*) FROM orders WHERE rider_id = ?', [$rider['id']]);
            Database::run('DELETE FROM riders WHERE id = ?', [$rider['id']]);
            flash('success', "{$rider['name']} deleted." . ($past ? " Their $past past orders are kept without a rider name." : ''));
        }
    } else {
        flash('error', 'Unknown action.');
    }
    redirect('/admin/riders.php');
}

$riders = Database::all('SELECT r.*, (SELECT COUNT(*) FROM orders WHERE rider_id = r.id AND status = "completed") AS done,
    (SELECT COUNT(*) FROM orders WHERE rider_id = r.id AND status IN ("confirmed","out_for_delivery")) AS active FROM riders r ORDER BY r.is_active DESC, r.name');
$old = form_state()['old'];

ob_start(); ?>
<div class="page-head"><h1>Riders</h1><p class="muted">Your own delivery riders. For Bolt, Uber or Yango, choose the app on the order page instead.</p></div>

<section class="card">
  <h2 class="h3">Add a rider</h2>
  <form class="row-4" method="post" action="<?= h(url('/admin/riders.php')) ?>" data-validate>
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="field"><label for="name">Name</label><input id="name" name="name" required minlength="2" maxlength="80" data-label="Rider name" data-rule="name" value="<?= old('name') ?>"<?= invalid_attr('name') ?>><?= error_html('name') ?></div>
    <div class="field"><label for="phone">Phone</label><input id="phone" name="phone" type="tel" required maxlength="16" data-label="Phone number" data-rule="phone" value="<?= old('phone') ?>"<?= invalid_attr('phone') ?>><?= error_html('phone') ?></div>
    <div class="field"><label for="vehicle">Vehicle</label><select id="vehicle" name="vehicle"><?php foreach ($vehicles as $k => $l): ?><option value="<?= $k ?>"<?= ($old['vehicle'] ?? 'tricycle') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><?= error_html('vehicle') ?></div>
    <div class="field field-end"><button class="btn" type="submit" data-loading-text="Adding…">Add rider</button></div>
  </form>
</section>

<?php if (!$riders): ?><p class="empty card">No riders yet.</p><?php else: ?>
<div class="table-wrap">
  <table class="table">
    <caption class="visually-hidden">Riders</caption>
    <thead><tr><th scope="col">Rider</th><th scope="col">Phone</th><th scope="col">Vehicle</th><th scope="col">Deliveries</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($riders as $r): ?>
      <tr>
        <td><?= h($r['name']) ?></td>
        <td><a href="<?= h(WhatsApp::link($r['phone'])) ?>" target="_blank" rel="noopener"><?= h(local_phone($r['phone'])) ?></a></td>
        <td><?= h($vehicles[$r['vehicle']]) ?></td>
        <td><?= (int) $r['done'] ?> done<?= $r['active'] ? ' · ' . (int) $r['active'] . ' active' : '' ?></td>
        <td><?= $r['is_active'] ? '<span class="badge badge-completed">Available</span>' : '<span class="badge badge-cancelled">Unavailable</span>' ?></td>
        <td class="actions">
          <form class="inline-form" method="post" action="<?= h(url('/admin/riders.php')) ?>">
            <?= csrf_field() ?><input type="hidden" name="rider_id" value="<?= (int) $r['id'] ?>">
            <button class="link-btn" name="action" value="toggle"><?= $r['is_active'] ? 'Mark unavailable' : 'Mark available' ?></button>
            <button class="link-btn danger" name="action" value="delete" data-confirm="Delete <?= h($r['name']) ?>?">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php render_page('admin_layout', 'Riders', (string) ob_get_clean());
