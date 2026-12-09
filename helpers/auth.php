<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requerir_login(): void {
    if (empty($_SESSION['usuario_id'])) {
        header('Location: login.php');
        exit;
    }
}