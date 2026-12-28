<?php
require_once '../config/db.php';
require_once '../includes/auth_guard.php';
require_role('admin');

$message = '';
$error   = '';

$msg_code = $_GET['msg'] ?? '';
$err_code = $_GET['error'] ?? '';

if ($msg_code === 'promoted') {
    $name     = htmlspecialchars($_GET['name'] ?? 'User');
    $new_role = htmlspecialchars($_GET['role'] ?? '');
    $role_labels_flash = ['junior' => 'Field Tech', 'senior' => 'Lead Tech', 'admin' => 'Admin'];
    $label = $role_labels_flash[$new_role] ?? ucfirst($new_role);
    $message = "$name has been updated to <strong>$label</strong>.";
} elseif ($msg_code === 'nochange') {
    $message = 'No change — user already has that role.';
}

if ($err_code === 'self')         $error = 'You cannot change your own role.';
elseif ($err_code === 'invalid')  $error = 'Invalid user or role selection.';
elseif ($err_code === 'notfound') $error = 'User not found.';
elseif ($err_code === 'dbfail')   $error = 'Database error — role not updated.';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
        http_response_code(403);
        die('Invalid CSRF token.');
    }

    if (isset($_POST['toggle_avail']) && is_numeric($_POST['toggle_avail'])) {
        $sid = (int)$_POST['toggle_avail'];
        $stmt = mysqli_prepare($conn, "SELECT is_available FROM availability WHERE senior_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $sid);
        mysqli_stmt_execute($stmt);
        $curr = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($curr) {
            $new = $curr['is_available'] ? 0 : 1;
            $up = mysqli_prepare($conn, "UPDATE availability SET is_available = ? WHERE senior_id = ?");
            mysqli_stmt_bind_param($up, 'ii', $new, $sid);
            mysqli_stmt_execute($up);
            $message = 'Availability updated.';
        }
    }

    if (isset($_POST['delete']) && is_numeric($_POST['delete'])) {
        $del_id = (int)$_POST['delete'];
        if ($del_id !== (int)$_SESSION['user_id']) {
            $del_stmt = mysqli_prepare($conn, "DELETE FROM users WHERE id = ?");
            mysqli_stmt_bind_param($del_stmt, 'i', $del_id);
            mysqli_stmt_execute($del_stmt);
            $message = 'User removed.';
        } else {
            $error = 'You cannot delete your own account.';
        }
    }
}

// FIX: full GROUP BY for TiDB strict only_full_group_by mode
$users = mysqli_query($conn, "
    SELECT u.id, u.full_name, u.email, u.role, u.created_at,
           a.is_available,
           COUNT(DISTINCT hr.id) as total_requests
    FROM users u
    LEFT JOIN availability a ON u.id = a.senior_id
    LEFT JOIN help_requests hr ON (u.id = hr.junior_id OR u.id = hr.senior_id)
    GROUP BY u.id, u.full_name, u.email, u.role, u.created_at, a.is_available
    ORDER BY u.role, u.created_at DESC
");

$role_labels = ['junior' => 'Field Tech', 'senior' => 'Lead Tech', 'admin' => 'Admin'];

require_once '../includes/header.php';
?>

<div class="page-header">
    <h1>Manage Users</h1>
    <a href="/auth/register.php" target="_blank" class="btn btn-primary btn-sm">+ Add User</a>
</div>

<?php if ($message): ?>
    <div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Change Role</th>
                    <th>Requests</th>
                    <th>Availability</th>
                    <th>Joined</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($user = mysqli_fetch_assoc($users)): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($user['full_name']) ?></strong></td>
                    <td style="color:var(--muted); font-size:0.88rem;"><?= htmlspecialchars($user['email']) ?></td>
                    <td>
                        <span class="badge badge-<?= $user['role'] ?>">
                            <?= $role_labels[$user['role']] ?? ucfirst($user['role']) ?>
                        </span>
                    </td>
                    <td>
                        <?php if ($user['id'] !== $_SESSION['user_id']): ?>
                        <form method="POST" action="/admin/promote_user.php"
                              style="display:flex; gap:0.4rem; align-items:center;"
                              onsubmit="return confirm('Change role for <?= htmlspecialchars($user['full_name']) ?>?')">
                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                            <select name="new_role"
                                    style="padding:0.3rem 0.5rem; font-size:0.82rem;
                                           border:1px solid var(--border); border-radius:var(--radius);
                                           background:var(--bg); color:var(--text);">
                                <option value="junior" <?= $user['role']==='junior' ? 'selected':'' ?>>Field Tech</option>
                                <option value="senior" <?= $user['role']==='senior' ? 'selected':'' ?>>Lead Tech</option>
                                <option value="admin"  <?= $user['role']==='admin'  ? 'selected':'' ?>>Admin</option>
                            </select>
                            <button type="submit" class="btn btn-sm btn-outline"
                                    style="padding:0.25rem 0.6rem; font-size:0.78rem;">Save</button>
                        </form>
                        <?php else: ?>
                            <span style="color:var(--muted); font-size:0.82rem;">— you —</span>
                        <?php endif; ?>
                    </td>
                    <td><?= $user['total_requests'] ?></td>
                    <td>
                        <?php if ($user['role'] === 'senior'): ?>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="toggle_avail" value="<?= (int)$user['id'] ?>">
                                <button type="submit"
                                        class="status-badge <?= $user['is_available'] ? 'status-resolved' : 'status-open' ?>"
                                        style="border:none; cursor:pointer;">
                                    <?= $user['is_available'] ? 'Available' : 'Unavailable' ?>
                                </button>
                            </form>
                        <?php else: ?>
                            <span style="color:var(--muted)">—</span>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:0.85rem; color:var(--muted);">
                        <?= date('M j, Y', strtotime($user['created_at'])) ?>
                    </td>
                    <td>
                        <?php if ($user['id'] !== $_SESSION['user_id']): ?>
                            <form method="POST" style="display:inline;"
                                  onsubmit="return confirm('Remove <?= htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8') ?>? Cannot be undone.')">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="delete" value="<?= (int)$user['id'] ?>">
                                <button type="submit"
                                        style="background:none; border:none; padding:0; cursor:pointer; color:var(--danger); font-size:0.85rem;">
                                    Remove
                                </button>
                            </form>
                        <?php else: ?>
                            <span style="color:var(--muted); font-size:0.85rem;">You</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>