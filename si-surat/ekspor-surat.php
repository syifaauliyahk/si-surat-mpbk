<?php
// ekspor-surat.php - ekspor daftar surat (sesuai filter) ke Excel (.xlsx)
// Dibuat tanpa library tambahan. Bila ekstensi ZIP PHP tidak aktif, otomatis memakai CSV.
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/filter_surat.php';
wajib_login();

const MAKS_BARIS_EKSPOR = 20000;
$kolom = ['No', 'Tanggal Surat', 'Nomor Surat', 'Bagian / Subdit', 'Keterangan', 'Dibuat Oleh', 'Status'];

$f  = baca_filter_surat($_GET);
$st = $pdo->prepare(
    "SELECT s.tanggal_surat, s.nomor_surat, b.nama_bagian, s.keterangan, u.nama_lengkap, s.status_surat
       FROM surat_keluar s
       JOIN bagian b ON b.id = s.bagian_id
       JOIN users  u ON u.id = s.dibuat_oleh
      WHERE {$f['sql']}
      ORDER BY s.tahun DESC, s.nomor_urut DESC, s.suffix ASC
      LIMIT " . MAKS_BARIS_EKSPOR
);
$st->execute($f['param']);
$baris = $st->fetchAll();
$nama_file = 'surat-keluar_' . date('Ymd_His');

/* --------------------------- Pembantu XML --------------------------- */

/** Teks aman untuk XML: buang karakter kontrol yang dilarang, lalu escape. */
function xml_teks(string $s): string
{
    $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? '';
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}
function sel_teks(string $ref, string $isi, int $gaya = 0): string
{
    return '<c r="' . $ref . '" t="inlineStr" s="' . $gaya . '"><is><t xml:space="preserve">'
         . xml_teks($isi) . '</t></is></c>';
}
function sel_tanggal(string $ref, string $iso): string
{
    $dt = new DateTime($iso . ' 00:00:00', new DateTimeZone('UTC'));
    return '<c r="' . $ref . '" s="2"><v>' . (intdiv($dt->getTimestamp(), 86400) + 25569) . '</v></c>';
}

/** Susun file .xlsx ke jalur sementara. Mengembalikan jalur file, atau null bila gagal. */
function buat_xlsx(array $kolom, array $baris): ?string
{
    if (!extension_loaded('zip') || !class_exists('ZipArchive')) {
        return null;
    }
    $huruf = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];

    $rows = '<row r="1">';
    foreach ($kolom as $i => $judul) {
        $rows .= sel_teks($huruf[$i] . '1', $judul, 1);
    }
    $rows .= '</row>';
    foreach ($baris as $i => $r) {
        $n = $i + 2;
        $rows .= '<row r="' . $n . '">'
            . '<c r="A' . $n . '"><v>' . ($i + 1) . '</v></c>'
            . sel_tanggal('B' . $n, $r['tanggal_surat'])
            . sel_teks('C' . $n, $r['nomor_surat'])
            . sel_teks('D' . $n, $r['nama_bagian'])
            . sel_teks('E' . $n, $r['keterangan'], 3)
            . sel_teks('F' . $n, $r['nama_lengkap'])
            . sel_teks('G' . $n, $r['status_surat'] === 'aktif' ? 'Aktif' : 'Dibatalkan')
            . '</row>';
    }
    $akhir = max(2, count($baris) + 1);

    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $ns  = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';

    $sheet = $xml . '<worksheet ' . $ns . '>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
        . '<selection pane="bottomLeft"/></sheetView></sheetViews>'
        . '<cols>'
        . '<col min="1" max="1" width="6" customWidth="1"/><col min="2" max="2" width="15" customWidth="1"/>'
        . '<col min="3" max="3" width="38" customWidth="1"/><col min="4" max="4" width="17" customWidth="1"/>'
        . '<col min="5" max="5" width="62" customWidth="1"/><col min="6" max="6" width="24" customWidth="1"/>'
        . '<col min="7" max="7" width="13" customWidth="1"/></cols>'
        . '<sheetData>' . $rows . '</sheetData>'
        . '<autoFilter ref="A1:G' . $akhir . '"/></worksheet>';

    $styles = $xml . '<styleSheet ' . $ns . '>'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts>'
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF1B2B4B"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

    $workbook = $xml . '<workbook ' . $ns . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Surat Keluar" sheetId="1" r:id="rId1"/></sheets>'
        . '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">'
        . '\'Surat Keluar\'!$A$1:$G$' . $akhir . '</definedName></definedNames></workbook>';

    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sisurat_' . bin2hex(random_bytes(6)) . '.xlsx';
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE) !== true) {
        return null;
    }
    $zip->addFromString('[Content_Types].xml', $xml
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>');
    $zip->addFromString('_rels/.rels', $xml
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', $workbook);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $xml
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="' . $rel . '/styles" Target="styles.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->close();
    return is_file($tmp) ? $tmp : null;
}

/* ------------------------------ Kirim ------------------------------ */

try {
    $tmp = buat_xlsx($kolom, $baris);
} catch (Throwable $e) {
    $tmp = null;
}
if ($tmp !== null) {
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nama_file . '.xlsx"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: no-store');
    readfile($tmp);
    unlink($tmp);
    exit;
}

// Cadangan: CSV bertitik koma (terbuka benar di Excel berbahasa Indonesia)
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $nama_file . '.csv"');
header('Cache-Control: no-store');
echo "\xEF\xBB\xBF";
$out = fopen('php://output', 'w');
$aman = function (string $v): string {          // cegah rumus Excel (=, +, -, @)
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
};
fputcsv($out, $kolom, ';', '"', '');
foreach ($baris as $i => $r) {
    fputcsv($out, [
        $i + 1, $r['tanggal_surat'], $aman($r['nomor_surat']), $aman($r['nama_bagian']),
        $aman($r['keterangan']), $aman($r['nama_lengkap']),
        $r['status_surat'] === 'aktif' ? 'Aktif' : 'Dibatalkan',
    ], ';', '"', '');
}
fclose($out);