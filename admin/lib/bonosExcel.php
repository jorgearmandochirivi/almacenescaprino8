<?php
// El contenedor PHP tiene Phar, pero no ZipArchive. Crear un paquete OOXML sin macros.
function excelBonos(iterable $bonos, string $clave): string
{
    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $tipos = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
    $dir = sys_get_temp_dir() . '/bonos-' . bin2hex(random_bytes(16));
    if (!mkdir($dir, 0700)) {
        throw new RuntimeException('No se pudo crear el directorio temporal');
    }
    $ruta = $dir . '/bonos.zip';
    try {
        $zip = new PharData($ruta);
        $zip['[Content_Types].xml'] = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
            <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
            <Override PartName="/xl/workbook.xml" ContentType="'.$tipos.'.sheet.main+xml"/>
            <Override PartName="/xl/worksheets/sheet1.xml" ContentType="'.$tipos.'.worksheet+xml"/></Types>';
        $zip['_rels/.rels'] = $rels.'<Relationship Id="r1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        $zip['xl/workbook.xml'] = '<workbook xmlns="'.$ns.'" xmlns:r="'.$rel.'"><sheets><sheet name="Vigentes" sheetId="1" r:id="r1"/></sheets></workbook>';
        $zip['xl/_rels/workbook.xml.rels'] = $rels.'<Relationship Id="r1" Type="'.$rel.'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>';

        $xml = '<worksheet xmlns="'.$ns.'" xmlns:r="'.$rel.'"><sheetViews><sheetView workbookViewId="0">
            <pane ySplit="1" topLeftCell="A2" state="frozen"/></sheetView></sheetViews><cols>';
        foreach ([26,26,14,40,19,21,26,30] as $i => $ancho) {
            $col = $i + 1;
            $xml .= "<col min='$col' max='$col' width='$ancho' customWidth='1'/>";
        }
        $xml .= '</cols><sheetData>';
        $fila = static function (int $n, array $valores): string {
            $texto = "<row r='$n'>";
            foreach ($valores as $i => $valor) {
                $celda = chr(65 + $i) . $n;
                // Texto explícito para que Excel no ejecute fórmulas de los datos de cliente.
                $v = htmlspecialchars((string)$valor, ENT_XML1 | ENT_DISALLOWED | ENT_SUBSTITUTE, 'UTF-8');
                $texto .= "<c r='$celda' t='inlineStr'><is><t>$v</t></is></c>";
            }
            return $texto.'</row>';
        };
        $n = 1;
        $xml .= $fila($n, ['Nombres','Apellidos','Género','Correo electrónico','AutorizaMail',
            'Número de bono','Fecha de vencimiento','Link para descargar el bono']);
        $links = '';
        foreach ($bonos as $b) {
            $id = (int)$b['IDBonoFidelizacion'];
            $url = "https://www.almacenescaprino.com/bono.php?id=$id&firma=" . firmaBono($b, $clave);
            $xml .= $fila(++$n, [$b['Nombre'], $b['Apellido'], $b['Genero'], $b['EMail'],
                $b['AutorizaMail'], $id, $b['FechaVencimiento'], $url]);
            $links .= "<hyperlink ref='H$n' r:id='r$n'/>";
            $rels .= "<Relationship Id='r$n' Type='$rel/hyperlink' TargetMode='External' Target='".htmlspecialchars($url, ENT_XML1)."'/>";
        }
        $xml .= "</sheetData><autoFilter ref='A1:H$n'/>";
        if ($links !== '') {
            $xml .= "<hyperlinks>$links</hyperlinks>";
            $zip['xl/worksheets/_rels/sheet1.xml.rels'] = $rels.'</Relationships>';
        }
        $zip['xl/worksheets/sheet1.xml'] = $xml.'</worksheet>';
        unset($zip);
        return file_get_contents($ruta);
    } finally {
        if (is_file($ruta)) {
            unlink($ruta);
        }
        rmdir($dir);
    }
}
