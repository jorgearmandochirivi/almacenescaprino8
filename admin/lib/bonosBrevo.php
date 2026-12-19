<?php
// Contactos para importar en Brevo y enviar campañas con el bono vigente de cada cliente.
// Columnas = atributos de contacto en Brevo: {{ contact.CODIGO_BONO }}, etc.

function consultaBonosBrevo(string $desde, ?string $hasta = null): string
{
    // Un bono vigente es Estado 'D' con FechaVencimiento sin pasar: el estado no cambia al vencer.
    return "SELECT b.IDBonoFidelizacion, b.Valor, b.FechaVencimiento, c.Nombre, c.Genero, c.EMail
            FROM BonoFidelizacion b INNER JOIN Cliente c ON c.IDCliente = b.IDCliente
            WHERE b.Estado = 'D' AND b.FechaVencimiento >= '$desde' " .
            ($hasta === null ? '' : "AND b.FechaVencimiento <= '$hasta' ") .
            "AND c.AutorizaMail = 'S' AND c.EMail <> ''
            ORDER BY b.FechaVencimiento, b.IDBonoFidelizacion";
}

function fechaBrevoValida(string $fecha): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $fecha);
    return $d !== false && $d->format('Y-m-d') === $fecha;
}

// Una fila por correo: Brevo guarda un valor por atributo, así que va el bono que vence primero
// (la consulta viene ordenada por vencimiento).
function filasBrevo(iterable $bonos): array
{
    $filas = [];
    foreach ($bonos as $b) {
        $email = strtolower(trim((string)$b['EMail']));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || isset($filas[$email])) {
            continue;
        }
        $genero = strtoupper(trim((string)$b['Genero']));
        $nombre = trim(preg_replace('/\s+/u', ' ', (string)$b['Nombre']));
        $filas[$email] = [
            'EMAIL' => $email,
            'NOMBRE' => mb_convert_case(mb_strtolower($nombre, 'UTF-8'), MB_CASE_TITLE, 'UTF-8'),
            'GENERO' => in_array($genero, ['F', 'M'], true) ? $genero : '',
            'CODIGO_BONO' => (string)(int)$b['IDBonoFidelizacion'],
            'VALOR_BONO' => number_format((int)$b['Valor'], 0, ',', '.'),
            'FECHA_VENCIMIENTO' => date('d/m/Y', strtotime((string)$b['FechaVencimiento'])),
        ];
    }
    return array_values($filas);
}

function csvBrevo(array $filas): string
{
    $out = fopen('php://temp', 'r+');
    fputcsv($out, ['EMAIL', 'NOMBRE', 'GENERO', 'CODIGO_BONO', 'VALOR_BONO', 'FECHA_VENCIMIENTO'], ';', '"', '');
    foreach ($filas as $fila) {
        fputcsv($out, array_values($fila), ';', '"', '');
    }
    rewind($out);
    $csv = stream_get_contents($out);
    fclose($out);
    return $csv;
}
