<?php
require_once '../config/db.php';
require_once '../includes/auth_guard.php';
require_role('admin');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { header('Location: dashboard.php'); exit(); }

$allowed_statuses = ['pending', 'open', 'in_progress', 'resolved'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $new_status = $_POST['status'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
        http_response_code(403);
        die('Invalid CSRF token.');
    }
    if (in_array($new_status, $allowed_statuses, true)) {
        $stmt = mysqli_prepare($conn, "UPDATE help_requests SET status = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'si', $new_status, $id);

        if (mysqli_stmt_execute($stmt)) {
            $action = "Admin #{$_SESSION['user_id']} forced status update to $new_status on Request #$id";
            $log_stmt = mysqli_prepare($conn, "INSERT INTO audit_log (user_id, action) VALUES (?, ?)");
            mysqli_stmt_bind_param($log_stmt, 'is', $_SESSION['user_id'], $action);
            mysqli_stmt_execute($log_stmt);

            $msg = "Request updated successfully.";
        }
    }
}

$fetch_stmt = mysqli_prepare($conn, "SELECT * FROM help_requests WHERE id = ?");
mysqli_stmt_bind_param($fetch_stmt, 'i', $id);
mysqli_stmt_execute($fetch_stmt);
$res = mysqli_stmt_get_result($fetch_stmt);
$req = mysqli_fetch_assoc($res);
if (!$req) { header('Location: dashboard.php'); exit(); }

require_once '../includes/header.php';
?>

<div class="card">
    <h2>Manage Request #<?= htmlspecialchars((string)$id, ENT_QUOTES, 'UTF-8') ?></h2>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
        <div class="form-group">
            <label>Current Status</label>
            <select name="status">
                <option value="pending" <?= $req['status'] == 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="open" <?= $req['status'] == 'open' ? 'selected' : '' ?>>Open</option>
                <option value="in_progress" <?= $req['status'] == 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                <option value="resolved" <?= $req['status'] == 'resolved' ? 'selected' : '' ?>>Resolved</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Update Request</button>
        <a href="dashboard.php" class="btn">Back to Dashboard</a>
    </form>
</div>