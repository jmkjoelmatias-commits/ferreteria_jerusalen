<?php header("Cache-Control: no-store, no-cache, must-revalidate"); require __DIR__ . '/../app/helpers.php';
if (user()) redirect(HOME[role_id()]);
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $u = trim($_POST['usuario'] ?? ''); $p = $_POST['password'] ?? '';
    $capOk = captcha_valid();
    $row = one('SELECT * FROM usuarios WHERE usuario=? OR email=?', [$u, $u]);
    $max = cfg()['max_intentos'];
    if (!$capOk) { $err = 'Confirme que no es un robot marcando la casilla.'; }
    elseif (!$row || $row['estado'] !== 'activo') { $err = 'Usuario o contraseña incorrectos.'; }
    elseif ($row['bloqueado_hasta'] && strtotime($row['bloqueado_hasta']) > time()) {
        $err = 'Cuenta bloqueada temporalmente por intentos fallidos. Intente más tarde.';
    } elseif (!password_verify($p, $row['password_hash'])) {
        $n = $row['intentos_fallidos'] + 1;
        if ($n >= $max) { q('UPDATE usuarios SET intentos_fallidos=0, bloqueado_hasta=? WHERE id=?', [date('Y-m-d H:i:s', time() + 60 * cfg()['bloqueo_min']), $row['id']]); }
        else q('UPDATE usuarios SET intentos_fallidos=? WHERE id=?', [$n, $row['id']]);
        $err = 'Usuario o contraseña incorrectos.';
        audit('login_fallido', $u);
    } else { login_user($row); redirect(HOME[(int)$row['rol_id']]); }
}
page_header('Iniciar sesión');
 ?>
<div class="auth-wrap">
<div class="auth-hero"><div><div class="brand mb-4 fs-4"><span class="brand-ico"><i class="bi bi-bricks"></i></span> Ferretería Jerusalén</div>
<h1>Cotiza tu obra completa<br>en minutos.</h1><p class="mt-3 mb-4 opacity-75">Dinos qué vas a construir y el sistema calcula los materiales, te muestra tres presupuestos y te avisa si falta algo.</p>
<div class="feat"><i class="bi bi-calculator"></i><div><strong>Cotización por obra</strong><br><span class="small opacity-75">Losa alivianada y muros de ladrillo con las cantidades estimadas.</span></div></div>
<div class="feat"><i class="bi bi-cpu"></i><div><strong>Recomendaciones inteligentes</strong><br><span class="small opacity-75">Sugiere lo que normalmente se lleva junto.</span></div></div>
<div class="feat"><i class="bi bi-whatsapp"></i><div><strong>PDF y WhatsApp</strong><br><span class="small opacity-75">Envía y confirma tu cotización en un clic.</span></div></div></div>
</div>
<div class="auth-form"><div class="auth-card"><h3 class="fw-bold mb-1">Bienvenido</h3><p class="text-muted mb-4">Ingresa con tu usuario o correo.</p>
<?php foreach ($_SESSION['flash'] ?? [] as $_) {} ?>
<?php if ($err): ?><div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle"></i> <?= e($err) ?></div><?php endif; ?>
<form method="post" autocomplete="off"><?= csrf_field() ?>
<div class="mb-3"><label class="form-label small mb-1">Usuario o correo</label><div class="input-group"><span class="input-group-text bg-white"><i class="bi bi-person"></i></span><input name="usuario" class="form-control" required autofocus autocomplete="off" value=""></div></div>
<div class="mb-3"><label class="form-label small mb-1">Contraseña</label><div class="input-group pw-group"><span class="input-group-text bg-white"><i class="bi bi-lock"></i></span><input type="password" name="password" class="form-control" required autocomplete="new-password" value=""><button type="button" class="btn btn-outline-secondary pw-eye" tabindex="-1" aria-label="Mostrar contraseña"><i class="bi bi-eye"></i></button></div></div>
<?php captcha_widget(); ?>
<button class="btn btn-primary w-100 py-2 cap-submit" disabled>Ingresar</button></form>
<hr class="my-4"><div class="text-center small">¿Eres cliente y aún no tienes cuenta? <a href="registro.php" class="fw-semibold">Regístrate</a></div>
<div class="text-center small text-muted mt-3">Las cuentas de personal (Admin, Vendedor) las crea el SuperAdmin.</div></div></div></div>
<?php page_footer();
