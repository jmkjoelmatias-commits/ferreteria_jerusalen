<?php
require_once __DIR__ . '/db.php';
date_default_timezone_set('America/La_Paz');
session_name('FJSESSID');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
if (session_status() === PHP_SESSION_NONE) session_start();

const ROLES = ['SuperAdmin' => 1, 'Admin' => 2, 'Vendedor' => 3, 'Cliente' => 4];
const HOME  = [1 => 'superadmin/index.php', 2 => 'admin/index.php', 3 => 'vendedor/index.php', 4 => 'cliente/index.php'];

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function bs($n): string { return 'Bs. ' . number_format(round((float)$n), 0, '.', ','); }
/** Precio unitario que se cotiza: siempre en bolivianos enteros (60,50 -> 61). */
function pu($n): float { return (float)round((float)$n, 0, PHP_ROUND_HALF_UP); }
function base(): string {  // URL base de /public
    static $b; if ($b !== null) return $b;
    $root = str_replace('\\', '/', realpath(__DIR__ . '/../public'));
    $dir  = str_replace('\\', '/', dirname(realpath($_SERVER['SCRIPT_FILENAME'])));
    $rel  = trim(substr($dir, strlen($root)), '/');
    $depth = $rel === '' ? 0 : substr_count($rel, '/') + 1;
    $path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
    for ($i = 0; $i < $depth; $i++) $path = rtrim(dirname($path), '/');
    return $b = $path . '/';
}
function redirect(string $to): never { header('Location: ' . (preg_match('#^(https?:)?//#', $to) ? $to : base() . $to)); exit; }
function flash(string $msg, string $type = 'success'): void { $_SESSION['flash'][] = [$type, $msg]; }

function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(24)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf() . '">'; }
function csrf_check(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
        !hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) { http_response_code(419); exit('Token de seguridad inválido. Recargue la página.'); }
}

function user(): ?array { return $_SESSION['user'] ?? null; }
function role_id(): int { return (int)(user()['rol_id'] ?? 0); }
function require_login(): array { if (!user()) redirect('login.php'); csrf_check(); return user(); }
function require_role(int ...$roles): array {
    $u = require_login();
    if (!in_array((int)$u['rol_id'], $roles, true)) { http_response_code(403); render_error('Acceso denegado', 'Su rol no tiene permiso para esta sección.'); }
    return $u;
}
/** Funciones que el SuperAdmin puede habilitar o quitar a cada Administrador (clave => [grupo, descripción]). */
const PERMISOS_ADMIN = [
    'materiales_crear'  => ['Materiales', 'Crear materiales nuevos'],
    'materiales_editar' => ['Materiales', 'Editar datos y fotos de los materiales'],
    'materiales_baja'   => ['Materiales', 'Eliminar / desactivar materiales'],
    'stock'             => ['Materiales', 'Ajustar existencias (stock)'],
    'precios'           => ['Precios',    'Cambiar el precio de los materiales'],
    'tipo_cambio'       => ['Precios',    'Cambiar el tipo de cambio (Bs/USD)'],
    'entrega'           => ['Precios',    'Modificar los costos de entrega por distancia'],
    'negocio'           => ['Negocio',    'Cambiar el nombre del negocio'],
    'historial'         => ['Consultas',  'Ver el historial de precios'],
    'reportes'          => ['Consultas',  'Ver dashboard y reportes de ventas'],
];
/** El SuperAdmin siempre puede; el Admin solo lo que se le marcó al crear/editar su cuenta. */
function puede(string $perm): bool {
    $u = user(); if (!$u) return false;
    if ((int)$u['rol_id'] === 1) return true;
    if ((int)$u['rol_id'] !== 2) return false;
    $lista = (string)val("SELECT permisos FROM usuarios WHERE id=? AND estado='activo'", [$u['id']]);
    return in_array($perm, explode(',', $lista), true);
}
function require_perm(string ...$perms): array {
    $u = require_role(1, 2);
    foreach ($perms as $p) if (puede($p)) return $u;
    http_response_code(403); render_error('Sin permiso', 'El SuperAdmin no le ha dado permiso para esta función.'); exit;
}
function audit(string $accion, string $detalle = ''): void {
    try { q('INSERT INTO auditoria (usuario_id,accion,detalle,ip) VALUES (?,?,?,?)',
        [user()['id'] ?? null, $accion, mb_substr($detalle, 0, 250), $_SERVER['REMOTE_ADDR'] ?? null]); } catch (Throwable $e) {}
}
function render_error(string $t, string $m): never { page_header($t); echo '<div class="alert alert-danger">' . e($m) . '</div>'; page_footer(); exit; }

function menu(): array {
    $r = role_id();
    $m = [];
    if ($r === 1) $m = [['Panel','superadmin/index.php','speedometer2'],['Usuarios','superadmin/usuarios.php','people'],['Materiales','admin/materiales.php','box-seam'],['Precios','admin/precios.php','currency-exchange'],['Historial','admin/historial.php','clock-history'],['Roles','superadmin/roles.php','shield-lock'],['Auditoría','superadmin/auditoria.php','journal-text']];
    if ($r === 2) {
        $m = [['Inicio','admin/index.php','speedometer2']];
        if (puede('materiales_crear') || puede('materiales_editar') || puede('materiales_baja') || puede('stock') || puede('precios')) $m[] = ['Materiales','admin/materiales.php','box-seam'];
        if (puede('tipo_cambio') || puede('entrega') || puede('negocio')) $m[] = ['Precios y entrega','admin/precios.php','currency-exchange'];
        if (puede('historial')) $m[] = ['Historial','admin/historial.php','clock-history'];
        if (puede('reportes')) $m[] = ['Reportes','admin/reportes.php','bar-chart-line'];
    }
    if ($r === 3) $m = [['Inicio','vendedor/index.php','house'],['Cotizar por obra','obra.php','bricks'],['Cotizar con plano','plano.php','file-earmark-image'],['Historial','cotizaciones.php','clock-history'],['Catálogo','catalogo.php','grid']];
    if ($r === 4) $m = [['Inicio','cliente/index.php','house'],['Catálogo','catalogo.php','grid'],['Cotizar mi obra','obra.php','bricks'],['Cotizar con plano','plano.php','file-earmark-image'],['Mis cotizaciones','cotizaciones.php','clock-history']];
    return $m;
}
function page_header(string $title, string $sub = ''): void {
    $u = user(); $cur = basename($_SERVER['SCRIPT_NAME']);
    ?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> · Ferretería Jerusalén</title>
<link href="<?= base() ?>assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="<?= base() ?>assets/vendor/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= base() ?>assets/app.css" rel="stylesheet"></head><body class="<?= $u ? '' : 'auth-body' ?>">
<?php if ($u): ?>
<nav class="navbar navbar-expand-lg navbar-dark fj-nav sticky-top"><div class="container-xl">
<a class="navbar-brand brand" href="<?= base() . HOME[role_id()] ?>"><span class="brand-ico"><i class="bi bi-bricks"></i></span> Jerusalén</a>
<button class="navbar-toggler border-0" data-bs-toggle="collapse" data-bs-target="#nv"><span class="navbar-toggler-icon"></span></button>
<div class="collapse navbar-collapse" id="nv"><ul class="navbar-nav me-auto ms-lg-3">
<?php foreach (menu() as [$t,$h,$ic]): ?><li class="nav-item"><a class="nav-link <?= basename($h)===$cur?'active':'' ?>" href="<?= base().$h ?>"><i class="bi bi-<?= $ic ?>"></i> <?= e($t) ?></a></li><?php endforeach; ?>
</ul><div class="d-flex align-items-center gap-2 mt-2 mt-lg-0"><div class="user-chip"><span class="avatar"><?= e(mb_strtoupper(mb_substr($u['nombre'],0,1))) ?></span><span class="d-none d-xxl-inline"><?= e($u['nombre'].' '.$u['apellido']) ?></span><span class="badge role-badge"><?= e($u['rol']) ?></span></div>
<a class="btn btn-sm btn-light" href="<?= base() ?>logout.php"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a></div></div></div></nav>
<main class="container-xl py-4"><div class="page-head"><h2><?= e($title) ?></h2><?php if ($sub): ?><p><?= e($sub) ?></p><?php endif; ?></div>
<?php else: ?><main class="auth-main"><?php endif; ?>
<?php foreach ($_SESSION['flash'] ?? [] as [$t,$m]): ?><div class="alert alert-<?= e($t) ?> alert-dismissible fade show shadow-sm"><?= e($m) ?><button class="btn-close" data-bs-dismiss="alert"></button></div><?php endforeach; unset($_SESSION['flash']); ?>
<?php }
function page_footer(): void { ?></main>
<footer class="text-center text-muted small py-4">© Ferretería Agencia Jerusalén · Sistema de cotización y recomendación de materiales para obra gruesa</footer>
<script src="<?= base() ?>assets/vendor/bootstrap.bundle.min.js"></script><script src="<?= base() ?>assets/app.js"></script></body></html><?php }

// ---------- Componentes de interfaz ----------
function kpi(string $icon, string $label, $value, string $color = 'primary', string $extra = '', string $col = 'col-6 col-lg-3'): void {
    echo '<div class="' . e($col) . '"><div class="card kpi-card"><div class="kpi-ico bg-' . e($color) . '-subtle text-' . e($color) . '"><i class="bi bi-' . e($icon) . '"></i></div><div><div class="kpi-label">' . e($label) . '</div><div class="kpi-val">' . e($value) . '</div>' . $extra . '</div></div></div>';
}
function mat_img(array $m, string $cls = 'mat-img'): string {
    $src = !empty($m['imagen']) ? $m['imagen'] : 'assets/materiales/placeholder.svg';
    return '<img src="' . base() . e($src) . '" alt="' . e($m['nombre'] ?? '') . '" class="' . $cls . '" loading="lazy">';
}
function badge_estado(string $e): string {
    $c = ['confirmada' => 'success', 'pendiente' => 'warning text-dark', 'anulada' => 'secondary'][$e] ?? 'secondary';
    return '<span class="badge bg-' . $c . '">' . e(ucfirst($e)) . '</span>';
}

// ---------- Evaluador de contraseñas (misma lógica que assets/app.js) ----------
const PW_COMUNES = ['12345678','123456789','1234567890','password','contraseña','contrasena','qwerty123','abcd1234','admin123','admin1234','jerusalen','jerusalen123','11111111','00000000','iloveyou','password1','qwertyuiop','bolivia123'];
function pw_evaluar(string $p, string $usuario = ''): array {
    $s = 0;
    if (strlen($p) >= 8) $s++; if (strlen($p) >= 12) $s++;
    if (preg_match('/[a-z]/', $p) && preg_match('/[A-Z]/', $p)) $s++;
    if (preg_match('/\d/', $p)) $s++;
    if (preg_match('/[^A-Za-z0-9]/', $p)) $s++;
    $lp = mb_strtolower($p);
    $debil = in_array($lp, PW_COMUNES, true) || preg_match('/^(.)\1+$/', $p) || ($usuario !== '' && strlen($usuario) >= 4 && str_contains($lp, mb_strtolower($usuario)))
          || preg_match('/(0123|1234|2345|3456|4567|5678|6789|abcd|qwer|asdf)/i', $p);
    if ($debil) $s = min($s, 2);
    if (strlen($p) < 8) $s = min($s, 1);
    $niv = $s <= 2 ? 'Débil' : ($s === 3 ? 'Media' : ($s === 4 ? 'Fuerte' : 'Muy fuerte'));
    return ['score' => $s, 'nivel' => $niv, 'confiable' => $s >= 3];
}
function pw_widget(string $name, string $label, bool $meter = true, bool $required = true, string $placeholder = ''): void {
    $id = 'pw_' . $name . '_' . substr(md5($label . $name), 0, 4);
    echo '<div class="mb-3"><label class="form-label small mb-1" for="' . $id . '">' . e($label) . '</label>';
    echo '<div class="input-group pw-group"><input type="password" id="' . $id . '" name="' . e($name) . '" class="form-control" autocomplete="new-password" placeholder="' . e($placeholder) . '" ' . ($required ? 'required' : '') . ($meter ? ' data-pw-meter="1"' : '') . '>';
    echo '<button type="button" class="btn btn-outline-secondary pw-eye" tabindex="-1" aria-label="Mostrar u ocultar contraseña"><i class="bi bi-eye"></i></button></div>';
    if ($meter) echo '<div class="pw-meter mt-2"><div class="progress" style="height:6px"><div class="progress-bar pw-bar" style="width:0%"></div></div><div class="d-flex justify-content-between small mt-1"><span class="pw-label fw-semibold text-muted">Escriba una contraseña</span><span class="pw-verdict"></span></div><ul class="pw-rules small list-unstyled mb-0 mt-1"><li data-r="len">8 o más caracteres</li><li data-r="case">Mayúsculas y minúsculas</li><li data-r="num">Al menos un número</li><li data-r="sym">Un símbolo (ej. ! @ # *)</li></ul></div>';
    echo '</div>';
}

function login_user(array $row): void {
    session_regenerate_id(true);
    $rol = val('SELECT nombre FROM roles WHERE id=?', [$row['rol_id']]);
    $_SESSION['user'] = ['id' => (int)$row['id'], 'nombre' => $row['nombre'], 'apellido' => $row['apellido'],
        'usuario' => $row['usuario'], 'rol_id' => (int)$row['rol_id'], 'rol' => $rol];
    q('UPDATE usuarios SET intentos_fallidos=0, bloqueado_hasta=NULL, ultimo_acceso=NOW() WHERE id=?', [$row['id']]);
    audit('login', $row['usuario']);
}

// ---------- Lógica de negocio compartida ----------
/** Costo de llevar los materiales según la distancia (km) entre la tienda y el domicilio. null = fuera de zona. */
const WA_NEGOCIO = '59165678238'; // Único número al que se envían las cotizaciones (WhatsApp de la empresa)
function regla_entrega(): array {
    return ['desde' => (float)(conf('entrega_gratis_desde') ?: 7000), 'km' => (float)(conf('entrega_gratis_km') ?: 7), 'extra' => (float)(conf('entrega_extra_km') ?: 10)];
}
function entrega_gratis_aplica(float $subtotal): bool { return $subtotal >= regla_entrega()['desde']; }
/** Costo de llevar los materiales. Si la compra supera el monto mínimo, es gratis hasta el radio indicado y se cobra un adicional por km pasado ese radio. */
function costo_entrega(float $km, bool $con_entrega, float $subtotal = 0): ?float {
    if (!$con_entrega) return 0.0;
    $km = round($km, 2);
    if (val('SELECT COUNT(*) FROM tramos_entrega WHERE ? BETWEEN km_desde AND km_hasta', [$km]) < 1) return null;
    if (entrega_gratis_aplica($subtotal)) { $r = regla_entrega(); return $km <= $r['km'] ? 0.0 : round(($km - $r['km']) * $r['extra']); }
    return (float)val('SELECT costo FROM tramos_entrega WHERE ? BETWEEN km_desde AND km_hasta ORDER BY km_desde LIMIT 1', [$km]);
}
function cambiar_precio(int $mid, float $nuevo, ?float $usd, string $motivo): void {
    $ant = (float)val('SELECT precio_bs FROM materiales WHERE id=?', [$mid]);
    if (abs($ant - $nuevo) > 0.004) {
        q('INSERT INTO historial_precios (material_id,usuario_id,precio_anterior,precio_nuevo,motivo) VALUES (?,?,?,?,?)',
          [$mid, user()['id'] ?? null, $ant, $nuevo, $motivo]);
    }
    q('UPDATE materiales SET precio_bs=?, precio_usd=? WHERE id=?', [$nuevo, $usd, $mid]);
}
function wa_link(string $texto): string { return 'https://wa.me/' . WA_NEGOCIO . '?text=' . rawurlencode($texto); }
function adelanto_pct(): int { return max(1, min(100, (int)(conf('adelanto_pct') ?: 10))); }
function km_txt($k): string { return rtrim(rtrim(number_format((float)$k, 2, '.', ''), '0'), '.'); }
function cotizacion_texto(array $c, array $det, array $cli = []): string {
    $l = ["*" . conf('nombre_negocio') . "*", "PROFORMA" . (!empty($c['codigo']) ? " {$c['codigo']}" : '') . " - " . date('d/m/Y', strtotime($c['creado_en']))];
    if ($cli) $l[] = "Cliente: " . trim(($cli['nombre'] ?? '') . ' ' . ($cli['apellido'] ?? '')) . (!empty($cli['telefono']) ? ' · Tel. ' . $cli['telefono'] : '');
    $l[] = "";
    foreach ($det as $d) $l[] = "• {$d['cantidad']} x {$d['nombre']} ({$d['unidad']}) a " . bs($d['precio_unitario']) . " = " . bs($d['subtotal']);
    $l[] = ""; $l[] = "Subtotal: " . bs($c['subtotal']);
    $l[] = "Entrega" . (($c['con_entrega'] && $c['distancia_km'] !== null) ? ' (hasta ' . km_txt($c['distancia_km']) . ' km)' : '') . ": " . ($c['con_entrega'] ? ((float)$c['costo_entrega'] == 0 ? 'GRATIS' : bs($c['costo_entrega'])) : 'Recoge en tienda');
    if ($c['con_entrega'] && $c['direccion_entrega']) $l[] = "Dirección: " . $c['direccion_entrega'];
    $l[] = "*TOTAL: " . bs($c['total']) . "*";
    $l[] = ""; $l[] = "Con el " . adelanto_pct() . "% de adelanto se hará la confirmación del pedido (se paga en tienda).";
    $l[] = "Precios vigentes al día de la proforma, sujetos a disponibilidad de stock.";
    return implode("\n", $l);
}


// ---------- Verificación "No soy un robot" ----------
function captcha_google(): bool { $c = cfg()['captcha']; return $c['site'] !== '' && $c['secret'] !== ''; }
function captcha_widget(): void {
    if (captcha_google()) {
        echo '<div class="mb-3"><div class="g-recaptcha" data-sitekey="' . e(cfg()['captcha']['site']) . '" data-callback="capOk" data-expired-callback="capExp" data-hl="es"></div></div>'
           . '<script src="https://www.google.com/recaptcha/api.js?hl=es" async defer></script>';
        return;
    }
    $_SESSION['cap_t'] = time(); unset($_SESSION['cap_ok']);
    echo '<div class="cap-box mb-3" data-url="' . e(base()) . 'captcha.php"><label class="cap-check"><input type="checkbox" class="cap-input" aria-label="No soy un robot"><span class="cap-mark"><i class="bi bi-check-lg"></i></span><span class="cap-text">No soy un robot</span></label><span class="cap-side"><i class="bi bi-shield-check"></i></span><div class="cap-msg small mt-1"></div>'
       . '<input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0" aria-hidden="true"></div>';
}
function captcha_valid(): bool {
    if (captcha_google()) {
        $resp = $_POST['g-recaptcha-response'] ?? ''; if ($resp === '') return false;
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'timeout' => 8,
            'content' => http_build_query(['secret' => cfg()['captcha']['secret'], 'response' => $resp, 'remoteip' => $_SERVER['REMOTE_ADDR'] ?? ''])]]);
        $r = @file_get_contents('https://www.google.com/recaptcha/api/siteverify', false, $ctx);
        $j = $r ? json_decode($r, true) : null; return !empty($j['success']);
    }
    $ok = !empty($_SESSION['cap_ok']) && (time() - (int)$_SESSION['cap_ok']) < 600 && ($_POST['website'] ?? '') === '';
    unset($_SESSION['cap_ok']);
    return $ok;
}
