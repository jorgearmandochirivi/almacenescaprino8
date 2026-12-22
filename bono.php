<?php
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$firma = $_GET['firma'] ?? null;
$_GET = $_POST = [];
require_once __DIR__ . '/admin/lib/bonos.php';
if (!$id || !is_string($firma) || !preg_match('/^[a-f0-9]{64}$/D', $firma)) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/admin/config.inc.php';
ini_set('display_errors', '0');
$clave = claveBonos();
if (strlen($clave) < 32) {
    http_response_code(404);
    exit;
}
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
$bono = db_fetch_array(db_query(consultaBonosVigentes(date('Y-m-d'), $id)));
if (!$bono || !hash_equals(firmaBono($bono, $clave), $firma)) {
    http_response_code(404);
    exit;
}

// Dibujar en memoria para no publicar imágenes con nombres predecibles.
require_once __DIR__ . '/admin/lib/barcodegen/class/BCGcode128.barcode.php';
$codigo = 'BonoCaprino-' . ($id * 21 + 133);
$barras = new class extends BCGcode128 {
    public string $trazo = '';
    protected function drawSingleBar($im, $color) {
        if ($color === self::COLOR_FG) {
            $this->trazo .= 'M' . ($this->positionX + 12) . ' 0v35';
        }
    }
    protected function drawText($im, $x1, $y1, $x2, $y2) {}
    public function ancho(): int { return $this->positionX + 24; }
};
$barras->parse($codigo);
$barras->draw(null);
header('Content-Type: image/svg+xml; charset=UTF-8');
header("Content-Disposition: attachment; filename=bono-$id.svg");
header("Content-Security-Policy: default-src 'none'; sandbox");
?>
<svg xmlns="http://www.w3.org/2000/svg" width="900" height="500" viewBox="0 0 900 500">
 <rect width="900" height="500" fill="white"/>
 <g font-family="sans-serif" text-anchor="middle" fill="#163433">
  <text x="450" y="65" font-size="32">CAPRINO · Bono de fidelización #<?= $id ?></text>
  <text x="450" y="155" font-size="68">$<?= number_format($bono['Valor'], 0, ',', '.') ?></text>
  <text x="450" y="213" font-size="28">Válido hasta el <?= $bono['FechaVencimiento'] ?></text>
  <svg x="50" y="255" width="800" height="145" viewBox="0 0 <?= $barras->ancho() ?> 35">
   <path stroke="black" d="<?= $barras->trazo ?>"/>
  </svg>
  <text x="450" y="444" font-size="24"><?= $codigo ?></text>
 </g>
</svg>
