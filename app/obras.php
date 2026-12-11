<?php
/**
 * Cotización por obra: calculadora de materiales (losa alivianada y muro de ladrillo), 3 opciones de presupuesto,
 * alerta de faltantes e interpretación de pedidos escritos en lenguaje natural.
 * Las cantidades son ESTIMACIONES con fórmulas de obra gruesa (ver ia/formulas.py); no reemplazan a un ingeniero.
 */
require_once __DIR__ . '/helpers.php';

const OBRA_DESP = 0.065;
const OPCIONES = [
    'economica' => ['nombre' => 'Económica', 'icono' => 'piggy-bank',  'cemento' => 'CEM-001', 'fierro' => 'FIE-001', 'caseton' => 'CAS-001', 'caseton_h' => 12, 'ladrillo' => 'LAD-001', 'refuerzo' => 0,
                    'desc' => 'Cemento IP-30, fierro de 8 mm, casetón de 12 cm y ladrillo de 6 huecos. Menor costo.'],
    'estandar'  => ['nombre' => 'Estándar',  'icono' => 'check2-circle', 'cemento' => 'CEM-003', 'fierro' => 'FIE-002', 'caseton' => 'CAS-001', 'caseton_h' => 12, 'ladrillo' => 'LAD-002', 'refuerzo' => 1,
                    'desc' => 'Cemento uso general, fierro de 10 mm, casetón de 12 cm y ladrillo de 18 huecos. Equilibrio costo/calidad.'],
    'reforzada' => ['nombre' => 'Reforzada', 'icono' => 'shield-check', 'cemento' => 'CEM-002', 'fierro' => 'FIE-003', 'caseton' => 'CAS-002', 'caseton_h' => 15, 'ladrillo' => 'LAD-002', 'refuerzo' => 2,
                    'desc' => 'Cemento IP-40, fierro de 12 mm, casetón de 15 cm, ladrillo de 18 huecos y más refuerzo. Máxima resistencia.'],
];

function mat_por_codigo(string $cod): ?array {
    static $c = []; if (isset($c[$cod])) return $c[$cod];
    return $c[$cod] = (one('SELECT m.*, c.nombre categoria FROM materiales m JOIN categorias c ON c.id=m.categoria_id WHERE m.codigo=? AND m.activo=1', [$cod]) ?: null);
}

/** Consumos con la fórmula de ingeniería (idéntica a ia/formulas.py). */
function obra_formula(string $tipo, array $p): array {
    $ref = [0 => 1.0, 1 => 1.15, 2 => 1.30][(int)($p['refuerzo'] ?? 0)];
    if ($tipo === 'losa') {
        $a = (float)$p['luz']; $b = (float)$p['ancho']; $A = $a * $b; $k = ((int)($p['caseton_h'] ?? 12)) === 15 ? 0.030 : 0.025;
        $cem = $A * (0.05 + $k) * 7; $fie = ($A * 8 + 4 * ($a + $b)) * $ref; $cla = $A * 0.10; $lad = 0;
    } else {
        $L = (float)$p['luz']; $H = (float)$p['ancho']; $A = $L * $H; $h = (int)($p['huecos'] ?? 18); $caras = (int)($p['caras'] ?? 0);
        $lad = $A * ($h === 6 ? 20 : 40); $cem = $A * (($h === 6 ? 0.018 : 0.025) * 8 + $caras * 0.02 * 8); $fie = $A * 0.9 * $ref; $cla = $A * 0.02;
    }
    $f = 1 + OBRA_DESP;
    return ['cemento_bolsas' => $cem * $f, 'fierro_m' => $fie * $f, 'alambre_kg' => $fie * 0.5 * 0.02 * $f, 'clavos_kg' => $cla * $f, 'ladrillos' => $lad * $f, 'fuente' => 'formula'];
}

/** Consumos con el modelo de Scikit-Learn (entrenado con el dataset); si no está disponible usa la fórmula. */
function obra_consumos(string $tipo, array $p): array {
    $in = json_encode(['tipo' => $tipo] + $p);
    if (function_exists('proc_open')) {
        $pr = @proc_open([cfg()['python'], __DIR__ . '/../ia/calculadora.py'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (is_resource($pr)) {
            fwrite($pipes[0], $in); fclose($pipes[0]); stream_set_timeout($pipes[1], 20);
            $o = stream_get_contents($pipes[1]); fclose($pipes[1]); fclose($pipes[2]);
            $code = proc_close($pr); $j = json_decode((string)$o, true);
            if ($code === 0 && isset($j['cemento_bolsas'])) return $j;
        }
    }
    return obra_formula($tipo, $p);
}

/** Geometría exacta de la losa: viguetas y casetones. */
function losa_geometria(float $luz, float $ancho): array {
    $corto = min($luz, $ancho); $largo = max($luz, $ancho);
    $tramos = max(1, (int)ceil($corto / 5)); $luz_tramo = $corto / $tramos;
    $n_v = (int)floor($largo / 0.52) + 1;
    $len = $luz_tramo + 0.2 <= 3 ? 3 : ($luz_tramo + 0.2 <= 4 ? 4 : 5);
    return ['viguetas' => $n_v * $tramos, 'long' => $len, 'tramos' => $tramos, 'casetones' => (int)(($n_v - 1) * ceil($corto)), 'corto' => $corto, 'largo' => $largo];
}

/** Arma las tres opciones de presupuesto. $p: luz, ancho, huecos (0 = automático), caras. */
function obra_opciones(string $tipo, array $p): array {
    $res = []; $avisos = [];
    foreach (OPCIONES as $k => $o) {
        $pp = $p + ['refuerzo' => $o['refuerzo']]; $pp['refuerzo'] = $o['refuerzo'];
        if ($tipo === 'losa') { $pp['caseton_h'] = $o['caseton_h']; }
        else { $pp['huecos'] = ((int)($p['huecos'] ?? 0)) ?: ($o['ladrillo'] === 'LAD-001' ? 6 : 18); }
        $c = obra_consumos($tipo, $pp); $rows = [];
        $add = function (string $cod, float $cant, string $nota = '') use (&$rows) { $m = mat_por_codigo($cod); if (!$m || $cant <= 0) return; $q = (int)ceil($cant - 1e-9); $rows[] = ['m' => $m, 'cant' => $q, 'sub' => $q * pu($m['precio_bs']), 'nota' => $nota]; };
        if ($tipo === 'losa') {
            $g = losa_geometria((float)$p['luz'], (float)$p['ancho']);
            $add(['3' => 'VIG-001', '4' => 'VIG-002', '5' => 'VIG-003'][(string)$g['long']], $g['viguetas'], 'Vigueta de ' . $g['long'] . ' m' . ($g['tramos'] > 1 ? ' (' . $g['tramos'] . ' tramos)' : ''));
            $add($o['caseton'], $g['casetones'] * 1.03, 'Casetón ' . $o['caseton_h'] . ' cm');
            $add($o['cemento'], $c['cemento_bolsas'], 'Capa de compresión y nervios');
            $add($o['fierro'], $c['fierro_m'] / 12, 'Malla y borde');
            $add('ALA-001', max(1, $c['alambre_kg']), 'Amarre de armadura');
            $add('CLA-002', max(1, $c['clavos_kg']), 'Encofrado');
            if ($g['tramos'] > 1) $avisos['luz'] = 'La luz supera 5 m: se calcularon ' . $g['tramos'] . ' tramos de vigueta y necesitará una viga de apoyo intermedia. Consulte a un ingeniero.';
        } else {
            $cod = $pp['huecos'] === 6 ? 'LAD-001' : 'LAD-002';
            $add($cod, $c['ladrillos'], 'Ladrillo ' . $pp['huecos'] . ' huecos');
            $add($o['cemento'], $c['cemento_bolsas'], 'Mortero' . ((int)($p['caras'] ?? 0) ? ' y revoque' : ''));
            $add($o['fierro'] === 'FIE-003' ? 'FIE-002' : 'FIE-001', $c['fierro_m'] / 12, 'Amarres y coronación');
            $add('ALA-001', max(1, $c['alambre_kg']), 'Amarre de armadura');
            $add('CLA-001', max(1, $c['clavos_kg']), 'Encofrado de columnas');
        }
        $tot = array_sum(array_column($rows, 'sub')); $sinstock = [];
        foreach ($rows as $r) if ($r['cant'] > $r['m']['stock']) $sinstock[] = $r['m']['nombre'] . " (hay {$r['m']['stock']}, se necesitan {$r['cant']})";
        $res[$k] = ['info' => $o, 'items' => $rows, 'total' => $tot, 'sin_stock' => $sinstock, 'fuente' => $c['fuente'] ?? 'formula'];
    }
    return ['opciones' => $res, 'avisos' => $avisos];
}

function obra_descripcion(string $tipo, array $p): string {
    if ($tipo === 'losa') return sprintf('Losa alivianada %s x %s m (%s m²)', rtrim(rtrim(number_format($p['luz'], 2, '.', ''), '0'), '.'), rtrim(rtrim(number_format($p['ancho'], 2, '.', ''), '0'), '.'), number_format($p['luz'] * $p['ancho'], 1, '.', ''));
    $h = (int)($p['huecos'] ?? 0);
    return sprintf('Muro de ladrillo%s de %s m² (%s x %s m)%s', $h ? " de $h huecos" : '', number_format($p['luz'] * $p['ancho'], 1, '.', ''), $p['luz'], $p['ancho'], ((int)($p['caras'] ?? 0)) ? ', con revoque' : '');
}

/** Alerta de faltantes: revisa que la lista esté completa. $items: filas con id, codigo, categoria, cant, nombre. */
function faltantes(array $items): array {
    $q = []; $len = 0;
    foreach ($items as $i) {
        $q[$i['categoria']] = ($q[$i['categoria']] ?? 0) + $i['cant'];
        if ($i['categoria'] === 'Viguetas') $len += $i['cant'] * (float)preg_replace('/\D/', '', substr($i['codigo'], -1) === '1' ? '3' : (substr($i['codigo'], -1) === '2' ? '4' : '5'));
    }
    $vig = $q['Viguetas'] ?? 0; $cas = $q['Casetones'] ?? 0; $cem = $q['Cemento'] ?? 0; $fie = $q['Fierro'] ?? 0; $ala = $q['Alambre'] ?? 0; $cla = $q['Clavos'] ?? 0; $lad = $q['Ladrillo'] ?? 0;
    $fm = 0; foreach ($items as $i) if ($i['categoria'] === 'Fierro') $fm += $i['cant'] * 12;
    $out = []; $f = 1 + OBRA_DESP;
    $area = $cas ? $cas * 0.40 : ($len ? $len * 0.52 : 0);
    if ($vig && !$cas) $out[] = ['msg' => 'Tiene viguetas pero ningún casetón de plastoformo entre ellas.', 'cod' => 'CAS-001', 'cant' => (int)round($len * 0.94)];
    if ($cas && !$vig) $out[] = ['msg' => 'Tiene casetones pero no las viguetas que los soportan.', 'cod' => 'VIG-002', 'cant' => (int)ceil($area / (0.52 * 4))];
    if ($area > 0) {
        $nec = $area * 0.075 * 7 * $f;
        if (!$cem) $out[] = ['msg' => 'Falta el cemento de la capa de compresión de la losa (≈ ' . ceil($nec) . ' bolsas).', 'cod' => 'CEM-003', 'cant' => (int)ceil($nec)];
        elseif ($cem < 0.6 * $nec && !$lad) $out[] = ['msg' => 'El cemento parece insuficiente para la capa de compresión: faltan unas ' . ceil($nec - $cem) . ' bolsas.', 'cod' => 'CEM-003', 'cant' => (int)ceil($nec - $cem)];
        if (!$fie) $out[] = ['msg' => 'Falta el fierro de la malla de repartición y borde de la losa (≈ ' . ceil($area * 8 * $f / 12) . ' barras de 8 mm).', 'cod' => 'FIE-001', 'cant' => (int)ceil(($area * 8 + 4 * sqrt($area) * 2) * $f / 12)];
        if (!$cla) $out[] = ['msg' => 'Falta clavos para el encofrado y apuntalado de la losa.', 'cod' => 'CLA-002', 'cant' => max(1, (int)ceil($area * 0.10 * $f))];
    }
    if ($lad) {
        $h6 = 0; foreach ($items as $i) if ($i['codigo'] === 'LAD-001') $h6 += $i['cant'];
        $m2 = $h6 >= $lad / 2 ? $lad / 20 : $lad / 40; $mort = $m2 * ($h6 >= $lad / 2 ? 0.018 : 0.025) * 8 * $f;
        if (!$cem) $out[] = ['msg' => 'Falta el cemento para pegar los ladrillos (≈ ' . ceil($mort) . ' bolsas de mortero).', 'cod' => 'CEM-003', 'cant' => (int)ceil($mort)];
        elseif ($cem < 0.6 * $mort && !$area) $out[] = ['msg' => 'El cemento no alcanza para el mortero: faltan unas ' . ceil($mort - $cem) . ' bolsas.', 'cod' => 'CEM-003', 'cant' => (int)ceil($mort - $cem)];
        if (!$fie) $out[] = ['msg' => 'Falta fierro de amarre (columnas y viga de coronación) para el muro (≈ ' . ceil($m2 * 0.9 * $f / 12) . ' barras de 8 mm).', 'cod' => 'FIE-001', 'cant' => max(1, (int)ceil($m2 * 0.9 * $f / 12))];
    }
    if ($fie && !$ala) $out[] = ['msg' => 'Hay fierro pero falta alambre de amarre para armar la estructura.', 'cod' => 'ALA-001', 'cant' => max(1, (int)ceil($fm * 0.5 * 0.02))];
    return $out;
}

/** Interpreta un pedido en lenguaje natural (reglas + expresiones regulares; no usa servicios externos). */
function parse_pedido(string $texto): ?array {
    $t = mb_strtolower(trim($texto));
    $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', '²' => '2', '×' => 'x', ',' => '.']);
    if ($t === '') return null;
    $pl = preg_match('/\b(losa|techo|entrepiso|cubierta|vaciado)\b/', $t, $ml, PREG_OFFSET_CAPTURE);
    $pm = preg_match('/\b(muro|pared|paredes|tabique|cerco|cerramiento|ladrillo|ladrillos)\b/', $t, $mm, PREG_OFFSET_CAPTURE);
    if (!$pl && !$pm) return null;
    $tipo = ($pl && (!$pm || $ml[0][1] <= $mm[0][1])) ? 'losa' : 'muro';
    $sup = []; $luz = $ancho = null;
    $num = '(\d+(?:\.\d+)?)';
    if (preg_match("/$num\s*(?:m|mts|metros)?\s*(?:x|por|\*)\s*$num/", $t, $d)) { $luz = (float)$d[1]; $ancho = (float)$d[2]; }
    elseif (preg_match("/$num\s*(?:m2|mts2|metros cuadrados|metro cuadrado|mt2)/", $t, $d)) {
        $A = (float)$d[1];
        if ($tipo === 'losa') { $luz = min(4.0, round(sqrt($A), 1)); $ancho = round($A / $luz, 1); $sup[] = "Con solo el área asumí una losa rectangular de {$luz} x {$ancho} m (luz de vigueta ≤ 4 m)."; }
        else { $ancho = 2.5; $luz = round($A / $ancho, 1); $sup[] = "Con solo el área asumí un muro de {$luz} m de largo por 2,5 m de alto."; }
    } elseif (preg_match("/$num\s*(?:m|metros|mts)\s*de\s*largo.*?$num\s*(?:m|metros|mts)?\s*de\s*(?:alto|altura)/", $t, $d)) { $luz = (float)$d[1]; $ancho = (float)$d[2]; }
    if (!$luz || !$ancho || $luz <= 0 || $ancho <= 0 || $luz * $ancho > 5000) return ['error' => 'Entendí que es ' . ($tipo === 'losa' ? 'una losa' : 'un muro') . ', pero no encontré las medidas. Escriba algo como «losa de 6x8 m» o «muro de 20 m²».'];
    $huecos = preg_match('/\b18\s*huecos/', $t) ? 18 : (preg_match('/\b6\s*huecos/', $t) ? 6 : 0);
    $caras = 0;
    if (preg_match('/revoque|revocado|enlucido|tarrajeo/', $t)) { $caras = preg_match('/ambas|dos caras|2 caras|los dos lados/', $t) ? 2 : 1; }
    $p = ['luz' => $luz, 'ancho' => $ancho];
    if ($tipo === 'muro') { $p['huecos'] = $huecos; $p['caras'] = $caras; }
    return ['tipo' => $tipo, 'p' => $p, 'supuestos' => $sup, 'entendido' => obra_descripcion($tipo, $p + ['huecos' => $huecos, 'caras' => $caras])];
}
