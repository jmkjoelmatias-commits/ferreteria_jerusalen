<?php require __DIR__ . '/../../app/helpers.php'; $me = require_role(1);
$roles = all('SELECT * FROM roles ORDER BY id');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['accion'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if ($a === 'crear' || $a === 'editar') {
        $d = ['nombre'=>trim($_POST['nombre']),'apellido'=>trim($_POST['apellido']),'usuario'=>trim($_POST['usuario']),'email'=>trim($_POST['email']),'telefono'=>trim($_POST['telefono']),'rol_id'=>(int)$_POST['rol_id']];
        $pw = $_POST['password'] ?? ''; $perm = $d['rol_id'] === 2 ? implode(',', array_values(array_intersect(array_keys(PERMISOS_ADMIN), (array)($_POST['permisos'] ?? [])))) : null;
        $dup = val('SELECT COUNT(*) FROM usuarios WHERE (usuario=? OR email=?) AND id<>?', [$d['usuario'], $d['email'], $id]);
        if (!$d['nombre'] || !$d['apellido'] || !preg_match('/^[A-Za-z0-9_.]{4,30}$/', $d['usuario']) || !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) flash('Datos no válidos.', 'danger');
        elseif ($dup) flash('Usuario o correo ya existen.', 'danger');
        elseif ($a === 'crear') {
            $ev = pw_evaluar($pw, $d['usuario']);
            if (!$ev['confiable']) flash('La contraseña no es confiable (nivel: ' . $ev['nivel'] . '). Use 8+ caracteres con mayúsculas, minúsculas, números y símbolos.', 'danger');
            else { q('INSERT INTO usuarios (rol_id,nombre,apellido,usuario,email,telefono,password_hash,permisos) VALUES (?,?,?,?,?,?,?,?)', [$d['rol_id'],$d['nombre'],$d['apellido'],$d['usuario'],$d['email'],$d['telefono'],password_hash($pw, PASSWORD_BCRYPT),$perm]); audit('usuario_creado', $d['usuario'] . ($d['rol_id'] === 2 ? " permisos=" . $perm : '')); flash('Usuario creado.'); }
        } else {
            if ($id === $me['id'] && $d['rol_id'] !== 1) { flash('No puede quitarse a sí mismo el rol SuperAdmin.', 'danger'); }
            else {
                q('UPDATE usuarios SET rol_id=?,nombre=?,apellido=?,usuario=?,email=?,telefono=?,permisos=? WHERE id=?', [$d['rol_id'],$d['nombre'],$d['apellido'],$d['usuario'],$d['email'],$d['telefono'],$perm,$id]);
                if ($pw !== '') { if (!pw_evaluar($pw, $d['usuario'])['confiable']) flash('La contraseña no es confiable; no se cambió.', 'warning'); else q('UPDATE usuarios SET password_hash=? WHERE id=?', [password_hash($pw, PASSWORD_BCRYPT), $id]); }
                audit('usuario_editado', $d['usuario'] . ($d['rol_id'] === 2 ? " permisos=" . $perm : '')); flash('Usuario actualizado.');
            }
        }
    } elseif ($a === 'estado' && $id !== $me['id']) {
        q("UPDATE usuarios SET estado=IF(estado='activo','inactivo','activo'), intentos_fallidos=0, bloqueado_hasta=NULL WHERE id=?", [$id]);
        audit('usuario_estado', "id=$id"); flash('Estado actualizado.');
    } elseif ($a === 'desbloquear') { q('UPDATE usuarios SET intentos_fallidos=0, bloqueado_hasta=NULL WHERE id=?', [$id]); flash('Cuenta desbloqueada.'); }
    redirect('superadmin/usuarios.php');
}
$edit = isset($_GET['editar']) ? one('SELECT * FROM usuarios WHERE id=?', [(int)$_GET['editar']]) : null;
$filtro = (int)($_GET['rol'] ?? 0);
$us = all('SELECT u.*, r.nombre rol FROM usuarios u JOIN roles r ON r.id=u.rol_id ' . ($filtro ? 'WHERE u.rol_id=' . $filtro : '') . ' ORDER BY u.rol_id, u.nombre');
page_header('Gestión de usuarios y roles'); ?>
<div class="row g-4"><div class="col-lg-4"><div class="card p-3"><h5><?= $edit ? 'Editar usuario' : 'Nuevo usuario' ?></h5>
<form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="<?= $edit ? 'editar' : 'crear' ?>"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
<?php foreach (['nombre'=>'Nombre','apellido'=>'Apellido','usuario'=>'Usuario','email'=>'Correo','telefono'=>'Teléfono'] as $k=>$l): ?>
<div class="mb-2"><label class="form-label small mb-0"><?= $l ?></label><input name="<?= $k ?>" class="form-control form-control-sm" value="<?= e($edit[$k] ?? '') ?>" <?= $k!=='telefono'?'required':'' ?>></div><?php endforeach; ?>
<div class="mb-2"><label class="form-label small mb-0">Rol</label><select name="rol_id" class="form-select form-select-sm"><?php foreach ($roles as $r): ?><option value="<?= $r['id'] ?>" <?= ($edit['rol_id'] ?? 3) == $r['id'] ? 'selected' : '' ?>><?= e($r['nombre']) ?></option><?php endforeach; ?></select></div>
<div class="mb-3 p-2 border rounded" id="permisos-admin" style="display:none"><div class="d-flex justify-content-between align-items-center mb-1"><div class="small fw-semibold"><i class="bi bi-key"></i> ¿Qué puede hacer este Administrador?</div><div class="small"><a href="#" id="perm-todo">Marcar todo</a> · <a href="#" id="perm-nada">Quitar todo</a></div></div>
<?php $mias = $edit ? explode(',', (string)($edit['permisos'] ?? '')) : array_keys(PERMISOS_ADMIN); $gr = ''; foreach (PERMISOS_ADMIN as $k => [$g, $txt]): if ($g !== $gr): $gr = $g; ?><div class="small text-muted mt-2 mb-0 text-uppercase" style="font-size:.7rem;letter-spacing:.05em"><?= e($g) ?></div><?php endif; ?>
<div class="form-check"><input class="form-check-input perm-chk" type="checkbox" name="permisos[]" value="<?= $k ?>" id="pm_<?= $k ?>" <?= in_array($k, $mias, true) ? 'checked' : '' ?>><label class="form-check-label small" for="pm_<?= $k ?>"><?= e($txt) ?></label></div><?php endforeach; ?></div>
<script>(function(){var s=document.querySelector('[name=rol_id]'),b=document.getElementById('permisos-admin');function t(){b.style.display=s.value==='2'?'':'none'}s.addEventListener('change',t);t();[['perm-todo',true],['perm-nada',false]].forEach(function(x){document.getElementById(x[0]).addEventListener('click',function(e){e.preventDefault();document.querySelectorAll('.perm-chk').forEach(function(c){c.checked=x[1]})})});})();</script>
<?php pw_widget('password', 'Contraseña' . ($edit ? ' (vacío = no cambiar)' : ''), true, !$edit); ?>
<button type="button" class="btn btn-sm btn-outline-secondary mb-3" data-gen-pw="[name=password]"><i class="bi bi-magic"></i> Generar contraseña segura</button><br>
<button class="btn btn-primary btn-sm"><?= $edit ? 'Guardar' : 'Crear' ?></button> <?php if ($edit): ?><a href="usuarios.php" class="btn btn-sm btn-outline-secondary">Cancelar</a><?php endif; ?>
</form></div></div>
<div class="col-lg-8"><div class="mb-2"><?php foreach ([0=>'Todos'] + array_column($roles, 'nombre', 'id') as $i=>$n): ?><a class="btn btn-sm <?= $filtro==$i?'btn-dark':'btn-outline-dark' ?>" href="?rol=<?= $i ?>"><?= e($n) ?></a> <?php endforeach; ?></div>
<div class="table-responsive card"><table class="table table-sm align-middle mb-0"><thead><tr><th>Usuario</th><th>Nombre</th><th>Rol</th><th>Estado</th><th>Último acceso</th><th></th></tr></thead><tbody>
<?php foreach ($us as $u): $bl = $u['bloqueado_hasta'] && strtotime($u['bloqueado_hasta']) > time(); ?>
<tr><td><?= e($u['usuario']) ?><div class="small text-muted"><?= e($u['email']) ?></div></td><td><?= e($u['nombre'].' '.$u['apellido']) ?></td><td><span class="badge bg-secondary"><?= e($u['rol']) ?></span><?php if ((int)$u['rol_id'] === 2): $n = count(array_filter(explode(',', (string)$u['permisos']))); ?><div class="small mt-1 text-muted"><i class="bi bi-key"></i> <?= $n ?> de <?= count(PERMISOS_ADMIN) ?> funciones</div><?php endif; ?></td>
<td><span class="badge bg-<?= $u['estado']==='activo'?'success':'danger' ?>"><?= e($u['estado']) ?></span><?= $bl ? ' <span class="badge bg-warning text-dark">bloqueado</span>' : '' ?></td>
<td class="small"><?= e($u['ultimo_acceso'] ?? '—') ?></td><td class="text-nowrap">
<a class="btn btn-sm btn-outline-primary" href="?editar=<?= $u['id'] ?>">Editar</a>
<?php if ($u['id'] != $me['id']): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $u['id'] ?>"><button name="accion" value="estado" class="btn btn-sm btn-outline-<?= $u['estado']==='activo'?'danger':'success' ?>"><?= $u['estado']==='activo'?'Desactivar':'Activar' ?></button><?php if ($bl): ?> <button name="accion" value="desbloquear" class="btn btn-sm btn-outline-warning">Desbloquear</button><?php endif; ?></form><?php endif; ?>
</td></tr><?php endforeach; ?></tbody></table></div></div></div>
<?php page_footer();
