<?php
/**
 * Export Library — Excel (SpreadsheetML XML) and PDF writers.
 *
 * No external dependencies (no Composer, no zip/gd extensions required):
 *  - Excel: SpreadsheetML 2003 XML (.xls) — opens directly in Microsoft
 *    Excel and LibreOffice Calc.
 *  - PDF: minimal self-contained PDF 1.4 writer with Helvetica fonts,
 *    tables, and automatic pagination.
 */

/* ============================================================
 * EXCEL EXPORT (SpreadsheetML 2003 XML)
 * ============================================================ */

/**
 * Send an Excel file download built from headers + rows.
 *
 * @param string $filename Download filename (without extension).
 * @param string $title Sheet title.
 * @param array $headers Column headers.
 * @param array $rows Array of row arrays (scalars). Rows may also be keyed arrays.
 * @return void Sends headers + body and exits.
 */
function export_excel(string $filename, string $title, array $headers, array $rows): void {
    if (ob_get_length()) { ob_end_clean(); }

    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
    header('Cache-Control: max-age=0');

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
    ?>
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
 xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">
 <Styles>
  <Style ss:ID="Header">
   <Font ss:Bold="1" ss:Color="#FFFFFF"/>
   <Interior ss:Color="#1E3E62" ss:Pattern="Solid"/>
   <Alignment ss:Vertical="Center" ss:WrapText="1"/>
  </Style>
  <Style ss:ID="Title">
   <Font ss:Bold="1" ss:Size="14" ss:Color="#0B192C"/>
  </Style>
  <Style ss:ID="Default">
   <Alignment ss:Vertical="Top" ss:WrapText="1"/>
  </Style>
 </Styles>
 <Worksheet ss:Name="<?= htmlspecialchars(xls_sheet_name($title)) ?>">
  <Table>
   <Row><Cell ss:StyleID="Title"><Data ss:Type="String"><?= htmlspecialchars($title) ?></Data></Cell></Row>
   <Row></Row>
   <Row>
<?php foreach ($headers as $h): ?>
    <Cell ss:StyleID="Header"><Data ss:Type="String"><?= htmlspecialchars((string)$h) ?></Data></Cell>
<?php endforeach; ?>
   </Row>
<?php foreach ($rows as $row): ?>
   <Row>
<?php foreach ($row as $cell): ?>
    <Cell><Data ss:Type="<?= xls_cell_type($cell) ?>"><?= htmlspecialchars(xls_cell_value($cell)) ?></Data></Cell>
<?php endforeach; ?>
   </Row>
<?php endforeach; ?>
  </Table>
 </Worksheet>
</Workbook>
    <?php
    exit;
}

/** Clamp sheet names to Excel's 31-char limit and strip invalid chars. */
function xls_sheet_name(string $name): string {
    $name = preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', $name);
    return substr(trim($name) ?: 'Sheet1', 0, 31);
}

/** Determine SpreadsheetML cell data type. */
function xls_cell_type($value): string {
    if (is_int($value) || is_float($value)) {
        return 'Number';
    }
    if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $value)) {
        return 'String'; // keep ISO formatting visible and unambiguous
    }
    return 'String';
}

/** Normalize a cell to its printable value. */
function xls_cell_value($value): string {
    if ($value === null) {
        return '';
    }
    if (is_bool($value)) {
        return $value ? 'Yes' : 'No';
    }
    return (string) $value;
}

/* ============================================================
 * PDF EXPORT (self-contained minimal writer)
 * ============================================================ */

/**
 * Send a PDF report download with a title, metadata block, and table.
 *
 * @param string $filename Download filename (without extension).
 * @param string $title Report title.
 * @param array $meta Key/value meta lines (e.g. generated-at, filters).
 * @param array $headers Column headers.
 * @param array $rows Data rows (arrays of scalars).
 * @return void Sends headers + body and exits.
 */
function export_pdf(string $filename, string $title, array $meta, array $headers, array $rows): void {
    $pdf = new SimplePdf();
    $pdf->generateReport($title, $meta, $headers, $rows);
    $pdf->output($filename . '.pdf');
    exit;
}

/**
 * Minimal PDF 1.4 generator supporting text, lines, rectangles,
 * and paginated tables in Helvetica. Suitable for tabular reports.
 */
class SimplePdf {
    private array $pages = [];   // array of content-stream strings
    private string $current = '';
    private const PAGE_W = 842;  // A4 landscape
    private const PAGE_H = 595;
    private const MARGIN = 40;

    /** Append raw content to the current page stream. */
    private function raw(string $s): void {
        $this->current .= $s . "\n";
    }

    /** Start a new page. */
    public function addPage(): void {
        if ($this->current !== '') {
            $this->pages[] = $this->current;
        }
        $this->current = '';
    }

    /** Draw a text string at (x, y from top-left) in a given size. */
    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false): void {
        $font = $bold ? '/F2' : '/F1';
        $escaped = $this->escape($text);
        $pdfY = self::PAGE_H - $y - $size;
        $this->raw("BT $font $size Tf 1 0 0 1 $x $pdfY Tm ($escaped) Tj ET");
    }

    /** Draw a filled rectangle (top-left origin). */
    public function rect(float $x, float $y, float $w, float $h, array $rgb = [0, 0, 0], bool $fill = true): void {
        [$r, $g, $b] = $rgb;
        $pdfY = self::PAGE_H - $y - $h;
        $op = $fill ? 'f' : 'S';
        $this->raw("$r $g $b rg $x $pdfY $w $h re $op");
    }

    /** Draw a line. */
    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5): void {
        $pdfY1 = self::PAGE_H - $y1;
        $pdfY2 = self::PAGE_H - $y2;
        $this->raw("$width w $x1 $pdfY1 m $x2 $pdfY2 l S");
    }

    /** Approximate Helvetica text width (for column sizing). */
    public static function textWidth(string $text, float $size, bool $bold = false): float {
        $factor = $bold ? 0.56 : 0.52;
        return strlen($text) * $size * $factor;
    }

    /** Truncate a string to fit a pixel width. */
    public static function truncate(string $text, float $maxWidth, float $size, bool $bold = false): string {
        if (self::textWidth($text, $size, $bold) <= $maxWidth) {
            return $text;
        }
        while ($text !== '' && self::textWidth($text . '…', $size, $bold) > $maxWidth) {
            $text = mb_substr($text, 0, mb_strlen($text) - 1);
        }
        return $text . '…';
    }

    private function escape(string $s): string {
        $s = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s) ?: '';
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    /**
     * Generate a paginated tabular report.
     */
    public function generateReport(string $title, array $meta, array $headers, array $rows): void {
        $this->addPage();

        $y = self::MARGIN;
        $this->text(self::MARGIN, $y, $title, 16, true);
        $y += 26;

        foreach ($meta as $line) {
            $this->text(self::MARGIN, $y, (string) $line, 9);
            $y += 13;
        }
        $y += 6;

        $usableW = self::PAGE_W - 2 * self::MARGIN;
        $nCols = max(1, count($headers));
        $colW = $usableW / $nCols;

        $drawHeader = function (float $y) use ($headers, $colW) {
            $this->rect(self::MARGIN, $y, self::PAGE_W - 2 * self::MARGIN, 20, [0.12, 0.24, 0.38]);
            $x = self::MARGIN + 4;
            foreach ($headers as $h) {
                $this->text($x, $y + 6, self::truncate((string) $h, $colW - 8, 9, true), 9, true);
                $x += $colW;
            }
        };

        $drawHeader($y);
        $y += 20;

        $rowIndex = 0;
        foreach ($rows as $row) {
            if ($y > self::PAGE_H - self::MARGIN - 24) {
                $this->addPage();
                $y = self::MARGIN;
                $drawHeader($y);
                $y += 20;
            }

            if ($rowIndex % 2 === 1) {
                $this->rect(self::MARGIN, $y, self::PAGE_W - 2 * self::MARGIN, 18, [0.94, 0.96, 0.98]);
            }

            $x = self::MARGIN + 4;
            foreach ($row as $cell) {
                $value = $cell === null ? '' : (is_bool($cell) ? ($cell ? 'Yes' : 'No') : (string) $cell);
                $this->text($x, $y + 5, self::truncate($value, $colW - 8, 8), 8);
                $x += $colW;
            }
            $y += 18;
            $rowIndex++;
        }

        if ($rowIndex === 0) {
            $this->text(self::MARGIN + 4, $y + 5, 'No records found for the selected filters.', 9);
        }

        $this->addPage(); // flush last page

        // Footer page numbers
        $total = count($this->pages);
        foreach ($this->pages as $i => &$content) {
            $label = 'Page ' . ($i + 1) . ' of ' . $total;
            $pdfY = self::PAGE_H - self::PAGE_H + 20; // 20pt from bottom edge
            $content .= "BT /F1 8 Tf 1 0 0 1 " . (self::PAGE_W - self::MARGIN - 60) . " $pdfY Tm (" . $this->escape($label) . ") Tj ET\n";
        }
        unset($content);
    }

    /** Assemble and stream the PDF to the browser. */
    public function output(string $filename): void {
        if (ob_get_length()) { ob_end_clean(); }

        $objects = [];

        // 1: Catalog
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";

        // 2: Pages
        $kids = [];
        $pageObjNums = [];
        $num = 3;
        foreach ($this->pages as $idx => $_) {
            $pageObjNums[] = $num;
            $kids[] = $num . " 0 R";
            $num += 2; // each page consumes a content object too
        }
        $objects[2] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count " . count($this->pages) . " >>";

        // 3..: fonts, pages, contents
        $fontRegularNum = $num++;
        $objects[$fontRegularNum] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $fontBoldNum = $num++;
        $objects[$fontBoldNum] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

        foreach ($this->pages as $idx => $content) {
            $pageNum = $pageObjNums[$idx];
            $contentNum = $pageNum + 1;
            $objects[$pageNum] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 " . self::PAGE_W . " " . self::PAGE_H . "] "
                . "/Resources << /Font << /F1 $fontRegularNum 0 R /F2 $fontBoldNum 0 R >> >> /Contents $contentNum 0 R >>";
            $stream = $content;
            $objects[$contentNum] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        }

        ksort($objects);

        $pdfStr = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $objNum => $body) {
            $offsets[$objNum] = strlen($pdfStr);
            $pdfStr .= "$objNum 0 obj\n$body\nendobj\n";
        }

        $xrefPos = strlen($pdfStr);
        $maxObj = max(array_keys($objects));
        $pdfStr .= "xref\n0 " . ($maxObj + 1) . "\n";
        $pdfStr .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxObj; $i++) {
            $pdfStr .= isset($offsets[$i])
                ? sprintf("%010d 00000 n \n", $offsets[$i])
                : "0000000000 65535 f \n";
        }
        $pdfStr .= "trailer\n<< /Size " . ($maxObj + 1) . " /Root 1 0 R >>\nstartxref\n$xrefPos\n%%PDF";

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfStr));
        header('Cache-Control: max-age=0');
        echo $pdfStr;
    }
}
