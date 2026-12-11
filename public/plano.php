<?php require __DIR__ . '/../app/helpers.php'; require_once __DIR__ . '/../app/plano.php'; $u = require_role(3, 4);
$a = $_POST['accion'] ?? ''; $msg = ''; $msg2 = ''; $d = null; $f = null; $res = null; $auto = null; $tmpImg = sys_get_temp_dir() . '/plano_' . hash('sha256', session_id());

// Muestra la imagen subida (solo a quien la subió)
if (isset($_GET['img'])) { $t = $_SESSION['plano_img'] ?? null; if ($t && is_file($tmpImg)) { header('Content-Type: ' . $t); header('Cache-Control: private, no-store'); readfile($tmpImg); } exit; }

/** Normaliza y valida el formulario de revisión. */
function plano_form(array $s): array {
    $n = fn($v) => (float)str_replace(',', '.', (string)$v);
    $amb = [];
    foreach (array_slice((array)($s['amb'] ?? []), 0, 30) as $r) {
        $l = $n($r['largo'] ?? 0); $w = $n($r['ancho'] ?? 0); $nom = mb_substr(trim(strip_tags((string)($r['nombre'] ?? ''))), 0, 40);
        if ($l > 0 && $w > 0) $amb[] = ['nombre' => $nom ?: 'Ambiente', 'largo' => min($l, 60), 'ancho' => min($w, 60), 'techado' => !empty($r['techado'])];
    }
    $h = (int)($s['huecos'] ?? 0);
    return ['amb' => $amb, 'ext_m' => max(0, min(400, $n($s['ext_m'] ?? 0))), 'int_m' => max(0, min(400, $n($s['int_m'] ?? 0))), 'altura' => max(1.8, min(4, $n($s['altura'] ?? 2.4) ?: 2.4)),
        'puertas' => max(0, min(40, (int)($s['puertas'] ?? 0))), 'ventanas' => max(0, min(60, (int)($s['ventanas'] ?? 0))), 'huecos' => in_array($h, [6, 18], true) ? $h : 0, 'caras' => max(0, min(2, (int)($s['caras'] ?? 0))),
        'lt' => max(0, min(60, $n($s['largo_total'] ?? 0))), 'at' => max(0, min(60, $n($s['ancho_total'] ?? 0))), 'losa_on' => !empty($s['losa_on']), 'losa_luz' => max(0, min(60, $n($s['losa_luz'] ?? 0))), 'losa_ancho' => max(0, min(60, $n($s['losa_ancho'] ?? 0))), 'notas' => mb_substr(trim(strip_tags((string)($s['notas'] ?? ''))), 0, 300)];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($a === 'leer') {
        $fi = $_FILES['plano'] ?? null; $info = ($fi && $fi['error'] === UPLOAD_ERR_OK) ? @getimagesize($fi['tmp_name']) : false;
        $mime = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'][$info[2] ?? 0] ?? null;
        if (!$mime || $fi['size'] > 4 * 1024 * 1024) $msg = 'Suba una imagen JPG, PNG o WEBP de hasta 4 MB.';
        else {
            copy($fi['tmp_name'], $tmpImg); $_SESSION['plano_img'] = $mime;
            $r = plano_leer($tmpImg, $mime);
            if ($r['ok']) {   // la IA leyó el plano: se calcula de inmediato, sin pedir datos
                $d = $r['datos']; audit('plano_leido', count($d['ambientes']) . ' ambientes'); $sg = plano_sugerir($d); $amb = [];
                foreach ($d['ambientes'] as $x) $amb[] = ['nombre' => $x['nombre'], 'largo' => $x['largo'], 'ancho' => $x['ancho'], 'techado' => $x['techado'] ? 1 : 0];
                $auto = ['amb' => $amb, 'ext_m' => $sg['ext_m'], 'int_m' => $sg['int_m'], 'altura' => 2.4, 'puertas' => $d['puertas'], 'ventanas' => $d['ventanas'], 'huecos' => 0, 'caras' => 0,
                         'largo_total' => $d['largo_total'], 'ancho_total' => $d['ancho_total'], 'losa_on' => $sg['losa_luz'] > 0 ? 1 : 0, 'losa_luz' => $sg['losa_luz'], 'losa_ancho' => $sg['losa_ancho'], 'notas' => $d['notas']];
            }
            else { $msg = $r['error']; $d = ['ambientes' => [['nombre' => '', 'largo' => '', 'ancho' => '', 'techado' => true]], 'largo_total' => 0, 'ancho_total' => 0, 'muros_interiores_m' => 0, 'puertas' => 0, 'ventanas' => 0, 'notas' => '']; }
        }
    } elseif ($a === 'manual') {
        @unlink($tmpImg); unset($_SESSION['plano_img']);
        $d = ['ambientes' => [['nombre' => 'Dormitorio', 'largo' => '', 'ancho' => '', 'techado' => true]], 'largo_total' => 0, 'ancho_total' => 0, 'muros_interiores_m' => 0, 'puertas' => 0, 'ventanas' => 0, 'notas' => ''];
    }
    if ($auto || in_array($a, ['calcular', 'usar'], true)) {
        $f = plano_form($a === 'usar' ? (json_decode(base64_decode($_POST['payload'] ?? ''), true) ?: []) : ($auto ?: $_POST));
        $area_t = 0; foreach ($f['amb'] as $r) if ($r['techado']) $area_t += $r['largo'] * $r['ancho'];
        $muro = null; $losa = null;
        $net = ($f['ext_m'] + $f['int_m']) * $f['altura'] - $f['puertas'] * 1.9 - $f['ventanas'] * 1.2;
        if ($net >= 1) $muro = ['luz' => round($net / $f['altura'], 2), 'ancho' => $f['altura'], 'huecos' => $f['huecos'], 'caras' => $f['caras']];
        if ($f['losa_on'] && $f['losa_luz'] >= 1 && $f['losa_ancho'] >= 1) $losa = ['luz' => $f['losa_luz'], 'ancho' => $f['losa_ancho']];
        if (!$muro && !$losa) $msg = 'Indique al menos los metros de muros o las medidas de la losa.';
        elseif (($losa && $losa['luz'] * $losa['ancho'] > 1500) || ($muro && $net > 1500)) $msg = 'Las medidas son demasiado grandes (máx. 1.500 m² por obra).';
        else {
            $res = plano_opciones($losa, $muro);
            if ($a === 'calcular' && !empty($_POST['aprender']) && is_file($tmpImg) && $f['amb']) { plano_guardar_ejemplo($tmpImg, $f, $f['lt'] ?: max($f['losa_luz'], $f['losa_ancho']), $f['at'] ?: min($f['losa_luz'], $f['losa_ancho'])); $msg2 = '¡Gracias! Guardamos este plano corregido para que la IA aprenda.'; }
            $desc = 'Casa desde plano' . ($losa ? sprintf(': losa %s m²', number_format($losa['luz'] * $losa['ancho'], 1, '.', '')) : '') . ($muro ? sprintf('%s muros %s m²', $losa ? ' y' : ':', number_format($net, 1, '.', '')) : '');
            if ($a === 'usar') {
                $k = $_POST['opcion'] ?? ''; if (!isset($res['opciones'][$k])) { flash('Opción inválida.', 'danger'); redirect('plano.php'); }
                $cart = []; $falt = [];
                foreach ($res['opciones'][$k]['items'] as $it) { $st = (int)$it['m']['stock']; $q = min($it['cant'], $st); if ($q < $it['cant']) $falt[] = $it['m']['nombre'] . " (solo $st)"; if ($q > 0) $cart[$it['m']['id']] = ['q' => $q, 'ia' => 1]; }
                $_SESSION['cart'] = $cart; $_SESSION['obra_ctx'] = ['origen' => 'obra', 'tipo' => 'casa', 'params' => ['losa' => $losa, 'muro' => $muro], 'opcion' => $k, 'desc' => $desc . ' · Opción ' . OPCIONES[$k]['nombre']];
                audit('plano_calculado', $desc . ' ' . $k);
                if ($falt) flash('Stock insuficiente, se ajustó la cantidad de: ' . implode('; ', $falt), 'warning');
                flash('Materiales de la opción ' . OPCIONES[$k]['nombre'] . ' cargados. Revise, agregue la entrega y registre la cotización.');
                redirect('cotizar.php');
            }
        }
        // Reconstruir el formulario con lo que escribió la persona
        $d = ['ambientes' => $f['amb'] ?: [['nombre' => '', 'largo' => '', 'ancho' => '', 'techado' => true]], 'largo_total' => 0, 'ancho_total' => 0, 'muros_interiores_m' => 0, 'puertas' => $f['puertas'], 'ventanas' => $f['ventanas'], 'notas' => $f['notas']];
    }
}
$sug = $d ? plano_sugerir($d) : null;
if ($f) $sug = ['ext_m' => $f['ext_m'], 'int_m' => $f['int_m'], 'losa_luz' => $f['losa_luz'], 'losa_ancho' => $f['losa_ancho']];
$altura = $f['altura'] ?? 2.4; $huecos = $f['huecos'] ?? 0; $caras = $f['caras'] ?? 0; $losaOn = $f ? $f['losa_on'] : true;
$hayImg = !empty($_SESSION['plano_img']) && is_file($tmpImg);
$min = $res ? min(array_column($res['opciones'], 'total')) : 0;
page_header('Cotizar con plano', 'Suba la foto de su plano y la IA le arma la cotización'); ?>
<?php if (!$d): ?>
<div class="row g-4 mb-4"><div class="col-lg-7"><div class="card p-4 h-100"><h5><i class="bi bi-image text-warning"></i> Suba la foto de su plano</h5>
<p class="text-muted small">Suba la foto y nuestra IA lee el plano y le muestra los tres presupuestos al instante. Funciona mejor con planos de planta nítidos y con las medidas escritas.</p>
<?php if (!plano_disponible()): ?><div class="alert alert-warning small">El lector de planos no está disponible en este equipo. Puede escribir las medidas a mano con el botón de abajo.</div><?php endif; ?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="accion" value="leer">
<input type="file" name="plano" accept="image/*" class="form-control mb-2" required <?= plano_disponible() ? '' : 'disabled' ?>>
<button class="btn btn-warning" <?= plano_disponible() ? '' : 'disabled' ?> onclick="this.innerHTML='<span class=&quot;spinner-border spinner-border-sm&quot;></span> Leyendo el plano…'"><i class="bi bi-magic"></i> Leer plano y cotizar</button></form>
<?php if ($msg): ?><div class="alert alert-danger mt-3 mb-0 py-2 small"><?= e($msg) ?></div><?php endif; ?></div></div>
<div class="col-lg-5"><div class="card p-4 h-100"><h5><i class="bi bi-pencil-square text-primary"></i> ¿Sin foto?</h5><p class="text-muted small">Escriba usted los ambientes y las medidas, y el sistema calcula los materiales igual.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="manual"><button class="btn btn-outline-primary">Escribir medidas a mano</button></form></div></div></div>
<?php else: ?>
<?php if ($msg2): ?><div class="alert alert-info py-2 small"><i class="bi bi-mortarboard"></i> <?= e($msg2) ?></div><?php endif; ?>
<?php if ($res): $nT = 0; foreach ($f['amb'] as $x) if ($x['techado']) $nT += $x['largo'] * $x['ancho']; ?><div class="alert alert-success"><i class="bi bi-check-circle"></i> <strong>La IA leyó su plano:</strong> <?= count($f['amb']) ?> ambientes · <?= number_format($nT, 1) ?> m² con techo · <?= rtrim(rtrim(number_format($f['ext_m'] + $f['int_m'], 1, '.', ''), '0'), '.') ?> m de muros · <?= $f['puertas'] ?> puertas · <?= $f['ventanas'] ?> ventanas. Estas son las cotizaciones con esas medidas.</div><?php endif; ?>
<details class="mb-4" <?= $res ? '' : 'open' ?>><summary class="btn btn-outline-secondary btn-sm mb-3"><i class="bi bi-sliders"></i> Ver o corregir lo que leyó la IA</summary>
<form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="calcular"><input type="hidden" name="notas" value="<?= e($d['notas']) ?>"><input type="hidden" name="largo_total" value="<?= e((string)($f['lt'] ?? $d['largo_total'])) ?>"><input type="hidden" name="ancho_total" value="<?= e((string)($f['at'] ?? $d['ancho_total'])) ?>">
<div class="row g-4"><?php if ($hayImg): ?><div class="col-lg-4"><div class="card p-2"><img src="plano.php?img=1" class="img-fluid rounded" alt="Plano subido"></div></div><?php endif; ?>
<div class="col-lg-<?= $hayImg ? 8 : 12 ?>"><div class="card p-3">
<?php if ($msg): ?><div class="alert alert-warning py-2 small"><?= e($msg) ?></div><?php endif; ?>
<?php if ($d['notas']): ?><div class="alert alert-info py-2 small"><i class="bi bi-lightbulb"></i> La IA anotó: <?= e($d['notas']) ?></div><?php endif; ?>
<div class="alert alert-secondary py-2 small mb-3"><i class="bi bi-eye"></i> La lectura de planos puede equivocarse. Si algo no coincide con su plano, corríjalo y vuelva a calcular.</div>
<h6>Ambientes</h6>
<table class="table table-sm align-middle" id="amb"><thead><tr><th>Nombre</th><th style="width:100px">Largo (m)</th><th style="width:100px">Ancho (m)</th><th class="text-center" style="width:90px">Con techo</th><th style="width:40px"></th></tr></thead><tbody>
<?php foreach ($d['ambientes'] as $i => $r): ?><tr><td><input name="amb[<?= $i ?>][nombre]" class="form-control form-control-sm" value="<?= e($r['nombre']) ?>"></td><td><input type="number" step="0.01" min="0" name="amb[<?= $i ?>][largo]" class="form-control form-control-sm" value="<?= e((string)$r['largo']) ?>"></td><td><input type="number" step="0.01" min="0" name="amb[<?= $i ?>][ancho]" class="form-control form-control-sm" value="<?= e((string)$r['ancho']) ?>"></td><td class="text-center"><input type="checkbox" class="form-check-input" name="amb[<?= $i ?>][techado]" value="1" <?= $r['techado'] ? 'checked' : '' ?>></td><td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()">×</button></td></tr><?php endforeach; ?></tbody></table>
<button type="button" class="btn btn-sm btn-outline-secondary mb-3" onclick="var t=document.querySelector('#amb tbody'),i=Date.now();t.insertAdjacentHTML('beforeend','<tr><td><input name=&quot;amb['+i+'][nombre]&quot; class=&quot;form-control form-control-sm&quot;></td><td><input type=&quot;number&quot; step=&quot;0.01&quot; name=&quot;amb['+i+'][largo]&quot; class=&quot;form-control form-control-sm&quot;></td><td><input type=&quot;number&quot; step=&quot;0.01&quot; name=&quot;amb['+i+'][ancho]&quot; class=&quot;form-control form-control-sm&quot;></td><td class=&quot;text-center&quot;><input type=&quot;checkbox&quot; class=&quot;form-check-input&quot; name=&quot;amb['+i+'][techado]&quot; value=&quot;1&quot; checked></td><td><button type=&quot;button&quot; class=&quot;btn btn-sm btn-outline-danger&quot; onclick=&quot;this.closest(\'tr\').remove()&quot;>×</button></td></tr>')">+ Agregar ambiente</button>
<div class="row g-3"><div class="col-md-6"><h6>Muros</h6><div class="row g-2">
<div class="col-6"><label class="form-label small mb-0">Muros exteriores (m)</label><input type="number" step="0.1" min="0" name="ext_m" class="form-control form-control-sm" value="<?= e((string)$sug['ext_m']) ?>"></div>
<div class="col-6"><label class="form-label small mb-0">Muros interiores (m)</label><input type="number" step="0.1" min="0" name="int_m" class="form-control form-control-sm" value="<?= e((string)$sug['int_m']) ?>"></div>
<div class="col-4"><label class="form-label small mb-0">Altura (m)</label><input type="number" step="0.05" min="1.8" max="4" name="altura" class="form-control form-control-sm" value="<?= e((string)$altura) ?>"></div>
<div class="col-4"><label class="form-label small mb-0">Puertas</label><input type="number" min="0" name="puertas" class="form-control form-control-sm" value="<?= (int)$d['puertas'] ?>"></div>
<div class="col-4"><label class="form-label small mb-0">Ventanas</label><input type="number" min="0" name="ventanas" class="form-control form-control-sm" value="<?= (int)$d['ventanas'] ?>"></div>
<div class="col-6"><label class="form-label small mb-0">Ladrillo</label><select name="huecos" class="form-select form-select-sm"><option value="0" <?= !$huecos ? 'selected' : '' ?>>Automático (según opción)</option><option value="6" <?= $huecos === 6 ? 'selected' : '' ?>>6 huecos</option><option value="18" <?= $huecos === 18 ? 'selected' : '' ?>>18 huecos</option></select></div>
<div class="col-6"><label class="form-label small mb-0">Revoque</label><select name="caras" class="form-select form-select-sm"><option value="0" <?= !$caras ? 'selected' : '' ?>>Sin revoque</option><option value="1" <?= $caras === 1 ? 'selected' : '' ?>>Una cara</option><option value="2" <?= $caras === 2 ? 'selected' : '' ?>>Ambas caras</option></select></div></div></div>
<div class="col-md-6"><h6>Losa</h6><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="losa_on" id="lo" value="1" <?= $losaOn ? 'checked' : '' ?>><label class="form-check-label small" for="lo">Incluir losa alivianada (techo)</label></div>
<div class="row g-2"><div class="col-6"><label class="form-label small mb-0">Largo (m)</label><input type="number" step="0.01" min="0" name="losa_luz" class="form-control form-control-sm" value="<?= e((string)$sug['losa_luz']) ?>"></div><div class="col-6"><label class="form-label small mb-0">Ancho (m)</label><input type="number" step="0.01" min="0" name="losa_ancho" class="form-control form-control-sm" value="<?= e((string)$sug['losa_ancho']) ?>"></div></div>
<div class="small text-muted mt-1">Se propone el área de los ambientes con techo.</div></div></div>
<?php if ($hayImg): ?><div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="aprender" id="ap" value="1" checked><label class="form-check-label small" for="ap">Guardar este plano con mis correcciones para que la IA aprenda</label></div><?php endif; ?>
<div class="mt-3"><button class="btn btn-primary"><i class="bi bi-calculator"></i> Calcular materiales</button> <a href="plano.php" class="btn btn-outline-secondary">Empezar de nuevo</a></div></div></div></div></form></details>
<?php endif; ?>

<?php if ($res): $payload = base64_encode(json_encode($f)); ?>
<div class="mb-3"><h4 class="fw-bold mb-0"><?= e($desc) ?></h4><div class="text-muted small">Tres presupuestos para la misma casa</div></div>
<?php foreach ($res['avisos'] as $av): ?><div class="alert alert-warning py-2"><i class="bi bi-exclamation-triangle"></i> <?= e($av) ?></div><?php endforeach; ?>
<div class="row g-4 mb-4"><?php foreach ($res['opciones'] as $k => $o): $dif = $o['total'] - $min; ?>
<div class="col-lg-4"><div class="card opt <?= $k === 'estandar' ? 'recom' : '' ?>"><?php if ($k === 'estandar'): ?><span class="ribbon">Recomendada</span><?php endif; ?>
<div class="head"><div class="d-flex align-items-center gap-2 mb-1"><i class="bi bi-<?= $o['info']['icono'] ?> fs-4 text-warning"></i><h5 class="mb-0"><?= e($o['info']['nombre']) ?></h5></div><p class="small text-muted mb-2"><?= e($o['info']['desc']) ?></p>
<div class="total"><?= bs($o['total']) ?></div><div class="small <?= $dif > 0 ? 'text-danger' : 'text-success' ?> fw-semibold"><?= $dif > 0 ? '+ ' . bs($dif) . ' sobre la más económica' : 'Opción más económica' ?></div></div>
<div class="table-responsive px-2"><table class="table table-sm align-middle mb-2"><tbody><?php foreach ($o['items'] as $it): ?><tr><td style="width:52px"><?= mat_img($it['m'], 'mat-thumb') ?></td><td><div class="fw-semibold lh-sm"><?= e($it['m']['nombre']) ?></div><div class="small text-muted"><?= e($it['nota']) ?></div></td><td class="text-end text-nowrap"><strong><?= $it['cant'] ?></strong> <span class="small text-muted"><?= e($it['m']['unidad']) ?></span><div class="small"><?= bs($it['sub']) ?></div></td></tr><?php endforeach; ?></tbody></table></div>
<?php if ($o['sin_stock']): ?><div class="alert alert-warning py-1 mx-3 small mb-2"><i class="bi bi-box-seam"></i> Stock insuficiente: <?= e(implode('; ', $o['sin_stock'])) ?></div><?php endif; ?>
<div class="mt-auto p-3 pt-0"><form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="usar"><input type="hidden" name="opcion" value="<?= $k ?>"><input type="hidden" name="payload" value="<?= e($payload) ?>">
<button class="btn <?= $k === 'estandar' ? 'btn-warning' : 'btn-primary' ?> w-100">Usar esta opción <i class="bi bi-arrow-right"></i></button></form></div></div></div>
<?php endforeach; ?></div>
<div class="alert alert-secondary small"><i class="bi bi-info-circle"></i> <strong>Importante:</strong> son <em>estimaciones</em> de obra gruesa (losa y muros) con margen por desperdicio. No incluyen cimientos, columnas, instalaciones ni acabados, y no reemplazan el cálculo de un ingeniero civil.</div>
<?php endif; ?>
<?php page_footer();
