<?php
/** Generador mínimo de PDF (A4, Helvetica) sin librerías externas. */
class MiniPDF {
    private array $pages = []; private string $cur = ''; private float $y = 800;
    const W = 595, H = 842, ML = 45;
    function __construct() { $this->newPage(); }
    private function esc(string $s): string {
        $s = iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $s) ?: $s;
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }
    function newPage(): void { if ($this->cur !== '') $this->pages[] = $this->cur; $this->cur = ''; $this->y = 800; }
    function text(float $x, string $s, int $size = 10, bool $bold = false, ?float $y = null, bool $right = false): void {
        $y ??= $this->y;
        if ($right) $x -= strlen($this->esc($s)) * $size * 0.52;
        $this->cur .= sprintf("BT /%s %d Tf %.2f %.2f Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $x, $y, $this->esc($s));
    }
    function line(float $y, float $x1 = self::ML, float $x2 = self::W - self::ML): void {
        $this->cur .= sprintf("0.6 G %.2f %.2f m %.2f %.2f l S\n", $x1, $y, $x2, $y);
    }
    function rect(float $x, float $y, float $w, float $h, string $rgb = '0.9 0.93 0.97'): void {
        $this->cur .= sprintf("%s rg %.2f %.2f %.2f %.2f re f 0 g\n", $rgb, $x, $y, $w, $h);
    }
    function y(): float { return $this->y; }
    function down(float $d): void { $this->y -= $d; if ($this->y < 60) $this->newPage(); }
    function output(): string {
        $this->pages[] = $this->cur; $o = []; $n = count($this->pages);
        $o[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = ''; for ($i = 0; $i < $n; $i++) $kids .= (5 + $i * 2) . ' 0 R ';
        $o[2] = "<< /Type /Pages /Kids [$kids] /Count $n >>";
        $o[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $o[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        foreach ($this->pages as $i => $c) {
            $p = 5 + $i * 2;
            $o[$p] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents " . ($p + 1) . " 0 R >>";
            $o[$p + 1] = "<< /Length " . strlen($c) . " >>\nstream\n$c\nendstream";
        }
        $out = "%PDF-1.4\n"; $off = [];
        ksort($o);
        foreach ($o as $id => $body) { $off[$id] = strlen($out); $out .= "$id 0 obj\n$body\nendobj\n"; }
        $x = strlen($out); $max = max(array_keys($o));
        $out .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) $out .= sprintf("%010d 00000 n \n", $off[$i]);
        return $out . "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
    }
}

function cotizacion_pdf(array $c, array $det, array $cli): string {
    $p = new MiniPDF(); $L = MiniPDF::ML; $R = MiniPDF::W - MiniPDF::ML;
    $p->text($L, conf('nombre_negocio'), 16, true); $p->down(14);
    $p->text($L, 'WhatsApp: ' . substr(WA_NEGOCIO, 3), 9); $p->down(18);
    $p->text($L, 'PROFORMA ' . $c['codigo'], 12, true); $p->down(14);
    $p->text($L, 'Fecha: ' . date('d/m/Y', strtotime($c['creado_en'])) . '    Válida por 7 días    Estado: ' . strtoupper($c['estado']), 9); $p->down(12);
    $p->text($L, 'Cliente: ' . $cli['nombre'] . ' ' . $cli['apellido'] . '    Tel: ' . ($cli['telefono'] ?? '-'), 9); $p->down(12);
    if (!empty($c['descripcion_obra'])) { $p->text($L, 'Obra: ' . mb_strimwidth($c['descripcion_obra'], 0, 90, '...'), 9); $p->down(12); }
    $p->text($L, $c['con_entrega'] ? 'Entrega a: ' . ($c['direccion_entrega'] ?: 'por coordinar') . (($c['distancia_km'] ?? null) !== null ? '  (hasta ' . km_txt($c['distancia_km']) . ' km desde la tienda)' : '') : 'Entrega: el cliente recoge en tienda', 9); $p->down(12);
    $p->down(6); $p->rect($L - 3, $p->y() - 5, $R - $L + 6, 16);
    $p->text($L, 'Material', 9, true); $p->text(310, 'Unid.', 9, true); $p->text(355, 'Cant.', 9, true); $p->text(405, 'P. unit.', 9, true); $p->text($R, 'Subtotal', 9, true, null, true);
    $p->down(18);
    foreach ($det as $d) {
        $p->text($L, mb_strimwidth($d['nombre'], 0, 48, '...'), 9); $p->text(310, mb_strimwidth($d['unidad'] ?? '', 0, 8, ''), 9); $p->text(355, (string)$d['cantidad'], 9); $p->text(405, 'Bs. ' . number_format($d['precio_unitario'], 0), 9);
        $p->text($R, 'Bs. ' . number_format($d['subtotal'], 0), 9, false, null, true);
        $p->line($p->y() - 4); $p->down(15);
    }
    $p->down(6);
    $p->text(400, 'Subtotal:', 10); $p->text($R, 'Bs. ' . number_format($c['subtotal'], 0), 10, false, null, true); $p->down(14);
    $ent = $c['con_entrega'] ? ((float)$c['costo_entrega'] == 0 ? 'GRATIS' : 'Bs. ' . number_format($c['costo_entrega'], 0)) : 'Recoge en tienda';
    $p->text(400, 'Entrega:', 10); $p->text($R, $ent, 10, false, null, true); $p->down(16);
    $p->text(400, 'TOTAL:', 12, true); $p->text($R, 'Bs. ' . number_format($c['total'], 0), 12, true, null, true); $p->down(26);
    $p->text($L, 'Condiciones:', 9, true); $p->down(12);
    foreach (['Con el ' . adelanto_pct() . '% de adelanto se hara la confirmacion del pedido (se paga en tienda).', 'Precios vigentes a la fecha de la proforma, sujetos a disponibilidad de stock.', 'Envie esta proforma al WhatsApp de la ferreteria para confirmar su pedido.'] as $t) { $p->text($L, '- ' . $t, 8); $p->down(11); }
    return $p->output();
}
