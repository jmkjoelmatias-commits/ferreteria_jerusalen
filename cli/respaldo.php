<?php
// Respaldo automático diario: ejecutar con  php cli/respaldo.php  (Programador de tareas / cron)
require __DIR__ . '/../app/respaldo.php';
[$ok, $msg] = hacer_respaldo(null, 'automatico');
echo ($ok ? 'OK: ' : 'ERROR: ') . $msg . PHP_EOL;
exit($ok ? 0 : 1);
