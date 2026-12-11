<?php require __DIR__ . '/../../app/helpers.php'; require_role(1, 2); if (!puede('reportes')) { page_header('Bienvenido', 'Estas son las funciones que el SuperAdmin habilitó para su cuenta'); echo '<div class="card p-3"><ul class="mb-0">'; foreach (PERMISOS_ADMIN as $k => $v) if (puede($k)) echo '<li>' . e($v[1]) . '</li>'; echo '</ul></div>'; page_footer(); exit; }
$k = [
 'Materiales activos' => val('SELECT COUNT(*) FROM materiales WHERE activo=1'),
 'Cotizaciones pendientes' => val("SELECT COUNT(*) FROM cotizaciones WHERE estado='pendiente'"),
 'Ventas del mes' => bs(val("SELECT COALESCE(SUM(total),0) FROM cotizaciones WHERE estado='confirmada' AND YEAR(creado_en)=YEAR(NOW()) AND MONTH(creado_en)=MONTH(NOW())")),
 'Tipo de cambio' => conf('tipo_cambio'),
];
$bajo = all('SELECT * FROM v_stock_bajo ORDER BY stock');
$top = all("SELECT m.nombre, SUM(d.cantidad) cant, SUM(d.subtotal) monto FROM cotizacion_detalle d JOIN cotizaciones c ON c.id=d.cotizacion_id JOIN materiales m ON m.id=d.material_id WHERE c.estado='confirmada' GROUP BY m.id ORDER BY monto DESC LIMIT 5");
$cats = all('SELECT c.nombre, COALESCE(SUM(m.stock),0) stock FROM categorias c LEFT JOIN materiales m ON m.categoria_id=c.id AND m.activo=1 GROUP BY c.id ORDER BY c.id');
$maxs = max(array_column($cats, 'stock') ?: [1]) ?: 1;
page_header('Dashboard del Administrador', 'Inventario, ventas y alertas de la ferretería'); ?>
<div class="row g-3 mb-4"><?php $ic = ['box-seam','hourglass-split','cash-coin','currency-exchange']; $co = ['primary','warning','success','info']; $i = 0; foreach ($k as $t => $v) { kpi($ic[$i], $t, $v, $co[$i]); $i++; } ?></div>
<div class="row g-4"><div class="col-lg-6"><div class="card p-3"><h5>⚠️ Alertas de stock bajo (<?= count($bajo) ?>)</h5>
<table class="table table-sm mb-0"><thead><tr><th>Material</th><th>Stock</th><th>Mín.</th></tr></thead><tbody><?php foreach ($bajo as $b): ?><tr class="stock-bajo"><td><?= e($b['nombre']) ?></td><td><?= $b['stock'] ?></td><td><?= $b['stock_minimo'] ?></td></tr><?php endforeach; if (!$bajo): ?><tr><td colspan="3" class="text-success">Todo el inventario está sobre el mínimo.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="col-lg-6"><div class="card p-3"><h5>Stock por categoría</h5><?php foreach ($cats as $c): ?><div class="small"><?= e($c['nombre']) ?> <span class="text-muted">(<?= $c['stock'] ?>)</span></div><div class="progress mb-2" style="height:10px"><div class="progress-bar" style="width:<?= round($c['stock']/$maxs*100) ?>%"></div></div><?php endforeach; ?></div></div>
<div class="col-12"><div class="card p-3"><h5>Materiales más vendidos</h5><table class="table table-sm mb-0"><thead><tr><th>Material</th><th>Cantidad</th><th>Monto</th></tr></thead><tbody><?php foreach ($top as $t): ?><tr><td><?= e($t['nombre']) ?></td><td><?= $t['cant'] ?></td><td><?= bs($t['monto']) ?></td></tr><?php endforeach; if (!$top): ?><tr><td colspan="3" class="text-muted">Aún no hay ventas confirmadas.</td></tr><?php endif; ?></tbody></table></div></div></div>
<?php page_footer();
