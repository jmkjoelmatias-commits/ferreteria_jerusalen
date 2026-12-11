<?php require __DIR__ . '/../../app/helpers.php'; $u = require_role(4);
$mias = all('SELECT * FROM cotizaciones WHERE cliente_id=? ORDER BY id DESC LIMIT 5', [$u['id']]);
page_header('Mi panel'); ?>
<div class="hero mb-4"><h3>Hola, <?= e($u['nombre']) ?> 👋</h3><p>Cuéntanos qué vas a construir y te armamos tres presupuestos con todos los materiales.</p><a class="btn btn-warning" href="../obra.php"><i class="bi bi-bricks"></i> Cotizar mi obra</a> <a class="btn btn-outline-light" href="../plano.php"><i class="bi bi-file-earmark-image"></i> Cotizar con mi plano</a></div>
<div class="row g-3 mb-4">
<div class="col-md-4"><a class="card tile" href="../catalogo.php"><div class="ico"><i class="bi bi-grid"></i></div><h5>Catálogo y compra</h5><p class="text-muted small mb-0">Elige tus materiales, mira tu lista al costado y cotiza.</p></a></div>
<div class="col-md-4"><a class="card tile" href="../obra.php"><div class="ico"><i class="bi bi-bricks"></i></div><h5>Cotizar mi obra</h5><p class="text-muted small mb-0">Dinos qué vas a construir y armamos tu lista.</p></a></div>
<div class="col-md-4"><a class="card tile" href="../cotizaciones.php"><div class="ico"><i class="bi bi-clock-history"></i></div><h5>Mi historial</h5><p class="text-muted small mb-0">Revisa, descarga el PDF y confirma por WhatsApp.</p></a></div></div>
<div class="card p-3"><h5>Últimas cotizaciones</h5><table class="table table-sm align-middle mb-0"><tbody><?php foreach ($mias as $c): ?><tr><td><a href="../cotizacion.php?id=<?= $c['id'] ?>" class="fw-semibold"><?= e($c['codigo']) ?></a><div class="small text-muted"><?= e($c['descripcion_obra'] ?: 'Compra del catálogo') ?></div></td><td><?= e($c['creado_en']) ?></td><td><?= badge_estado($c['estado']) ?></td><td class="text-end fw-semibold"><?= bs($c['total']) ?></td></tr><?php endforeach; if (!$mias): ?><tr><td class="text-muted">Aún no tiene cotizaciones.</td></tr><?php endif; ?></tbody></table></div>
<?php page_footer();
