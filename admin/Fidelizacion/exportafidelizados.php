<?php
ini_set('max_execution_time', 0);
require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../lib/clientes_fidelizados.php';
try {
    fidelizados_where($_GET);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    exit($e->getMessage());
}
// Do not retain the generated file in PHP's output buffer.
while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: text/tab-separated-values; charset=UTF-8');
header('Content-Disposition: attachment; filename="clientes-fidelizados-' . date('Y-m-d') . '.tsv"');
header('Cache-Control: no-store');
header('X-Accel-Buffering: no');
$output = fopen('php://output', 'wb');
fwrite($output, "\xEF\xBB\xBF"); // Excel UTF-8 detection.
fidelizados_export($output, $_GET, range((int)date('Y') - 2, (int)date('Y')));
fclose($output);
