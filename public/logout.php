<?php header("Cache-Control: no-store"); require __DIR__ . '/../app/helpers.php';
audit('logout'); $_SESSION = []; session_destroy(); session_start(); flash('Sesión cerrada.', 'info'); redirect('login.php');
