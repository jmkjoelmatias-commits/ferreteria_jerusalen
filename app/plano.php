<?php
/** Cotización a partir de un plano: lectura con la IA PROPIA (ia/plano/lector.py, sin servicios externos) + cálculo de losa y muros con las fórmulas de obras.php. */
require_once __DIR__ . '/obras.php';

function plano_disponible(): bool { return is_file(__DIR__ . '/../ia/plano/lector.py'); }

/** Lee el plano con el lector propio (Python + OCR local). Devuelve ['ok'=>true,'datos'=>[...]] o ['ok'=>false,'error'=>'...']. */
function plano_leer(string $ruta, string $mime): array {
    $py = cfg()['python']; $script = realpath(__DIR__ . '/../ia/plano/lector.py');
    $out = @shell_exec(escapeshellarg($py) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($ruta) . ' 2>&1');
    $j = $out ? json_decode(trim((string)substr($out, (int)strrpos($out, "\n{") ?: 0)), true) : null;
    if (!$j) return ['ok' => false, 'error' => 'El lector de planos no está instalado en este equipo (ver README: instalar Tesseract y los paquetes de ia/plano/requirements.txt).'];
    if (isset($j['error'])) return ['ok' => false, 'error' => (string)$j['error']];
    $d = plano_normalizar($j);
    return $d ? ['ok' => true, 'datos' => $d] : ['ok' => false, 'error' => 'No se pudieron leer ambientes en esta imagen. Pruebe con una imagen más nítida, de la planta de la casa, o escriba las medidas a mano.'];
}

/** Guarda el plano corregido por la persona como ejemplo para volver a entrenar la IA (ia/plano/dataset_real). */
function plano_guardar_ejemplo(string $img, array $f, float $L, float $A): void {
    $dir = __DIR__ . '/../ia/plano/dataset_real'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $n = 'real_' . date('Ymd_His') . '_' . bin2hex(random_bytes(2)); if (!@copy($img, "$dir/$n.png")) return;
    $amb = array_map(fn($r) => ['nombre' => $r['nombre'], 'largo' => max($r['largo'], $r['ancho']), 'ancho' => min($r['largo'], $r['ancho']), 'techado' => $r['techado']], $f['amb']);
    file_put_contents("$dir/$n.json", json_encode(['ambientes' => $amb, 'largo_total' => $L, 'ancho_total' => $A, 'muros_interiores_m' => $f['int_m'], 'puertas' => $f['puertas'], 'ventanas' => $f['ventanas']], JSON_UNESCAPED_UNICODE));
}

/** Limpia y limita lo que devuelve la IA (nunca se confía en él tal cual). */
function plano_normalizar($j): ?array {
    if (!is_array($j) || empty($j['ambientes']) || !is_array($j['ambientes'])) return null;
    $n = fn($v, $min, $max) => is_numeric($v) ? max($min, min($max, round((float)$v, 2))) : 0.0;
    $amb = [];
    foreach (array_slice($j['ambientes'], 0, 30) as $a) {
        if (!is_array($a)) continue; $l = $n($a['largo'] ?? 0, 0, 60); $w = $n($a['ancho'] ?? 0, 0, 60);
        if ($l >= 0.5 && $w >= 0.5) $amb[] = ['nombre' => mb_substr(trim(strip_tags((string)($a['nombre'] ?? 'Ambiente'))), 0, 40) ?: 'Ambiente', 'largo' => $l, 'ancho' => $w, 'techado' => !isset($a['techado']) || (bool)$a['techado']];
    }
    if (!$amb) return null;
    return ['ambientes' => $amb, 'largo_total' => $n($j['largo_total'] ?? 0, 0, 60), 'ancho_total' => $n($j['ancho_total'] ?? 0, 0, 60), 'muros_interiores_m' => $n($j['muros_interiores_m'] ?? 0, 0, 300),
            'puertas' => (int)$n($j['puertas'] ?? 0, 0, 40), 'ventanas' => (int)$n($j['ventanas'] ?? 0, 0, 60), 'notas' => mb_substr(trim(strip_tags((string)($j['notas'] ?? ''))), 0, 300)];
}

/** Sugerencias iniciales del formulario a partir de lo leído. */
function plano_sugerir(array $d): array {
    $L = $d['largo_total'] ?: 0; $A = $d['ancho_total'] ?: 0;
    $area_t = 0; foreach ($d['ambientes'] as $a) if ($a["techado"]) $area_t += (float)$a["largo"] * (float)$a["ancho"];
    if (!$L || !$A) { $L = $L ?: round(sqrt(array_sum(array_map(fn($a) => (float)$a["largo"] * (float)$a["ancho"], $d["ambientes"]))), 1); $A = $A ?: $L; }
    $ancho_losa = min($L, $A); $largo_losa = $ancho_losa > 0 ? round($area_t / $ancho_losa, 2) : 0;
    return ['ext_m' => round(2 * ($L + $A), 1), 'int_m' => $d['muros_interiores_m'], 'losa_luz' => $largo_losa, 'losa_ancho' => $ancho_losa];
}

/** Junta las opciones de losa y de muros en un solo presupuesto por opción. */
function plano_opciones(?array $losa, ?array $muro): array {
    $r1 = $losa ? obra_opciones('losa', $losa) : null; $r2 = $muro ? obra_opciones('muro', $muro) : null;
    $out = []; $avisos = array_merge($r1['avisos'] ?? [], $r2['avisos'] ?? []);
    foreach (OPCIONES as $k => $info) {
        $items = [];
        foreach ([[$r1, 'Losa'], [$r2, 'Muros']] as [$r, $parte]) {
            if (!$r) continue;
            foreach ($r['opciones'][$k]['items'] as $it) {
                $id = $it['m']['id'];
                if (isset($items[$id])) { $items[$id]['cant'] += $it['cant']; $items[$id]['sub'] += $it['sub']; $items[$id]['nota'] .= ' + ' . mb_strtolower($parte) . ': ' . $it['nota']; }
                else { $it['nota'] = $parte . ': ' . $it['nota']; $items[$id] = $it; }
            }
        }
        $items = array_values($items); $sin = [];
        foreach ($items as $it) if ($it['cant'] > $it['m']['stock']) $sin[] = $it['m']['nombre'] . " (hay {$it['m']['stock']}, se necesitan {$it['cant']})";
        $out[$k] = ['info' => $info, 'items' => $items, 'total' => array_sum(array_column($items, 'sub')), 'sin_stock' => $sin];
    }
    return ['opciones' => $out, 'avisos' => array_values(array_unique($avisos))];
}
