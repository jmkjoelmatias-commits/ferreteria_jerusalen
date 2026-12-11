<?php require __DIR__ . '/../app/helpers.php'; require_once __DIR__ . '/../app/ia.php'; require_once __DIR__ . '/../app/obras.php'; $u = require_role(3, 4);
$cart = &$_SESSION['cart']; $cart ??= []; $ent = &$_SESSION['cart_ent']; $ent ??= ['con' => 0, 'dir' => '', 'obs' => '', 'cliente' => 0]; $ent += ['lat' => null, 'lng' => null, 'km' => null];
$esVend = $u['rol_id'] === 3; $ctx = &$_SESSION['obra_ctx']; $ctx ??= null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['accion'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if (isset($_POST['con_entrega_form'])) { $ent['con'] = (int)isset($_POST['con_entrega']); $ent['dir'] = trim($_POST['direccion'] ?? ''); $ent['obs'] = trim($_POST['obs'] ?? '');
        $zona = (float)($_POST['zona'] ?? 0); $ent['lat'] = $ent['lng'] = null;
        $ent['km'] = val('SELECT km_hasta FROM tramos_entrega WHERE km_hasta=? LIMIT 1', [$zona]) !== null ? $zona : null; if ($esVend) $ent['cliente'] = (int)($_POST['cliente_id'] ?? 0); }
    if ($a === 'quiero_gratis') { $ent['con'] = 1; flash('Entrega activada. Elija la distancia hasta su domicilio.'); }
    if (($a === 'add' || $a === 'add_ia') && $id) {
        $m = one('SELECT stock FROM materiales WHERE id=? AND activo=1', [$id]); $n = max(1, (int)($_POST['cant'] ?? 1));
        if (!$m || $m['stock'] <= 0) flash('Material no disponible.', 'danger');
        else { $cart[$id] = ['q' => min(($cart[$id]['q'] ?? 0) + $n, (int)$m['stock']), 'ia' => ($cart[$id]['ia'] ?? 0) | ($a === 'add_ia' ? 1 : 0)]; flash('Material agregado.'); }
    } elseif ($a === 'set') {
        foreach ($_POST['cant'] ?? [] as $mid => $n) { $mid = (int)$mid; $n = (int)$n; if (!isset($cart[$mid])) continue; if ($n <= 0) unset($cart[$mid]); else { $st = (int)val('SELECT stock FROM materiales WHERE id=?', [$mid]); $cart[$mid]['q'] = min($n, $st); if ($n > $st) flash("Stock máximo disponible de ese material: $st.", 'warning'); } }
    } elseif ($a === 'del') unset($cart[$id]);
    elseif ($a === 'clear') { $cart = []; $ctx = null; $ent = ['con' => 0, 'dir' => '', 'obs' => '', 'cliente' => 0]; }
    elseif ($a === 'add_falta') { $m = mat_por_codigo($_POST['cod'] ?? ''); $n = max(1, (int)($_POST['cant'] ?? 1)); if ($m && $m['stock'] > 0) { $cart[$m['id']] = ['q' => min(($cart[$m['id']]['q'] ?? 0) + $n, (int)$m['stock']), 'ia' => 1]; flash('Agregado: ' . $m['nombre']); } else flash('Ese material no tiene stock.', 'warning'); }
    elseif ($a === 'cliente_rapido' && $esVend) {
        $n = trim($_POST['nombre'] ?? ''); $ap = trim($_POST['apellido'] ?? ''); $t = trim($_POST['telefono'] ?? '');
        if ($n === '' || !preg_match('/^[67]\d{7}$/', $t)) flash('Ingrese nombre y teléfono boliviano de 8 dígitos.', 'danger');
        else { $us = 'cli' . $t; $ex = one('SELECT id FROM usuarios WHERE usuario=?', [$us]);
            if (!$ex) { q('INSERT INTO usuarios (rol_id,nombre,apellido,usuario,email,telefono,password_hash) VALUES (4,?,?,?,?,?,?)', [$n, $ap ?: '-', $us, "$us@sin-correo.local", $t, password_hash(bin2hex(random_bytes(6)), PASSWORD_BCRYPT)]); $ex = ['id' => db()->lastInsertId()]; }
            $ent['cliente'] = (int)$ex['id']; flash('Cliente seleccionado.'); }
    } elseif ($a === 'guardar') {
        $cid = $esVend ? (int)$ent['cliente'] : $u['id'];
        if (!$cart) flash('La cotización está vacía.', 'danger');
        elseif (!$cid || !val('SELECT COUNT(*) FROM usuarios WHERE id=? AND rol_id=4', [$cid])) flash('Seleccione un cliente.', 'danger');
        elseif ($ent['con'] && $ent['dir'] === '') flash('Indique la dirección de entrega.', 'danger');
        elseif ($ent['con'] && !$ent['km']) flash('Seleccione la distancia de entrega.', 'danger');
        elseif ($ent['con'] && costo_entrega((float)$ent['km'], true) === null) flash('Su domicilio está fuera de la zona de entrega.', 'danger');
        else {
            db()->beginTransaction();
            $sub = 0; $lines = [];
            foreach ($cart as $mid => $it) { $m = one('SELECT precio_bs, stock FROM materiales WHERE id=? AND activo=1 FOR UPDATE', [$mid]); if (!$m) continue; $s = pu($m['precio_bs']) * $it['q']; $sub += $s; $lines[] = [$mid, $it['q'], pu($m['precio_bs']), $s, $it['ia']]; }
            $ce = costo_entrega((float)$ent['km'], (bool)$ent['con'], (float)$sub) ?? 0;
            q('INSERT INTO cotizaciones (codigo,cliente_id,vendedor_id,subtotal,costo_entrega,total,con_entrega,direccion_entrega,distancia_km,entrega_lat,entrega_lng,observacion,origen,descripcion_obra,obra_tipo,obra_params,obra_opcion) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', ['TMP' . bin2hex(random_bytes(4)), $cid, $esVend ? $u['id'] : null, $sub, $ce, $sub + $ce, (int)$ent['con'], $ent['dir'] ?: null, $ent['con'] ? $ent['km'] : null, $ent['con'] ? $ent['lat'] : null, $ent['con'] ? $ent['lng'] : null, $ent['obs'] ?: null, $ctx['origen'] ?? 'manual', $ctx['desc'] ?? null, $ctx['tipo'] ?? null, $ctx ? json_encode($ctx['params']) : null, $ctx['opcion'] ?? null]);
            $cotid = (int)db()->lastInsertId(); q('UPDATE cotizaciones SET codigo=? WHERE id=?', [sprintf('COT-%06d', $cotid), $cotid]);
            foreach ($lines as [$mid, $cant, $pu, $s, $ia]) q('INSERT INTO cotizacion_detalle (cotizacion_id,material_id,cantidad,precio_unitario,subtotal,sugerido_ia) VALUES (?,?,?,?,?,?)', [$cotid, $mid, $cant, $pu, $s, $ia]);
            db()->commit(); audit('cotizacion_creada', "id=$cotid"); $cart = []; $ctx = null; $ent = ['con' => 0, 'dir' => '', 'obs' => '', 'cliente' => 0];
            flash('Cotización registrada como PENDIENTE.'); redirect('cotizacion.php?id=' . $cotid);
        }
    }
    if (($_POST['volver'] ?? '') === 'catalogo') redirect('catalogo.php' . (!empty($_POST['qs']) ? '?' . ltrim($_POST['qs'], '?') : ''));
    redirect('cotizar.php' . (isset($_POST['q']) && $_POST['q'] !== '' ? '?q=' . urlencode($_POST['q']) : ''));
}
function cart_items(array $cart): array { if (!$cart) return []; $in = implode(',', array_map('intval', array_keys($cart))); $o = []; foreach (all("SELECT m.*, c.nombre categoria FROM materiales m JOIN categorias c ON c.id=m.categoria_id WHERE m.id IN ($in)") as $m) { $m['cant'] = $cart[$m['id']]['q']; $o[] = $m; } return $o; }
// Datos de vista
$items = []; $sub = 0;
if ($cart) { $in = implode(',', array_map('intval', array_keys($cart))); foreach (all("SELECT m.*, c.nombre categoria FROM materiales m JOIN categorias c ON c.id=m.categoria_id WHERE m.id IN ($in)") as $m) { $m['cant'] = $cart[$m['id']]['q']; $m['sub'] = $m['cant'] * pu($m['precio_bs']); $m['ia'] = $cart[$m['id']]['ia']; $sub += $m['sub']; $items[] = $m; } }
$ce = $ent['km'] ? costo_entrega((float)$ent['km'], (bool)$ent['con'], (float)$sub) : 0.0; $gratis = entrega_gratis_aplica((float)$sub); $rg = regla_entrega(); $fuera = $ent['con'] && $ent['km'] && $ce === null; $sinKm = $ent['con'] && !$ent['km']; $ce ??= 0; $total = $sub + $ce; $tramos = all('SELECT km_desde,km_hasta,costo FROM tramos_entrega ORDER BY km_desde');
$recs = $items ? ia_recomendar(array_column($items, 'id')) : []; $falt = faltantes($items);
$bq = trim($_GET['q'] ?? ''); $res = [];
if ($bq !== '') $res = all("SELECT m.*, c.nombre categoria FROM materiales m JOIN categorias c ON c.id=m.categoria_id WHERE m.activo=1 AND m.stock>0 AND (m.nombre LIKE ? OR c.nombre LIKE ? OR m.etiquetas LIKE ?) ORDER BY c.id, m.nombre LIMIT 20", ["%$bq%", "%$bq%", "%$bq%"]);
$clientes = $esVend ? all("SELECT id,nombre,apellido,telefono FROM usuarios WHERE rol_id=4 AND estado='activo' ORDER BY nombre") : [];
page_header('Cotizar', 'Revise su lista, complete la entrega y registre la proforma'); ?>
<?php if ($ctx): ?><div class="alert alert-info d-flex justify-content-between align-items-center"><div><i class="bi bi-bricks"></i> <strong>Cotización por obra:</strong> <?= e($ctx['desc']) ?></div><a class="btn btn-sm btn-outline-primary" href="obra.php">Cambiar obra</a></div><?php endif; ?>
<div class="row g-4"><div class="col-lg-5">
<a class="btn btn-outline-primary w-100 mb-3" href="catalogo.php"><i class="bi bi-arrow-left"></i> Seguir agregando desde el catálogo</a>
<?php if ($falt && $items): ?><div class="card p-3 mb-3"><h5><i class="bi bi-lightbulb text-primary"></i> Te recomendamos llevar también</h5><p class="small text-muted mb-2">Es solo una sugerencia, usted decide si lo agrega.</p>
<?php foreach ($falt as $f): $fm = mat_por_codigo($f['cod']); ?><form method="post" class="d-flex gap-2 align-items-center border-top py-2"><?= csrf_field() ?><input type="hidden" name="accion" value="add_falta"><input type="hidden" name="cod" value="<?= e($f['cod']) ?>"><input type="hidden" name="cant" value="<?= (int)$f['cant'] ?>"><?php if ($fm) echo mat_img($fm, 'mat-thumb'); ?><div class="small flex-fill"><?= e($f['msg']) ?></div><button class="btn btn-sm btn-outline-primary text-nowrap">Agregar <?= (int)$f['cant'] ?> <?= $fm ? e($fm['unidad']) : '' ?></button></form><?php endforeach; ?></div><?php endif; ?>
<?php if ($recs): ?><div class="card p-3 border-warning"><h5><i class="bi bi-cpu text-warning"></i> Recomendaciones de IA</h5><p class="small text-muted">Materiales que normalmente se llevan junto con los que ya elegiste.</p>
<?php foreach ($recs as $r): ?><form method="post" class="d-flex gap-2 align-items-center border-bottom py-2"><?= csrf_field() ?><input type="hidden" name="accion" value="add_ia"><input type="hidden" name="id" value="<?= $r['id'] ?>"><?= mat_img($r, 'mat-thumb') ?><div class="small flex-fill lh-sm"><strong><?= e($r['nombre']) ?></strong><br><?= bs($r['precio_bs']) ?> · <span class="text-muted">afinidad <?= round($r['score'] * 100) ?>%</span><?php if (!empty($r['razon'])): ?><br><span class="text-success"><i class="bi bi-people"></i> <?= e($r['razon']) ?></span><?php endif; ?></div><input type="number" name="cant" value="1" min="1" class="form-control form-control-sm" style="width:68px"><button class="btn btn-sm btn-warning">+</button></form><?php endforeach; ?></div><?php endif; ?></div>
<div class="col-lg-7"><div class="card p-3"><h5><i class="bi bi-receipt"></i> Detalle de la cotización</h5>
<?php if (!$items): ?><p class="text-muted mb-0">Aún no agregó materiales. Escójalos en el <a href="catalogo.php">catálogo</a> o <a href="obra.php">cotice una obra completa</a>.</p><?php else: ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="set"><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th></th><th>Material</th><th class="text-end">P. unit.</th><th style="width:90px">Cant.</th><th class="text-end">Subtotal</th><th></th></tr></thead><tbody>
<?php foreach ($items as $i): ?><tr><td style="width:56px"><?= mat_img($i, 'mat-thumb') ?></td><td><?= e($i['nombre']) ?><?= $i['ia'] ? ' <span class="badge bg-warning text-dark">IA</span>' : '' ?><div class="small text-muted"><?= e($i['medidas']) ?></div></td><td class="text-end"><?= bs(pu($i['precio_bs'])) ?></td><td><input type="number" min="0" max="<?= $i['stock'] ?>" name="cant[<?= $i['id'] ?>]" value="<?= $i['cant'] ?>" class="form-control form-control-sm"></td><td class="text-end"><?= bs($i['sub']) ?></td>
<td><button form="del<?= $i['id'] ?>" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></td></tr><?php endforeach; ?></tbody></table></div><button class="btn btn-sm btn-outline-secondary">Actualizar cantidades</button></form>
<?php foreach ($items as $i): ?><form id="del<?= $i['id'] ?>" method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="del"><input type="hidden" name="id" value="<?= $i['id'] ?>"></form><?php endforeach; ?>
<hr>
<?php if ($gratis): ?><div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap gap-2"><div><i class="bi bi-truck"></i> <strong>¡Entrega gratis!</strong> Su cotización supera <?= bs($rg['desde']) ?>: llevamos sin costo hasta <?= km_txt($rg['km']) ?> km. Pasado ese radio se suma <?= bs($rg['extra']) ?> por km adicional.</div><?php if (!$ent['con']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="quiero_gratis"><button class="btn btn-success btn-sm">Quiero entrega gratis</button></form><?php endif; ?></div>
<?php elseif ($sub > 0): ?><p class="small text-muted"><i class="bi bi-truck"></i> Con una cotización de <?= bs($rg['desde']) ?> o más, la entrega es gratis hasta <?= km_txt($rg['km']) ?> km. Le faltan <?= bs($rg['desde'] - $sub) ?>.</p><?php endif; ?>
<form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="con_entrega_form" value="1"><input type="hidden" name="accion" value="recalcular">
<?php if ($esVend): ?><div class="col-12"><label class="form-label small mb-0">Cliente</label><select name="cliente_id" class="form-select form-select-sm"><option value="0">— Seleccione —</option><?php foreach ($clientes as $c): ?><option value="<?= $c['id'] ?>" <?= $ent['cliente']==$c['id']?'selected':'' ?>><?= e($c['nombre'].' '.$c['apellido'].' · '.$c['telefono']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
<div class="col-12 form-check form-switch ms-2"><input class="form-check-input" type="checkbox" name="con_entrega" id="ce" <?= $ent['con'] ? 'checked' : '' ?>><label for="ce" class="form-check-label">Llevar los materiales a mi domicilio</label></div>
<div class="col-12" id="bloque-entrega" style="<?= $ent['con'] ? '' : 'display:none' ?>">
<input name="direccion" class="form-control form-control-sm mb-2" placeholder="Dirección de entrega (zona, calle, número)" value="<?= e($ent['dir']) ?>">
<label class="form-label small mb-0">Distancia desde la tienda hasta su domicilio</label>
<select name="zona" class="form-select form-select-sm"><option value="0">— Seleccione —</option><?php foreach ($tramos as $t): $a = rtrim(rtrim(number_format($t['km_desde'], 2, '.', ''), '0'), '.'); $h = rtrim(rtrim(number_format($t['km_hasta'], 2, '.', ''), '0'), '.'); ?><option value="<?= $t['km_hasta'] ?>" <?= (float)$ent['km'] === (float)$t['km_hasta'] ? 'selected' : '' ?>><?= $a ?> a <?= $h ?> km · <?= $gratis ? (($t['km_hasta'] <= $rg['km']) ? 'GRATIS' : bs(round(($t['km_hasta'] - $rg['km']) * $rg['extra']))) : bs($t['costo']) ?></option><?php endforeach; ?></select></div>
<div class="col-12"><input name="obs" class="form-control form-control-sm" placeholder="Observaciones (opcional)" value="<?= e($ent['obs']) ?>"></div>
<div class="col-12"><button class="btn btn-sm btn-outline-primary">Calcular entrega</button></div>
</form>
<table class="table table-sm mt-3 mb-2"><tr><td>Subtotal</td><td class="text-end"><?= bs($sub) ?></td></tr><tr><td>Entrega <?= $ent['con'] ? ($ent['km'] ? '(hasta ' . rtrim(rtrim(number_format($ent['km'], 2, '.', ''), '0'), '.') . ' km)' : '(falta elegir la distancia)') : '(recoge en tienda)' ?></td><td class="text-end"><?= $fuera ? 'Fuera de zona' : (($ent['con'] && $ent['km'] && $ce == 0) ? '<span class="text-success fw-semibold">GRATIS</span>' : bs($ce)) ?></td></tr><tr class="fw-bold fs-5"><td>TOTAL</td><td class="text-end"><?= bs($total) ?></td></tr></table><p class="small text-muted">Con el <?= adelanto_pct() ?>% de adelanto se hará la confirmación del pedido (se paga en tienda).</p>
<div class="d-flex gap-2 flex-wrap"><form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="guardar"><button class="btn btn-success"><i class="bi bi-check2-circle"></i> Registrar proforma</button></form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="clear"><button class="btn btn-outline-secondary">Vaciar</button></form></div><?php endif; ?></div>
<?php if ($esVend): ?><div class="card p-3 mt-3"><h6>Cliente nuevo (rápido)</h6><form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="accion" value="cliente_rapido"><div class="col-4"><input name="nombre" class="form-control form-control-sm" placeholder="Nombre" required></div><div class="col-4"><input name="apellido" class="form-control form-control-sm" placeholder="Apellido"></div><div class="col-4"><input name="telefono" class="form-control form-control-sm" placeholder="Teléfono" maxlength="8" required></div><div class="col-12"><button class="btn btn-sm btn-outline-dark">Registrar y seleccionar</button></div></form></div><?php endif; ?></div></div>
<?php page_footer();
