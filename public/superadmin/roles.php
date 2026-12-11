<?php require __DIR__ . '/../../app/helpers.php'; require_role(1);
$perm = [
 'Gestionar usuarios y roles'           => [1,0,0,0],
 'Seguridad, accesos y auditoría'       => [1,0,0,0],
 'Catálogo e inventario (CRUD)'         => [1,2,0,0],
 'Precios, tipo de cambio y entrega'    => [1,2,0,0],
 'Reportes, dashboard y alertas'        => [1,2,0,0],
 'Historial de precios'                 => [1,2,0,0],
 'Consultar catálogo'                   => [0,1,1,1],
 'Atender cotizaciones y ventas'        => [0,0,1,0],
 'Recomendaciones de IA'                => [0,0,1,1],
 'Solicitar cotización propia'          => [0,0,0,1],
 'Generar PDF y enviar por WhatsApp'    => [0,0,1,1],
 'Registrarse / iniciar sesión'         => [1,1,1,1],
];
$roles = all('SELECT r.*, (SELECT COUNT(*) FROM usuarios u WHERE u.rol_id=r.id) n FROM roles r ORDER BY id');
page_header('Roles y permisos'); ?>
<div class="row g-3 mb-4"><?php foreach ($roles as $r): ?><div class="col-md-3"><div class="card p-3 h-100"><h5><?= e($r['nombre']) ?></h5><p class="small"><?= e($r['descripcion']) ?></p><span class="badge bg-secondary"><?= $r['n'] ?> usuario(s)</span></div></div><?php endforeach; ?></div>
<div class="card table-responsive"><table class="table table-sm text-center mb-0"><thead><tr><th class="text-start">Permiso</th><?php foreach ($roles as $r): ?><th><?= e($r['nombre']) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($perm as $n => $v): ?><tr><td class="text-start"><?= e($n) ?></td><?php foreach ($v as $x): ?><td><?= $x === 2 ? '⚙️ según cuenta' : ($x ? '✅' : '—') ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
<p class="text-muted small mt-2">"según cuenta": el SuperAdmin decide, al crear o editar cada Administrador, si puede o no modificar precios y materiales. Para cambiar el rol de una persona vaya a Usuarios.</p>
<?php page_footer();
