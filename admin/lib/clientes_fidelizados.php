<?php
// Shared by the screen and export: pagination never forms part of the filter.
function fidelizados_where($params) {
    $where = "Cliente.ClubSuavidad = 'S'";
    $field = $params['field'] ?? '';
    if ($field === 'AutoriazaMail') $field = 'AutorizaMail'; // Old bookmarked links.
    $fields = array('Cedula', 'Nombre', 'Apellido', 'Telefono', 'AutorizaMail');
    $text = trim((string)($params['QryString'] ?? ''));
    if ($text !== '' && in_array($field, $fields, true)) {
        $text = mysqli_real_escape_string($GLOBALS['DB_LINK'], $text);
        $where .= " AND Cliente.$field LIKE '%$text%'";
    }
    foreach (array('limit1' => '>=', 'limit2' => '<') as $key => $operator) {
        $value = $params[$key] ?? '';
        if ($value === '') continue;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Fecha de filtro invalida. Use AAAA-MM-DD.');
        }
        if ($key === 'limit2') $value = $date->modify('+1 day')->format('Y-m-d');
        // Fecha is the field used by the existing screen for registration dates.
        $where .= " AND Cliente.Fecha $operator '$value'";
    }
    if (!empty($params['limit1']) && !empty($params['limit2']) && $params['limit1'] > $params['limit2']) {
        throw new InvalidArgumentException('El inicio del rango debe ser anterior al final.');
    }
    return $where;
}

function fidelizados_list_sql($params) {
    $order = $params['order_by'] ?? 'IDCliente';
    if (!in_array($order, array('IDCliente','Cedula','Nombre','Apellido','Telefono','Celular','IDCiudad','Publicar'), true)) $order = 'IDCliente';
    $direction = ($params['in_order'] ?? '') === 'DESC' ? 'DESC' : 'ASC';
    return 'SELECT Cliente.* FROM Cliente WHERE ' . fidelizados_where($params) . " ORDER BY Cliente.$order $direction";
}

function fidelizados_export_url($params) {
    return 'Fidelizacion/exportafidelizados.php?' . http_build_query(array_intersect_key($params,
        array_flip(array('field', 'QryString', 'limit1', 'limit2'))));
}

function fidelizados_write_row($output, $values) {
    $values = array_map(function ($value) {
        return str_replace(array("\t", "\r", "\n"), ' ', (string)($value ?? ''));
    }, $values);
    fwrite($output, implode("\t", $values) . "\r\n");
}

function fidelizados_date($value) {
    $date = substr((string)$value, 0, 10);
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsed || $parsed->format('Y-m-d') !== $date || $date === '0000-00-00') return array('', '', '', '');
    return array($parsed->format('d/m/Y'), $parsed->format('m'), $parsed->format('d'), $parsed->format('Y'));
}

function fidelizados_headers($years) {
    $headers = array('IDCliente','Cedula','Nombre','Apellido','Telefono','Celular','Direccion','Ciudad','EMail','Genero',
        'Fecha Nacimiento','Mes Nacimiento','Dia Nacimiento','Ano Nacimiento','Edad',
        'Acepta SMS','Acepta Terminos','Acepta Habeas Data','Acepta recibir e-mail','NumeroTarjeta',
        'Punto Venta Fidelizo','Empleado Fidelizo','Fecha Fidelizacion','Mes Fidelizacion','Dia Fidelizacion','Ano Fidelizacion',
        'Total Puntos','Total Puntos Redimidos','Total Puntos Disponibles','Bonos Disponibles','Bonos Redimidos','Bonos Asignados',
        'Total Compras','Fecha ultima Compra','Mes Ultima Compra','Dia Ultima Compra','Ano Ultima Compra',
        'Total compras con bonos','Total Compras Desde Fidelizacion');
    for ($i = 1; $i <= 3; $i++) {
        foreach (array('Fecha','Valor','Items') as $label) $headers[] = "$label Factura $i";
    }
    foreach ($years as $year) {
        $headers[] = "Valor $year";
        $headers[] = "Items $year";
    }
    return $headers;
}

function fidelizados_export($output, $params, $years) {
    $where = fidelizados_where($params);
    fidelizados_write_row($output, fidelizados_headers($years));
    $last = 0;
    $count = 0;
    do {
        // Keyset batches cap database buffering without limiting the total export.
        $result = db_query("SELECT Cliente.*, Ciudad.Descripcion AS CiudadNombre, Empleado.Nombre AS EmpleadoNombre,
            Empleado.Apellidos AS EmpleadoApellido FROM Cliente
            LEFT JOIN Ciudad ON Ciudad.IDCiudad = Cliente.IDCiudad
            LEFT JOIN Empleado ON Empleado.IDEmpleado = Cliente.IDUsuarioFideliza
            WHERE $where AND Cliente.IDCliente > $last ORDER BY Cliente.IDCliente LIMIT 250");
        $clients = array();
        while ($row = db_fetch_array($result)) $clients[(int)$row['IDCliente']] = $row;
        db_free_result($result);
        if (!$clients) break;
        $ids = implode(',', array_keys($clients));
        $cards = $points = $bonds = $sales = array();
        $result = db_query("SELECT T.*, PV.Nombre AS PuntoNombre FROM TarjetaFidelizacion T
            LEFT JOIN PuntoVenta PV ON PV.IDPuntoVenta = T.IDPuntoVenta
            WHERE T.IDCliente IN ($ids) ORDER BY T.IDTarjetaFidelizacion");
        while ($row = db_fetch_array($result)) {
            $id = (int)$row['IDCliente'];
            // Prefer the client's current card; otherwise use the first assigned card.
            if (!isset($cards[$id]) || $row['IDTarjetaFidelizacion'] == $clients[$id]['IDTarjetaFidelizacion']) $cards[$id] = $row;
        }
        db_free_result($result);
        $result = db_query("SELECT IDCliente, SUM(Puntos) AS Total, SUM(PuntosRedimidos) AS Redimidos,
            SUM(CASE WHEN Redimido = 'N' THEN Puntos ELSE 0 END) AS Disponibles
            FROM PuntosClienteFidelizacion WHERE IDCliente IN ($ids) GROUP BY IDCliente");
        while ($row = db_fetch_array($result)) $points[$row['IDCliente']] = $row;
        db_free_result($result);
        $result = db_query("SELECT IDCliente, COUNT(*) AS Asignados, SUM(Estado = 'D') AS Disponibles,
            SUM(Estado = 'R') AS Redimidos FROM BonoFidelizacion WHERE IDCliente IN ($ids) GROUP BY IDCliente");
        while ($row = db_fetch_array($result)) $bonds[$row['IDCliente']] = $row;
        db_free_result($result);
        // Invoice identity includes the store. EXISTS prevents counting an invoice twice
        // when several redeemed vouchers were used on the same purchase.
        $result = db_query("SELECT F.IDCliente, F.FechaFactura, F.ValorTotal,
            (SELECT COUNT(*) FROM DetalleFactura D WHERE D.IDFactura = F.IDFactura AND D.IDPuntoVenta = F.IDPuntoVenta) AS Items,
            EXISTS(SELECT 1 FROM BonoFidelizacion B WHERE B.IDCliente = F.IDCliente AND B.IDFactura = F.IDFactura
                AND B.IDPuntoVenta = F.IDPuntoVenta AND B.Estado = 'R') AS ConBono
            FROM Factura F WHERE F.IDCliente IN ($ids)
            ORDER BY F.FechaFactura DESC, F.IDFactura DESC, F.IDPuntoVenta DESC");
        while ($invoice = db_fetch_array($result)) {
            $id = $invoice['IDCliente'];
            if (!isset($sales[$id])) $sales[$id] = array('total'=>0, 'bonos'=>0, 'desde'=>0, 'ultima'=>$invoice['FechaFactura'], 'facturas'=>array(), 'years'=>array());
            $sale = &$sales[$id];
            $sale['total'] += $invoice['ValorTotal'];
            if ($invoice['ConBono']) $sale['bonos'] += $invoice['ValorTotal'];
            $card = $cards[$id] ?? array();
            $date = $card['FechaTrCr'] ?? '';
            if (substr($date, 0, 10) === '0000-00-00') $date = $card['FechaTrEd'] ?? '';
            if (fidelizados_date($date)[0] !== '' && substr($invoice['FechaFactura'],0,10) >= substr($date,0,10)) $sale['desde'] += $invoice['ValorTotal'];
            if (count($sale['facturas']) < 3) $sale['facturas'][] = $invoice;
            $year = (int)substr($invoice['FechaFactura'],0,4);
            if (in_array($year, $years, true)) {
                if (!isset($sale['years'][$year])) $sale['years'][$year] = array(0,0);
                $sale['years'][$year][0] += $invoice['ValorTotal'];
                $sale['years'][$year][1] += $invoice['Items'];
            }
            unset($sale);
        }
        db_free_result($result);
        foreach ($clients as $id => $client) {
            $card = $cards[$id] ?? array();
            $date = $card['FechaTrCr'] ?? '';
            if (substr($date,0,10) === '0000-00-00') $date = $card['FechaTrEd'] ?? '';
            $birthday = sprintf('%04d-%02d-%02d', $client['Ano'], $client['Mes'], $client['Dia']);
            $birth = fidelizados_date($birthday);
            $age = '';
            if ($birth[0] !== '' && $birthday <= date('Y-m-d')) $age = (new DateTimeImmutable($birthday))->diff(new DateTimeImmutable('today'))->y;
            $values = array();
            foreach (array('IDCliente','Cedula','Nombre','Apellido','Telefono','Celular','Direccion','CiudadNombre','EMail','Genero') as $key) $values[] = $client[$key] ?? '';
            $values = array_merge($values, $birth, array($age));
            foreach (array('AceptaSMS','AceptaTerminos','AceptaHabeas','AutorizaMail') as $key) $values[] = $client[$key] ?? '';
            $values = array_merge($values, array($card['Codigo'] ?? $client['NumeroTarjeta'], $card['PuntoNombre'] ?? '', trim(($client['EmpleadoNombre'] ?? '') . ' ' . ($client['EmpleadoApellido'] ?? ''))), fidelizados_date($date));
            foreach (array('Total','Redimidos','Disponibles') as $key) $values[] = $points[$id][$key] ?? 0;
            foreach (array('Disponibles','Redimidos','Asignados') as $key) $values[] = $bonds[$id][$key] ?? 0;
            $sale = $sales[$id] ?? array();
            $values = array_merge($values, array($sale['total'] ?? 0), fidelizados_date($sale['ultima'] ?? ''), array($sale['bonos'] ?? 0, $sale['desde'] ?? 0));
            for ($i = 0; $i < 3; $i++) {
                $invoice = $sale['facturas'][$i] ?? array();
                $values = array_merge($values, array(fidelizados_date($invoice['FechaFactura'] ?? '')[0], $invoice['ValorTotal'] ?? '', $invoice['Items'] ?? ''));
            }
            foreach ($years as $year) $values = array_merge($values, $sale['years'][$year] ?? array(0,0));
            fidelizados_write_row($output, $values);
            $last = $id;
            $count++;
        }
        fflush($output);
    } while (true);
    return $count;
}
