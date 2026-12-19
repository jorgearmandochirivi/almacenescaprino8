<?php
// CSV de bonos vigentes para importar como contactos en Brevo (campañas del Club de la Suavidad).
// Opcional: ?hasta=AAAA-MM-DD para incluir solo los bonos que vencen hasta esa fecha.
$hasta = isset($_GET['hasta']) ? (string)$_GET['hasta'] : '';
$_GET = $_POST = [];
require __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../lib/bonosBrevo.php';

$usuario = Verifica_Sesion();
if (empty($usuario['IDUsuario']) || !is_numeric($usuario['Nivel'] ?? null) ||
    get_permiso((int)$usuario['IDUsuario'], 'Fidelizacion', 'BonoFidelizacion')[0] < 2) {
    http_response_code(403);
    exit;
}
if ($hasta !== '' && !fechaBrevoValida($hasta)) {
    http_response_code(400);
    exit('Fecha "hasta" inválida: use AAAA-MM-DD.');
}

$fecha = date('Y-m-d');
$filas = filasBrevo(db_query(consultaBonosBrevo($fecha, $hasta === '' ? null : $hasta)));
header('Cache-Control: private, no-store');
header('Content-Type: text/csv; charset=UTF-8');
header("Content-Disposition: attachment; filename=bonos-brevo-$fecha.csv");
echo csvBrevo($filas);
