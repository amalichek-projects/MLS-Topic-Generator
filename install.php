<?php require __DIR__ . '/app/bootstrap.php'; require __DIR__ . '/app/layout.php';
$hasAdmin = db()->query('SELECT COUNT(*) c FROM admins')->fetch()['c'] ?? 0;
if ($hasAdmin) redirect('/login.php');
$error = '';
if (is_post()) {
    verify_csrf();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) $error = 'Use a valid email and a password of at least 10 characters.';
    else {
        $stmt = db()->prepare('INSERT INTO admins (email,password_hash) VALUES (?,?)');
        $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
        $_SESSION['admin_id'] = (int)db()->lastInsertId();
        redirect('/settings.php');
    }
}
page_header('Install'); ?>
<div class="row justify-content-center"><div class="col-md-6"><div class="card shadow-sm"><div class="card-body">
<h1 class="h4 mb-3">Create Admin Login</h1><?php if($error): ?><div class="alert alert-danger"><?=h($error)?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><div class="mb-3"><label class="form-label">Email</label><input class="form-control" name="email" type="email" required></div><div class="mb-3"><label class="form-label">Password</label><input class="form-control" name="password" type="password" minlength="10" required></div><button class="btn btn-primary">Create Admin</button></form>
</div></div></div></div><?php page_footer(); ?>
