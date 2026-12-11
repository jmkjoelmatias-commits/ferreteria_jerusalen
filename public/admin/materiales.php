<?php require __DIR__ . '/../../app/helpers.php'; require_once __DIR__ . '/../../app/ia.php'; require_perm('materiales_crear', 'materiales_editar', 'materiales_baja', 'stock', 'precios'); $pC = puede('materiales_crear'); $pE = puede('materiales_editar'); $pB = puede('materiales_baja'); $pS = puede('stock'); $pP = puede('precios');
$cats = all('SELECT * FROM categorias ORDER BY id'); $tc = (float)conf('tipo_cambio', 6.96);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['accion'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if (in_array($a, ['eliminar', 'activar'], true) && !$pB) { flash('No tiene permiso para eliminar o desactivar materiales.', 'danger'); redirect('admin/materiales.php'); }
    if ($a === 'stock' && !$pS) { flash('No tiene permiso para ajustar existencias.', 'danger'); redirect('admin/materiales.php'); }
    if ($a === 'guardar' && $id && !$pE) {   // solo puede cambiar el precio
        if (!$pP) { flash('Sin permiso.', 'danger'); redirect('admin/materiales.php'); }
        $usd = ($_POST['precio_usd'] ?? '') !== '' ? round((float)$_POST['precio_usd'], 2) : null;
        $pbs = $usd !== null ? round($usd * $tc, 2) : round((float)($_POST['precio_bs'] ?? 0), 2);
        if ($pbs < 0) flash('Precio no válido.', 'danger'); else { cambiar_precio($id, $pbs, $usd, 'Cambio de precio'); audit('precio_cambiado', "id=$id"); ia_sincronizar(); flash('Precio actualizado.'); }
        redirect('admin/materiales.php');
    }
    if ($a === 'guardar' && !$id && !($pC && $pP)) { flash('Para crear un material necesita los permisos "crear materiales" y "cambiar precios".', 'danger'); redirect('admin/materiales.php'); }
    if ($a === 'guardar') {
        $d = ['categoria_id'=>(int)$_POST['categoria_id'],'codigo'=>($id ? (string)val('SELECT codigo FROM materiales WHERE id=?', [$id]) : ''),'nombre'=>trim($_POST['nombre']),'descripcion'=>trim($_POST['descripcion']),'unidad'=>trim($_POST['unidad']) ?: 'unidad',
              'stock'=>(int)$_POST['stock'],'stock_minimo'=>(int)$_POST['stock_minimo'],'etiquetas'=>mb_strtolower(trim($_POST['etiquetas'])),'marca'=>trim($_POST['marca'] ?? '') ?: null,'medidas'=>trim($_POST['medidas'] ?? '') ?: null];
        if (!$id) { $pre = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string)val('SELECT nombre FROM categorias WHERE id=?', [$d['categoria_id']])), 0, 3)) ?: 'MAT'; $n = (int)val('SELECT COUNT(*) FROM materiales WHERE codigo LIKE ?', [$pre . '-%']) + 1; do { $d['codigo'] = sprintf('%s-%03d', $pre, $n++); } while (val('SELECT COUNT(*) FROM materiales WHERE codigo=?', [$d['codigo']])); }
        $img = null; $imgErr = null;
        if (!empty($_FILES['imagen']['name']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
            $info = @getimagesize($_FILES['imagen']['tmp_name']); $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
            if (!$ext || $_FILES['imagen']['size'] > 3 * 1024 * 1024) $imgErr = 'La imagen debe ser JPG, PNG o WEBP de hasta 3 MB.';
            else { $dir = __DIR__ . '/../assets/materiales/subidas'; if (!is_dir($dir)) @mkdir($dir, 0775, true); $nom = 'm_' . bin2hex(random_bytes(6)) . '.' . $ext; if (move_uploaded_file($_FILES['imagen']['tmp_name'], "$dir/$nom")) $img = 'assets/materiales/subidas/' . $nom; else $imgErr = 'No se pudo guardar la imagen.'; }
        }
        if ($id && !$pP) { $act = one('SELECT precio_bs, precio_usd FROM materiales WHERE id=?', [$id]); $usd = $act['precio_usd'] !== null ? (float)$act['precio_usd'] : null; $pbs = (float)$act['precio_bs']; }   // sin permiso de precios: se conserva
        else { $usd = ($_POST['precio_usd'] ?? '') !== '' ? round((float)$_POST['precio_usd'], 2) : null; $pbs = $usd !== null ? round($usd * $tc, 2) : round((float)$_POST['precio_bs'], 2); }
        if ($imgErr) flash($imgErr, 'danger');
        elseif (!$d['codigo'] || !$d['nombre'] || $pbs < 0 || $d['stock'] < 0) flash('Datos no válidos (nombre, precio y stock).', 'danger');
        else {
            if ($id) { q('UPDATE materiales SET categoria_id=?,codigo=?,nombre=?,descripcion=?,unidad=?,stock=?,stock_minimo=?,etiquetas=?,marca=?,medidas=? WHERE id=?', [...array_values($d), $id]); if ($img) q('UPDATE materiales SET imagen=? WHERE id=?', [$img, $id]); if ($pP) cambiar_precio($id, $pbs, $usd, 'Edición de material'); audit('material_editado', $d['codigo']); }
            else { q('INSERT INTO materiales (categoria_id,codigo,nombre,descripcion,unidad,stock,stock_minimo,etiquetas,marca,medidas,precio_bs,precio_usd,imagen) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [...array_values($d), $pbs, $usd, $img]); audit('material_creado', $d['codigo']); }
            ia_sincronizar(); flash('Material guardado.');
        }
    } elseif ($a === 'eliminar') {
        $usado = val('SELECT COUNT(*) FROM cotizacion_detalle WHERE material_id=?', [$id]);
        if ($usado) { q('UPDATE materiales SET activo=0 WHERE id=?', [$id]); flash('El material tiene cotizaciones: se desactivó en lugar de eliminarse.', 'warning'); }
        else { q('DELETE FROM materiales WHERE id=?', [$id]); flash('Material eliminado.'); }
        audit('material_baja', "id=$id"); ia_sincronizar();
    } elseif ($a === 'activar') { q('UPDATE materiales SET activo=1 WHERE id=?', [$id]); ia_sincronizar(); flash('Material reactivado.'); }
    elseif ($a === 'stock') { q('UPDATE materiales SET stock=GREATEST(stock+?,0) WHERE id=?', [(int)$_POST['delta'], $id]); audit('ajuste_stock', "id=$id delta=" . (int)$_POST['delta']); ia_sincronizar(); flash('Stock ajustado.'); }
    redirect('admin/materiales.php');
}
$edit = isset($_GET['editar']) ? one('SELECT * FROM materiales WHERE id=?', [(int)$_GET['editar']]) : null;
$nuevo = isset($_GET['nuevo']) || $edit;
$bq = trim($_GET['q'] ?? ''); $bc = (int)($_GET['cat'] ?? 0);
$w = ['1=1']; $p = [];
if ($bq !== '') { $w[] = '(m.nombre LIKE ? OR m.marca LIKE ? OR m.etiquetas LIKE ?)'; array_push($p, "%$bq%", "%$bq%", "%$bq%"); }
if ($bc) { $w[] = 'm.categoria_id=?'; $p[] = $bc; }
$rows = all('SELECT m.*, c.nombre categoria FROM materiales m JOIN categorias c ON c.id=m.categoria_id WHERE ' . implode(' AND ', $w) . ' ORDER BY c.id, m.nombre', $p);
page_header('Catálogo e inventario', 'Materiales, fotos, medidas, precios y existencias'); ?>
<?php $pF = $edit ? $pE : $pC; if ($nuevo && !$edit && !($pC && $pP)) $nuevo = false; if ($nuevo): ?><div class="card p-3 mb-4"><h5><?= $edit ? 'Editar material' : 'Nuevo material' ?></h5><?php if ($edit && !$pE): ?><p class="small text-muted">Solo tiene permiso para cambiar el precio.</p><?php elseif ($edit && !$pP): ?><p class="small text-muted">No tiene permiso para cambiar precios: esos campos están bloqueados.</p><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="row g-2"><?= csrf_field() ?><input type="hidden" name="accion" value="guardar"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
<div class="col-md-3"><label class="form-label small mb-0">Categoría</label><select name="categoria_id" <?= $pF ? "" : "disabled" ?> class="form-select form-select-sm"><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= ($edit['categoria_id'] ?? 0)==$c['id']?'selected':'' ?>><?= e($c['nombre']) ?></option><?php endforeach; ?></select></div>
<div class="col-md-6"><label class="form-label small mb-0">Nombre</label><input name="nombre" <?= $pF ? "" : "disabled" ?> class="form-control form-control-sm" required value="<?= e($edit['nombre'] ?? '') ?>"></div>
<div class="col-md-3"><label class="form-label small mb-0">Unidad</label><input name="unidad" <?= $pF ? "" : "disabled" ?> class="form-control form-control-sm" value="<?= e($edit['unidad'] ?? 'unidad') ?>"></div>
<div class="col-md-3"><label class="form-label small mb-0">Marca</label><input name="marca" <?= $pF ? "" : "disabled" ?> class="form-control form-control-sm" value="<?= e($edit['marca'] ?? '') ?>"></div>
<div class="col-md-3"><label class="form-label small mb-0">Medidas / presentación</label><input name="medidas" <?= $pF ? "" : "disabled" ?> class="form-control form-control-sm" placeholder="24 × 12 × 9 cm" value="<?= e($edit['medidas'] ?? '') ?>"></div>
<div class="col-md-6"><label class="form-label small mb-0">Foto del material (JPG/PNG/WEBP, máx. 3 MB)</label><div class="d-flex gap-2 align-items-center"><?php if ($edit) echo mat_img($edit, 'mat-thumb'); ?><input type="file" name="imagen" accept="image/*" class="form-control form-control-sm" <?= $pF ? "" : "disabled" ?>></div></div>
<div class="col-md-6"><label class="form-label small mb-0">Descripción</label><input name="descripcion" <?= $pF ? "" : "disabled" ?> class="form-control form-control-sm" value="<?= e($edit['descripcion'] ?? '') ?>"></div>
<div class="col-md-6"><label class="form-label small mb-0">Etiquetas de compatibilidad (separadas por espacio; las usa la IA)</label><input name="etiquetas" <?= $pF ? "" : "disabled" ?> class="form-control form-control-sm" value="<?= e($edit['etiquetas'] ?? '') ?>"></div>
<div class="col-md-2"><label class="form-label small mb-0">Precio Bs.</label><input type="number" step="0.01" min="0" name="precio_bs" <?= $pP ? "" : "disabled" ?> class="form-control form-control-sm" value="<?= e($edit['precio_bs'] ?? '0') ?>"></div>
<div class="col-md-2"><label class="form-label small mb-0">Precio USD (opc.)</label><input type="number" step="0.01" min="0" name="precio_usd" <?= $pP ? "" : "disabled" ?> class="form-control form-control-sm" value="<?= e($edit['precio_usd'] ?? '') ?>" title="Si se llena, Bs = USD × tipo de cambio (<?= $tc ?>)"></div>
<div class="col-md-2"><label class="form-label small mb-0">Stock</label><input type="number" min="0" name="stock" class="form-control form-control-sm" value="<?= e($edit['stock'] ?? '0') ?>"></div>
<div class="col-md-2"><label class="form-label small mb-0">Stock mínimo</label><input type="number" min="0" name="stock_minimo" class="form-control form-control-sm" value="<?= e($edit['stock_minimo'] ?? '10') ?>"></div>
<div class="col-12"><button class="btn btn-primary btn-sm">Guardar</button> <a href="materiales.php" class="btn btn-sm btn-outline-secondary">Cancelar</a></div></form></div><?php endif; ?>
<form class="row g-2 mb-3"><div class="col-auto"><input name="q" value="<?= e($bq) ?>" class="form-control form-control-sm" placeholder="Buscar por nombre o marca"></div>
<div class="col-auto"><select name="cat" class="form-select form-select-sm"><option value="0">Todas las categorías</option><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $bc==$c['id']?'selected':'' ?>><?= e($c['nombre']) ?></option><?php endforeach; ?></select></div>
<div class="col-auto"><button class="btn btn-sm btn-dark">Buscar</button> <?php if ($pC && $pP): ?><a class="btn btn-sm btn-success" href="?nuevo=1">+ Nuevo material</a><?php endif; ?> </div></form>
<div class="card table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th></th><th>Material</th><th>Categoría</th><th class="text-end">Precio Bs.</th><th class="text-end">Stock</th><th>Ajuste</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $bajo = $r['stock'] <= $r['stock_minimo']; ?>
<tr class="<?= $bajo ? 'stock-bajo' : '' ?> <?= $r['activo'] ? '' : 'text-muted' ?>"><td style="width:56px"><?= mat_img($r, 'mat-thumb') ?></td><td><?= e($r['nombre']) ?><?= $r['activo'] ? '' : ' <span class="badge bg-secondary">inactivo</span>' ?><div class="small text-muted"><?= e(trim(($r['marca'] ? $r['marca'] . ' · ' : '') . $r['medidas'])) ?></div></td><td><?= e($r['categoria']) ?></td>
<td class="text-end"><?= bs(pu($r['precio_bs'])) ?><?= $r['precio_usd'] !== null ? '<div class="small text-muted">$ ' . number_format($r['precio_usd'], 2) . '</div>' : '' ?></td>
<td class="text-end"><?= $r['stock'] ?> <?= $bajo ? '⚠️' : '' ?></td>
<td><?php if ($pS): ?><form method="post" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="accion" value="stock"><input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="number" name="delta" value="0" class="form-control form-control-sm" style="width:80px"><button class="btn btn-sm btn-outline-secondary">±</button></form><?php else: ?><span class="text-muted small">—</span><?php endif; ?></td>
<td class="text-nowrap"><?php if ($pE || $pP): ?><a class="btn btn-sm btn-outline-primary" href="?editar=<?= $r['id'] ?>"><?= $pE ? 'Editar' : 'Cambiar precio' ?></a><?php endif; ?>
<?php if ($pB): ?><form method="post" class="d-inline" onsubmit="return confirm('¿Continuar?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><?php if ($r['activo']): ?><button name="accion" value="eliminar" class="btn btn-sm btn-outline-danger">Eliminar</button><?php else: ?><button name="accion" value="activar" class="btn btn-sm btn-outline-success">Activar</button><?php endif; ?></form><?php endif; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="text-muted">Sin resultados.</td></tr><?php endif; ?></tbody></table></div>
<?php page_footer();
