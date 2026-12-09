<?php
require_once 'config/db.php';
require_once 'helpers/auth.php';
require_once 'enviar_mensualidad.php';

requerir_login();

$edificioId = (int) ($_SESSION['edificio_id'] ?? 1);
$alerta = '';

// Acciones POST desde el panel
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'registrar_pago') {
        $stmt = $pdo->prepare("INSERT INTO pagos (apartamento_id, monto, banco, referencia_pago) VALUES (:apto, :monto, :banco, :ref)");
        $stmt->execute([
            ':apto'  => (int) $_POST['apartamento_id'],
            ':monto' => (float) $_POST['monto'],
            ':banco' => trim($_POST['banco']),
            ':ref'   => trim($_POST['referencia_pago'])
        ]);
        $alerta = 'Pago registrado correctamente.';
    } elseif ($accion === 'registrar_falla') {
        $stmt = $pdo->prepare("INSERT INTO reporte_fallas (edificio_id, apartamento_id, descripcion) VALUES (:edif, :apto, :desc)");
        $stmt->execute([
            ':edif' => $edificioId,
            ':apto' => (int) $_POST['apartamento_id'],
            ':desc' => trim($_POST['descripcion'])
        ]);
        $alerta = 'Reporte de falla registrado.';
    } elseif ($accion === 'actualizar_morosidad') {
        $stmt = $pdo->prepare("UPDATE apartamento SET meses_morosidad = :meses, monto_deuda = :deuda WHERE id = :apto AND edificio_id = :edif");
        $stmt->execute([
            ':meses' => (int) $_POST['meses_morosidad'],
            ':deuda' => (float) $_POST['monto_deuda'],
            ':apto'  => (int) $_POST['apartamento_id'],
            ':edif'  => $edificioId
        ]);
        $alerta = 'Morosidad actualizada.';
    } elseif ($accion === 'enviar_correos_mes') {
        $res = enviar_mensualidad_edificio($pdo, $edificioId, !empty($_POST['forzar']));
        $alerta = $res['mensaje'];
    }
}

// Apartamentos del edificio (para selects y morosidad)
$stmtAptos = $pdo->prepare("SELECT id, numero, nombre_inquilino, correo_electronico, metraje, meses_morosidad, monto_deuda FROM apartamento WHERE edificio_id = :edif ORDER BY numero ASC");
$stmtAptos->execute([':edif' => $edificioId]);
$apartamentos = $stmtAptos->fetchAll();

// Morosidad: Apartamento, Meses, Monto $
$morosidad = array_filter($apartamentos, fn($a) => (int)$a['meses_morosidad'] > 0 || (float)$a['monto_deuda'] > 0);

// Reporte de pago: #Apartamento, Monto $, Banco, Referencia pago
$stmtPagos = $pdo->prepare("
    SELECT a.numero AS apartamento, p.monto, p.banco, p.referencia_pago, p.fecha
    FROM pagos p
    INNER JOIN apartamento a ON a.id = p.apartamento_id
    WHERE a.edificio_id = :edif
    ORDER BY p.fecha DESC
");
$stmtPagos->execute([':edif' => $edificioId]);
$reportePagos = $stmtPagos->fetchAll();

// Reporte de falla: #Apartamento, Descripcion
$stmtFallas = $pdo->prepare("
    SELECT a.numero AS apartamento, f.descripcion, f.fecha
    FROM reporte_fallas f
    INNER JOIN apartamento a ON a.id = f.apartamento_id
    WHERE a.edificio_id = :edif
    ORDER BY f.fecha DESC
");
$stmtFallas->execute([':edif' => $edificioId]);
$reporteFallas = $stmtFallas->fetchAll();

// Cuentas del edif en $: Recaudado en el mes, Gastos fijos estimados, Fondo de reserva
$periodoActual = date('Y-m');
$stmtRecaudado = $pdo->prepare("
    SELECT COALESCE(SUM(p.monto), 0)
    FROM pagos p
    INNER JOIN apartamento a ON a.id = p.apartamento_id
    WHERE a.edificio_id = :edif AND DATE_FORMAT(p.fecha, '%Y-%m') = :periodo
");
$stmtRecaudado->execute([':edif' => $edificioId, ':periodo' => $periodoActual]);
$recaudadoMes = (float) $stmtRecaudado->fetchColumn();

$stmtFinanzas = $pdo->prepare("SELECT gastos_fijos_estimados, fondo_reserva FROM finanzas_edificio WHERE edificio_id = :edif");
$stmtFinanzas->execute([':edif' => $edificioId]);
$finanzas = $stmtFinanzas->fetch() ?: ['gastos_fijos_estimados' => 0.00, 'fondo_reserva' => 0.00];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Panel Condominio</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 20px; color: #1f2937; }
        .topbar { display: flex; justify-content: space-between; align-items: center; background: #fff; padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
        .grid-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px; margin-bottom: 20px; }
        .box { background: #fff; padding: 18px; border-radius: 8px; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
        .kpi { font-size: 24px; font-weight: bold; color: #1d4ed8; margin-top: 6px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 14px; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 8px; text-align: left; }
        th { background: #f9fafb; }
        input, select, button { padding: 7px 10px; margin: 4px 2px; border: 1px solid #d1d5db; border-radius: 4px; }
        button { background: #2563eb; color: #fff; border: none; cursor: pointer; }
        button:hover { background: #1d4ed8; }
        .alerta { background: #dcfce7; color: #166534; padding: 12px; border-radius: 6px; margin-bottom: 18px; }
        a.logout { color: #dc2626; text-decoration: none; font-weight: bold; }
    </style>
</head>
<body>

<div class="topbar">
    <div>
        <strong>Gestión de Condominio</strong> — Usuario: <strong><?= htmlspecialchars($_SESSION['username']) ?></strong> (<?= htmlspecialchars($_SESSION['rol']) ?>)
    </div>
    <a class="logout" href="logout.php">Cerrar sesión</a>
</div>

<?php if ($alerta): ?>
    <div class="alerta"><?= htmlspecialchars($alerta) ?></div>
<?php endif; ?>

<!-- Cuentas del edif en $ -->
<div class="box" style="margin-bottom: 20px;">
    <h3>Cuentas del edif en $ (Periodo <?= $periodoActual ?>)</h3>
    <div class="grid-3" style="margin-bottom: 0;">
        <div>
            <div>Recaudado en el mes</div>
            <div class="kpi">$<?= number_format($recaudadoMes, 2) ?></div>
        </div>
        <div>
            <div>Gastos fijos estimados</div>
            <div class="kpi">$<?= number_format((float)$finanzas['gastos_fijos_estimados'], 2) ?></div>
        </div>
        <div>
            <div>Fondo de reserva</div>
            <div class="kpi">$<?= number_format((float)$finanzas['fondo_reserva'], 2) ?></div>
        </div>
    </div>
</div>

<!-- Envío mensual por metraje -->
<div class="box" style="margin-bottom: 20px;">
    <h3>Cobro mensual por metraje (Envío por correo)</h3>
    <p style="margin: 0 0 10px 0; font-size: 14px;">Calcula lo que corresponde a cada apartamento según su metraje y envía el correo a los dueños/inquilinos.</p>
    <form method="POST" action="">
        <input type="hidden" name="accion" value="enviar_correos_mes">
        <label><input type="checkbox" name="forzar" value="1"> Reenviar aunque ya se haya enviado este mes</label><br><br>
        <button type="submit">Enviar gastos mensuales por correo ahora</button>
    </form>
</div>

<div class="grid-2">
    <!-- Morosidad -->
    <div class="box">
        <h3>Morosidad</h3>
        <form method="POST" action="">
            <input type="hidden" name="accion" value="actualizar_morosidad">
            <select name="apartamento_id" required>
                <option value="">#Apartamento</option>
                <?php foreach ($apartamentos as $a): ?>
                    <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['numero']) ?> (<?= htmlspecialchars($a['nombre_inquilino']) ?>)</option>
                <?php endforeach; ?>
            </select>
            <input type="number" name="meses_morosidad" min="0" placeholder="Meses" required style="width: 80px;">
            <input type="number" step="0.01" min="0" name="monto_deuda" placeholder="Monto $" required style="width: 100px;">
            <button type="submit">Guardar</button>
        </form>
        <table>
            <thead>
                <tr><th>Apartamento</th><th>Meses</th><th>Monto $</th></tr>
            </thead>
            <tbody>
            <?php if (empty($morosidad)): ?>
                <tr><td colspan="3">Sin apartamentos en morosidad.</td></tr>
            <?php else: foreach ($morosidad as $m): ?>
                <tr>
                    <td><?= htmlspecialchars($m['numero']) ?></td>
                    <td><?= (int)$m['meses_morosidad'] ?></td>
                    <td>$<?= number_format((float)$m['monto_deuda'], 2) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Reporte de pago -->
    <div class="box">
        <h3>Reporte de pago</h3>
        <form method="POST" action="">
            <input type="hidden" name="accion" value="registrar_pago">
            <select name="apartamento_id" required>
                <option value="">#Apartamento</option>
                <?php foreach ($apartamentos as $a): ?>
                    <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['numero']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" step="0.01" min="0.01" name="monto" placeholder="Monto $" required style="width: 95px;">
            <input type="text" name="banco" placeholder="Banco" required style="width: 110px;">
            <input type="text" name="referencia_pago" placeholder="Referencia pago" required style="width: 130px;">
            <button type="submit">Registrar</button>
        </form>
        <table>
            <thead>
                <tr><th>#Apartamento</th><th>Monto $</th><th>Banco</th><th>Referencia pago</th></tr>
            </thead>
            <tbody>
            <?php if (empty($reportePagos)): ?>
                <tr><td colspan="4">No hay pagos reportados.</td></tr>
            <?php else: foreach ($reportePagos as $p): ?>
                <tr>
                    <td><?= htmlspecialchars($p['apartamento']) ?></td>
                    <td>$<?= number_format((float)$p['monto'], 2) ?></td>
                    <td><?= htmlspecialchars($p['banco']) ?></td>
                    <td><?= htmlspecialchars($p['referencia_pago']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Reporte de falla -->
<div class="box">
    <h3>Reporte de falla</h3>
    <form method="POST" action="">
        <input type="hidden" name="accion" value="registrar_falla">
        <select name="apartamento_id" required>
            <option value="">#Apartamento</option>
            <?php foreach ($apartamentos as $a): ?>
                <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['numero']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="descripcion" placeholder="Descripcion de la falla" required style="width: 300px;">
        <button type="submit">Reportar falla</button>
    </form>
    <table>
        <thead>
            <tr><th>#Apartamento</th><th>Descripcion</th></tr>
        </thead>
        <tbody>
        <?php if (empty($reporteFallas)): ?>
            <tr><td colspan="2">No hay fallas reportadas.</td></tr>
        <?php else: foreach ($reporteFallas as $f): ?>
            <tr>
                <td><?= htmlspecialchars($f['apartamento']) ?></td>
                <td><?= htmlspecialchars($f['descripcion']) ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>

</body>
</html>