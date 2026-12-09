<?php
require_once 'config/db.php';

// Asegura que exista al menos un edificio
$pdo->exec("INSERT IGNORE INTO edificios (id, nombre, rif, direccion) VALUES (1, 'Edificio Central', 'J-12345678-9', 'Av. Principal')");
$pdo->exec("INSERT IGNORE INTO finanzas_edificio (edificio_id, gastos_fijos_estimados, fondo_reserva) VALUES (1, 2500.00, 5000.00)");

$usuarios = [
    [
        'username' => 'Administradora',
        'password' => '123Adm',
        'rol'      => 'admin',
        'edificio' => 1
    ],
    [
        'username' => 'JuntaCond',
        'password' => '123JC',
        'rol'      => 'junta',
        'edificio' => 1
    ]
];

$stmt = $pdo->prepare("
    INSERT INTO usuario (username, password, rol, edificio_id)
    VALUES (:username, :password, :rol, :edificio)
    ON DUPLICATE KEY UPDATE
        password = VALUES(password),
        rol = VALUES(rol),
        edificio_id = VALUES(edificio_id)
");

foreach ($usuarios as $u) {
    $hash = password_hash($u['password'], PASSWORD_DEFAULT);
    $stmt->execute([
        ':username' => $u['username'],
        ':password' => $hash,
        ':rol'      => $u['rol'],
        ':edificio' => $u['edificio']
    ]);
}

echo "Usuarios creados/actualizados de forma segura con password_hash(). Elimina o protege este archivo después de usarlo.";