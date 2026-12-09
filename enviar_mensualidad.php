<?php
require_once 'config/db.php';

function enviar_mensualidad_edificio(PDO $pdo, int $edificioId, bool $forzarReenvio = false): array {
    $periodoActual = date('Y-m');

    // 1. Total de gastos del mes actual en el edificio
    $stmtGastos = $pdo->prepare("
        SELECT COALESCE(SUM(monto_gasto), 0) AS total_gastos
        FROM gastos
        WHERE edificio_id = :edificio_id
          AND DATE_FORMAT(fecha, '%Y-%m') = :periodo
    ");
    $stmtGastos->execute([':edificio_id' => $edificioId, ':periodo' => $periodoActual]);
    $totalGastosMes = (float) $stmtGastos->fetchColumn();

    // Si no hay gastos registrados este mes, toma los gastos fijos estimados como base
    if ($totalGastosMes <= 0) {
        $stmtFijos = $pdo->prepare("SELECT COALESCE(gastos_fijos_estimados, 0) FROM finanzas_edificio WHERE edificio_id = :edificio_id");
        $stmtFijos->execute([':edificio_id' => $edificioId]);
        $totalGastosMes = (float) $stmtFijos->fetchColumn();
    }

    // 2. Obtener apartamentos del edificio con correo y metraje
    $stmtAptos = $pdo->prepare("
        SELECT id, numero, nombre_inquilino, correo_electronico, metraje
        FROM apartamento
        WHERE edificio_id = :edificio_id
    ");
    $stmtAptos->execute([':edificio_id' => $edificioId]);
    $apartamentos = $stmtAptos->fetchAll();

    if (empty($apartamentos)) {
        return ['ok' => false, 'mensaje' => 'No hay apartamentos registrados en este edificio.'];
    }

    $metrajeTotal = array_sum(array_map(fn($a) => max(0, (int) $a['metraje']), $apartamentos));
    $totalAptos = count($apartamentos);

    $enviados = 0;
    $omitidos = 0;
    $erroresCorreo = 0;

    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8\r\n";
    $headers .= "From: Administracion Condominio <no-reply@condominio.local>\r\n";

    foreach ($apartamentos as $apto) {
        $correo = trim($apto['correo_electronico'] ?? '');
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $erroresCorreo++;
            continue;
        }

        // Verifica si ya se envió este periodo
        if (!$forzarReenvio) {
            $check = $pdo->prepare("SELECT id FROM envios_mensuales WHERE apartamento_id = :apto_id AND periodo = :periodo");
            $check->execute([':apto_id' => $apto['id'], ':periodo' => $periodoActual]);
            if ($check->fetch()) {
                $omitidos++;
                continue;
            }
        }

        if ($metrajeTotal > 0) {
            $proporcion = ((int) $apto['metraje']) / $metrajeTotal;
            $montoPagar = round($totalGastosMes * $proporcion, 2);
        } else {
            $montoPagar = round($totalGastosMes / max(1, $totalAptos), 2);
        }

        $asunto = "Aviso de Cobro Condominio - Periodo {$periodoActual} | Apto {$apto['numero']}";
        $mensaje = "
            <p>Estimado/a <strong>" . htmlspecialchars($apto['nombre_inquilino'] ?: 'Propietario/Inquilino') . "</strong>,</p>
            <p>Le informamos el monto correspondiente a los gastos mensuales del condominio para el periodo <strong>{$periodoActual}</strong>, calculado según el metraje de su apartamento:</p>
            <ul>
                <li><strong>Apartamento:</strong> " . htmlspecialchars($apto['numero']) . "</li>
                <li><strong>Metraje:</strong> " . (int) $apto['metraje'] . " m² (Total edificio: {$metrajeTotal} m²)</li>
                <li><strong>Total gastos base del mes:</strong> $" . number_format($totalGastosMes, 2) . "</li>
                <li><strong>Monto a pagar:</strong> <strong>$" . number_format($montoPagar, 2) . "</strong></li>
            </ul>
            <p>Saludos cordiales,<br>Administración del Condominio</p>
        ";

        // Nota: en entorno local (XAMPP) mail() requiere configurar sendmail/SMTP o usar PHPMailer
        $enviadoOk = @mail($correo, $asunto, $mensaje, $headers);

        if ($enviadoOk) {
            $ins = $pdo->prepare("
                INSERT INTO envios_mensuales (apartamento_id, periodo, monto_asignado)
                VALUES (:apto_id, :periodo, :monto)
                ON DUPLICATE KEY UPDATE monto_asignado = VALUES(monto_asignado), enviado_en = CURRENT_TIMESTAMP
            ");
            $ins->execute([
                ':apto_id' => $apto['id'],
                ':periodo' => $periodoActual,
                ':monto'   => $montoPagar
            ]);
            $enviados++;
        } else {
            $erroresCorreo++;
        }
    }

    return [
        'ok' => true,
        'mensaje' => "Periodo {$periodoActual}: {$enviados} correos enviados, {$omitidos} ya enviados previamente, {$erroresCorreo} sin correo válido o con error de envío."
    ];
}

// Permite ejecutar este archivo directamente desde un Cron Job mensual:
// php /ruta/a/enviar_mensualidad.php 1
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'])) {
    $edificioArg = isset($argv[1]) ? (int) $argv[1] : 1;
    $res = enviar_mensualidad_edificio($pdo, $edificioArg, false);
    echo $res['mensaje'] . PHP_EOL;
}