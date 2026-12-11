<?php
require_once __DIR__ . '/helpers.php';

function ia_modelo_path(): string { return __DIR__ . '/../ia/modelo.json'; }

/** Exporta el catálogo y las asociaciones de compra al archivo que lee el motor Python. */
function ia_sincronizar(): int {
    $m = all('SELECT m.id, c.nombre AS categoria, m.etiquetas, m.stock FROM materiales m JOIN categorias c ON c.id=m.categoria_id WHERE m.activo=1');
    $a = all("SELECT d1.material_id a, d2.material_id b, COUNT(*) n FROM cotizacion_detalle d1
              JOIN cotizacion_detalle d2 ON d1.cotizacion_id=d2.cotizacion_id AND d1.material_id<d2.material_id
              JOIN cotizaciones c ON c.id=d1.cotizacion_id WHERE c.estado='confirmada' GROUP BY a,b");
    $cnt = []; foreach (all("SELECT d.material_id, COUNT(DISTINCT d.cotizacion_id) n FROM cotizacion_detalle d JOIN cotizaciones c ON c.id=d.cotizacion_id WHERE c.estado='confirmada' GROUP BY d.material_id") as $r) $cnt[(int)$r['material_id']] = (int)$r['n'];
    $ncot = (int)val("SELECT COUNT(*) FROM cotizaciones WHERE estado='confirmada'");
    $asoc = array_map(fn($r) => [(int)$r['a'], (int)$r['b'], (int)$r['n']], $a);
    $mats = array_map(fn($r) => ['id'=>(int)$r['id'],'categoria'=>$r['categoria'],'etiquetas'=>$r['etiquetas'],'stock'=>(int)$r['stock']], $m);
    file_put_contents(ia_modelo_path(), json_encode(['materiales'=>$mats,'asociaciones'=>$asoc,'conteos'=>$cnt,'n_cotizaciones'=>$ncot], JSON_UNESCAPED_UNICODE));
    set_conf('ia_ultima_sincronizacion', date('Y-m-d H:i:s'));
    return count($mats);
}

/** Recomienda materiales complementarios. Usa Python/Scikit-Learn y, si no está disponible, un cálculo equivalente en PHP. */
function ia_recomendar(array $ids, int $n = 0): array {
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return [];
    $n = $n ?: (int)conf('ia_top_n', 4);
    if (!is_file(ia_modelo_path())) ia_sincronizar();
    $res = ia_python($ids, $n) ?? ia_php($ids, $n);
    if (!$res) return [];
    $in = implode(',', array_map('intval', array_column($res, 'id')));
    $rows = []; foreach (all("SELECT m.*, c.nombre categoria FROM materiales m JOIN categorias c ON c.id=m.categoria_id WHERE m.id IN ($in) AND m.activo=1 AND m.stock>0") as $r) $rows[$r['id']] = $r;
    $nom = []; foreach (all('SELECT id,nombre FROM materiales WHERE id IN (' . implode(',', $ids) . ')') as $r) $nom[$r['id']] = $r['nombre'];
    $out = [];
    foreach ($res as $r) if (isset($rows[$r['id']])) { $x = $rows[$r['id']]; $x['score'] = $r['score']; if (!empty($r['con']) && isset($nom[$r['con']])) $x['razon'] = 'El ' . $r['conf'] . '% de las cotizaciones con «' . mb_strimwidth($nom[$r['con']], 0, 34, '…') . '» también lo llevan'; $out[] = $x; }
    return $out;
}

function ia_python(array $ids, int $n): ?array {
    if (!function_exists('proc_open')) return null;
    $cmd = [cfg()['python'], __DIR__ . '/../ia/recomendador.py', ia_modelo_path(), implode(',', $ids), (string)$n];
    $p = @proc_open($cmd, [1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
    if (!is_resource($p)) return null;
    stream_set_timeout($pipes[1], 8);
    $o = stream_get_contents($pipes[1]); fclose($pipes[1]); fclose($pipes[2]);
    $code = proc_close($p);
    $j = json_decode((string)$o, true);
    return ($code === 0 && is_array($j)) ? $j : null;
}

/** Respaldo en PHP: similitud de coseno sobre bolsa de palabras (categoría + etiquetas). */
function ia_php(array $ids, int $n): array {
    $mod = json_decode(file_get_contents(ia_modelo_path()), true);
    $vec = [];
    foreach ($mod['materiales'] as $m) {
        $w = array_count_values(preg_split('/\s+/', mb_strtolower($m['categoria'].' '.$m['etiquetas']), -1, PREG_SPLIT_NO_EMPTY));
        $vec[$m['id']] = $w;
    }
    $cos = function($a, $b) {
        $d = 0; foreach ($a as $k => $v) if (isset($b[$k])) $d += $v * $b[$k];
        $na = sqrt(array_sum(array_map(fn($x)=>$x*$x, $a))); $nb = sqrt(array_sum(array_map(fn($x)=>$x*$x, $b)));
        return ($na && $nb) ? $d / ($na*$nb) : 0;
    };
    $sc = []; $cat = [];
    foreach ($mod['materiales'] as $m) $cat[$m['id']] = $m['categoria'];
    $cc = array_map(fn($i) => $cat[$i] ?? '', $ids);
    foreach ($mod['materiales'] as $m) {
        if (in_array($m['id'], $ids) || $m['stock'] <= 0 || in_array($m['categoria'], $cc)) continue;
        $s = 0; foreach ($ids as $i) if (isset($vec[$i])) $s += $cos($vec[$i], $vec[$m['id']]);
        $sc[] = ['id'=>$m['id'], 'score'=>round($s / count($ids), 4)];
    }
    usort($sc, fn($a,$b) => $b['score'] <=> $a['score']);
    $out = []; $used = [];
    foreach ($sc as $s) {
        if (($used[$cat[$s['id']]] ?? 0) >= 2 || $s['score'] <= 0) continue;
        $used[$cat[$s['id']]] = ($used[$cat[$s['id']]] ?? 0) + 1; $out[] = $s;
        if (count($out) >= $n) break;
    }
    return $out;
}
