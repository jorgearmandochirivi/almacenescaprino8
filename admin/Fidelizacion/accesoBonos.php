<?php
$_GET = $_POST = [];
require __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../lib/bonos.php';

$usuario = sesionBonos();
$Nivel = $usuario['Nivel'] ?? null;
if (!$usuario || !is_numeric($Nivel) ||
    get_permiso((int)$usuario['IDUsuario'], 'Fidelizacion', 'BonoFidelizacion')[0] < 2) {
    http_response_code(403);
    exit;
}
header('Cache-Control: private, no-store');
