<?php require __DIR__ . '/../app/helpers.php';
if (user()) redirect(HOME[role_id()]);
$errs = []; $f = ['nombre'=>'','apellido'=>'','usuario'=>'','email'=>'','telefono'=>''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? '');
    if (!captcha_valid()) $errs[] = 'Confirme que no es un robot marcando la casilla.';
    $p = $_POST['password'] ?? ''; $p2 = $_POST['password2'] ?? '';
    if (mb_strlen($f['nombre']) < 2) $errs[] = 'Ingrese su nombre.';
    if (mb_strlen($f['apellido']) < 2) $errs[] = 'Ingrese su apellido.';
    if (!preg_match('/^[A-Za-z0-9_.]{4,30}$/', $f['usuario'])) $errs[] = 'El usuario debe tener 4-30 caracteres (letras, números, _ o .).';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errs[] = 'Correo electrónico no válido.';
    if (!preg_match('/^[67]\d{7}$/', $f['telefono'])) $errs[] = 'Teléfono boliviano de 8 dígitos (inicia con 6 o 7).';
    $ev = pw_evaluar($p, $f['usuario']); if (!$ev['confiable']) $errs[] = 'La contraseña no es confiable (nivel: ' . $ev['nivel'] . '). Use 8+ caracteres con mayúsculas, minúsculas, números y símbolos.';
    if ($p !== $p2) $errs[] = 'Las contraseñas no coinciden.';
    if (!$errs && val('SELECT COUNT(*) FROM usuarios WHERE usuario=? OR email=?', [$f['usuario'], $f['email']])) $errs[] = 'El usuario o el correo ya están registrados.';
    if (!$errs) {
        q('INSERT INTO usuarios (rol_id,nombre,apellido,usuario,email,telefono,password_hash) VALUES (4,?,?,?,?,?,?)',
          [$f['nombre'], $f['apellido'], $f['usuario'], $f['email'], $f['telefono'], password_hash($p, PASSWORD_BCRYPT)]);
        flash('Registro exitoso. Ya puede iniciar sesión.'); redirect('login.php');
    }
}
page_header('Registro de cliente'); ?>
<div class="auth-wrap"><div class="auth-hero"><div><div class="brand mb-4 fs-4"><span class="brand-ico"><i class="bi bi-bricks"></i></span> Ferretería Jerusalén</div><h1>Crea tu cuenta de cliente</h1><p class="mt-3 opacity-75">Con tu cuenta puedes consultar materiales con precios vigentes, cotizar tu obra y confirmar por WhatsApp.</p></div><div class="small opacity-75">¿Eres personal de la ferretería? Pide tu cuenta al SuperAdmin.</div></div>
<div class="auth-form"><div class="auth-card" style="max-width:520px"><h3 class="fw-bold mb-3">Registro</h3>
<?php foreach ($errs as $x): ?><div class="alert alert-danger py-2"><?= e($x) ?></div><?php endforeach; ?>
<form method="post"><?= csrf_field() ?><div class="row g-2">
<div class="col-md-6"><label class="form-label small mb-1">Nombre</label><input name="nombre" class="form-control" value="<?= e($f['nombre']) ?>" required></div>
<div class="col-md-6"><label class="form-label small mb-1">Apellido</label><input name="apellido" class="form-control" value="<?= e($f['apellido']) ?>" required></div>
<div class="col-md-6"><label class="form-label small mb-1">Usuario</label><input name="usuario" class="form-control" value="<?= e($f['usuario']) ?>" required></div>
<div class="col-md-6"><label class="form-label small mb-1">Teléfono (WhatsApp)</label><input name="telefono" class="form-control" value="<?= e($f['telefono']) ?>" maxlength="8" required></div>
<div class="col-12"><label class="form-label small mb-1">Correo electrónico</label><input type="email" name="email" class="form-control" value="<?= e($f['email']) ?>" required></div>
<div class="col-12 mt-2"><?php pw_widget('password', 'Contraseña'); ?></div>
<div class="col-12"><?php pw_widget('password2', 'Repetir contraseña', false); ?></div>
<div class="col-12"><?php captcha_widget(); ?><button class="btn btn-primary w-100 py-2 cap-submit" disabled>Crear cuenta</button></div></div></form>
<div class="text-center small mt-3"><a href="login.php">Ya tengo cuenta</a></div></div></div></div>
<?php page_footer();
