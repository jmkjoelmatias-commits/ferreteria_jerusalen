<?php require __DIR__ . '/../../app/helpers.php'; require_role(1);
$a = trim($_GET['accion'] ?? '');
$rows = all('SELECT a.*, u.usuario FROM auditoria a LEFT JOIN usuarios u ON u.id=a.usuario_id ' . ($a ? 'WHERE a.accion LIKE ?' : '') . ' ORDER BY a.id DESC LIMIT 200', $a ? ["%$a%"] : []);
page_header('Auditoría y accesos'); ?>
<form class="row g-2 mb-3"><div class="col-auto"><input name="accion" class="form-control form-control-sm" placeholder="Filtrar acción (login_fallido…)" value="<?= e($a) ?>"></div><div class="col-auto"><button class="btn btn-sm btn-dark">Filtrar</button></div></form>
<div class="card table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Detalle</th><th>IP</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr class="<?= $r['accion']==='login_fallido'?'table-warning':'' ?>"><td><?= e($r['fecha']) ?></td><td><?= e($r['usuario'] ?? '—') ?></td><td><?= e($r['accion']) ?></td><td><?= e($r['detalle']) ?></td><td><?= e($r['ip']) ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php page_footer();
