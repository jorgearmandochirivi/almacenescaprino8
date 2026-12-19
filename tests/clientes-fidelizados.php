<?php
// Isolated fixtures: temporary tables shadow names only on this connection.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/../admin/lib/dblib.inc.php';
require_once __DIR__ . '/../admin/lib/clientes_fidelizados.php';
$db = new mysqli(getenv('TEST_DB_HOST'), getenv('TEST_DB_USER'), getenv('TEST_DB_PASSWORD'), getenv('TEST_DB_NAME'));
$GLOBALS['DB_LINK'] = $db;
$db->set_charset('utf8mb4');
function check($ok, $label) { if (!$ok) throw new RuntimeException($label); echo "OK: $label\n"; }
$tables = array(
    'Cliente' => 'IDCliente INT PRIMARY KEY, Cedula VARCHAR(60), Nombre VARCHAR(60), Apellido VARCHAR(60), Telefono VARCHAR(30), Celular VARCHAR(30), Direccion VARCHAR(100), IDCiudad INT, EMail VARCHAR(100), Genero CHAR(1), Ano INT, Mes INT, Dia INT, AceptaSMS CHAR(1), AceptaTerminos CHAR(1), AceptaHabeas CHAR(1), AutorizaMail CHAR(1), NumeroTarjeta VARCHAR(30), IDTarjetaFidelizacion INT, IDUsuarioFideliza INT, ClubSuavidad CHAR(1), Fecha DATETIME',
    'Ciudad' => 'IDCiudad INT PRIMARY KEY, Descripcion VARCHAR(100)',
    'Empleado' => 'IDEmpleado INT PRIMARY KEY, Nombre VARCHAR(60), Apellidos VARCHAR(60)',
    'PuntoVenta' => 'IDPuntoVenta INT PRIMARY KEY, Nombre VARCHAR(60)',
    'TarjetaFidelizacion' => 'IDTarjetaFidelizacion INT PRIMARY KEY, IDCliente INT, IDPuntoVenta INT, Codigo VARCHAR(30), FechaTrCr VARCHAR(30), FechaTrEd VARCHAR(30)',
    'PuntosClienteFidelizacion' => 'IDCliente INT, Puntos INT, PuntosRedimidos INT, Redimido CHAR(1)',
    'BonoFidelizacion' => 'IDCliente INT, Estado CHAR(1), IDFactura INT, IDPuntoVenta INT',
    'Factura' => 'IDCliente INT, IDFactura INT, IDPuntoVenta INT, FechaFactura DATETIME, ValorTotal DECIMAL(12,2)',
    'DetalleFactura' => 'IDDetalleFactura INT, IDFactura INT, IDPuntoVenta INT'
);
foreach ($tables as $name => $columns) $db->query("CREATE TEMPORARY TABLE $name ($columns)");
for ($i=1; $i<=4101; $i++) {
    $date = $i === 1 ? 'NULL' : "'2026-12-15 23:59:59'";
    $db->query("INSERT INTO Cliente (IDCliente, Nombre, ClubSuavidad, Fecha, Ano, Mes, Dia, AutorizaMail, IDTarjetaFidelizacion) VALUES ($i,'Cliente $i','S',$date,1990,12,16,'S',1)");
}
$db->query("UPDATE Cliente SET Nombre = CONCAT('Ana',CHAR(9),'Maria',CHAR(10),'Perez'), IDCiudad=1, IDUsuarioFideliza=1 WHERE IDCliente=1");
$db->query("INSERT INTO Cliente (IDCliente, ClubSuavidad) VALUES (5000,'N')");
$db->query("INSERT INTO Ciudad VALUES (1,'Bogotá')");
$db->query("INSERT INTO Empleado VALUES (1,'Maria','Lopez')");
$db->query("INSERT INTO PuntoVenta VALUES (1,'Centro')");
$db->query("INSERT INTO TarjetaFidelizacion VALUES (1,1,1,'001','0000-00-00 00:00:00','2025-01-01'), (2,1,1,'otra','2024-01-01','2024-01-01')");
$db->query("INSERT INTO PuntosClienteFidelizacion VALUES (1,100,20,'N'),(1,50,50,'S')");
$db->query("INSERT INTO BonoFidelizacion VALUES (1,'R',7,1),(1,'R',7,1),(1,'D',NULL,NULL),(1,'V',NULL,NULL)");
$db->query("INSERT INTO Factura VALUES (1,7,1,'2026-12-15',100),(1,7,2,'2025-06-01',200),(1,8,1,'2024-06-01',300)");
$db->query("INSERT INTO DetalleFactura VALUES (1,7,1),(2,7,1),(3,7,2),(4,8,1)");
function exported($params) {
    $out = fopen('php://temp','w+');
    $count = fidelizados_export($out,$params,array(2024,2025,2026));
    rewind($out);
    $headers = explode("\t",rtrim(fgets($out),"\r\n"));
    $rows = array();
    while (($line=fgets($out))!==false) {
        $values=explode("\t",rtrim($line,"\r\n"));
        check_silent(count($headers)===count($values),'Row column count');
        $rows[] = array_combine($headers,$values);
    }
    fclose($out);
    check_silent(count($rows)===$count,'Export count');
    return $rows;
}
function check_silent($ok,$label) { if (!$ok) throw new RuntimeException($label); }
$rows = exported(array());
check(count($rows)===4101, 'All clients across batches, including missing registration date; nonmembers excluded');
$r=$rows[0];
check($r['Nombre']==='Ana Maria Perez' && $r['Ciudad']==='Bogotá', 'Clean cells keep accents and fixed column counts');
check($r['NumeroTarjeta']==='001' && $r['Fecha Fidelizacion']==='01/01/2025', 'Current card preferred and edit date fallback');
check($r['Total Puntos']==150 && $r['Total Puntos Redimidos']==70 && $r['Total Puntos Disponibles']==100, 'Point totals');
check($r['Bonos Asignados']==4 && $r['Bonos Redimidos']==2 && $r['Bonos Disponibles']==1,'Bond counts include all assigned statuses');
check($r['Total Compras']==600 && $r['Total compras con bonos']==100 && $r['Total Compras Desde Fidelizacion']==300,'Purchase totals avoid duplicate vouchers and respect store identity');
check($r['Valor 2024']==300 && $r['Valor 2025']==200 && $r['Valor 2026']==100 && $r['Items 2026']==2 && $r['Items 2025']==1,'Year values and item counts');
check($r['Fecha Factura 1']==='15/12/2026' && $r['Items Factura 1']==2 && $r['Fecha Factura 3']==='01/06/2024','Latest three invoices with full dates');
check($rows[1]['Total Compras']==0 && $rows[1]['Items 2026']==0,'No totals leak between clients');
$range=array('limit1'=>'2026-01-01','limit2'=>'2026-12-15');
check(count(exported($range))===4100,'Date range includes full final day');
check(count(exported(array('field'=>'AutorizaMail','QryString'=>'S')))===4101,'Mail authorization filter');
check(count(exported(array('field'=>'Nombre','QryString'=>'Cliente 4101')+$range))===1,'Text and dates combine');
check(count(exported(array('field'=>'Nombre','QryString'=>"' OR 1=1 --")))===0,'Search escapes SQL input');
foreach (array(array('limit1'=>'2026-02-30'),array('limit1'=>'2026-12-15','limit2'=>'2025-01-01')) as $bad) {
    try { fidelizados_where($bad); throw new RuntimeException('Invalid range accepted'); }
    catch (InvalidArgumentException $e) { echo "OK: Invalid range rejected\n"; }
}
$url=fidelizados_export_url($range+array('field'=>'Nombre','QryString'=>'Ana & Maria','offset'=>4000,'listar'=>10));
parse_str(parse_url($url,PHP_URL_QUERY),$params);
check($params===$range+array('field'=>'Nombre','QryString'=>'Ana & Maria'),'Export link keeps filters and excludes pagination');
check(strpos(fidelizados_list_sql($range),fidelizados_where($range))!==false,'Screen and export share predicates');
