<?php
declare(strict_types=1);

/** Build a one-page, branded reservation-pass PDF. */
function buildReservationPassPdf(array $pass, string $logoPath): string
{
    $autoloadPath = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoloadPath)) {
        throw new RuntimeException('PDF QR generation is unavailable. Install the Composer dependencies first.');
    }
    require_once $autoloadPath;

    $qrOptions = new \chillerlan\QRCode\QROptions();
    $qrOptions->eccLevel = \chillerlan\QRCode\Common\EccLevel::M;
    $qrOptions->addQuietzone = true;
    $qrOptions->quietzoneSize = 4;
    $qrMatrix = (new \chillerlan\QRCode\QRCode($qrOptions))
        ->addSegment(new \chillerlan\QRCode\Data\Byte((string) $pass['verification_url']))
        ->getQRMatrix()
        ->getBooleanMatrix();

    $logoBytes = file_get_contents($logoPath);
    $logoInfo = @getimagesize($logoPath);
    if ($logoBytes === false || !$logoInfo || ($logoInfo['mime'] ?? '') !== 'image/jpeg') {
        throw new RuntimeException('The FEU Roosevelt logo is unavailable or is not a JPEG image.');
    }
    $logoWidth = (int) $logoInfo[0];
    $logoHeight = (int) $logoInfo[1];
    $logoColorSpace = (($logoInfo['channels'] ?? 3) === 4) ? '/DeviceCMYK' : '/DeviceRGB';

    $escape = static function (string $value): string {
        $value = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value) ?: '';
        return str_replace(["\\", '(', ')', "\r", "\n"], ["\\\\", '\\(', '\\)', ' ', ' '], $value);
    };
    $text = static function (float $x, float $y, string $value, float $size = 11, bool $bold = false, string $color = '0.12 0.20 0.17') use ($escape): string {
        $font = $bold ? 'F2' : 'F1';
        return sprintf("%s rg BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $color, $font, $size, $x, $y, $escape($value));
    };
    $rect = static function (float $x, float $y, float $w, float $h, string $color, bool $stroke = false): string {
        return sprintf("%s %s %.2F %.2F %.2F %.2F re %s\n", $stroke ? '1 1 1 RG' : $color . ' rg', $stroke ? '1.5 w' : '', $x, $y, $w, $h, $stroke ? 'S' : 'f');
    };

    $content = "q\n0.97 0.98 0.97 rg 0 0 595 842 re f\nQ\n";
    $content .= "0.02 0.30 0.20 rg 0 690 595 152 re f\n0.91 0.70 0.06 rg 0 684 595 6 re f\n";
    $content .= "q 60 0 0 60 38 733 cm /Logo Do Q\n";
    $content .= $text(116, 786, 'FEU ROOSEVELT MARIKINA', 10, true, '1 1 1');
    $content .= $text(116, 751, 'FACILITY RESERVATION PASS', 21, true, '1 1 1');
    $content .= $text(116, 727, 'Present this pass to the facility staff.', 10, false, '0.91 0.96 0.93');

    $content .= "1 1 1 rg 38 520 519 135 re f\n0.84 0.89 0.86 RG 1 w 38 520 519 135 re S\n";
    $content .= $text(58, 626, 'PASS REFERENCE', 8, true, '0.35 0.43 0.39');
    $content .= $text(58, 595, (string) $pass['reference_code'], 21, true, '0.02 0.30 0.20');
    $content .= $text(58, 568, 'STATUS: ' . strtoupper((string) $pass['status']), 10, true, '0.02 0.30 0.20');
    $content .= $text(58, 540, 'Issued by the ReservEase reservation system', 9, false, '0.35 0.43 0.39');

    $content .= $text(48, 485, 'RESERVATION DETAILS', 10, true, '0.02 0.30 0.20');
    $content .= "0.84 0.89 0.86 RG 0.8 w 48 476 m 547 476 l S\n";
    $fields = [
        ['REQUESTER', trim((string) $pass['requester_name']) . '  |  ' . (string) $pass['school_id']],
        ['FACILITY', (string) $pass['facility_name'] . ' (' . (string) $pass['room_code'] . ')'],
        ['LOCATION', (string) $pass['building_name'] . ' - ' . (string) $pass['floor_label']],
        ['DATE & TIME', (string) $pass['reservation_date'] . '  |  ' . date('g:i A', strtotime((string) $pass['start_time'])) . ' - ' . date('g:i A', strtotime((string) $pass['end_time']))],
        ['PURPOSE', (string) $pass['purpose']],
        ['ATTENDEES', (string) $pass['attendees_count']],
        ['APPROVED BY', (string) ($pass['approved_by_name'] ?: 'Reservation Office')],
    ];
    $y = 448;
    foreach ($fields as [$label, $value]) {
        $content .= $text(48, $y, $label, 7.5, true, '0.40 0.47 0.43');
        $content .= $text(170, $y - 1, $value, 10, false, '0.12 0.20 0.17');
        $content .= "0.91 0.93 0.92 RG 0.5 w 48 " . ($y - 12) . " m 547 " . ($y - 12) . " l S\n";
        $y -= 38;
    }

    $content .= "0.91 0.95 0.92 rg 38 35 519 145 re f\n";
    $content .= $text(52, 151, 'SCAN TO VERIFY', 10, true, '0.02 0.30 0.20');
    $content .= $text(52, 132, 'Open your phone camera and scan this code.', 9, false, '0.15 0.23 0.19');
    $content .= $text(52, 115, 'The page shows the current reservation status.', 8, false, '0.35 0.43 0.39');

    $qrX = 420.0;
    $qrY = 43.0;
    $qrSize = 124.0;
    $matrixSize = count($qrMatrix);
    $moduleSize = $qrSize / $matrixSize;
    $content .= "1 1 1 rg 416 39 132 132 re f\n";
    foreach ($qrMatrix as $rowIndex => $row) {
        $runStart = null;
        $row[] = false;
        foreach ($row as $columnIndex => $isDark) {
            if ($isDark && $runStart === null) {
                $runStart = $columnIndex;
            } elseif (!$isDark && $runStart !== null) {
                $x = $qrX + ($runStart * $moduleSize);
                $y = $qrY + (($matrixSize - 1 - $rowIndex) * $moduleSize);
                $width = ($columnIndex - $runStart) * $moduleSize;
                $content .= sprintf("0 0 0 rg %.3F %.3F %.3F %.3F re f\n", $x, $y, $width, $moduleSize);
                $runStart = null;
            }
        }
    }

    $objects = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
    $objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> /XObject << /Logo 7 0 R >> >> /Contents 6 0 R /Annots [8 0 R] >>';
    $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $objects[6] = '<< /Length ' . strlen($content) . ">>\nstream\n" . $content . "endstream";
    $objects[7] = '<< /Type /XObject /Subtype /Image /Width ' . $logoWidth . ' /Height ' . $logoHeight . ' /ColorSpace ' . $logoColorSpace . ' /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($logoBytes) . ">>\nstream\n" . $logoBytes . "\nendstream";
    $objects[8] = '<< /Type /Annot /Subtype /Link /Rect [420 43 544 167] /Border [0 0 0] /A << /S /URI /URI (' . $escape((string) $pass['verification_url']) . ') >> >>';

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    for ($i = 1; $i <= count($objects); $i++) {
        $offsets[$i] = strlen($pdf);
        $pdf .= $i . " 0 obj\n" . $objects[$i] . "\nendobj\n";
    }
    $xrefOffset = strlen($pdf);
    $pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    $pdf .= 'trailer' . "\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";
    return $pdf;
}
