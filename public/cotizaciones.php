<?php require __DIR__ . '/../app/helpers.php'; $u = require_role(3, 4);
$est = $_GET['estado'] ?? ''; $bq = trim($_GET['q'] ?? ''); $d1 = $_GET['desde'] ?? ''; $d2 = $_GET['hasta'] ?? ''; $og = $_GET['origen'] ?? '';
$w = []; $p = [];
if ($u['rol_id'] === 4) { $w[] = 'c.cliente_id=?'; $p[] = $u['id']; }
if (in_array($est, ['pendiente', 'confirmada', 'anulada'], true)) { $w[] = 'c.estado=?'; $p[] = $est; }
if (in_array($og, ['manual', 'obra', 'mensaje'], true)) { $w[] = 'c.origen=?'; $p[] = $og; }
if ($bq !== '') { $w[] = "(c.codigo LIKE ? OR c.descripcion_obra LIKE ? OR CONCAT(cl.nombre,' ',cl.apellido) LIKE ?)"; array_push($p, "%$bq%", "%$bq%", "%$bq%"); }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d1)) { $w[] = 'DATE(c.creado_en)>=?'; $p[] = $d1; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d2)) { $w[] = 'DATE(c.creado_en)<=?'; $p[] = $d2; }
$rows = all("SELECT c.*, CONCAT(cl.nombre,' ',cl.apellido) cliente, (SELECT COUNT(*) FROM cotizacion_detalle d WHERE d.cotizacion_id=c.id) n_items FROM cotizaciones c JOIN usuarios cl ON cl.id=c.cliente_id" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY c.id DESC LIMIT 300', $p);
$tot = array_sum(array_map(fn($r) => $r['estado'] === 'confirmada' ? $r['total'] : 0, $rows));
page_header($u['rol_id'] === 4 ? 'Mis cotizaciones' : 'Historial de cotizaciones', 'Todas las cotizaciones quedan guardadas con su obra, materiales y precios del momento'); ?>
<form class="card p-3 mb-3"><div class="row g-2 align-items-end">
<div class="col-md-3"><label class="form-label small mb-1">Buscar</label><input name="q" value="<?= e($bq) ?>" class="form-control form-control-sm" placeholder="Código, obra o cliente"></div>
<div class="col-6 col-md-2"><label class="form-label small mb-1">Estado</label><select name="estado" class="form-select form-select-sm"><?php foreach (['' => 'Todos', 'pendiente' => 'Pendiente', 'confirmada' => 'Confirmada', 'anulada' => 'Anulada'] as $k => $l): ?><option value="<?= $k ?>" <?= $est === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
<div class="col-6 col-md-2"><label class="form-label small mb-1">Origen</label><select name="origen" class="form-select form-select-sm"><?php foreach (['' => 'Todos', 'obra' => 'Por obra', 'mensaje' => 'Por mensaje', 'manual' => 'Manual'] as $k => $l): ?><option value="<?= $k ?>" <?= $og === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
<div class="col-6 col-md-2"><label class="form-label small mb-1">Desde</label><input type="date" name="desde" value="<?= e($d1) ?>" class="form-control form-control-sm"></div>
<div class="col-6 col-md-2"><label class="form-label small mb-1">Hasta</label><input type="date" name="hasta" value="<?= e($d2) ?>" class="form-control form-control-sm"></div>
<div class="col-md-1"><button class="btn btn-sm btn-primary w-100">Filtrar</button></div></div></form>
<div class="small text-muted mb-2"><?= count($rows) ?> cotización(es) · Confirmadas: <strong><?= bs($tot) ?></strong></div>
<div class="card table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Código</th><th>Obra / detalle</th><?php if ($u['rol_id'] === 3): ?><th>Cliente</th><?php endif; ?><th>Fecha</th><th>Estado</th><th class="text-end">Total</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $c): ?><tr><td class="fw-semibold"><?= e($c['codigo']) ?></td><td><?= $c['descripcion_obra'] ? e($c['descripcion_obra']) : '<span class="text-muted">Compra del catálogo</span>' ?><div class="small text-muted"><?= $c['n_items'] ?> materiales<?= $c['origen'] === 'mensaje' ? ' · interpretada de un mensaje' : '' ?></div></td><?php if ($u['rol_id'] === 3): ?><td><?= e($c['cliente']) ?></td><?php endif; ?>
<td class="small"><?= e(date('d/m/Y H:i', strtotime($c['creado_en']))) ?></td><td><?= badge_estado($c['estado']) ?></td><td class="text-end fw-semibold"><?= bs($c['total']) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="cotizacion.php?id=<?= $c['id'] ?>">Ver</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="text-muted p-4 text-center">No hay cotizaciones con esos filtros.</td></tr><?php endif; ?></tbody></table></div>
<?php page_footer();
