<?php
// Configuración general. Ajustar según el entorno (XAMPP por defecto).
return [
    'db' => [
        'host' => getenv('FJ_DB_HOST') ?: '127.0.0.1',
        'port' => getenv('FJ_DB_PORT') ?: '3306',
        'name' => getenv('FJ_DB_NAME') ?: 'ferreteria_jerusalen',
        'user' => getenv('FJ_DB_USER') ?: 'root',
        'pass' => getenv('FJ_DB_PASS') !== false ? getenv('FJ_DB_PASS') : '',
    ],
    'python'    => getenv('FJ_PYTHON') ?: (is_file('C:\\Users\\GlobalNet\\AppData\\Local\\Programs\\Python\\Python314\\python.exe') ? 'C:\\Users\\GlobalNet\\AppData\\Local\\Programs\\Python\\Python314\\python.exe' : 'python'),   // en Windows/XAMPP: python; en Linux: python3
    'mysqldump' => getenv('FJ_MYSQLDUMP') ?: 'mysqldump', // XAMPP: C:\\xampp\\mysql\\bin\\mysqldump.exe
    // Google reCAPTCHA v2 ("No soy un robot"). Cree sus claves en https://www.google.com/recaptcha/admin/create
    // (tipo: reCAPTCHA v2 > casilla "No soy un robot"; dominios: localhost y 127.0.0.1) y péguelas aquí.
    // Mientras estén vacías, el sistema usa una verificación propia (sin internet) para no quedar sin protección.
    // NO use las claves de prueba de Google: muestran el cartel "for testing purposes only".
    'captcha' => [
        'site'   => '6LeeJUAuAAAAADstr9Sg73Jr0qWvbBCR_fAv9ZgO',
        'secret' => '6LeeJUAuAAAAAJV8546TKYaZfr0ttoc_betanwY2',
    ],
    'max_intentos' => 5,
    'bloqueo_min'  => 10,
];
 