<?php
require_once __DIR__ . '/helpers.php';
function ruta_resp(string $root): string { $r = trim(conf('ruta_respaldo', '')); $r = $r !== '' ? $r : $root . '/backups'; if (!is_dir($r)) @mkdir($r, 0775, true); return $r; }
function hacer_respaldo(?int $uid, string $tipo = 'manual'): array {
    $root = realpath(__DIR__ . '/../..'); $dir = ruta_resp($root); $d = cfg()['db'];
    $arch = 'respaldo_' . date('Ymd_His') . '.sql'; $ruta = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $arch;
    $cmd = [cfg()['mysqldump'], '--host=' . $d['host'], '--port=' . $d['port'], '--user=' . $d['user'], '--routines', '--single-transaction', '--result-file=' . $ruta, $d['name']];
    $env = $d['pass'] !== '' ? ['MYSQL_PWD' => $d['pass']] + getenv() : null;
    $p = @proc_open($cmd, [1 => ['pipe','w'], 2 => ['pipe','w']], $pipes, null, $env);
    if (!is_resource($p)) return [false, 'No se pudo ejecutar mysqldump. Configure la ruta en app/config.php.'];
    $err = stream_get_contents($pipes[2]); $code = proc_close($p);
    if ($code !== 0 || !is_file($ruta)) return [false, 'Falló mysqldump: ' . trim($err)];
    q('INSERT INTO respaldos (archivo,ruta,tamano_kb,usuario_id,tipo) VALUES (?,?,?,?,?)', [$arch, $ruta, (int)ceil(filesize($ruta) / 1024), $uid, $tipo]);
    audit('respaldo_creado', $arch); return [true, $arch];
}
