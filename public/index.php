<?php require __DIR__ . '/../app/helpers.php';
redirect(user() ? HOME[role_id()] : 'login.php');
