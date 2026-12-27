<?php
/**
 * Test pictures for verify-strato-php.ps1, made inside the web container (never deployed).
 *   php photo-fixtures.php make <dir>       writes good, broken and harmful files
 *   php photo-fixtures.php inspect <file>   prints WxH|colour at the top|colour at the bottom
 */
declare(strict_types=1);

[, $mode, $target] = $argv;
$colour = static function (GdImage $im, int $x, int $y): string {
    $c = imagecolorsforindex($im, imagecolorat($im, $x, $y));
    return match (true) {
        min($c['red'], $c['green'], $c['blue']) > 230 => 'white',
        $c['red'] > $c['blue'] => 'red',
        default => 'blue',
    };
};

if ($mode === 'inspect') {
    $im = imagecreatefromjpeg($target);
    [$w, $h] = [imagesx($im), imagesy($im)];
    echo $w . 'x' . $h . '|' . $colour($im, intdiv($w, 2), 20) . '|' . $colour($im, intdiv($w, 2), $h - 20);
    exit;
}

/** Red on the left, blue on the right. */
$jpeg = static function (int $w, int $h): string {
    $im = imagecreatetruecolor($w, $h);
    imagefilledrectangle($im, 0, 0, intdiv($w, 2), $h, 0xCC2222);
    imagefilledrectangle($im, intdiv($w, 2) + 1, 0, $w, $h, 0x2222CC);
    ob_start();
    imagejpeg($im, null, 90);
    return (string) ob_get_clean();
};
@mkdir($target);
$put = static fn(string $name, string $data) => file_put_contents("$target/$name", $data);

// A phone photo held upright (orientation 6), with a position in EXIF and PHP code behind the picture.
$tiff = "MM\0\x2A\0\0\0\x08" . pack('n', 1) . pack('nnNnn', 0x0112, 3, 1, 6, 0) . pack('N', 0) . 'GPSPOSITION 52.3702N 5.2140E';
$exif = "Exif\0\0" . $tiff;
$plain = $jpeg(1600, 800);
$put('phone.jpg', "\xFF\xD8\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($plain, 2) . '<?php system($_GET["c"]); ?>');
$put('large.jpg', $jpeg(5712, 4284));

// Harmful or broken files with a friendly name.
$put('shell.jpg', '<?php system($_GET["c"]); ?>');
$put('header.jpg', "\xFF\xD8\xFF\xE0" . '<?php system($_GET["c"]); ?>');
$put('drawing.jpg', '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="900"><script>alert(1)</script></svg>');
$put('small.jpg', $jpeg(200, 100));
$put('heavy.jpg', $plain . str_repeat('x', 11 * 1024 ** 2));
$put('huge.jpg', $plain . str_repeat('x', 14 * 1024 ** 2));
$ihdr = 'IHDR' . pack('NN', 30000, 30000) . "\x08\x06\0\0\0";
$put('bomb.png', "\x89PNG\r\n\x1A\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr)) . pack('N', 0) . 'IEND' . pack('N', crc32('IEND')));

$clear = imagecreatetruecolor(800, 600);
imagesavealpha($clear, true);
imagefill($clear, 0, 0, imagecolorallocatealpha($clear, 0, 0, 0, 127));
imagepng($clear, "$target/clear.png");
imagegif($clear, "$target/animation.gif");
imagewebp(imagecreatefromstring($plain), "$target/good.webp");
