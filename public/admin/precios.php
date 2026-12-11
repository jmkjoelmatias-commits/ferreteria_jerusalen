<?php require __DIR__ . '/../../app/helpers.php'; require_perm('tipo_cambio', 'entrega', 'negocio');
$mapa = ['tc' => 'tipo_cambio', 'negocio' => 'negocio', 'tramo_add' => 'entrega', 'tramo_del' => 'entrega'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['accion'] ?? '';
    if (isset($mapa[$a]) && !puede($mapa[$a])) { flash('No tiene permiso para esta función.', 'danger'); redirect('admin/precios.php'); }
    if ($a === 'tc') {
        $tc = round((float)str_replace(',', '.', $_POST['tc']), 4);
        if ($tc <= 0) flash('Tipo de cambio inválido.', 'danger');
        else {
            db()->beginTransaction(); set_conf('tipo_cambio', (string)$tc); $n = 0;
            foreach (all('SELECT id,precio_usd FROM materiales WHERE precio_usd IS NOT NULL') as $m) { cambiar_precio($m['id'], round($m['precio_usd'] * $tc, 2), (float)$m['precio_usd'], 'Tipo de cambio ' . $tc); $n++; }
            db()->commit(); audit('tipo_cambio', (string)$tc); flash("Tipo de cambio actualizado. Precios recalculados: $n materiales con precio en USD.");
        }
    } elseif ($a === 'negocio') { set_conf('nombre_negocio', trim($_POST['nombre_negocio'] ?? '')); audit('datos_negocio'); flash('Datos del negocio guardados.'); }
    elseif ($a === 'regla') {
        [$d, $k, $x, $ad] = [(float)$_POST['desde'], (float)$_POST['km'], (float)$_POST['extra'], (float)$_POST['adelanto']];
        if ($d < 0 || $k < 0 || $x < 0 || $ad < 1 || $ad > 100) flash('Revise los valores ingresados.', 'danger');
        else { set_conf('entrega_gratis_desde', (string)round($d)); set_conf('entrega_gratis_km', (string)$k); set_conf('entrega_extra_km', (string)round($x)); set_conf('adelanto_pct', (string)round($ad)); audit('regla_entrega'); flash('Condiciones guardadas.'); }
    }
    elseif ($a === 'tramo_add') {
        [$d, $h, $c] = [(float)$_POST['desde'], (float)$_POST['hasta'], (float)$_POST['costo']];
        if ($h < $d || $c < 0) flash('Tramo inválido.', 'danger'); else { q('INSERT INTO tramos_entrega (km_desde,km_hasta,costo) VALUES (?,?,?)', [$d, $h, $c]); flash('Tramo agregado.'); }
    } elseif ($a === 'tramo_del') { q('DELETE FROM tramos_entrega WHERE id=?', [(int)$_POST['id']]); flash('Tramo eliminado.'); }
    redirect('admin/precios.php');
}
$tr = all('SELECT * FROM tramos_entrega ORDER BY km_desde');
page_header('Precios, tipo de cambio y entrega'); ?>
<div class="row g-4"><div class="col-lg-4"><?php if (puede('tipo_cambio')): ?><div class="card p-3"><h5>Tipo de cambio</h5><p class="small text-muted">Al cambiarlo se recalculan los materiales que tienen precio base en USD y queda registro en el historial.</p>
<form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="accion" value="tc"><input name="tc" class="form-control" value="<?= e(conf('tipo_cambio')) ?>"><button class="btn btn-primary">Actualizar</button></form></div>
<?php endif; if (puede('negocio')): ?><div class="card p-3 mt-3"><h5>Datos del negocio</h5><form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="negocio"><div class="mb-2"><label class="form-label small mb-0">Nombre del negocio</label><input name="nombre_negocio" class="form-control form-control-sm" value="<?= e(conf('nombre_negocio')) ?>"></div><button class="btn btn-primary btn-sm">Guardar</button></form></div><?php endif; ?></div>
<div class="col-lg-8"><?php if (puede('entrega')): ?><div class="card p-3 mb-3"><h5>Entrega gratis y adelanto</h5><p class="small text-muted">Cuando la cotización supera el monto mínimo, la entrega es gratis dentro del radio indicado. Pasado ese radio se cobra un adicional por cada kilómetro. El adelanto es el porcentaje que el cliente paga para confirmar su pedido.</p>
<form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="accion" value="regla"><div class="col-md-3"><label class="form-label small mb-0">Compra mínima (Bs.)</label><input name="desde" type="number" min="0" class="form-control form-control-sm" value="<?= e(regla_entrega()['desde']) ?>"></div><div class="col-md-3"><label class="form-label small mb-0">Radio gratis (km)</label><input name="km" type="number" step="0.5" min="0" class="form-control form-control-sm" value="<?= e(regla_entrega()['km']) ?>"></div><div class="col-md-3"><label class="form-label small mb-0">Adicional por km (Bs.)</label><input name="extra" type="number" min="0" class="form-control form-control-sm" value="<?= e(regla_entrega()['extra']) ?>"></div><div class="col-md-3"><label class="form-label small mb-0">Adelanto (%)</label><input name="adelanto" type="number" min="1" max="100" class="form-control form-control-sm" value="<?= e(adelanto_pct()) ?>"></div><div class="col-12"><button class="btn btn-primary btn-sm">Guardar</button></div></form></div><div class="card p-3"><h5>Costo de llevar los materiales según la distancia</h5>
<p class="small text-muted">El cliente elige la distancia desde la tienda hasta su domicilio y se le cobra el costo de ese tramo.</p>
<table class="table table-sm"><thead><tr><th>Desde (km)</th><th>Hasta (km)</th><th>Costo (Bs.)</th><th></th></tr></thead><tbody>
<?php foreach ($tr as $t): ?><tr><td><?= rtrim(rtrim(number_format($t['km_desde'], 2, '.', ''), '0'), '.') ?> km</td><td><?= rtrim(rtrim(number_format($t['km_hasta'], 2, '.', ''), '0'), '.') ?> km</td><td><?= bs($t['costo']) ?></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="tramo_del"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-sm btn-outline-danger">Quitar</button></form></td></tr><?php endforeach; ?></tbody></table>
<form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="accion" value="tramo_add"><div class="col"><input type="number" step="0.01" min="0" name="desde" class="form-control form-control-sm" placeholder="Desde (km)" required></div><div class="col"><input type="number" step="0.01" min="0" name="hasta" class="form-control form-control-sm" placeholder="Hasta (km)" required></div><div class="col"><input type="number" step="1" min="0" name="costo" class="form-control form-control-sm" placeholder="Costo (Bs.)" required></div><div class="col-auto"><button class="btn btn-sm btn-success">Agregar tramo</button></div></form>
<p class="small text-muted mt-2 mb-0">Más allá del último tramo no se ofrece entrega. Los tramos cargados son de ejemplo: ajústelos a las tarifas reales.</p></div><?php endif; ?>
</div></div>
<?php page_footer();
