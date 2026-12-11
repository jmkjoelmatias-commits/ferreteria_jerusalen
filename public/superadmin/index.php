<?php require __DIR__ . '/../../app/helpers.php'; require_role(1);
$k = [
 'Usuarios activos' => val("SELECT COUNT(*) FROM usuarios WHERE estado='activo'"),
 'Administradores' => val("SELECT COUNT(*) FROM usuarios WHERE rol_id=2"),
 'Vendedores' => val("SELECT COUNT(*) FROM usuarios WHERE rol_id=3"),
 'Clientes' => val("SELECT COUNT(*) FROM usuarios WHERE rol_id=4"),
];
page_header('Panel del SuperAdmin', 'Usuarios, roles y accesos'); ?>
<div class="row g-3 mb-4"><?php $ic = ['people','person-gear','person-badge','person']; $co = ['primary','success','warning','info']; $i = 0; foreach ($k as $t => $v) { kpi($ic[$i], $t, $v, $co[$i]); $i++; } ?></div>
<div class="row g-3">
<div class="col-md-6"><div class="card p-3 h-100"><h5>Usuarios y roles</h5><p>Crear cuentas de personal, cambiar roles, bloquear o activar usuarios y restablecer contraseñas.</p><a class="btn btn-primary" href="usuarios.php">Gestionar usuarios</a></div></div>
<div class="col-md-6"><div class="card p-3 h-100"><h5>Seguridad y accesos</h5><p>Quién ingresó, intentos fallidos y acciones realizadas.</p><a class="btn btn-primary" href="auditoria.php">Ver auditoría</a></div></div>
</div>
<?php page_footer();
