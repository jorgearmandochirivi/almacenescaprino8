<?php
require __DIR__ . '/accesoBonos.php';
require_once __DIR__ . '/../lib/bonosExcel.php';

$fecha = date('Y-m-d');
$resultado = db_query(consultaBonosVigentes($fecha));
$clave = claveBonos();
if (db_num_rows($resultado) && strlen($clave) < 32) {
    http_response_code(503);
    exit('Falta configurar BONOS_LINK_KEY en admin/config.inc.php (mínimo 32 caracteres).');
}
$archivo = excelBonos($resultado, $clave);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header("Content-Disposition: attachment; filename=bonos-vigentes-$fecha.xlsx");
echo $archivo;
