<?php
// Confirma que la persona esperó unos segundos en la página y marcó la casilla (antibots básico).
require __DIR__ . '/../app/helpers.php';
header('Content-Type: application/json');
$t = (int)($_SESSION['cap_t'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $t === 0 || (time() - $t) < 2 || (time() - $t) > 1800) { echo json_encode(['ok' => false]); exit; }
$_SESSION['cap_ok'] = time();
echo json_encode(['ok' => true]);
