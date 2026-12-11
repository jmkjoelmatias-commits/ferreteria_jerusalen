<?php require __DIR__ . '/../app/helpers.php'; require_once __DIR__ . '/../app/obras.php'; $u = require_role(3, 4);
$tipo = $_POST['tipo'] ?? $_GET['tipo'] ?? 'losa'; $tipo = $tipo === 'muro' ? 'muro' : 'losa';
$v = ['luz' => '', 'ancho' => '', 'huecos' => 0, 'caras' => 0]; $texto = trim($_POST['texto'] ?? ''); $origen = 'obra'; $msg = ''; $sup = []; $res = null;
$a = $_POST['accion'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($a === 'interpretar') {
        $r = parse_pedido($texto);
        if ($r === null) $msg = 'No pude identificar la obra. Mencione si es una losa o un muro y sus medidas, por ejemplo: «necesito una losa de 5x7 m» o «muro de 20 m² con ladrillo de 18 huecos».';
        elseif (isset($r['error'])) $msg = $r['error'];
        else { $tipo = $r['tipo']; $v = array_merge($v, $r['p']); $sup = $r['supuestos']; $origen = 'mensaje'; $a = 'calcular'; $_POST['luz'] = $v['luz']; $_POST['ancho'] = $v['ancho']; $_POST['huecos'] = $v['huecos']; $_POST['caras'] = $v['caras']; $msg = ''; $entendido = $r['entendido']; }
    } else { $origen = ($_POST['origen'] ?? '') === 'mensaje' ? 'mensaje' : 'obra'; }
    if (in_array($a, ['calcular', 'usar'], true)) {
        $luz = (float)str_replace(',', '.', (string)($_POST['luz'] ?? 0)); $ancho = (float)str_replace(',', '.', (string)($_POST['ancho'] ?? 0));
        $huecos = (int)($_POST['huecos'] ?? 0); $huecos = in_array($huecos, [6, 18], true) ? $huecos : 0; $caras = max(0, min(2, (int)($_POST['caras'] ?? 0)));
        $v = ['luz' => $luz, 'ancho' => $ancho, 'huecos' => $huecos, 'caras' => $caras];
        if ($luz < 1 || $ancho < 1 || $luz > 60 || $ancho > 60 || ($tipo === 'losa' && $luz * $ancho > 1500) || ($tipo === 'muro' && $luz * $ancho > 1500)) $msg = 'Medidas fuera de rango: use valores entre 1 y 60 m (máx. 1.500 m²).';
        else {
            $p = ['luz' => $luz, 'ancho' => $ancho] + ($tipo === 'muro' ? ['huecos' => $huecos, 'caras' => $caras] : []);
            $res = obra_opciones($tipo, $p); $desc = obra_descripcion($tipo, $p);
            if ($a === 'usar') {
                $k = $_POST['opcion'] ?? ''; if (!isset($res['opciones'][$k])) { flash('Opción inválida.', 'danger'); redirect('obra.php'); }
                $cart = []; $falt = [];
                foreach ($res['opciones'][$k]['items'] as $it) { $st = (int)$it['m']['stock']; $q = min($it['cant'], $st); if ($q < $it['cant']) $falt[] = $it['m']['nombre'] . " (solo $st)"; if ($q > 0) $cart[$it['m']['id']] = ['q' => $q, 'ia' => 1]; }
                $_SESSION['cart'] = $cart; $_SESSION['obra_ctx'] = ['origen' => $origen, 'tipo' => $tipo, 'params' => $p, 'opcion' => $k, 'desc' => $desc . ' · Opción ' . OPCIONES[$k]['nombre']];
                audit('obra_calculada', $desc . ' ' . $k);
                if ($falt) flash('Stock insuficiente, se ajustó la cantidad de: ' . implode('; ', $falt), 'warning');
                flash('Materiales de la opción ' . OPCIONES[$k]['nombre'] . ' cargados. Revise, agregue la entrega y registre la cotización.');
                redirect('cotizar.php');
            }
        }
    }
}
$min = $res ? min(array_column($res['opciones'], 'total')) : 0;
page_header('Cotizar por obra', 'Dinos qué vas a construir: calculamos los materiales y te damos tres presupuestos'); ?>
<div class="row g-4 mb-4"><div class="col-lg-6"><div class="card p-3 h-100"><h5><i class="bi bi-chat-dots text-warning"></i> Cuéntanos tu obra</h5><p class="small text-muted">Escribe como hablas. El sistema interpreta el tipo de obra y las medidas.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="interpretar">
<textarea name="texto" rows="3" class="form-control mb-2" placeholder="Ej.: necesito para una losa de 6x8 m&#10;Ej.: muro de 20 m² con ladrillo de 18 huecos y revoque"><?= e($texto) ?></textarea>
<button class="btn btn-warning"><i class="bi bi-magic"></i> Interpretar y calcular</button></form>
<?php if ($msg && $a === 'interpretar'): ?><div class="alert alert-warning mt-3 mb-0 py-2 small"><?= e($msg) ?></div><?php endif; ?>
<?php if (!empty($entendido)): ?><div class="alert alert-info mt-3 mb-0 py-2 small"><i class="bi bi-lightbulb"></i> Entendí: <strong><?= e($entendido) ?></strong><?php foreach ($sup as $s): ?><br><?= e($s) ?><?php endforeach; ?></div><?php endif; ?></div></div>
<div class="col-lg-6"><div class="card p-3 h-100"><h5><i class="bi bi-rulers text-primary"></i> O ingresa las medidas</h5>
<form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="accion" value="calcular"><input type="hidden" name="origen" value="<?= e($origen) ?>">
<div class="col-12"><div class="btn-group w-100" role="group"><input type="radio" class="btn-check" name="tipo" id="t1" value="losa" <?= $tipo==='losa'?'checked':'' ?> onchange="document.querySelectorAll('.f-muro').forEach(e=>e.classList.add('d-none'));document.querySelectorAll('.l-luz').forEach(e=>e.textContent='Luz de las viguetas (m)');document.querySelectorAll('.l-ancho').forEach(e=>e.textContent='Ancho (m)')"><label class="btn btn-outline-primary" for="t1"><i class="bi bi-layers"></i> Losa alivianada</label>
<input type="radio" class="btn-check" name="tipo" id="t2" value="muro" <?= $tipo==='muro'?'checked':'' ?> onchange="document.querySelectorAll('.f-muro').forEach(e=>e.classList.remove('d-none'));document.querySelectorAll('.l-luz').forEach(e=>e.textContent='Largo del muro (m)');document.querySelectorAll('.l-ancho').forEach(e=>e.textContent='Alto del muro (m)')"><label class="btn btn-outline-primary" for="t2"><i class="bi bi-bricks"></i> Muro de ladrillo</label></div></div>
<div class="col-6"><label class="form-label small mb-1 l-luz"><?= $tipo==='losa' ? 'Luz de las viguetas (m)' : 'Largo del muro (m)' ?></label><input type="number" step="0.1" min="1" max="60" name="luz" class="form-control" value="<?= e($v['luz']) ?>" required></div>
<div class="col-6"><label class="form-label small mb-1 l-ancho"><?= $tipo==='losa' ? 'Ancho (m)' : 'Alto del muro (m)' ?></label><input type="number" step="0.1" min="1" max="60" name="ancho" class="form-control" value="<?= e($v['ancho']) ?>" required></div>
<div class="col-6 f-muro <?= $tipo==='muro' ? '' : 'd-none' ?>"><label class="form-label small mb-1">Ladrillo</label><select name="huecos" class="form-select"><option value="0" <?= !$v['huecos']?'selected':'' ?>>Automático (según opción)</option><option value="6" <?= $v['huecos']==6?'selected':'' ?>>6 huecos</option><option value="18" <?= $v['huecos']==18?'selected':'' ?>>18 huecos</option></select></div>
<div class="col-6 f-muro <?= $tipo==='muro' ? '' : 'd-none' ?>"><label class="form-label small mb-1">Revoque</label><select name="caras" class="form-select"><option value="0" <?= !$v['caras']?'selected':'' ?>>Sin revoque</option><option value="1" <?= $v['caras']==1?'selected':'' ?>>Una cara</option><option value="2" <?= $v['caras']==2?'selected':'' ?>>Ambas caras</option></select></div>
<div class="col-12"><button class="btn btn-primary"><i class="bi bi-calculator"></i> Calcular materiales</button></div></form>
<?php if ($msg && $a !== 'interpretar'): ?><div class="alert alert-danger mt-3 mb-0 py-2 small"><?= e($msg) ?></div><?php endif; ?></div></div></div>

<?php if ($res): $first = reset($res['opciones']); ?>
<div class="d-flex flex-wrap justify-content-between align-items-end mb-3"><div><h4 class="fw-bold mb-0"><?= e(obra_descripcion($tipo, $v + ['huecos' => $v['huecos']])) ?></h4><div class="text-muted small">Tres presupuestos para la misma obra</div></div></div>
<?php foreach ($res['avisos'] as $av): ?><div class="alert alert-warning py-2"><i class="bi bi-exclamation-triangle"></i> <?= e($av) ?></div><?php endforeach; ?>
<div class="row g-4 mb-4"><?php foreach ($res['opciones'] as $k => $o): $dif = $o['total'] - $min; ?>
<div class="col-lg-4"><div class="card opt <?= $k === 'estandar' ? 'recom' : '' ?>"><?php if ($k === 'estandar'): ?><span class="ribbon">Recomendada</span><?php endif; ?>
<div class="head"><div class="d-flex align-items-center gap-2 mb-1"><i class="bi bi-<?= $o['info']['icono'] ?> fs-4 text-warning"></i><h5 class="mb-0"><?= e($o['info']['nombre']) ?></h5></div><p class="small text-muted mb-2"><?= e($o['info']['desc']) ?></p>
<div class="total"><?= bs($o['total']) ?></div><div class="small <?= $dif > 0 ? 'text-danger' : 'text-success' ?> fw-semibold"><?= $dif > 0 ? '+ ' . bs($dif) . ' sobre la más económica' : 'Opción más económica' ?></div></div>
<div class="table-responsive px-2"><table class="table table-sm align-middle mb-2"><tbody><?php foreach ($o['items'] as $it): ?><tr><td style="width:52px"><?= mat_img($it['m'], 'mat-thumb') ?></td><td><div class="fw-semibold lh-sm"><?= e($it['m']['nombre']) ?></div><div class="small text-muted"><?= e($it['nota']) ?></div></td><td class="text-end text-nowrap"><strong><?= $it['cant'] ?></strong> <span class="small text-muted"><?= e($it['m']['unidad']) ?></span><div class="small"><?= bs($it['sub']) ?></div></td></tr><?php endforeach; ?></tbody></table></div>
<?php if ($o['sin_stock']): ?><div class="alert alert-warning py-1 mx-3 small mb-2"><i class="bi bi-box-seam"></i> Stock insuficiente: <?= e(implode('; ', $o['sin_stock'])) ?></div><?php endif; ?>
<div class="mt-auto p-3 pt-0"><form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="usar"><input type="hidden" name="opcion" value="<?= $k ?>"><input type="hidden" name="tipo" value="<?= $tipo ?>"><input type="hidden" name="luz" value="<?= e($v['luz']) ?>"><input type="hidden" name="ancho" value="<?= e($v['ancho']) ?>"><input type="hidden" name="huecos" value="<?= (int)$v['huecos'] ?>"><input type="hidden" name="caras" value="<?= (int)$v['caras'] ?>"><input type="hidden" name="origen" value="<?= e($origen) ?>">
<button class="btn <?= $k === 'estandar' ? 'btn-warning' : 'btn-primary' ?> w-100">Usar esta opción <i class="bi bi-arrow-right"></i></button></form></div></div></div>
<?php endforeach; ?></div>
<div class="alert alert-secondary small"><i class="bi bi-info-circle"></i> <strong>Importante:</strong> las cantidades son <em>estimaciones</em> de obra gruesa e incluyen un margen por desperdicio. No reemplazan el cálculo de un ingeniero civil. Después de elegir una opción, el sistema revisa si falta algún material antes de confirmar.</div>
<?php endif; ?>
<?php page_footer();
