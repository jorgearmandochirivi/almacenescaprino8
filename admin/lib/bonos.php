<?php
function sesionBonos(bool $permitirTienda = false): ?array
{
    if (preg_match('/^[a-f0-9]{32}$/D', $_COOKIE['COOKIE_SESION'] ?? '')) {
        $admin = Verifica_Sesion();
        if (!empty($admin['IDUsuario'])) {
            return $admin;
        }
    }
    if ($permitirTienda && preg_match('/^[a-f0-9]{32}$/D', $_COOKIE['COOKIE_CLIENTE'] ?? '')) {
        $tienda = Verifica_SesionCliente();
        if (!empty($tienda['IDUsuario'])) {
            header_remove('Location');
            http_response_code(200);
            return $tienda;
        }
    }
    return null;
}

// Clave de los enlaces: define("BONOS_LINK_KEY", "...") en admin/config.inc.php o, si no está, la variable del servidor.
// Requiere haber cargado config.inc.php. No cambiarla: los enlaces ya enviados dejarían de abrir.
function claveBonos(): string
{
    $clave = defined('BONOS_LINK_KEY') ? (string)constant('BONOS_LINK_KEY') : '';
    return $clave !== '' ? $clave : (string)getenv('BONOS_LINK_KEY');
}

function firmaBono(array $bono, string $clave): string
{
    if (strlen($clave) < 32) {
        throw new RuntimeException('Configure BONOS_LINK_KEY con una clave aleatoria de al menos 32 bytes.');
    }
    return hash_hmac('sha256', implode('|', [
        'bono-v1', $bono['IDBonoFidelizacion'], $bono['IDCliente'],
        $bono['FechaVencimiento'], $bono['Valor'], $bono['FechaTrCr']
    ]), $clave);
}

function consultaBonosVigentes(string $fecha, ?int $id = null): string
{
    return "SELECT b.IDBonoFidelizacion, b.IDCliente, b.FechaVencimiento, b.Valor, b.FechaTrCr,
                   c.Nombre, c.Apellido, c.Genero, c.EMail, c.AutorizaMail
            FROM BonoFidelizacion b LEFT JOIN Cliente c ON c.IDCliente = b.IDCliente
            WHERE b.Estado = 'D' AND b.FechaVencimiento >= '$fecha' " .
            ($id === null ? '' : "AND b.IDBonoFidelizacion = $id ") .
            'ORDER BY b.FechaVencimiento, b.IDBonoFidelizacion';
}
