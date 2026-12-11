<?php require __DIR__ . '/../app/helpers.php'; require_once __DIR__ . '/../app/pdf.php'; $u = require_role(2, 3, 4);
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$c = one('SELECT * FROM cotizaciones WHERE id=?', [$id]);
if (!$c || ($u['rol_id'] === 4 && (int)$c['cliente_id'] !== $u['id'])) { http_response_code(404); render_error('No encontrada', 'La cotización no existe o no tiene acceso.'); }
$cli = one('SELECT nombre,apellido,telefono FROM usuarios WHERE id=?', [$c['cliente_id']]);
require_once __DIR__ . '/../app/obras.php';
$det = all('SELECT d.*, m.nombre, m.unidad, m.imagen, m.medidas, m.codigo, m.stock, m.precio_bs AS precio_actual, c2.nombre AS categoria FROM cotizacion_detalle d JOIN categorias c2 ON c2.id=(SELECT categoria_id FROM materiales WHERE id=d.material_id)  JOIN materiales m ON m.id=d.material_id WHERE d.cotizacion_id=? ORDER BY d.id', [$id]);
if (isset($_GET['pdf'])) { header('Content-Type: application/pdf'); header('Content-Disposition: inline; filename="' . $c['codigo'] . '.pdf"'); echo cotizacion_pdf($c, $det, $cli); exit; }
$texto = cotizacion_texto($c, $det, $cli);
$wa = wa_link($texto); // siempre al WhatsApp de la empresa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $u['rol_id'] !== 2) {
    $a = $_POST['accion'] ?? '';
    if ($c['estado'] === 'pendiente' && $a === 'confirmar') {
        db()->beginTransaction(); $ok = true;
        foreach ($det as $d) { $st = (int)val('SELECT stock FROM materiales WHERE id=? FOR UPDATE', [$d['material_id']]); if ($st < $d['cantidad']) { $ok = false; flash("Stock insuficiente de {$d['nombre']} (disponible: $st).", 'danger'); break; } }
        if ($ok) { foreach ($det as $d) q('UPDATE materiales SET stock=stock-? WHERE id=?', [$d['cantidad'], $d['material_id']]);
            q("UPDATE cotizaciones SET estado='confirmada', confirmada_en=NOW(), enviado_whatsapp=1, vendedor_id=COALESCE(vendedor_id,?) WHERE id=?", [$u['rol_id'] === 3 ? $u['id'] : null, $id]);
            db()->commit(); audit('cotizacion_confirmada', $c['codigo']); flash('Cotización confirmada. Stock actualizado.'); redirect($wa); }
        db()->rollBack();
    } elseif ($c['estado'] === 'pendiente' && $a === 'anular') { q("UPDATE cotizaciones SET estado='anulada' WHERE id=?", [$id]); audit('cotizacion_anulada', $c['codigo']); flash('Cotización anulada.', 'warning'); }
    elseif ($a === 'duplicar' && $u['rol_id'] !== 2) {
        $cart = []; foreach ($det as $d) if ($d['stock'] > 0) $cart[$d['material_id']] = ['q' => min($d['cantidad'], (int)$d['stock']), 'ia' => (int)$d['sugerido_ia']];
        $_SESSION['cart'] = $cart; $_SESSION['cart_ent'] = ['con' => (int)$c['con_entrega'], 'dir' => (string)$c['direccion_entrega'], 'lat' => $c['entrega_lat'], 'lng' => $c['entrega_lng'], 'km' => $c['distancia_km'], 'obs' => '', 'cliente' => $u['rol_id'] === 3 ? (int)$c['cliente_id'] : 0];
        $_SESSION['obra_ctx'] = $c['obra_params'] ? ['origen' => $c['origen'], 'tipo' => $c['obra_tipo'], 'params' => json_decode($c['obra_params'], true), 'opcion' => $c['obra_opcion'], 'desc' => $c['descripcion_obra']] : null;
        flash('Cotización duplicada con los precios de hoy. Revise y registre.'); redirect('cotizar.php');
    }
    elseif ($a === 'wa') { q('UPDATE cotizaciones SET enviado_whatsapp=1 WHERE id=?', [$id]); redirect($wa); }
    redirect('cotizacion.php?id=' . $id);
}
$falt = [];
$camb = 0; foreach ($det as $d) if (abs(pu($d['precio_actual']) - $d['precio_unitario']) > 0.004) $camb++;
page_header('Proforma ' . $c['codigo'], $c['descripcion_obra'] ?: 'Proforma de materiales'); ?>
<div class="row g-4"><div class="col-lg-8"><div class="card p-3">
<div class="d-flex justify-content-between flex-wrap gap-2"><div><div class="fw-bold"><?= e($cli['nombre'] . ' ' . $cli['apellido']) ?> <span class="text-muted fw-normal">· <?= e($cli['telefono'] ?? '') ?></span></div><div class="small text-muted"><?= e(date('d/m/Y H:i', strtotime($c['creado_en']))) ?> · <?= ['obra' => 'Cotizada por obra', 'mensaje' => 'Interpretada de un mensaje', 'manual' => 'Compra del catálogo'][$c['origen']] ?><?= $c['obra_opcion'] ? ' · Opción ' . e(ucfirst($c['obra_opcion'])) : '' ?></div></div><div class="fs-5"><?= badge_estado($c['estado']) ?></div></div><hr>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th></th><th>Material</th><th class="text-end">Cant.</th><th class="text-end">P. unit.</th><th class="text-end">Subtotal</th></tr></thead><tbody>
<?php foreach ($det as $d): ?><tr><td style="width:56px"><?= mat_img($d, 'mat-thumb') ?></td><td><?= e($d['nombre']) ?><?= $d['sugerido_ia'] ? ' <span class="badge bg-warning text-dark">IA</span>' : '' ?><div class="small text-muted"><?= e($d['medidas']) ?></div></td><td class="text-end"><?= $d['cantidad'] ?></td><td class="text-end"><?= bs($d['precio_unitario']) ?></td><td class="text-end"><?= bs($d['subtotal']) ?></td></tr><?php endforeach; ?></tbody>
<tfoot><tr><td colspan="4" class="text-end">Subtotal</td><td class="text-end"><?= bs($c['subtotal']) ?></td></tr>
<tr><td colspan="4" class="text-end">Entrega<?= $c['con_entrega'] ? ' a ' . e($c['direccion_entrega']) . ($c['distancia_km'] !== null ? ' (hasta ' . rtrim(rtrim(number_format($c['distancia_km'], 2, '.', ''), '0'), '.') . ' km)' : '') : ' (recoge en tienda)' ?></td><td class="text-end"><?= $c['con_entrega'] && (float)$c['costo_entrega'] == 0 ? '<span class="text-success fw-semibold">GRATIS</span>' : bs($c['costo_entrega']) ?></td></tr>
<tr class="fw-bold fs-5"><td colspan="4" class="text-end">TOTAL</td><td class="text-end"><?= bs($c['total']) ?></td></tr></tfoot></table></div>
<div class="alert alert-warning small"><i class="bi bi-info-circle"></i> <strong>Importante:</strong> con el <?= adelanto_pct() ?>% de adelanto se hará la confirmación del pedido (se paga en tienda). Envíe esta proforma al WhatsApp de la ferretería. Precios vigentes al <?= e(date('d/m/Y', strtotime($c['creado_en']))) ?>, sujetos a disponibilidad de stock.</div>
<?php if ($c['observacion']): ?><p class="small text-muted">Obs.: <?= e($c['observacion']) ?></p><?php endif; ?>
<div class="d-flex gap-2 flex-wrap"><a class="btn btn-outline-danger" target="_blank" href="?id=<?= $id ?>&pdf=1"><i class="bi bi-file-earmark-pdf"></i> Ver / descargar PDF</a>
<?php if ($u['rol_id'] !== 2): ?>
<?php if ($c['estado'] === 'pendiente'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button name="accion" value="confirmar" class="btn btn-success"><i class="bi bi-whatsapp"></i> Enviar proforma y confirmar con el <?= adelanto_pct() ?>%</button> <button name="accion" value="anular" class="btn btn-outline-secondary" onclick="return confirm('¿Anular la cotización?')">Anular</button></form>
<?php elseif ($c['estado'] === 'confirmada'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button name="accion" value="wa" class="btn btn-success"><i class="bi bi-whatsapp"></i> Reenviar proforma por WhatsApp</button></form><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button name="accion" value="duplicar" class="btn btn-outline-primary"><i class="bi bi-copy"></i> Duplicar con precios de hoy</button></form><?php endif; ?>
<a class="btn btn-outline-dark" href="javascript:history.back()">Volver</a></div></div></div>
<div class="col-lg-4"><?php if ($falt): ?><div class="card p-3 mb-3 border-danger"><h5 class="text-danger"><i class="bi bi-exclamation-triangle"></i> Revise antes de confirmar</h5><ul class="small mb-2 ps-3"><?php foreach ($falt as $f): ?><li><?= e($f['msg']) ?></li><?php endforeach; ?></ul><p class="small text-muted mb-0">Puede duplicar la cotización y agregar lo que falta.</p></div><?php endif; ?>
<?php if ($camb && $c['estado'] !== 'pendiente'): ?><div class="card p-3 mb-3"><h6><i class="bi bi-graph-up-arrow"></i> Precios actuales</h6><p class="small text-muted">Los precios de <?= $camb ?> material(es) cambiaron desde esta cotización.</p><?php $act = 0; foreach ($det as $d) $act += $d['cantidad'] * pu($d['precio_actual']); $dif = $act - $c['subtotal']; ?><div class="small">Hoy costaría: <strong><?= bs($act) ?></strong> <span class="<?= $dif >= 0 ? 'text-danger' : 'text-success' ?>">(<?= $dif >= 0 ? '+' : '' ?><?= bs($dif) ?>)</span></div></div><?php endif; ?>
<div class="card p-3"><h6><i class="bi bi-clock-history"></i> Historial</h6><ul class="small ps-3 mb-0"><li>Creada: <?= e(date('d/m/Y H:i', strtotime($c['creado_en']))) ?></li><?php if ($c['confirmada_en']): ?><li>Confirmada: <?= e(date('d/m/Y H:i', strtotime($c['confirmada_en']))) ?></li><?php endif; ?><?php if ($c['estado'] === 'anulada'): ?><li>Anulada</li><?php endif; ?><li><?= $c['enviado_whatsapp'] ? 'Enviada por WhatsApp' : 'Sin enviar por WhatsApp' ?></li></ul></div></div></div>
<?php page_footer();
