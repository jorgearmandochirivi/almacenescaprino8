<?php
// php tests/bonos-brevo.php (sin base de datos)
require_once __DIR__ . '/../admin/lib/bonosBrevo.php';
function check($ok, $label) { if (!$ok) throw new RuntimeException($label); echo "OK: $label\n"; }

$bonos = [
    ['IDBonoFidelizacion' => 140001, 'Valor' => 35000, 'FechaVencimiento' => '2026-12-27', 'Nombre' => ' ANA  maría ', 'Genero' => 'f', 'EMail' => 'Ana@Example.com '],
    ['IDBonoFidelizacion' => 140500, 'Valor' => 35000, 'FechaVencimiento' => '2027-02-10', 'Nombre' => 'Ana', 'Genero' => 'F', 'EMail' => 'ana@example.com'],
    ['IDBonoFidelizacion' => 140600, 'Valor' => 50000, 'FechaVencimiento' => '2027-03-01', 'Nombre' => 'Luis', 'Genero' => '0', 'EMail' => 'luis@example.com'],
    ['IDBonoFidelizacion' => 140700, 'Valor' => 35000, 'FechaVencimiento' => '2027-03-01', 'Nombre' => 'Sin correo', 'Genero' => 'M', 'EMail' => 'no-es-correo'],
];
$filas = filasBrevo($bonos);
check(count($filas) === 2, 'Una fila por correo válido.');
check($filas[0]['CODIGO_BONO'] === '140001', 'Se queda el bono que vence primero.');
check($filas[0]['EMAIL'] === 'ana@example.com' && $filas[0]['NOMBRE'] === 'Ana María', 'Correo y nombre normalizados.');
check($filas[0]['GENERO'] === 'F' && $filas[1]['GENERO'] === '', 'Género F/M o vacío.');
check($filas[0]['FECHA_VENCIMIENTO'] === '27/12/2026' && $filas[1]['VALOR_BONO'] === '50.000', 'Fecha dd/mm/aaaa y valor con miles.');

$csv = csvBrevo($filas);
check(strpos($csv, "EMAIL;NOMBRE;GENERO;CODIGO_BONO;VALOR_BONO;FECHA_VENCIMIENTO\n") === 0, 'Encabezado con atributos de Brevo.');
check(strpos($csv, "ana@example.com;\"Ana María\";F;140001;35.000;27/12/2026\n") !== false, 'Fila CSV con separador punto y coma.');

$sql = consultaBonosBrevo('2026-12-19', '2027-01-31');
check(strpos($sql, "FechaVencimiento >= '2026-12-19'") && strpos($sql, "FechaVencimiento <= '2027-01-31'") && strpos($sql, "AutorizaMail = 'S'"), 'Consulta filtra vigencia, rango y autorización.');
check(fechaBrevoValida('2027-01-31') && !fechaBrevoValida('2027-02-30') && !fechaBrevoValida("2027-01-31' OR 1"), 'Solo fechas AAAA-MM-DD reales.');
echo "Bonos Brevo: correcto.\n";
