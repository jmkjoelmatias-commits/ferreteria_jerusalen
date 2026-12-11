<?php require __DIR__ . '/../../app/helpers.php'; require_perm('historial');
$mid = (int)($_GET['material'] ?? 0);
$rows = all('SELECT h.*, m.nombre, m.codigo, u.usuario FROM historial_precios h JOIN materiales m ON m.id=h.material_id LEFT JOIN usuarios u ON u.id=h.usuario_id ' . ($mid ? 'WHERE h.material_id=?' : '') . ' ORDER BY h.id DESC LIMIT 300', $mid ? [$mid] : []);
$mats = all('SELECT id,codigo,nombre FROM materiales ORDER BY nombre');
page_header('Historial de precios'); ?>
<form class="row g-2 mb-3"><div class="col-auto"><select name="material" class="form-select form-select-sm"><option value="0">Todos los materiales</option><?php foreach ($mats as $m): ?><option value="<?= $m['id'] ?>" <?= $mid==$m['id']?'selected':'' ?>><?= e($m['nombre']) ?></option><?php endforeach; ?></select></div><div class="col-auto"><button class="btn btn-sm btn-dark">Ver</button></div></form>
<div class="card table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Fecha</th><th>Material</th><th class="text-end">Anterior</th><th class="text-end">Nuevo</th><th>Variación</th><th>Motivo</th><th>Usuario</th></tr></thead><tbody>
<?php foreach ($rows as $r): $v = $r['precio_anterior'] > 0 ? ($r['precio_nuevo'] - $r['precio_anterior']) / $r['precio_anterior'] * 100 : 0; ?>
<tr><td><?= e($r['fecha']) ?></td><td><?= e($r['nombre']) ?></td><td class="text-end"><?= bs(pu($r['precio_anterior'])) ?></td><td class="text-end"><?= bs(pu($r['precio_nuevo'])) ?></td><td class="<?= $v >= 0 ? 'text-danger' : 'text-success' ?>"><?= ($v >= 0 ? '+' : '') . number_format($v, 1) ?>%</td><td><?= e($r['motivo']) ?></td><td><?= e($r['usuario'] ?? '—') ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="text-muted">Aún no hay cambios de precio registrados.</td></tr><?php endif; ?></tbody></table></div>
<?php page_footer();
