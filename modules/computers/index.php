<?php
require_once '../../config.php';
requireLogin();

$success_msg = $error_msg = '';
$is_ajax = isset($_GET['ajax']);

// Excel Export (.xlsx with Building/Floor dropdowns)
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    $buildings = ['ACIS','Bayanihan','Bio Safety','Capiz','Dietary','Frontline','HOPSS','Isolation','Lingap Baga','Medicine','OB-Gyne/Pedia','OPD','Orthopaedics','Surgery','Trauma','Wellness'];
    $floors    = ['GF','2F','3F','4F','5F','6F','7F'];

    // Parse stored "Building Floor Department" string
    $parse_loc = function(string $loc) use ($buildings, $floors): array {
        $rem = $loc; $b = ''; $f = '';
        foreach ($buildings as $bld) { if (str_starts_with($rem, $bld)) { $b = $bld; $rem = ltrim(substr($rem, strlen($bld))); break; } }
        foreach ($floors as $fl)    { if (str_starts_with($rem, $fl))  { $f = $fl;  $rem = ltrim(substr($rem, strlen($fl)));  break; } }
        return [$b, $f, $rem];
    };

    // IDs filter (selective export)
    $where_sql = 'deleted_at IS NULL'; $params = [];
    if (isset($_GET['ids']) && !empty($_GET['ids'])) {
        $ids = array_filter(explode(',', $_GET['ids']), 'is_numeric');
        if (!empty($ids)) { $placeholders = implode(',', array_fill(0, count($ids), '?')); $where_sql = "deleted_at IS NULL AND id IN ($placeholders)"; $params = array_values($ids); }
    }
    $stmt = $pdo->prepare("SELECT * FROM computers WHERE $where_sql ORDER BY id DESC");
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    $xmlEsc = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $sharedStrings = [];
    $ssi = function(string $s) use (&$sharedStrings): int {
        $key = array_search($s, $sharedStrings, true);
        if ($key === false) { $sharedStrings[] = $s; $key = count($sharedStrings) - 1; }
        return $key;
    };

    $headers = ['Building','Floor','Department','End User','MR/PAR','Control Number','System Unit','System Unit S/N','Monitor','Monitor S/N','Mouse','Mouse S/N','Keyboard','Keyboard S/N','Printer','Printer S/N','Scanner','Scanner S/N','AVR/UPS','AVR/UPS S/N','Processor','Memory','Storage','OS','OS Product Key','License','Microsoft Office','MS Office Email','IP Address','MAC Address','Endpoint Secure','Firewall','Checked By','Encoded By','Remarks'];
    // Column letters A..AI (35 cols)
    $colLetters = [];
    for ($i = 0; $i < 35; $i++) { $colLetters[] = $i < 26 ? chr(65+$i) : 'A'.chr(65+$i-26); }

    $rows = [];
    $headerRow = []; foreach ($headers as $h) { $headerRow[] = ['t'=>'s','v'=>$ssi($h)]; }
    $rows[] = $headerRow;

    foreach ($items as $item) {
        [$bld, $fl, $dept] = $parse_loc($item['department'] ?? '');
        $rows[] = [
            ['t'=>'s','v'=>$ssi($bld)],
            ['t'=>'s','v'=>$ssi($fl)],
            ['t'=>'s','v'=>$ssi($dept)],
            ['t'=>'s','v'=>$ssi($item['end_user']       ?? '')],
            ['t'=>'s','v'=>$ssi($item['mr_par']          ?? '')],
            ['t'=>'s','v'=>$ssi($item['control_number']  ?? '')],
            ['t'=>'s','v'=>$ssi($item['system_unit']     ?? '')],
            ['t'=>'s','v'=>$ssi($item['system_unit_sn']  ?? '')],
            ['t'=>'s','v'=>$ssi($item['monitor']         ?? '')],
            ['t'=>'s','v'=>$ssi($item['monitor_sn']      ?? '')],
            ['t'=>'s','v'=>$ssi($item['mouse']           ?? '')],
            ['t'=>'s','v'=>$ssi($item['mouse_sn']        ?? '')],
            ['t'=>'s','v'=>$ssi($item['keyboard']        ?? '')],
            ['t'=>'s','v'=>$ssi($item['keyboard_sn']     ?? '')],
            ['t'=>'s','v'=>$ssi($item['printer']         ?? '')],
            ['t'=>'s','v'=>$ssi($item['printer_sn']      ?? '')],
            ['t'=>'s','v'=>$ssi($item['scanner']         ?? '')],
            ['t'=>'s','v'=>$ssi($item['scanner_sn']      ?? '')],
            ['t'=>'s','v'=>$ssi($item['avr_ups']         ?? '')],
            ['t'=>'s','v'=>$ssi($item['avr_ups_sn']      ?? '')],
            ['t'=>'s','v'=>$ssi($item['processor']       ?? '')],
            ['t'=>'s','v'=>$ssi($item['memory']          ?? '')],
            ['t'=>'s','v'=>$ssi($item['storage']         ?? '')],
            ['t'=>'s','v'=>$ssi($item['os']              ?? '')],
            ['t'=>'s','v'=>$ssi($item['os_product_key']  ?? $item['ms_office_key'] ?? '')],
            ['t'=>'s','v'=>$ssi($item['license']         ?? '')],
            ['t'=>'s','v'=>$ssi($item['microsoft_office']?? '')],
            ['t'=>'s','v'=>$ssi($item['ms_office_email'] ?? '')],
            ['t'=>'s','v'=>$ssi($item['ip_address']      ?? '')],
            ['t'=>'s','v'=>$ssi($item['mac_address']     ?? '')],
            ['t'=>'s','v'=>$ssi($item['endpoint_secure'] ?? 'N')],
            ['t'=>'s','v'=>$ssi($item['firewall']        ?? 'N')],
            ['t'=>'s','v'=>$ssi($item['checked_by']      ?? '')],
            ['t'=>'s','v'=>$ssi($item['encoded_by']      ?? '')],
            ['t'=>'s','v'=>$ssi($item['remarks']         ?? '')],
        ];
    }

    // Build sheet XML
    $sheetXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
    $sheetXml .= '<sheetData>';
    foreach ($rows as $ri => $row) {
        $rIdx = $ri + 1;
        $sheetXml .= "<row r=\"$rIdx\">";
        foreach ($row as $ci => $cell) {
            $ref = $colLetters[$ci] . $rIdx;
            $sheetXml .= $cell['t'] === 's'
                ? "<c r=\"$ref\" t=\"s\"><v>{$cell['v']}</v></c>"
                : "<c r=\"$ref\"><v>{$cell['v']}</v></c>";
        }
        $sheetXml .= '</row>';
    }
    $sheetXml .= '</sheetData>';

    // Dropdown validation: col A = Building, col B = Floor
    $lastRow = max(count($items) + 51, 200);
    $buildingFormula = '"' . implode(',', $buildings) . '"';
    $floorFormula    = '"' . implode(',', $floors) . '"';
    $sheetXml .= '<dataValidations count="2">';
    $sheetXml .= '<dataValidation type="list" allowBlank="1" showDropDown="0" sqref="A2:A'.$lastRow.'">';
    $sheetXml .= '<formula1>'.$xmlEsc($buildingFormula).'</formula1></dataValidation>';
    $sheetXml .= '<dataValidation type="list" allowBlank="1" showDropDown="0" sqref="B2:B'.$lastRow.'">';
    $sheetXml .= '<formula1>'.$xmlEsc($floorFormula).'</formula1></dataValidation>';
    $sheetXml .= '</dataValidations>';
    $sheetXml .= '</worksheet>';

    $ssXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $ssXml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($sharedStrings).'" uniqueCount="'.count($sharedStrings).'">';
    foreach ($sharedStrings as $s) { $ssXml .= '<si><t xml:space="preserve">'.$xmlEsc($s).'</t></si>'; }
    $ssXml .= '</sst>';

    $stylesXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $stylesXml .= '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    $stylesXml .= '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>';
    $stylesXml .= '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>';
    $stylesXml .= '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>';
    $stylesXml .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>';
    $stylesXml .= '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>';
    $stylesXml .= '</styleSheet>';

    $workbookXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $workbookXml .= '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
    $workbookXml .= '<sheets><sheet name="Computers" sheetId="1" r:id="rId1"/></sheets></workbook>';

    $wbRels  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $wbRels .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $wbRels .= '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>';
    $wbRels .= '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>';
    $wbRels .= '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
    $wbRels .= '</Relationships>';

    $rootRels  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $rootRels .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $rootRels .= '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>';
    $rootRels .= '</Relationships>';

    $contentTypes  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $contentTypes .= '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">';
    $contentTypes .= '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>';
    $contentTypes .= '<Default Extension="xml" ContentType="application/xml"/>';
    $contentTypes .= '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
    $contentTypes .= '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    $contentTypes .= '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>';
    $contentTypes .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    $contentTypes .= '</Types>';

    $tmpFile = tempnam(sys_get_temp_dir(), 'computers_') . '.xlsx';
    $zip = new ZipArchive();
    $zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml',       $contentTypes);
    $zip->addFromString('_rels/.rels',               $rootRels);
    $zip->addFromString('xl/workbook.xml',           $workbookXml);
    $zip->addFromString('xl/_rels/workbook.xml.rels',$wbRels);
    $zip->addFromString('xl/worksheets/sheet1.xml',  $sheetXml);
    $zip->addFromString('xl/sharedStrings.xml',      $ssXml);
    $zip->addFromString('xl/styles.xml',             $stylesXml);
    $zip->close();

    $filename = 'computers_export_' . date('Y-m-d_His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Content-Length: ' . filesize($tmpFile));
    readfile($tmpFile);
    unlink($tmpFile);
    exit;
}

// CSV Export

// --- XLSX Template Download (with dropdown validation) ---
if (isset($_GET['download_template']) && $_GET['download_template'] === 'csv') {
    $tpl_buildings = ['ACIS','Bayanihan','Bio Safety','Capiz','Dietary','Frontline','HOPSS','Isolation','Lingap Baga','Medicine','OB-Gyne/Pedia','OPD','Orthopaedics','Surgery','Trauma','Wellness'];
    $tpl_floors    = ['GF','2F','3F','4F','5F','6F','7F'];
    $tpl_yesno     = ['Y','N'];
    $tpl_license   = ['Yes','No'];
    $tpl_statuses  = ['Working','Maintenance','Transferred','Condemned'];

    $tpl_headers = [
        'Building','Floor','Department','End User','MR/PAR','Control Number',
        'System Unit','System Unit S/N','Monitor','Monitor S/N',
        'Mouse','Mouse S/N','Keyboard','Keyboard S/N',
        'Printer','Printer S/N','Scanner','Scanner S/N',
        'AVR/UPS','AVR/UPS S/N','Processor','Memory','Storage',
        'OS','OS Product Key','License','Microsoft Office','MS Office Email',
        'IP Address','MAC Address','Endpoint Secure','Firewall',
        'Checked By','Encoded By','Remarks','Status'
    ];
    $tpl_sample = [
        'Capiz','2F','Accounting','Juan Dela Cruz','PAR-001','JBL-ACCT-PC001',
        'Dell OptiPlex 7090','SN12345678','Dell 24" LED','MON1234',
        'Logitech Optical','MS1234','Logitech USB','KB1234',
        'Canon PIXMA G3010','PRN1234','None','None',
        'APC 650VA','UPS1234','Intel Core i5-11400','16GB DDR4','512GB NVMe SSD',
        'Windows 11 Pro 64-bit','XXXXX-XXXXX-XXXXX-XXXXX','Yes','Microsoft Office 2021','acctg@hospital.gov.ph',
        '192.168.1.50','00-1A-2B-3C-4D-5E','Y','Y',
        'Engr. Santos','Admin','Active workstation','Working'
    ];

    // ── Build XLSX (OpenXML) in-memory ─────────────────────────────────────
    $xmlEsc = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

    // Shared strings
    $tpl_ss = [];
    $tpl_ssi = function(string $s) use (&$tpl_ss): int {
        $k = array_search($s, $tpl_ss, true);
        if ($k === false) { $tpl_ss[] = $s; $k = count($tpl_ss)-1; }
        return $k;
    };

    // Column letters A..AI (35 cols)
    $tpl_cols = [];
    for ($i = 0; $i < 36; $i++) { $tpl_cols[] = $i < 26 ? chr(65+$i) : 'A'.chr(65+$i-26); }

    // Rows: header + sample
    $tpl_rows = [];
    $hr = []; foreach ($tpl_headers as $h) { $hr[] = ['t'=>'s','v'=>$tpl_ssi($h)]; } $tpl_rows[] = $hr;
    $sr = []; foreach ($tpl_sample  as $s) { $sr[] = ['t'=>'s','v'=>$tpl_ssi($s)]; } $tpl_rows[] = $sr;

    // Sheet XML
    $tpl_sheetXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $tpl_sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
    $tpl_sheetXml .= '<sheetData>';
    foreach ($tpl_rows as $ri => $row) {
        $rIdx = $ri + 1;
        $tpl_sheetXml .= "<row r=\"$rIdx\">";
        foreach ($row as $ci => $cell) {
            $ref = $tpl_cols[$ci] . $rIdx;
            $tpl_sheetXml .= "<c r=\"$ref\" t=\"s\"><v>{$cell['v']}</v></c>";
        }
        $tpl_sheetXml .= '</row>';
    }
    $tpl_sheetXml .= '</sheetData>';

    // Dropdown validations
    $lastTplRow = 1001; // support up to 1000 data rows
    $tpl_bFormula   = '"' . implode(',', $tpl_buildings) . '"';
    $tpl_fFormula   = '"' . implode(',', $tpl_floors) . '"';
    $tpl_ynFormula  = '"' . implode(',', $tpl_yesno) . '"';
    $tpl_licFormula = '"' . implode(',', $tpl_license) . '"';

    $tpl_statusFormula = '"' . implode(',', $tpl_statuses) . '"';
    $tpl_sheetXml .= '<dataValidations count="5">';
    // Col A = Building
    $tpl_sheetXml .= '<dataValidation type="list" allowBlank="1" showDropDown="0" showErrorMessage="1" errorTitle="Invalid Building" error="Please select a building from the list." sqref="A2:A'.$lastTplRow.'">';
    $tpl_sheetXml .= '<formula1>'.$xmlEsc($tpl_bFormula).'</formula1></dataValidation>';
    // Col B = Floor
    $tpl_sheetXml .= '<dataValidation type="list" allowBlank="1" showDropDown="0" showErrorMessage="1" errorTitle="Invalid Floor" error="Please select a floor from the list." sqref="B2:B'.$lastTplRow.'">';
    $tpl_sheetXml .= '<formula1>'.$xmlEsc($tpl_fFormula).'</formula1></dataValidation>';
    // Col AE = Endpoint Secure (col index 30 → AE)
    $tpl_sheetXml .= '<dataValidation type="list" allowBlank="1" showDropDown="0" showErrorMessage="1" errorTitle="Invalid Value" error="Enter Y or N." sqref="AE2:AE'.$lastTplRow.'">';
    $tpl_sheetXml .= '<formula1>'.$xmlEsc($tpl_ynFormula).'</formula1></dataValidation>';
    // Col AF = Firewall (col index 31 → AF)
    $tpl_sheetXml .= '<dataValidation type="list" allowBlank="1" showDropDown="0" showErrorMessage="1" errorTitle="Invalid Value" error="Enter Y or N." sqref="AF2:AF'.$lastTplRow.'">';
    $tpl_sheetXml .= '<formula1>'.$xmlEsc($tpl_ynFormula).'</formula1></dataValidation>';
    // Col AJ = Status (col index 35 → AJ)
    $tpl_sheetXml .= '<dataValidation type="list" allowBlank="1" showDropDown="0" showErrorMessage="1" errorTitle="Invalid Status" error="Please select a valid status." sqref="AJ2:AJ'.$lastTplRow.'">';
    $tpl_sheetXml .= '<formula1>'.$xmlEsc($tpl_statusFormula).'</formula1></dataValidation>';
    $tpl_sheetXml .= '</dataValidations>';
    $tpl_sheetXml .= '</worksheet>';

    // Shared strings XML
    $tpl_ssXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $tpl_ssXml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($tpl_ss).'" uniqueCount="'.count($tpl_ss).'">';
    foreach ($tpl_ss as $s) { $tpl_ssXml .= '<si><t xml:space="preserve">'.$xmlEsc($s).'</t></si>'; }
    $tpl_ssXml .= '</sst>';

    // Styles XML (bold header row via cellXfs index 1)
    $tpl_stylesXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $tpl_stylesXml .= '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    $tpl_stylesXml .= '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>';
    $tpl_stylesXml .= '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>';
    $tpl_stylesXml .= '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>';
    $tpl_stylesXml .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>';
    $tpl_stylesXml .= '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0"/></cellXfs>';
    $tpl_stylesXml .= '</styleSheet>';

    $tpl_workbookXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $tpl_workbookXml .= '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
    $tpl_workbookXml .= '<sheets><sheet name="Computers Template" sheetId="1" r:id="rId1"/></sheets></workbook>';

    $tpl_wbRels  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $tpl_wbRels .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $tpl_wbRels .= '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>';
    $tpl_wbRels .= '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>';
    $tpl_wbRels .= '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
    $tpl_wbRels .= '</Relationships>';

    $tpl_rootRels  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $tpl_rootRels .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $tpl_rootRels .= '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>';
    $tpl_rootRels .= '</Relationships>';

    $tpl_contentTypes  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $tpl_contentTypes .= '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">';
    $tpl_contentTypes .= '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>';
    $tpl_contentTypes .= '<Default Extension="xml" ContentType="application/xml"/>';
    $tpl_contentTypes .= '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
    $tpl_contentTypes .= '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    $tpl_contentTypes .= '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>';
    $tpl_contentTypes .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    $tpl_contentTypes .= '</Types>';

    $tpl_tmpFile = tempnam(sys_get_temp_dir(), 'computers_tpl_') . '.xlsx';
    $tpl_zip = new ZipArchive();
    $tpl_zip->open($tpl_tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $tpl_zip->addFromString('[Content_Types].xml',        $tpl_contentTypes);
    $tpl_zip->addFromString('_rels/.rels',                $tpl_rootRels);
    $tpl_zip->addFromString('xl/workbook.xml',            $tpl_workbookXml);
    $tpl_zip->addFromString('xl/_rels/workbook.xml.rels', $tpl_wbRels);
    $tpl_zip->addFromString('xl/worksheets/sheet1.xml',   $tpl_sheetXml);
    $tpl_zip->addFromString('xl/sharedStrings.xml',       $tpl_ssXml);
    $tpl_zip->addFromString('xl/styles.xml',              $tpl_stylesXml);
    $tpl_zip->close();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="computers_import_template.xlsx"');
    header('Content-Length: ' . filesize($tpl_tmpFile));
    readfile($tpl_tmpFile);
    unlink($tpl_tmpFile);
    exit;
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="computers_export_' . date('Y-m-d_His') . '.csv"');

    $output = fopen('php://output', 'w');
    fputcsv($output, [
        'Building',
        'Floor',
        'Department',
        'End User',
        'MR/PAR',
        'Control Number',
        'System Unit',
        'System Unit S/N',
        'Monitor',
        'Monitor S/N',
        'Mouse',
        'Mouse S/N',
        'Keyboard',
        'Keyboard S/N',
        'Printer',
        'Printer S/N',
        'Scanner',
        'Scanner S/N',
        'AVR/UPS',
        'AVR/UPS S/N',
        'Processor',
        'Memory',
        'Storage',
        'OS',
        'OS Product Key',
        'License',
        'Microsoft Office',
        'MS Office Email',
        'IP Address',
        'MAC Address',
        'Endpoint Secure',
        'Firewall',
        'Checked By',
        'Encoded By',
        'Remarks'
    ]);

    // Building/Floor parse helpers
    $buildings = ['ACIS','Bayanihan','Bio Safety','Capiz','Dietary','Frontline','HOPSS','Isolation','Lingap Baga','Medicine','OB-Gyne/Pedia','OPD','Orthopaedics','Surgery','Trauma','Wellness'];
    $floors    = ['GF','2F','3F','4F','5F','6F','7F'];

    // Check for specific IDs to export (selective export from checkboxes)
    $where_sql = 'deleted_at IS NULL';
    $params    = [];
    if (isset($_GET['ids']) && !empty($_GET['ids'])) {
        $ids = array_filter(explode(',', $_GET['ids']), 'is_numeric');
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $where_sql    = "deleted_at IS NULL AND id IN ($placeholders)";
            $params       = array_values($ids);
        }
    }

    $stmt = $pdo->prepare("SELECT * FROM computers WHERE $where_sql ORDER BY id DESC");
    $stmt->execute($params);
    while ($row = $stmt->fetch()) {
        // Parse the stored location string back into Building, Floor, Department
        $loc = $row['department'] ?? '';
        $exp_building = '';
        $exp_floor    = '';
        $exp_dept     = $loc;
        foreach ($buildings as $b) {
            if (stripos($exp_dept, $b) === 0) {
                $exp_building = $b;
                $exp_dept = trim(substr($exp_dept, strlen($b)));
                break;
            }
        }
        foreach ($floors as $f) {
            if (strpos($exp_dept, $f) === 0) {
                $exp_floor = $f;
                $exp_dept  = trim(substr($exp_dept, strlen($f)));
                break;
            }
        }

        fputcsv($output, [
            escapeCsvField($exp_building),
            escapeCsvField($exp_floor),
            escapeCsvField($exp_dept),
            escapeCsvField($row['end_user']),
            escapeCsvField($row['mr_par']),
            escapeCsvField($row['control_number']),
            escapeCsvField($row['system_unit']),
            escapeCsvField($row['system_unit_sn']),
            escapeCsvField($row['monitor']),
            escapeCsvField($row['monitor_sn']),
            escapeCsvField($row['mouse']),
            escapeCsvField($row['mouse_sn']),
            escapeCsvField($row['keyboard']),
            escapeCsvField($row['keyboard_sn']),
            escapeCsvField($row['printer']),
            escapeCsvField($row['printer_sn']),
            escapeCsvField($row['scanner']),
            escapeCsvField($row['scanner_sn']),
            escapeCsvField($row['avr_ups']),
            escapeCsvField($row['avr_ups_sn']),
            escapeCsvField($row['processor']),
            escapeCsvField($row['memory']),
            escapeCsvField($row['storage']),
            escapeCsvField($row['os']),
            escapeCsvField($row['os_product_key'] ?? $row['ms_office_key'] ?? ''),
            escapeCsvField($row['license']),
            escapeCsvField($row['microsoft_office']),
            escapeCsvField($row['ms_office_email'] ?? ''),
            escapeCsvField($row['ip_address']),
            escapeCsvField($row['mac_address']),
            escapeCsvField($row['endpoint_secure'] ?? 'N'),
            escapeCsvField($row['firewall']        ?? 'N'),
            escapeCsvField($row['checked_by']),
            escapeCsvField($row['encoded_by']),
            escapeCsvField($row['remarks'])
        ]);
    }
    fclose($output);
    exit;
}

// CSRF check for all POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        // AJAX JSON error response for add_control_prefix
        if (($_POST['action'] ?? '') === 'add_control_prefix') {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Security validation failed. Please refresh the page and try again.']);
            exit;
        }
        // Special case for file upload which might not have action yet in same way
        if (!(isset($_FILES['csv_file']) && !isset($_POST['action']))) {
            $error_msg = "Security validation failed. Please refresh the page and try again.";
            // Skip processing other POST blocks
            $_POST['action'] = 'invalid';
        }
    }
}

// ── AJAX: Get last control number for a given prefix ─────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'last_control_number') {
    header('Content-Type: application/json');
    $raw_input = strtoupper(trim($_GET['prefix'] ?? ''));
    if (empty($raw_input)) { echo json_encode(['error' => 'No prefix']); exit; }

    // Extract the true prefix by stripping any trailing digits from the input.
    // e.g. "JBL-PHAR-PC025" → prefix "JBL-PHAR-PC", or "JBL-IHOMS-PC-" stays as-is.
    if (preg_match('/^(.*?)(\d+)$/', $raw_input, $m)) {
        $prefix = $m[1];   // everything before the trailing digit run
    } else {
        $prefix = $raw_input; // no trailing digits, use as-is
    }

    if (empty($prefix)) { echo json_encode(['error' => 'Could not determine prefix']); exit; }

    // Check if prefix is already in the known list
    $known_prefixes = getControlNumberPrefixes($pdo);
    $clean_pfx = extractControlNumberPrefix($prefix, true);
    $is_new_prefix = ($clean_pfx !== null) && !in_array($clean_pfx, $known_prefixes, true);

    // Escape prefix for LIKE (PostgreSQL)
    $like_prefix = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $prefix);

    // Fetch from BOTH active computers AND pending_computers so queued items aren't reused
    $stmt = $pdo->prepare("SELECT control_number FROM computers WHERE control_number ILIKE ? AND deleted_at IS NULL");
    $stmt->execute([$like_prefix . '%']);
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

    try {
        $pstmt = $pdo->prepare("SELECT control_number FROM pending_computers WHERE control_number ILIKE ? AND approval_status = 'Pending'");
        $pstmt->execute([$like_prefix . '%']);
        $rows = array_merge($rows, $pstmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Exception $e) {}

    if (empty($rows)) {
        echo json_encode([
            'prefix'        => $prefix,
            'last'          => null,
            'next'          => $prefix . '001',
            'detected_pfx'  => $clean_pfx,
            'is_new_prefix' => $is_new_prefix,
        ]);
        exit;
    }

    // Find the highest trailing numeric suffix across all matching control numbers.
    $max_num = 0;
    $pad_len  = 3;
    $last_cn  = null;
    foreach ($rows as $cn) {
        $cn_trim = trim((string)$cn);
        $after_prefix = substr($cn_trim, strlen($prefix));
        if (preg_match('/(\d+)$/', $after_prefix, $dm)) {
            $num = (int)$dm[1];
            if ($num > $max_num) {
                $max_num = $num;
                $pad_len = strlen($dm[1]);   // preserve zero-padding width
                $last_cn = strtoupper($cn_trim);
            }
        }
    }

    if ($max_num === 0) {
        echo json_encode([
            'prefix'        => $prefix,
            'last'          => $rows[0] ?? null,
            'next'          => $prefix . '001',
            'detected_pfx'  => $clean_pfx,
            'is_new_prefix' => $is_new_prefix,
        ]);
        exit;
    }

    $next_num = str_pad((string)($max_num + 1), $pad_len, '0', STR_PAD_LEFT);
    $next_cn = preg_replace('/\d+$/', $next_num, $last_cn);

    echo json_encode([
        'prefix'        => $prefix,
        'last'          => $last_cn,
        'next'          => $next_cn,
        'detected_pfx'  => $clean_pfx,
        'is_new_prefix' => $is_new_prefix,
    ]);
    exit;
}

// ── AJAX: Check duplicate control number & detect new prefix ─────────────────
if (isset($_GET['action']) && $_GET['action'] === 'check_control_number') {
    header('Content-Type: application/json');
    $cn         = strtoupper(trim($_GET['control_number'] ?? ''));
    $exclude_id = (int)($_GET['exclude_id'] ?? 0);

    if ($cn === '') {
        echo json_encode(['duplicate' => false, 'message' => '', 'prefix' => null, 'is_new_prefix' => false]);
        exit;
    }

    $dups = checkDuplicateComputerFields($pdo, $cn, '', '', $exclude_id);
    $detected_pfx = extractControlNumberPrefix($cn, true);
    $known_prefixes = getControlNumberPrefixes($pdo);
    $is_new_prefix = ($detected_pfx !== null) && !in_array($detected_pfx, $known_prefixes, true);

    echo json_encode([
        'duplicate'     => !empty($dups),
        'message'       => !empty($dups) ? $dups[0] : '',
        'prefix'        => $detected_pfx,
        'is_new_prefix' => $is_new_prefix,
    ]);
    exit;
}

// ── AJAX: Persist a newly detected control number prefix to settings ─────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_control_prefix') {
    header('Content-Type: application/json');
    $raw_pfx = strtoupper(trim($_POST['prefix'] ?? ''));
    $pfx = extractControlNumberPrefix($raw_pfx, true);
    if ($pfx === null) {
        echo json_encode(['success' => false, 'error' => 'Invalid prefix format. Use uppercase letters/numbers separated by hyphens (e.g. JBL-OS-OPH-PC).']);
        exit;
    }
    $added = registerControlNumberPrefixIfNew($pdo, $pfx, true);
    echo json_encode([
        'success'  => true,
        'prefix'   => $pfx,
        'added'    => ($added !== null),
        'prefixes' => getControlNumberPrefixes($pdo),
    ]);
    exit;
}

// ── Helper: read rows from an XLSX file (no external library needed) ──────────
function readXlsxRows(string $filePath): ?array {
    if (!class_exists('ZipArchive')) return null;
    $zip = new ZipArchive();
    if ($zip->open($filePath) !== true) return null;

    // Read shared strings
    $sharedStrings = [];
    $ssXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($ssXml !== false) {
        $ssDom = new SimpleXMLElement($ssXml);
        foreach ($ssDom->si as $si) {
            // Concatenate all <t> children (handles rich text)
            $text = '';
            foreach ($si->xpath('.//t') as $t) { $text .= (string)$t; }
            $sharedStrings[] = $text;
        }
    }

    // Read sheet XML
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheetXml === false) return null;

    $dom = new SimpleXMLElement($sheetXml);
    $dom->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

    $rows = [];
    foreach ($dom->xpath('//x:row') as $xmlRow) {
        $rowArr = [];
        $prevColIdx = -1;
        foreach ($xmlRow->xpath('x:c') as $cell) {
            // Parse column reference (e.g. "A", "B", "AA")
            $ref  = strtoupper((string)$cell['r']);
            preg_match('/^([A-Z]+)/', $ref, $m);
            $colStr = $m[1] ?? 'A';
            $colIdx = 0;
            foreach (str_split($colStr) as $ch) { $colIdx = $colIdx * 26 + (ord($ch) - 64); }
            $colIdx--; // 0-based

            // Fill gaps with empty strings
            for ($g = $prevColIdx + 1; $g < $colIdx; $g++) { $rowArr[] = ''; }
            $prevColIdx = $colIdx;

            $t = (string)($cell['t'] ?? '');
            $v = (string)($cell->v ?? '');
            if ($t === 's') {
                $rowArr[] = $sharedStrings[(int)$v] ?? '';
            } elseif ($t === 'inlineStr') {
                $rowArr[] = (string)($cell->is->t ?? '');
            } else {
                $rowArr[] = $v;
            }
        }
        $rows[] = $rowArr;
    }
    return $rows;
}

// CSV / XLSX Import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    // Re-verify specifically for file upload
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_msg = "Security validation failed. Please refresh the page and try again.";
    } else {
        $uploaded_name = strtolower($_FILES['csv_file']['name'] ?? '');
        $file = $_FILES['csv_file']['tmp_name'];
        $is_xlsx = str_ends_with($uploaded_name, '.xlsx') || str_ends_with($uploaded_name, '.xls');

        $imported   = 0;
        $updated    = 0;
        $skipped    = 0;
        $errors     = [];

        // ── Build rows array (CSV or XLSX) ───────────────────────────────────
        $all_rows = null;
        if ($is_xlsx) {
            $all_rows = readXlsxRows($file);
            if ($all_rows === null) {
                $error_msg = "Could not read the .xlsx file. Please ensure it is a valid Excel file.";
            }
        } else {
            // Plain CSV
            $all_rows = [];
            if (($handle = fopen($file, 'r')) !== false) {
                while (($r = fgetcsv($handle)) !== false) { $all_rows[] = $r; }
                fclose($handle);
            }
        }

        if ($all_rows !== null && empty($error_msg)) {
            // First row = header
            $header = array_map('trim', $all_rows[0] ?? []);
            $is_new_format = (isset($header[0]) && strtolower($header[0]) === 'building');

            foreach (array_slice($all_rows, 1) as $row) {
                $row = array_map(function($val) {
                    $val = trim((string)$val);
                    if (!mb_check_encoding($val, 'UTF-8')) {
                        return mb_convert_encoding($val, 'UTF-8', 'Windows-1252');
                    }
                    return $val;
                }, $row);
                if (empty(array_filter($row, fn($v) => $v !== ''))) continue;
                $col_count = count($row);

                if ($is_new_format) {
                    // New 35-col format: Building(0), Floor(1), Department(2), End User(3), ...
                    if ($col_count < 32) continue; // too few columns, skip silently

                    $imp_building = trim($row[0] ?? '');
                    $imp_floor    = trim($row[1] ?? '');
                    $imp_dept     = trim($row[2] ?? '');
                    $imp_location = trim("$imp_building $imp_floor $imp_dept");

                    $control_number = trim($row[5] ?? '');
                    // Detect if this is the NEW 35-col format (with Firewall col at 31)
                    // or old 34-col format (no Firewall col)
                    $has_firewall_col = ($col_count >= 35);
                    $fw_offset = $has_firewall_col ? 1 : 0; // offset for cols after endpoint_secure
                    $data = [
                        $imp_location,   // department (combined location)
                        $row[3]  ?? '',  // end_user
                        $row[4]  ?? '',  // mr_par
                        $row[5]  ?? '',  // control_number
                        $row[6]  ?? '',  // system_unit
                        $row[7]  ?? '',  // system_unit_sn
                        $row[8]  ?? '',  // monitor
                        $row[9]  ?? '',  // monitor_sn
                        $row[10] ?? '',  // mouse
                        $row[11] ?? '',  // mouse_sn
                        $row[12] ?? '',  // keyboard
                        $row[13] ?? '',  // keyboard_sn
                        $row[14] ?? '',  // printer
                        $row[15] ?? '',  // printer_sn
                        $row[16] ?? '',  // scanner
                        $row[17] ?? '',  // scanner_sn
                        $row[18] ?? '',  // avr_ups
                        $row[19] ?? '',  // avr_ups_sn
                        $row[20] ?? '',  // processor
                        $row[21] ?? '',  // memory
                        $row[22] ?? '',  // storage
                        $row[23] ?? '',  // os
                        $row[24] ?? '',  // os_product_key
                        $row[25] ?? '',  // license
                        $row[26] ?? '',  // microsoft_office
                        $row[27] ?? '',  // ms_office_email
                        $row[28] ?? '',  // ip_address
                        strtoupper(str_replace(':', '-', trim($row[29] ?? ''))),  // mac_address
                        $row[30] ?? 'N', // endpoint_secure
                        $has_firewall_col ? ($row[31] ?? 'N') : 'N', // firewall
                        $row[31 + $fw_offset] ?? '',  // checked_by
                        $row[32 + $fw_offset] ?? '',  // encoded_by
                        $row[33 + $fw_offset] ?? '',  // remarks
                    ];
                } else {
                    // Old 32-col format: Location(0), End User(1), MR/PAR(2), Control Number(3), ...
                    if ($col_count < 30) continue; // too few columns, skip silently

                    $control_number = trim($row[3] ?? '');
                    $data = [
                        $row[0]  ?? '',  // department (Location — already combined)
                        $row[1]  ?? '',  // end_user
                        $row[2]  ?? '',  // mr_par
                        $row[3]  ?? '',  // control_number
                        $row[4]  ?? '',  // system_unit
                        $row[5]  ?? '',  // system_unit_sn
                        $row[6]  ?? '',  // monitor
                        $row[7]  ?? '',  // monitor_sn
                        $row[8]  ?? '',  // mouse
                        $row[9]  ?? '',  // mouse_sn
                        $row[10] ?? '',  // keyboard
                        $row[11] ?? '',  // keyboard_sn
                        $row[12] ?? '',  // printer
                        $row[13] ?? '',  // printer_sn
                        $row[14] ?? '',  // scanner
                        $row[15] ?? '',  // scanner_sn
                        $row[16] ?? '',  // avr_ups
                        $row[17] ?? '',  // avr_ups_sn
                        $row[18] ?? '',  // processor
                        $row[19] ?? '',  // memory
                        $row[20] ?? '',  // storage
                        $row[21] ?? '',  // os
                        $row[22] ?? '',  // os_product_key
                        $row[23] ?? '',  // license
                        $row[24] ?? '',  // microsoft_office
                        $row[25] ?? '',  // ms_office_email
                        $row[26] ?? '',  // ip_address
                        strtoupper(str_replace(':', '-', trim($row[27] ?? ''))),  // mac_address
                        $row[28] ?? 'N', // endpoint_secure
                        'N',             // firewall (not in old format)
                        $row[29] ?? '',  // checked_by
                        $row[30] ?? '',  // encoded_by
                        $row[31] ?? '',  // remarks
                    ];
                }

                $control_number = strtoupper(trim($control_number));
                $data[3] = $control_number;
                $existing_id = false;
                if (!empty($control_number)) {
                    $check_stmt = $pdo->prepare("SELECT id FROM computers WHERE UPPER(TRIM(control_number)) = ? AND deleted_at IS NULL LIMIT 1");
                    $check_stmt->execute([$control_number]);
                    $existing_id = $check_stmt->fetchColumn();
                    registerControlNumberPrefixIfNew($pdo, $control_number);
                }

                try {
                    if ($existing_id) {
                        $update_sql = "UPDATE computers SET department=?, end_user=?, mr_par=?, control_number=?, system_unit=?, system_unit_sn=?, monitor=?, monitor_sn=?, mouse=?, mouse_sn=?, keyboard=?, keyboard_sn=?, printer=?, printer_sn=?, scanner=?, scanner_sn=?, avr_ups=?, avr_ups_sn=?, processor=?, memory=?, storage=?, os=?, os_product_key=?, license=?, microsoft_office=?, ms_office_email=?, ip_address=?, mac_address=?, endpoint_secure=?, firewall=?, checked_by=?, encoded_by=?, remarks=? WHERE id=?";
                        $update_data = $data;
                        $update_data[] = $existing_id;
                        $stmt = $pdo->prepare($update_sql);
                        $stmt->execute($update_data);
                        $updated++;
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO computers (department, end_user, mr_par, control_number, system_unit, system_unit_sn, monitor, monitor_sn, mouse, mouse_sn, keyboard, keyboard_sn, printer, printer_sn, scanner, scanner_sn, avr_ups, avr_ups_sn, processor, memory, storage, os, os_product_key, license, microsoft_office, ms_office_email, ip_address, mac_address, endpoint_secure, firewall, checked_by, encoded_by, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute($data);
                        $imported++;
                    }

                    // ── Sync firewall_status from import firewall column (index 29) ──
                    $fw_csv_val = $data[29] ?? 'N'; // firewall column
                    $fw_csv_status = (strtoupper($fw_csv_val) === 'Y' || strtolower($fw_csv_val) === 'yes') ? 'Yes' : 'No';
                    $fw_csv_ctrl = $control_number;
                    if (!empty($fw_csv_ctrl)) {
                        $fw_csv_sync = $pdo->prepare("
                            INSERT INTO firewall_status (control_number, status, last_edited_by, updated_at)
                            VALUES (?, ?, ?, NOW())
                            ON CONFLICT (control_number) DO UPDATE
                                SET status = EXCLUDED.status,
                                    last_edited_by = EXCLUDED.last_edited_by,
                                    updated_at = NOW()
                        ");
                        $fw_csv_sync->execute([$fw_csv_ctrl, $fw_csv_status, $_SESSION['username'] ?? 'csv_import']);
                    }

                    // Sync IP address to IP module if present
                    if (!empty($data[26])) {
                        syncComputerIpToIpModule($pdo, $data[26], $data[27] ?? '', $control_number, $data[0] ?? '');
                    }

                } catch (Exception $e) {
                    $skipped++;
                    if (count($errors) < 3) { // capture first 3 errors for diagnosis
                        $errors[] = "Row near ctrl#" . htmlspecialchars($control_number) . ": " . $e->getMessage();
                    }
                }
            }

            $file_type  = $is_xlsx ? 'XLSX' : 'CSV';
            $fmt_label  = $is_new_format ? 'new (Building/Floor/Dept)' : 'old (Location)';
            $msg_parts  = ["Imported $imported new computers [$file_type · $fmt_label format]"];
            if ($updated > 0) $msg_parts[] = "$updated computers updated";
            if ($skipped > 0) $msg_parts[] = "$skipped failed";
            $success_msg = implode(', ', $msg_parts) . '.';
            if (!empty($errors)) {
                $error_msg = "Sample errors: " . implode(' | ', $errors);
            }
            $audit_msg = "Imported $imported new computers via $file_type";
            if ($updated > 0) $audit_msg .= " and updated $updated existing computers";
            logAudit($pdo, 'import_csv', $audit_msg, 'computer');
        }
    }
}

// Add Computer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_computer') {
    $control_number = strtoupper(trim($_POST['control_number'] ?? ''));
    $_POST['control_number'] = $control_number;
    $encoded_by = trim($_POST['encoded_by'] ?? '');
    $checked_by = trim($_POST['checked_by'] ?? '');
    $confirmed_by_supervisor = trim($_POST['confirmed_by_supervisor'] ?? '');
    $supervisor_approved = !empty($_POST['supervisor_approved']) && $_POST['supervisor_approved'] == '1';

    if (empty($control_number)) {
        $error_msg = "Error: 'Control Number' is a required field.";
    } elseif (empty($_POST['endpoint_secure']) || empty($_POST['firewall'])) {
        $error_msg = "Error: 'Endpoint Secure' and 'Firewall' are required fields — please select Yes or No.";
    } elseif (empty($confirmed_by_supervisor) || !$supervisor_approved) {
        $error_msg = "Error: Supervisor confirmation is required. Please select a supervisor and tick the confirmation checkbox.";
    } elseif (empty($encoded_by) || empty($checked_by)) {
        $error_msg = "Error: 'Encoded By' and 'Checked By' are required fields.";
    } else {
        // Normalize MAC and check duplicates across active inventory + pending approvals
        $mac = strtoupper(str_replace(':', '-', trim($_POST['mac_address'] ?? '')));
        $_POST['mac_address'] = $mac;
        $dups = checkDuplicateComputerFields($pdo, $control_number, $_POST['ip_address'] ?? '', $mac);

        if (!empty($dups)) {
            $error_msg = "Error: Duplicate found for " . implode(' and ', $dups) . ".";
        } else {
            try {
                // Auto-detect and register any new control number prefix before inserting
                $added_prefix = registerControlNumberPrefixIfNew($pdo, $control_number);

                // Join multi-select arrays into comma-separated strings
                $printer_val = isset($_POST['printer']) && is_array($_POST['printer']) ? implode(', ', $_POST['printer']) : ($_POST['printer'] ?? '');
                $scanner_val = isset($_POST['scanner']) && is_array($_POST['scanner']) ? implode(', ', $_POST['scanner']) : ($_POST['scanner'] ?? '');
                $avr_ups_val = isset($_POST['avr_ups']) && is_array($_POST['avr_ups']) ? implode(', ', $_POST['avr_ups']) : ($_POST['avr_ups'] ?? '');
                // Merge Location Fields (Building + Floor + Department)
                $building_val = $_POST['building'] ?? '';
                $floor_val    = $_POST['floor'] ?? '';
                $dept_text    = $_POST['department'] ?? '';
                $location_val = trim("$building_val $floor_val $dept_text");
                $new_status = $_POST['status'] ?? 'Working';
                $new_transferred_to = ($new_status === 'Transferred') ? ($_POST['transferred_to'] ?? null) : null;
                // ── Insert into pending_computers for supervisor approval ──
                $stmt = $pdo->prepare("INSERT INTO pending_computers (
                    department, end_user, mr_par, status, transferred_to, control_number,
                    system_unit, system_unit_sn, monitor, monitor_sn, mouse, mouse_sn,
                    keyboard, keyboard_sn, printer, printer_sn, scanner, scanner_sn,
                    avr_ups, avr_ups_sn, processor, memory, storage, os, os_product_key,
                    license, microsoft_office, ms_office_email, ip_address, mac_address,
                    endpoint_secure, firewall, checked_by, encoded_by, remarks, remarks_date,
                    submitted_by_user_id, submitted_by_name, confirmed_by_supervisor, approval_status
                ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                $stmt->execute([
                    $location_val,
                    $_POST['end_user'],
                    $_POST['mr_par'],
                    $new_status,
                    $new_transferred_to,
                    $_POST['control_number'],
                    $_POST['system_unit'],
                    $_POST['system_unit_sn'],
                    $_POST['monitor'],
                    $_POST['monitor_sn'],
                    $_POST['mouse'],
                    $_POST['mouse_sn'],
                    $_POST['keyboard'],
                    $_POST['keyboard_sn'],
                    $printer_val,
                    $_POST['printer_sn'],
                    $scanner_val,
                    $_POST['scanner_sn'],
                    $avr_ups_val,
                    $_POST['avr_ups_sn'],
                    $_POST['processor'],
                    $_POST['memory'],
                    $_POST['storage'],
                    $_POST['os'],
                    $_POST['os_product_key'],
                    $_POST['license'],
                    $_POST['microsoft_office'],
                    $_POST['ms_office_email'] ?? '',
                    $_POST['ip_address'],
                    $mac,
                    $_POST['endpoint_secure'],
                    $_POST['firewall'],
                    $_POST['checked_by'],
                    $_POST['encoded_by'],
                    $_POST['remarks'],
                    !empty($_POST['remarks_date']) ? $_POST['remarks_date'] : null,
                    $_SESSION['user_id'] ?? null,
                    $_SESSION['full_name'] ?? ($_SESSION['username'] ?? ''),
                    $confirmed_by_supervisor,
                    'Pending',
                ]);
                $ctrl_num = $_POST['control_number'];
                $end_user = $_POST['end_user'];
                logAudit($pdo, 'submit_computer', "Submitted Computer for Approval | Control #: $ctrl_num | User: $end_user | Confirmed by Supervisor: $confirmed_by_supervisor", 'computer');
                $success_msg = "✅ Computer submitted for supervisor approval! It will appear in the main inventory once approved.";
                if ($added_prefix !== null) {
                    $success_msg .= " New prefix <strong>" . htmlspecialchars($added_prefix) . "</strong> was detected and added to the prefix list.";
                }
            } catch (Exception $e) {
                $error_msg = "Error adding computer: " . $e->getMessage();
            }
        }
    }
}

// Edit Computer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_computer') {
    $id = (int)($_POST['id'] ?? 0);
    $control_number = strtoupper(trim($_POST['control_number'] ?? ''));
    $_POST['control_number'] = $control_number;
    $ip = $_POST['ip_address'] ?? '';
    $mac = strtoupper(str_replace(':', '-', trim($_POST['mac_address'] ?? '')));
    $_POST['mac_address'] = $mac;
    $encoded_by = trim($_POST['encoded_by'] ?? '');
    $checked_by = trim($_POST['checked_by'] ?? '');

    if (empty($control_number)) {
        $error_msg = "Error: 'Control Number' is a required field.";
    } elseif (empty($encoded_by) || empty($checked_by)) {
        $error_msg = "Error: 'Encoded By' and 'Checked By' are required fields.";
    } elseif (empty($_POST['endpoint_secure']) || empty($_POST['firewall'])) {
        $error_msg = "Error: 'Endpoint Secure' and 'Firewall' are required fields — please select Yes or No.";
    } else {
        // Check Duplicates across active inventory + pending approvals (excluding current id)
        $dups = checkDuplicateComputerFields($pdo, $control_number, $ip, $mac, $id);

        if (!empty($dups)) {
            $error_msg = "Error: Duplicate found for " . implode(' and ', $dups) . ".";
        } else {
            registerControlNumberPrefixIfNew($pdo, $control_number);
            try {
                // Join multi-select arrays into comma-separated strings
                $printer_val = isset($_POST['printer']) && is_array($_POST['printer']) ? implode(', ', $_POST['printer']) : ($_POST['printer'] ?? '');
                $scanner_val = isset($_POST['scanner']) && is_array($_POST['scanner']) ? implode(', ', $_POST['scanner']) : ($_POST['scanner'] ?? '');
                $avr_ups_val = isset($_POST['avr_ups']) && is_array($_POST['avr_ups']) ? implode(', ', $_POST['avr_ups']) : ($_POST['avr_ups'] ?? '');
                // Merge Location Fields (Building + Floor + Department)
                $building_val = $_POST['building'] ?? '';
                $floor_val    = $_POST['floor'] ?? '';
                $dept_text    = $_POST['department'] ?? '';
                $location_val = trim("$building_val $floor_val $dept_text");

                // ── Snapshot: fetch old record for field-level diff ──────────
                $snap = $pdo->prepare("SELECT * FROM computers WHERE id = ?");
                $snap->execute([$_POST['id']]);
                $old_comp = $snap->fetch(PDO::FETCH_ASSOC) ?: [];

                $stmt = $pdo->prepare("UPDATE computers SET department=?, end_user=?, mr_par=?, status=?, transferred_to=?, control_number=?, system_unit=?, system_unit_sn=?, monitor=?, monitor_sn=?, mouse=?, mouse_sn=?, keyboard=?, keyboard_sn=?, printer=?, printer_sn=?, scanner=?, scanner_sn=?, avr_ups=?, avr_ups_sn=?, processor=?, memory=?, storage=?, os=?, os_product_key=?, license=?, microsoft_office=?, ms_office_email=?, ip_address=?, mac_address=?, endpoint_secure=?, firewall=?, checked_by=?, encoded_by=?, remarks=?, remarks_date=? WHERE id=?");
                $new_status = $_POST['status'] ?? 'Working';
                $new_transferred_to = ($new_status === 'Transferred') ? ($_POST['transferred_to'] ?? null) : null;
                $stmt->execute([
                    $location_val,
                    $_POST['end_user'],
                    $_POST['mr_par'],
                    $new_status,
                    $new_transferred_to,
                    $_POST['control_number'],
                    $_POST['system_unit'],
                    $_POST['system_unit_sn'],
                    $_POST['monitor'],
                    $_POST['monitor_sn'],
                    $_POST['mouse'],
                    $_POST['mouse_sn'],
                    $_POST['keyboard'],
                    $_POST['keyboard_sn'],
                    $printer_val,
                    $_POST['printer_sn'],
                    $scanner_val,
                    $_POST['scanner_sn'],
                    $avr_ups_val,
                    $_POST['avr_ups_sn'],
                    $_POST['processor'],
                    $_POST['memory'],
                    $_POST['storage'],
                    $_POST['os'],
                    $_POST['os_product_key'],
                    $_POST['license'],
                    $_POST['microsoft_office'],
                    $_POST['ms_office_email'] ?? '',
                    $_POST['ip_address'],
                    $_POST['mac_address'],
                    $_POST['endpoint_secure'] ?? 'N',
                    $_POST['firewall'] ?? 'N',
                    $_POST['checked_by'],
                    $_POST['encoded_by'],
                    $_POST['remarks'],
                    !empty($_POST['remarks_date']) ? $_POST['remarks_date'] : null,
                    $_POST['id']
                ]);

                // ── If Transferred, copy record to the target satellite table ──
                if ($new_status === 'Transferred' && !empty($new_transferred_to)) {
                    $table_map = [
                        'JASMC-ST'    => 'computers_jasmc_st',
                        'JASMC-VT'    => 'computers_jasmc_vt',
                        'DOH-JBL-CMC' => 'computers_doh_jbl_cmc',
                    ];
                    $target_table = $table_map[$new_transferred_to] ?? null;
                    if ($target_table) {
                        $snap2 = $pdo->prepare("SELECT * FROM computers WHERE id = ?");
                        $snap2->execute([$_POST['id']]);
                        $cur_comp = $snap2->fetch(PDO::FETCH_ASSOC) ?: [];
                        if ($cur_comp) {
                            try {
                                $ins_transfer = $pdo->prepare("INSERT INTO $target_table
                                    (department, end_user, mr_par, status, transferred_to, control_number, system_unit, system_unit_sn,
                                     monitor, monitor_sn, mouse, mouse_sn, keyboard, keyboard_sn, printer, printer_sn,
                                     scanner, scanner_sn, avr_ups, avr_ups_sn, processor, memory, storage, os, os_product_key,
                                     license, microsoft_office, ms_office_email, ip_address, mac_address, endpoint_secure,
                                     firewall, checked_by, encoded_by, remarks, remarks_date, source_computer_id, transferred_at)
                                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())
                                    ON CONFLICT (control_number) DO UPDATE SET
                                        department=EXCLUDED.department, end_user=EXCLUDED.end_user, mr_par=EXCLUDED.mr_par,
                                        status=EXCLUDED.status, transferred_to=EXCLUDED.transferred_to,
                                        system_unit=EXCLUDED.system_unit, system_unit_sn=EXCLUDED.system_unit_sn,
                                        monitor=EXCLUDED.monitor, monitor_sn=EXCLUDED.monitor_sn,
                                        mouse=EXCLUDED.mouse, mouse_sn=EXCLUDED.mouse_sn,
                                        keyboard=EXCLUDED.keyboard, keyboard_sn=EXCLUDED.keyboard_sn,
                                        printer=EXCLUDED.printer, printer_sn=EXCLUDED.printer_sn,
                                        scanner=EXCLUDED.scanner, scanner_sn=EXCLUDED.scanner_sn,
                                        avr_ups=EXCLUDED.avr_ups, avr_ups_sn=EXCLUDED.avr_ups_sn,
                                        processor=EXCLUDED.processor, memory=EXCLUDED.memory, storage=EXCLUDED.storage,
                                        os=EXCLUDED.os, os_product_key=EXCLUDED.os_product_key,
                                        license=EXCLUDED.license, microsoft_office=EXCLUDED.microsoft_office,
                                        ms_office_email=EXCLUDED.ms_office_email, ip_address=EXCLUDED.ip_address,
                                        mac_address=EXCLUDED.mac_address, endpoint_secure=EXCLUDED.endpoint_secure,
                                        firewall=EXCLUDED.firewall, checked_by=EXCLUDED.checked_by,
                                        encoded_by=EXCLUDED.encoded_by, remarks=EXCLUDED.remarks,
                                        remarks_date=EXCLUDED.remarks_date, source_computer_id=EXCLUDED.source_computer_id,
                                        transferred_at=NOW()
                                ");
                                $ins_transfer->execute([
                                    $cur_comp['department'], $cur_comp['end_user'], $cur_comp['mr_par'],
                                    'Working', null, $cur_comp['control_number'],
                                    $cur_comp['system_unit'], $cur_comp['system_unit_sn'],
                                    $cur_comp['monitor'], $cur_comp['monitor_sn'],
                                    $cur_comp['mouse'], $cur_comp['mouse_sn'],
                                    $cur_comp['keyboard'], $cur_comp['keyboard_sn'],
                                    $cur_comp['printer'], $cur_comp['printer_sn'],
                                    $cur_comp['scanner'], $cur_comp['scanner_sn'],
                                    $cur_comp['avr_ups'], $cur_comp['avr_ups_sn'],
                                    $cur_comp['processor'], $cur_comp['memory'], $cur_comp['storage'],
                                    $cur_comp['os'], $cur_comp['os_product_key'],
                                    $cur_comp['license'], $cur_comp['microsoft_office'],
                                    $cur_comp['ms_office_email'], $cur_comp['ip_address'],
                                    $cur_comp['mac_address'], $cur_comp['endpoint_secure'],
                                    $cur_comp['firewall'], $cur_comp['checked_by'],
                                    $cur_comp['encoded_by'], $cur_comp['remarks'],
                                    $cur_comp['remarks_date'] ?? null, $_POST['id']
                                ]);
                                logAudit($pdo, 'transfer_computer', "Transferred Computer Control #: {$cur_comp['control_number']} to $new_transferred_to", 'computer', $_POST['id']);
                            } catch (Exception $tr_e) {
                                error_log("Transfer to $new_transferred_to failed: " . $tr_e->getMessage());
                            }
                        }
                    }
                }

                // ── Build field-level diff for audit trail ───────────────────
                $field_labels = [
                    'department'     => 'Location',
                    'end_user'       => 'End User',
                    'mr_par'         => 'MR/PAR',
                    'status'         => 'Status',
                    'transferred_to' => 'Transferred To',
                    'control_number' => 'Control #',
                    'system_unit'    => 'System Unit',
                    'system_unit_sn' => 'System Unit S/N',
                    'monitor'        => 'Monitor',
                    'monitor_sn'     => 'Monitor S/N',
                    'mouse'          => 'Mouse',
                    'mouse_sn'       => 'Mouse S/N',
                    'keyboard'       => 'Keyboard',
                    'keyboard_sn'    => 'Keyboard S/N',
                    'printer'        => 'Printer',
                    'printer_sn'     => 'Printer S/N',
                    'scanner'        => 'Scanner',
                    'scanner_sn'     => 'Scanner S/N',
                    'avr_ups'        => 'AVR/UPS',
                    'avr_ups_sn'     => 'AVR/UPS S/N',
                    'processor'      => 'Processor',
                    'memory'         => 'RAM',
                    'storage'        => 'Storage',
                    'os'             => 'OS',
                    'os_product_key' => 'OS Product Key',
                    'license'        => 'License',
                    'microsoft_office'=> 'MS Office',
                    'ms_office_email' => 'MS Office Email',
                    'ip_address'     => 'IP Address',
                    'mac_address'    => 'MAC Address',
                    'endpoint_secure'=> 'Endpoint Secure',
                    'firewall'       => 'Firewall',
                    'checked_by'     => 'Checked By',
                    'encoded_by'     => 'Encoded By',
                    'remarks'        => 'Remarks',
                    'remarks_date'   => 'Remarks Date',
                ];
                $new_comp = [
                    'department'      => $location_val,
                    'end_user'        => $_POST['end_user'],
                    'mr_par'          => $_POST['mr_par'],
                    'control_number'  => $_POST['control_number'],
                    'system_unit'     => $_POST['system_unit'],
                    'system_unit_sn'  => $_POST['system_unit_sn'],
                    'monitor'         => $_POST['monitor'],
                    'monitor_sn'      => $_POST['monitor_sn'],
                    'mouse'           => $_POST['mouse'],
                    'mouse_sn'        => $_POST['mouse_sn'],
                    'keyboard'        => $_POST['keyboard'],
                    'keyboard_sn'     => $_POST['keyboard_sn'],
                    'printer'         => $printer_val,
                    'printer_sn'      => $_POST['printer_sn'],
                    'scanner'         => $scanner_val,
                    'scanner_sn'      => $_POST['scanner_sn'],
                    'avr_ups'         => $avr_ups_val,
                    'avr_ups_sn'      => $_POST['avr_ups_sn'],
                    'processor'       => $_POST['processor'],
                    'memory'          => $_POST['memory'],
                    'storage'         => $_POST['storage'],
                    'os'              => $_POST['os'],
                    'os_product_key'  => $_POST['os_product_key'],
                    'license'         => $_POST['license'],
                    'microsoft_office'=> $_POST['microsoft_office'],
                    'ms_office_email' => $_POST['ms_office_email'] ?? '',
                    'ip_address'      => $_POST['ip_address'],
                    'mac_address'     => $_POST['mac_address'],
                    'endpoint_secure' => $_POST['endpoint_secure'] ?? 'N',
                    'firewall'        => $_POST['firewall'] ?? 'N',
                    'checked_by'      => $_POST['checked_by'],
                    'encoded_by'      => $_POST['encoded_by'],
                    'remarks'         => $_POST['remarks'],
                    'remarks_date'    => !empty($_POST['remarks_date']) ? $_POST['remarks_date'] : '',
                ];
                $comp_changes = [];
                foreach ($field_labels as $field => $label) {
                    $o = trim((string)($old_comp[$field] ?? ''));
                    $n = trim((string)($new_comp[$field] ?? ''));
                    if ($o !== $n) {
                        $comp_changes[] = "{$label}: \"{$o}\" → \"{$n}\"";
                    }
                }
                $upd_comp_detail = empty($comp_changes)
                    ? "Updated Computer (no field changes) | ID: {$_POST['id']} | Control #: {$_POST['control_number']}"
                    : "Updated Computer | Control #: {$_POST['control_number']} | User: {$_POST['end_user']} | " . implode(' | ', $comp_changes);
                logAudit($pdo, 'update_computer', $upd_comp_detail, 'computer', $_POST['id']);
                /* logChangelog($pdo, 'enhancement', 'Computer Inventory', "Updated Computer: {$_POST['control_number']} ({$_POST['end_user']})", "Dept: {$_POST['department']} | IP: {$_POST['ip_address']} | OS: {$_POST['os']}"); removed */
                $success_msg = "Computer updated successfully.";

                // ── Sync firewall_status when firewall field changes on edit ──
                $fw_new = $_POST['firewall'] ?? 'N';
                $fw_old = $old_comp['firewall'] ?? 'N';
                $ctrl_edit = $_POST['control_number'];
                if ($fw_new !== $fw_old || $fw_new === 'Y') {
                    try {
                        $fw_sync_upd = $pdo->prepare("
                            INSERT INTO firewall_status (control_number, status, last_edited_by, updated_at)
                            VALUES (?, ?, ?, NOW())
                            ON CONFLICT (control_number) DO UPDATE
                                SET status = EXCLUDED.status,
                                    last_edited_by = EXCLUDED.last_edited_by,
                                    updated_at = NOW()
                        ");
                        $fw_status_upd = ($fw_new === 'Y') ? 'Yes' : 'No';
                        $fw_sync_upd->execute([$ctrl_edit, $fw_status_upd, $_SESSION['username'] ?? '']);
                        if ($fw_new !== $fw_old) {
                            logAudit($pdo, 'sync_firewall_status', "Firewall status synced to '$fw_status_upd' for Control #: $ctrl_edit (firewall changed from '$fw_old' to '$fw_new')", 'firewall');
                        }
                    } catch (Exception $fw_e2) {
                        error_log("Firewall status sync (edit) failed: " . $fw_e2->getMessage());
                    }
                }

                // Sync MS Office version + email to Office Licenses (UPSERT)
                $ms_office_email   = $_POST['ms_office_email'] ?? '';
                $ms_office_version = $_POST['microsoft_office'] ?? '';
                if (!empty($_POST['control_number'])) {
                    try {
                        // Update any existing office_licenses record for this computer
                        $sync_stmt = $pdo->prepare("UPDATE office_licenses SET email = ?, ms_office_version = ?, department = ? WHERE control_number = ?");
                        $sync_stmt->execute([$ms_office_email, $ms_office_version, $location_val, $_POST['control_number']]);
                        $synced = $sync_stmt->rowCount();
                        if ($synced > 0) {
                            logAudit($pdo, 'sync_office', "Synced MS Office version + email to $synced license(s) for " . $_POST['control_number'], 'sync');
                        } elseif (!empty($ms_office_version)) {
                            // No record found — auto-create one so the Office module stays in sync
                            $ins_sync = $pdo->prepare("INSERT INTO office_licenses (control_number, department, ms_office_version, email, remarks) VALUES (?, ?, ?, ?, ?)");
                            $ins_sync->execute([
                                $_POST['control_number'],
                                $location_val,
                                $ms_office_version,
                                $ms_office_email,
                                'Auto-created from Computer Inventory (edit)'
                            ]);
                            logAudit($pdo, 'sync_office', "Auto-created office license for " . $_POST['control_number'], 'sync');
                        }
                    } catch (Exception $sync_e) {
                        error_log("Office sync to licenses failed: " . $sync_e->getMessage());
                    }
                }

                // Sync computer to Asset Inventory
                $comp_id = (int)($id ?: ($_POST['id'] ?? 0));
                syncComputerToAsset($pdo, $comp_id);

                // Automatically update IP Address module (ips table) and set status active
                syncComputerIpToIpModule($pdo, $_POST['ip_address'] ?? '', $_POST['mac_address'] ?? '', $_POST['control_number'] ?? '', $location_val, $dept_text, $old_comp['ip_address'] ?? null);
            } catch (Exception $e) {
                $error_msg = "Error updating computer: " . $e->getMessage();
            }
        }
    }
}

// Delete Computer (soft-delete — moves to Trash, restorable)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_computer') {
    try {
        $id = (int)$_POST['id'];
        $snap = $pdo->prepare("SELECT * FROM computers WHERE id = ? AND deleted_at IS NULL");
        $snap->execute([$id]);
        $del_c = $snap->fetch(PDO::FETCH_ASSOC);
        if (!$del_c) {
            $error_msg = "Computer not found or already deleted.";
        } else {
            $deleted_by_name = $_SESSION['full_name'] ?? ($_SESSION['username'] ?? 'unknown');
            // Soft-delete: set deleted_at / deleted_by instead of removing the row
            $pdo->prepare("UPDATE computers SET deleted_at = NOW(), deleted_by = ? WHERE id = ?")
                ->execute([$deleted_by_name, $id]);
            // Release IP in IP module
            if (!empty($del_c['ip_address'])) {
                releaseComputerIpInIpModule($pdo, $del_c['ip_address'], $del_c['control_number'] ?? '');
            }
            // Write to trash_log
            try {
                $pdo->prepare("INSERT INTO trash_log (table_name, record_id, action, done_by, snapshot) VALUES ('computers',?,?,?,?::jsonb)")
                    ->execute([$id, 'trashed', $deleted_by_name, json_encode($del_c)]);
            } catch (Exception $tl_e) { /* non-fatal */ }
            $del_comp_detail = "Trashed Computer | ID: $id | Control #: {$del_c['control_number']} | User: {$del_c['end_user']} | Dept: {$del_c['department']} | System Unit: {$del_c['system_unit']} | IP: {$del_c['ip_address']} | MAC: {$del_c['mac_address']} | OS: {$del_c['os']}";
            if ($del_c['remarks']) $del_comp_detail .= " | Remarks: {$del_c['remarks']}";
            logAudit($pdo, 'delete_computer', $del_comp_detail, 'computer', $id);
            $success_msg = "Computer moved to Trash. <a href='" . BASE_URL . "/modules/trash/' class='underline font-bold'>View Trash →</a>";
        }
    } catch (Exception $e) {
        $error_msg = "Error deleting computer: " . $e->getMessage();
    }
}

// Check if AJAX request
$is_ajax = isset($_GET['ajax']);

// Fetch Computers with Search, Filter, Sort, and Pagination
$search_term = trim($_GET['search'] ?? '');
// Convert colons to hyphens when searching (for MAC addresses e.g. 00:1A:2B:3C:4D:5E -> 00-1A-2B-3C-4D-5E)
if (strpos($search_term, ':') !== false) {
    $search_term = str_replace(':', '-', $search_term);
}
$status_filter = $_GET['status'] ?? 'All';
$department_filter = $_GET['department'] ?? 'All';
$printer_filter = $_GET['printer'] ?? 'All';
$printer_sn_filter = $_GET['printer_sn'] ?? 'All';
$memory_filter = $_GET['memory'] ?? 'All';
$os_filter = $_GET['os'] ?? 'All';
$ms_office_filter = $_GET['ms_office'] ?? 'All';
$checked_by_filter = $_GET['checked_by'] ?? 'All';
$sort_by = $_GET['sort'] ?? 'id_desc';

$where_clauses = ["deleted_at IS NULL"];
$params = [];

if ($search_term) {
    // Search across ALL text fields
    $where_clauses[] = "(
        control_number ILIKE ? OR 
        end_user ILIKE ? OR 
        department ILIKE ? OR 
        ip_address ILIKE ? OR 
        mac_address ILIKE ? OR
        system_unit ILIKE ? OR 
        system_unit_sn ILIKE ? OR
        monitor ILIKE ? OR 
        monitor_sn ILIKE ? OR
        mouse ILIKE ? OR 
        mouse_sn ILIKE ? OR
        keyboard ILIKE ? OR 
        keyboard_sn ILIKE ? OR
        printer ILIKE ? OR 
        printer_sn ILIKE ? OR
        scanner ILIKE ? OR 
        scanner_sn ILIKE ? OR
        avr_ups ILIKE ? OR 
        avr_ups_sn ILIKE ? OR
        processor ILIKE ? OR 
        memory ILIKE ? OR 
        storage ILIKE ? OR 
        os ILIKE ? OR 
        os_product_key ILIKE ? OR 
        microsoft_office ILIKE ? OR
        ms_office_email ILIKE ? OR
        mr_par ILIKE ? OR
        checked_by ILIKE ? OR
        encoded_by ILIKE ? OR
        remarks ILIKE ?
    )";
    $search_param = "%$search_term%";
    for ($i = 0; $i < 30; $i++)
        $params[] = $search_param;
}

if ($department_filter !== 'All' && !empty($department_filter)) {
    $where_clauses[] = "department = ?";
    $params[] = $department_filter;
}

if ($printer_filter !== 'All' && !empty($printer_filter)) {
    $where_clauses[] = "printer ILIKE ?";
    $params[] = '%' . $printer_filter . '%';
}

if ($printer_sn_filter !== 'All' && !empty($printer_sn_filter)) {
    $where_clauses[] = "printer_sn ILIKE ?";
    $params[] = '%' . $printer_sn_filter . '%';
}

if ($memory_filter !== 'All' && !empty($memory_filter)) {
    $where_clauses[] = "memory = ?";
    $params[] = $memory_filter;
}

if ($os_filter !== 'All' && !empty($os_filter)) {
    $where_clauses[] = "os = ?";
    $params[] = $os_filter;
}

if ($ms_office_filter !== 'All' && !empty($ms_office_filter)) {
    $where_clauses[] = "TRIM(microsoft_office) ILIKE TRIM(?)";
    $params[] = $ms_office_filter;
}

if ($checked_by_filter !== 'All' && !empty($checked_by_filter)) {
    $where_clauses[] = "checked_by = ?";
    $params[] = $checked_by_filter;
}

if ($status_filter !== 'All' && !empty($status_filter)) {
    $where_clauses[] = "status = ?";
    $params[] = $status_filter;
}

$where_sql = implode(' AND ', $where_clauses);

// Sorting
$order_by = "id DESC"; // Default
switch ($sort_by) {
    case 'id_asc':
        $order_by = "id ASC";
        break;
    case 'user_asc':
        $order_by = "end_user ASC";
        break;
    case 'user_desc':
        $order_by = "end_user DESC";
        break;
    case 'dept_asc':
        $order_by = "department ASC";
        break;
    case 'dept_desc':
        $order_by = "department DESC";
        break;
    case 'ctrl_asc':
        $order_by = "control_number ASC";
        break;
    case 'ctrl_desc':
        $order_by = "control_number DESC";
        break;
    case 'id_desc':
    default:
        $order_by = "id DESC";
        break;
}

// Pagination
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
if ($page < 1)
    $page = 1;
$limit_param = $_GET['limit'] ?? '15';
$limit = ($limit_param === 'all') ? 999999 : (int) $limit_param;
$offset = ($page - 1) * $limit;

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM computers WHERE $where_sql");
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();
$total_pages = ceil($total_items / $limit);
$page_params = "&search=" . urlencode($search_term) . "&status=" . urlencode($status_filter) . "&department=" . urlencode($department_filter) . "&printer=" . urlencode($printer_filter) . "&printer_sn=" . urlencode($printer_sn_filter) . "&memory=" . urlencode($memory_filter) . "&os=" . urlencode($os_filter) . "&ms_office=" . urlencode($ms_office_filter) . "&checked_by=" . urlencode($checked_by_filter) . "&sort=" . urlencode($sort_by) . "&limit=" . urlencode($limit_param);

$sql = "SELECT c.*, last_edit.username AS last_edited_by, last_edit.created_at AS last_edited_at
    FROM computers c
    LEFT JOIN LATERAL (
        SELECT u.username, al.created_at
        FROM audit_logs al
        LEFT JOIN users u ON al.user_id = u.id
        WHERE al.resource_type = 'computer' AND al.resource_id::text = c.id::text
        ORDER BY al.created_at DESC
        LIMIT 1
    ) last_edit ON true
    WHERE $where_sql ORDER BY $order_by LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$computers = $stmt->fetchAll();

// Stats
$total_computers = (int)($pdo->query("SELECT COUNT(*) FROM computers")->fetchColumn() ?: 0);
$active_comp_count = (int)($pdo->query("SELECT COUNT(*) FROM computers WHERE status = 'Active' OR status IS NULL OR status = ''")->fetchColumn() ?: 0);
$maint_comp_count = (int)($pdo->query("SELECT COUNT(*) FROM computers WHERE status = 'Maintenance'")->fetchColumn() ?: 0);
$with_ip_comp_count = (int)($pdo->query("SELECT COUNT(*) FROM computers WHERE ip_address IS NOT NULL AND ip_address != ''")->fetchColumn() ?: 0);

// Get unique departments
$departments = $pdo->query("SELECT DISTINCT department FROM computers WHERE department IS NOT NULL AND department != '' ORDER BY department")->fetchAll(PDO::FETCH_COLUMN);

// Get unique printers - unnest comma-separated values so individual models appear
$printers = $pdo->query("
    SELECT DISTINCT TRIM(val) AS printer
    FROM computers, unnest(string_to_array(printer, ',')) AS val
    WHERE printer IS NOT NULL AND printer != ''
    ORDER BY printer
")->fetchAll(PDO::FETCH_COLUMN);

// Get unique printer serial numbers
$printer_sns = $pdo->query("SELECT DISTINCT printer_sn FROM computers WHERE printer_sn IS NOT NULL AND TRIM(printer_sn) != '' ORDER BY printer_sn")->fetchAll(PDO::FETCH_COLUMN);

// Get unique memory values
$memories = $pdo->query("SELECT DISTINCT memory FROM computers WHERE memory IS NOT NULL AND memory != '' ORDER BY memory")->fetchAll(PDO::FETCH_COLUMN);
// Get unique OS values
$os_values = $pdo->query("SELECT DISTINCT os FROM computers WHERE os IS NOT NULL AND os != '' ORDER BY os")->fetchAll(PDO::FETCH_COLUMN);

// Get unique MS Office values
$ms_office_values = $pdo->query("SELECT DISTINCT microsoft_office FROM computers WHERE microsoft_office IS NOT NULL AND TRIM(microsoft_office) != '' ORDER BY microsoft_office")->fetchAll(PDO::FETCH_COLUMN);

// Get unique Checked By values (for filter dropdown - kept for backward compat)
$checked_by_values = $pdo->query("SELECT DISTINCT checked_by FROM computers WHERE checked_by IS NOT NULL AND checked_by != '' ORDER BY checked_by")->fetchAll(PDO::FETCH_COLUMN);

// Get users for Checked By / Encoded By dropdowns (exclude test/system accounts)
$staff_users = $pdo->query("
    SELECT full_name FROM users
    WHERE username NOT IN ('Editor_Test', 'Viewer_Test', 'admin')
      AND full_name IS NOT NULL AND TRIM(full_name) != ''
    ORDER BY full_name
")->fetchAll(PDO::FETCH_COLUMN);

// Get admin-role users only for the Supervisor Confirmation dropdown
$supervisor_users = $pdo->query("
    SELECT full_name FROM users
    WHERE role = 'admin'
      AND full_name IS NOT NULL AND TRIM(full_name) != ''
    ORDER BY full_name
")->fetchAll(PDO::FETCH_COLUMN);

// Predefined lists for multi-select dropdowns
$printer_options = [
    'MAGICCARD D ID', 'CANON PIXMA G1010', 'CANON PIXMA G2010', 'CANON PIXMA G3010', 'CANON LBP 2900', 'CANON LBP 6030',
    'EPSON LX-310', 'EPSON LQ-310', 'EPSON L120', 'EPSON L121', 'EPSON L220', 'EPSON L360', 'EPSON L565',
    'EPSON L3110', 'EPSON L3210', 'EPSON L4150', 'EPSON L5190', 'EPSON L5290',
    'EPSON L8050', 'EPSON L805', 'EPSON L15150', 'EPSON L18150',
    'HP LASERJET M428FDN', 'HP SMART TANK 500',
    'BROTHER DCP-T420W', 'BROTHER DCP-T700W', 'BROTHER MFC-T810W', 'ZEBRA GC420T',
];
$scanner_options = [
    'HP SCANJET PRO 4500 FNW1', 'HP SCANJET PRO 4600 FNW1', 'HP SCANJET PRO N4000 SNW1',
    'HP SCANJET PRO N4000 S4', 'HP SCANJET PRO 7000 S3', 'HP SCANJET PRO 3000 S4',
    'HP SCANJET PRO 3000 S3', 'HP SCANJET PRO 2000 S2', 'HP LASERJET PRO N4500',
    'HP SMART TANK 500', 'CANON LIDE 110', 'CANON PIXMA G1010', 'CANON PIXMA G2010', 'CANON PIXMA G3010', 'EPSON ES-60W',
    'EPSON L565', 'EPSON L3110', 'EPSON L3210', 'EPSON L4150', 'EPSON L5190',
    'EPSON L5290', 'EPSON L8050', 'EPSON L15150', 'EPSON L18150',
    'BROTHER DCP-T420W', 'BROTHER DCP-T700W', 'BROTHER MFC-T810W',
];
$avr_ups_options = [
    'APC', 'AWD', 'DELKIN AVR', 'EATON', 'ECO POWER', 'GENERIC AVR',
    'ICUTE AVR', 'INTEX', 'KEBOS', 'KSTAR', 'LOGIC SUPREME', 'MICROPULSE',
    'PANTHER AVR', 'PAWERGUARD PLUS', 'PROTEC AVR', 'SECURE AVR', 'SOLOMEC', 'STAVOL AVR',
];

// If AJAX request, only render table content
if ($is_ajax) {
    ob_start();
}

if (!$is_ajax) {
    $page_title = "Computer Inventory";
    require_once '../../includes/header.php';
    require_once '../../includes/sidebar.php';
}
?>

<?php if (!$is_ajax): ?>
    <div class="p-4 md:p-8 flex-1 overflow-y-auto custom-scrollbar relative z-10 bg-slate-50 dark:bg-background-dark">
        <header
            class="-mt-4 -mx-4 md:-mt-8 md:-mx-8 px-4 md:px-8 pt-4 md:pt-8 pb-4 mb-6 flex flex-col gap-3 sticky top-0 bg-slate-50 dark:bg-background-dark z-20 border-b border-slate-200 dark:border-[#232b3d]">
            <?php 
            $active_comp_tab = 'main';
            require __DIR__ . '/../../includes/satellite_computer_tabs.php';
            ?>
            <div class="flex flex-col md:flex-row items-start md:items-end justify-between gap-4 w-full">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="px-2 py-0.5 rounded text-[11px] font-bold tracking-wider uppercase bg-amber-500/10 text-amber-500 border border-amber-500/20">Computer Inventory</span>
                    </div>
                    <h2 class="text-2xl font-bold text-slate-900 dark:text-white">Computer Inventory</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Manage hospital computer systems, hardware specifications, and peripherals.</p>
                </div>
                <div class="no-print flex items-center gap-2 flex-wrap">
                    <button onclick="toggleModal('addComputerModal')"
                        class="flex items-center gap-1.5 px-3.5 h-9 rounded-lg bg-primary hover:bg-primary-hover text-white text-xs font-bold transition-all shadow-sm">
                        <span class="material-symbols-outlined text-[16px]">add</span> Add Computer
                    </button>
                    <button onclick="toggleModal('importModal')"
                        class="flex items-center gap-1.5 px-3 h-9 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold transition-all shadow-sm">
                        <span class="material-symbols-outlined text-[16px]">upload_file</span> Import CSV
                    </button>
                    <a href="?export=excel" id="exportExcelBtn"
                        class="flex items-center gap-1.5 px-3 h-9 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all shadow-sm">
                        <span class="material-symbols-outlined text-[16px]">table_view</span> Export Excel
                    </a>
                    <button onclick="exportSelected()"
                        class="flex items-center gap-1.5 px-3 h-9 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-all shadow-sm">
                        <span class="material-symbols-outlined text-[16px]">download</span> Export CSV
                    </button>
                    <button onclick="printData()"
                        class="flex items-center gap-1.5 px-3 h-9 rounded-lg bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-[#232b3d] text-xs font-bold transition-all shadow-sm">
                        <span class="material-symbols-outlined text-[16px]">print</span> Print
                    </button>
                </div>
            </div>
        </header>

        <!-- Notification Alerts -->
        <?php if ($success_msg): ?>
            <div class="mb-4 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-500 text-xs font-semibold flex items-center justify-between no-print">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-sm">check_circle</span>
                    <?= htmlspecialchars($success_msg) ?>
                </div>
                <button onclick="this.parentElement.remove()" class="text-emerald-500/60 hover:text-emerald-500"><span class="material-symbols-outlined text-sm">close</span></button>
            </div>
        <?php endif; ?>
        <?php if ($error_msg): ?>
            <div class="mb-4 p-3 rounded-xl bg-red-500/10 border border-red-500/20 text-red-500 text-xs font-semibold flex items-center justify-between no-print">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-sm">error</span>
                    <?= htmlspecialchars($error_msg) ?>
                </div>
                <button onclick="this.parentElement.remove()" class="text-red-500/60 hover:text-red-500"><span class="material-symbols-outlined text-sm">close</span></button>
            </div>
        <?php endif; ?>

        <!-- Stats Cards Grid -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 mb-6 no-print">
            <div class="bg-white dark:bg-[#161d2b] p-4 rounded-xl border border-slate-200 dark:border-[#232b3d] shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Computers</span>
                    <span class="material-symbols-outlined text-primary text-base">computer</span>
                </div>
                <p class="text-2xl font-bold mt-1 text-slate-900 dark:text-white"><?= number_format($total_computers) ?></p>
                <span class="text-[10px] text-slate-400">Hospital inventory fleet</span>
            </div>
            <div class="bg-white dark:bg-[#161d2b] p-4 rounded-xl border border-slate-200 dark:border-[#232b3d] shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Active Units</span>
                    <span class="material-symbols-outlined text-emerald-500 text-base">check_circle</span>
                </div>
                <p class="text-2xl font-bold mt-1 text-emerald-500"><?= number_format($active_comp_count) ?></p>
                <span class="text-[10px] text-slate-400">Operational in production</span>
            </div>
            <div class="bg-white dark:bg-[#161d2b] p-4 rounded-xl border border-slate-200 dark:border-[#232b3d] shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Maintenance</span>
                    <span class="material-symbols-outlined text-amber-500 text-base">build</span>
                </div>
                <p class="text-2xl font-bold mt-1 text-amber-500"><?= number_format($maint_comp_count) ?></p>
                <span class="text-[10px] text-slate-400">Under repair / check</span>
            </div>
            <div class="bg-white dark:bg-[#161d2b] p-4 rounded-xl border border-slate-200 dark:border-[#232b3d] shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Locations</span>
                    <span class="material-symbols-outlined text-purple-500 text-base">location_on</span>
                </div>
                <p class="text-2xl font-bold mt-1 text-purple-400"><?= number_format(count($departments)) ?></p>
                <span class="text-[10px] text-slate-400">Covered departments</span>
            </div>
            <div class="bg-white dark:bg-[#161d2b] p-4 rounded-xl border border-slate-200 dark:border-[#232b3d] shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">IP Configured</span>
                    <span class="material-symbols-outlined text-blue-500 text-base">lan</span>
                </div>
                <p class="text-2xl font-bold mt-1 text-blue-400"><?= number_format($with_ip_comp_count) ?></p>
                <span class="text-[10px] text-slate-400">Network mapped</span>
            </div>
        </div>

        <!-- Control Bar -->
        <div class="no-print mb-6" id="search-controls">
            <form method="GET" class="flex flex-col gap-2">
                <!-- Row 1: Sort + Pagination -->
                <div class="flex items-center gap-2 flex-wrap justify-end">
                    <select name="sort" onchange="this.form.submit()"
                        class="bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] text-slate-400 text-xs rounded-xl px-4 py-2 focus:ring-2 focus:ring-primary">
                        <option value="id_desc" <?= $sort_by === 'id_desc' ? 'selected' : '' ?>>Newest First</option>
                        <option value="id_asc" <?= $sort_by === 'id_asc' ? 'selected' : '' ?>>Oldest First</option>
                        <option value="user_asc" <?= $sort_by === 'user_asc' ? 'selected' : '' ?>>User (A-Z)</option>
                        <option value="user_desc" <?= $sort_by === 'user_desc' ? 'selected' : '' ?>>User (Z-A)</option>
                        <option value="dept_asc" <?= $sort_by === 'dept_asc' ? 'selected' : '' ?>>Location (A-Z)</option>
                        <option value="dept_desc" <?= $sort_by === 'dept_desc' ? 'selected' : '' ?>>Location (Z-A)</option>
                        <option value="ctrl_asc" <?= $sort_by === 'ctrl_asc' ? 'selected' : '' ?>>Control No. (A-Z)</option>
                        <option value="ctrl_desc" <?= $sort_by === 'ctrl_desc' ? 'selected' : '' ?>>Control No. (Z-A)</option>
                    </select>
                    <?php if ($total_pages > 1): ?>
                        <span class="text-xs text-slate-500">Page
                            <?= $page ?> of
                            <?= $total_pages ?>
                        </span>
                        <div
                            class="flex h-9 bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] rounded-xl overflow-hidden">
                            <a href="?page=<?= max(1, $page - 1) ?><?= $page_params ?>"
                                class="px-3 flex items-center justify-center hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors border-r border-slate-200 dark:border-[#232b3d] <?= $page <= 1 ? 'pointer-events-none opacity-50' : '' ?>">
                                <span class="material-symbols-outlined text-[18px]">chevron_left</span>
                            </a>
                            <a href="?page=<?= min($total_pages, $page + 1) ?><?= $page_params ?>"
                                class="px-3 flex items-center justify-center hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors <?= $page >= $total_pages ? 'pointer-events-none opacity-50' : '' ?>">
                                <span class="material-symbols-outlined text-[18px]">chevron_right</span>
                            </a>
                        </div>
                    <?php endif; ?>
                    <select name="limit" onchange="this.form.submit()"
                        class="bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] text-slate-400 text-xs rounded-xl px-4 py-2 focus:ring-2 focus:ring-primary">
                        <option value="15" <?= $limit_param == '15' ? 'selected' : '' ?>>Show: 15</option>
                        <option value="50" <?= $limit_param == '50' ? 'selected' : '' ?>>Show: 50</option>
                        <option value="100" <?= $limit_param == '100' ? 'selected' : '' ?>>Show: 100</option>
                        <option value="200" <?= $limit_param == '200' ? 'selected' : '' ?>>Show: 200</option>
                        <option value="500" <?= $limit_param == '500' ? 'selected' : '' ?>>Show: 500</option>
                        <option value="all" <?= $limit_param == 'all' ? 'selected' : '' ?>>Show: All</option>
                    </select>
                </div>
                <!-- Row 2: Category + Value filter -->
                <div class="flex items-center gap-2 flex-wrap">
                    <!-- Search -->
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-[18px] text-slate-500">search</span>
                        <input type="text" name="search" id="searchInput" value="<?= htmlspecialchars($search_term) ?>"
                            placeholder="Search user, IP, control #..."
                            class="bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-200 text-xs rounded-xl pl-9 pr-4 py-2 focus:ring-2 focus:ring-primary focus:border-transparent w-56">
                    </div>

                    <!-- Hidden inputs carry all active filter values on submit -->
                    <input type="hidden" name="status"     id="hid_status"     value="<?= htmlspecialchars($status_filter) ?>">
                    <input type="hidden" name="department" id="hid_department" value="<?= htmlspecialchars($department_filter) ?>">
                    <input type="hidden" name="printer"    id="hid_printer"    value="<?= htmlspecialchars($printer_filter) ?>">
                    <input type="hidden" name="printer_sn" id="hid_printer_sn" value="<?= htmlspecialchars($printer_sn_filter) ?>">
                    <input type="hidden" name="memory"     id="hid_memory"     value="<?= htmlspecialchars($memory_filter) ?>">
                    <input type="hidden" name="os"         id="hid_os"         value="<?= htmlspecialchars($os_filter) ?>">
                    <input type="hidden" name="ms_office"  id="hid_ms_office"  value="<?= htmlspecialchars($ms_office_filter) ?>">
                    <input type="hidden" name="checked_by" id="hid_checked_by" value="<?= htmlspecialchars($checked_by_filter) ?>">

                    <?php
                    // Detect which filter category is currently active
                    $active_cat_key = '';
                    $active_cat_val = '';
                    if ($status_filter      !== 'All' && $status_filter      !== '') { $active_cat_key = 'status';     $active_cat_val = $status_filter; }
                    elseif ($department_filter  !== 'All' && $department_filter  !== '') { $active_cat_key = 'department'; $active_cat_val = $department_filter; }
                    elseif ($printer_filter !== 'All' && $printer_filter     !== '') { $active_cat_key = 'printer';    $active_cat_val = $printer_filter; }
                    elseif ($printer_sn_filter !== 'All' && $printer_sn_filter !== '') { $active_cat_key = 'printer_sn'; $active_cat_val = $printer_sn_filter; }
                    elseif ($memory_filter  !== 'All' && $memory_filter      !== '') { $active_cat_key = 'memory';     $active_cat_val = $memory_filter; }
                    elseif ($os_filter      !== 'All' && $os_filter          !== '') { $active_cat_key = 'os';         $active_cat_val = $os_filter; }
                    elseif ($ms_office_filter!=='All' && $ms_office_filter   !== '') { $active_cat_key = 'ms_office';  $active_cat_val = $ms_office_filter; }
                    elseif ($checked_by_filter!=='All'&& $checked_by_filter  !== '') { $active_cat_key = 'checked_by'; $active_cat_val = $checked_by_filter; }

                    // Build options data for JS
                    $filter_options = [
                        'status'     => ['Working', 'Maintenance', 'Transferred', 'Condemned'],
                        'department' => $departments,
                        'printer'    => $printers,
                        'printer_sn' => $printer_sns,
                        'memory'     => $memories,
                        'os'         => $os_values,
                        'ms_office'  => $ms_office_values,
                        'checked_by' => $checked_by_values,
                    ];
                    ?>

                    <!-- Step 1: Category dropdown -->
                    <select id="filter_cat_select"
                        onchange="onCatChange(this.value)"
                        class="bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] text-slate-600 dark:text-slate-300 text-xs rounded-xl px-4 py-2 focus:ring-2 focus:ring-primary">
                        <option value="">Filter by...</option>
                        <option value="status"      <?= $active_cat_key==='status'    ?'selected':'' ?>>Status</option>
                        <option value="department"  <?= $active_cat_key==='department' ?'selected':'' ?>>Location</option>
                        <option value="printer"     <?= $active_cat_key==='printer'   ?'selected':'' ?>>Printer</option>
                        <option value="printer_sn"  <?= $active_cat_key==='printer_sn'?'selected':'' ?>>Printer S/N</option>
                        <option value="memory"      <?= $active_cat_key==='memory'    ?'selected':'' ?>>Memory</option>
                        <option value="os"          <?= $active_cat_key==='os'        ?'selected':'' ?>>OS</option>
                        <option value="ms_office"   <?= $active_cat_key==='ms_office' ?'selected':'' ?>>MS Office</option>
                        <option value="checked_by"  <?= $active_cat_key==='checked_by'?'selected':'' ?>>Checked By</option>
                    </select>

                    <!-- Step 2: Value dropdown (hidden until category chosen) -->
                    <select id="filter_val_select"
                        onchange="applyFilterVal(this.value)"
                        class="<?= $active_cat_key ? '' : 'hidden' ?> bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] text-slate-600 dark:text-slate-300 text-xs rounded-xl px-4 py-2 focus:ring-2 focus:ring-primary max-w-[200px]">
                    </select>

                    <!-- Active filter badge + clear -->
                    <?php if ($active_cat_key): ?>
                    <div class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-primary/10 border border-primary/30 text-primary text-xs font-semibold rounded-xl">
                        <span class="material-symbols-outlined text-[13px]">filter_alt</span>
                        <?= htmlspecialchars($active_cat_val) ?>
                        <a href="?search=<?= urlencode($search_term) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= urlencode($limit_param) ?>"
                           class="ml-1 text-primary/60 hover:text-red-500 transition-colors" title="Clear filter">
                            <span class="material-symbols-outlined text-[14px]">close</span>
                        </a>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Embed all filter options as JSON for JS -->
                <script>
                const _filterOpts = <?= json_encode($filter_options) ?>;
                const _activeCat  = <?= json_encode($active_cat_key) ?>;
                const _activeVal  = <?= json_encode($active_cat_val) ?>;

                function onCatChange(cat) {
                    const valSel = document.getElementById('filter_val_select');
                    if (!cat) { valSel.classList.add('hidden'); return; }

                    // Populate value dropdown
                    const opts = _filterOpts[cat] || [];
                    valSel.innerHTML = '<option value="All">All</option>';
                    opts.forEach(function(v) {
                        const opt = document.createElement('option');
                        opt.value = v;
                        opt.textContent = v;
                        if (cat === _activeCat && v === _activeVal) opt.selected = true;
                        valSel.appendChild(opt);
                    });

                    // Reset the previous category's hidden input to 'All'
                    ['status','department','printer','printer_sn','memory','os','ms_office','checked_by'].forEach(function(k) {
                        if (k !== cat) {
                            const h = document.getElementById('hid_' + k);
                            if (h) h.value = 'All';
                        }
                    });

                    valSel.classList.remove('hidden');
                }

                function applyFilterVal(val) {
                    const cat = document.getElementById('filter_cat_select').value;
                    if (!cat) return;
                    const hid = document.getElementById('hid_' + cat);
                    if (hid) hid.value = val;
                    const form = document.querySelector('#search-controls form');
                    if (form) form.submit();
                }

                // On page load: if a filter is active, populate the value dropdown
                document.addEventListener('DOMContentLoaded', function() {
                    if (_activeCat) { onCatChange(_activeCat); }
                });
                </script>
            </form>
        </div>

    <?php endif; // End non-AJAX header ?>

    <!-- Data Table -->
    <div id="computer-table-container"
        class="bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] rounded-2xl overflow-hidden shadow-sm transition-opacity duration-200">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-white dark:bg-[#1a2130] border-b border-slate-200 dark:border-[#232b3d]">
                        <th
                            class="sticky-col-1 no-print px-2 py-1 w-8 text-center text-slate-500 bg-white dark:bg-[#1a2130] z-20">
                            <input type="checkbox" onclick="toggleAll(this)"
                                class="rounded border-slate-200 dark:border-[#232b3d] bg-slate-50 dark:bg-[#101622] text-primary focus:ring-primary h-3 w-3">
                        </th>
                        <th
                            class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap min-w-[90px]">
                            Control #</th>
                        <th
                            class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap min-w-[110px]">
                            Location</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            End User</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            MR/PAR</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Status</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            IP Address</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Endpoint<br>Secure</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Firewall</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Checked By</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Encoded By</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Remarks</th>
                        <th class="no-print px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Last Edited By</th>
                        <th
                            class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase text-right whitespace-nowrap">
                            Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#232b3d]/50">
                    <?php if (empty($computers)): ?>
                        <tr>
                            <td colspan="13" class="px-6 py-12 text-center text-slate-500">No computers found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($computers as $item): ?>
                            <tr class="hover:bg-white/5 transition-colors text-[11px]" data-item='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>'>
                                <td class="no-print px-2 py-1 text-center">
                                    <input type="checkbox" name="item_id[]" value="<?= $item['id'] ?>"
                                        class="item-checkbox rounded border-slate-200 dark:border-[#232b3d] bg-slate-50 dark:bg-[#101622] text-primary focus:ring-primary h-3 w-3">
                                </td>
                                <td class="px-2 py-1 font-mono text-primary whitespace-nowrap cursor-pointer hover:bg-primary/10 hover:text-primary-dark transition-colors min-w-[90px]"
                                    onclick='openEditModal(<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>)'
                                    title="Click to edit">
                                    <?= htmlspecialchars($item['control_number'] ?: '-') ?>
                                </td>
                                <td class="px-2 py-1 text-slate-600 dark:text-slate-400 whitespace-nowrap min-w-[110px]">
                                    <?= htmlspecialchars($item['department'] ?: '-') ?>
                                </td>
                                <td class="px-2 py-1 font-medium text-slate-900 dark:text-white whitespace-nowrap">
                                    <?= htmlspecialchars($item['end_user'] ?: '-') ?>
                                </td>
                                <td class="px-2 py-1 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                    <?= htmlspecialchars($item['mr_par'] ?: '-') ?>
                                </td>
                                <td class="px-2 py-1 whitespace-nowrap">
                                    <?php
                                    $status_val = $item['status'] ?? 'Working';
                                    $status_class = match($status_val) {
                                        'Working' => 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400',
                                        'Maintenance' => 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
                                        'Transferred' => 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
                                        'Condemned' => 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
                                        default => 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
                                    };
                                    ?>
                                    <span class="<?= $status_class ?>">
                                        <?= htmlspecialchars($status_val) ?>
                                    </span>
                                    <?php if ($status_val === 'Transferred' && !empty($item['transferred_to'])): ?>
                                        <div class="text-[9px] text-blue-500 mt-0.5">→ <?= htmlspecialchars($item['transferred_to']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-2 py-1 font-mono text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                    <?= htmlspecialchars($item['ip_address'] ?: '-') ?>
                                </td>
                                <td class="px-2 py-1 text-center whitespace-nowrap">
                                    <span
                                        class="<?= ($item['endpoint_secure'] ?? 'N') === 'Y' ? 'text-emerald-500 font-bold' : 'text-slate-500' ?>">
                                        <?= ($item['endpoint_secure'] ?? 'N') === 'Y' ? 'Yes' : 'No' ?>
                                    </span>
                                </td>
                                <td class="px-2 py-1 text-center whitespace-nowrap">
                                    <span class="<?= ($item['firewall'] ?? 'N') === 'Y' ? 'inline-flex items-center gap-1 text-blue-500 font-bold' : 'text-slate-500' ?>">
                                        <?php if (($item['firewall'] ?? 'N') === 'Y'): ?>
                                        <span class="material-symbols-outlined text-[13px]">security</span> Yes
                                        <?php else: ?>No<?php endif; ?>
                                    </span>
                                </td>
                                <td class="px-2 py-1 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                    <?= htmlspecialchars($item['checked_by'] ?: '-') ?>
                                </td>
                                <td class="px-2 py-1 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                    <?= htmlspecialchars($item['encoded_by'] ?: '-') ?>
                                </td>
                                <td class="px-2 py-1 text-slate-500 truncate max-w-[140px] whitespace-nowrap"
                                    title="<?= htmlspecialchars((!empty($item['remarks_date']) ? date('M d, Y', strtotime($item['remarks_date'])) . ' — ' : '') . ($item['remarks'] ?? '')) ?>">
                                    <?php if (!empty($item['remarks_date'])): ?>
                                        <span class="text-[10px] font-semibold text-primary/80"><?= date('M d, Y', strtotime($item['remarks_date'])) ?></span>
                                        <?php if (!empty($item['remarks'])): ?> &mdash; <?php endif; ?>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($item['remarks'] ?: (!empty($item['remarks_date']) ? '' : '-')) ?>
                                </td>
                                <td class="no-print px-2 py-1 whitespace-nowrap">
                                    <?php if (!empty($item['last_edited_by'])): ?>
                                        <div class="text-[10px] font-semibold text-slate-700 dark:text-slate-300"><?= htmlspecialchars($item['last_edited_by']) ?></div>
                                        <div class="text-[9px] text-slate-400"><?= date('M d, Y H:i', strtotime($item['last_edited_at'])) ?></div>
                                    <?php else: ?>
                                        <span class="text-slate-400 text-[10px]">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-2 py-1 text-right flex items-center justify-end gap-1 whitespace-nowrap">
                                    <button
                                        onclick='openEditModal(<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>)'
                                        class="p-1 hover:bg-primary/10 hover:text-primary text-slate-500 rounded-lg">
                                        <span class="material-symbols-outlined text-[18px]">edit</span>
                                    </button>
                                    <form method="POST" onsubmit="return confirm('Delete this computer?');">
                                        <?= getCsrfInput() ?>
                                        <input type="hidden" name="action" value="delete_computer">
                                        <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                        <button class="p-1 hover:bg-red-500/10 hover:text-red-500 text-slate-500 rounded-lg">
                                            <span class="material-symbols-outlined text-[18px]">delete</span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if (!$is_ajax): ?>
        <!-- Bottom Pagination -->
        <?php if ($total_pages > 1): ?>
            <div
                class="px-6 py-4 border-t border-slate-200 dark:border-[#232b3d] flex items-center justify-between bg-white dark:bg-[#1a2130]">
                <div class="text-xs text-slate-500">
                    Showing <span class="font-bold text-slate-900 dark:text-white">
                        <?= $offset + 1 ?>
                    </span> to <span class="font-bold text-slate-900 dark:text-white">
                        <?= min($offset + $limit, $total_items) ?>
                    </span> of <span class="font-bold text-slate-900 dark:text-white">
                        <?= $total_items ?>
                    </span> results
                </div>
                <div class="flex items-center gap-2">
                    <?php if ($total_pages > 1): ?>
                        <a href="?page=1<?= $page_params ?>"
                            class="p-2 hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white rounded-lg transition-colors <?= $page <= 1 ? 'pointer-events-none opacity-50' : '' ?>"
                            title="First Page">
                            <span class="material-symbols-outlined text-[18px]">first_page</span>
                        </a>
                    <?php endif; ?>

                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1 ?><?= $page_params ?>"
                            class="p-2 hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white rounded-lg transition-colors">
                            <span class="material-symbols-outlined text-[18px]">chevron_left</span>
                        </a>
                    <?php else: ?>
                        <button disabled class="p-2 text-slate-700 cursor-not-allowed">
                            <span class="material-symbols-outlined text-[18px]">chevron_left</span>
                        </button>
                    <?php endif; ?>

                    <div class="flex items-center gap-1">
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <a href="?page=<?= $i ?><?= $page_params ?>"
                                class="w-8 h-8 flex items-center justify-center rounded-lg text-xs font-bold transition-colors <?= $i === $page ? 'bg-primary text-white' : 'text-slate-400 hover:bg-white/5 hover:text-slate-900 dark:text-white' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                    </div>

                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?= $page + 1 ?><?= $page_params ?>"
                            class="p-2 hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white rounded-lg transition-colors">
                            <span class="material-symbols-outlined text-[18px]">chevron_right</span>
                        </a>
                    <?php else: ?>
                        <button disabled class="p-2 text-slate-700 cursor-not-allowed">
                            <span class="material-symbols-outlined text-[18px]">chevron_right</span>
                        </button>
                    <?php endif; ?>

                    <?php if ($total_pages > 1): ?>
                        <a href="?page=<?= $total_pages ?><?= $page_params ?>"
                            class="p-2 hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white rounded-lg transition-colors <?= $page >= $total_pages ? 'pointer-events-none opacity-50' : '' ?>"
                            title="Last Page">
                            <span class="material-symbols-outlined text-[18px]">last_page</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="px-6 py-4 border-t border-slate-200 dark:border-[#232b3d] bg-white dark:bg-[#1a2130]">
                <div class="text-xs text-slate-500">
                    Showing <span class="font-bold text-slate-900 dark:text-white">
                        <?= number_format($total_items) ?>
                    </span> result(s)
                </div>
            </div>
        <?php endif; ?>
    <?php endif; // End !$is_ajax ?>
</div>

<?php if ($is_ajax): ?>
    <?php
    $content = ob_get_clean();
    echo $content;
    exit; // Stop further output
?>
<?php else: ?>
    </div> <!-- End computer-table-container wrapper -->
    </div> <!-- End main container -->
<?php endif; ?>

<!-- Import CSV / XLSX Modal -->
<div id="importModal" class="hidden fixed inset-0 z-50 overflow-y-auto" role="dialog">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" onclick="toggleModal('importModal')"></div>
        <div class="relative bg-white dark:bg-[#1a2130] rounded-2xl shadow-2xl w-full max-w-lg p-6 border border-slate-200 dark:border-[#232b3d]">
            <div class="flex items-center justify-between border-b border-slate-200 dark:border-[#232b3d] pb-3 mb-4">
                <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <span class="material-symbols-outlined text-amber-600">upload_file</span> Import Computers
                </h3>
                <button type="button" onclick="toggleModal('importModal')" class="text-slate-400 hover:text-slate-600 dark:hover:text-white transition-colors">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>

            <form method="POST" enctype="multipart/form-data" class="space-y-4">
                <?= getCsrfInput() ?>

                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Select File <span class="normal-case font-normal text-slate-400">(.xlsx or .csv)</span></label>
                    <input type="file" name="csv_file" accept=".csv,.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required
                        class="w-full text-sm text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-amber-500/10 file:text-amber-600 hover:file:bg-amber-500/20 file:cursor-pointer border border-slate-200 dark:border-[#232b3d] rounded-xl p-2 bg-slate-50 dark:bg-[#101622]">
                </div>

                <div class="p-3 bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl text-xs space-y-1 text-slate-600 dark:text-slate-400">
                    <p class="font-bold text-slate-700 dark:text-slate-300 flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[16px] text-amber-500">info</span> Supported Formats:
                    </p>
                    <p>&bull; <span class="font-semibold text-slate-700 dark:text-slate-300">.xlsx</span> — Excel template with built-in dropdown lists <span class="text-emerald-500 font-bold">(recommended)</span></p>
                    <p>&bull; <span class="font-semibold text-slate-700 dark:text-slate-300">.csv</span> — Standard 35-column format or legacy format.</p>
                    <p>&bull; Existing records matching Control Number will be updated automatically.</p>
                    <p>&bull; IP &amp; MAC addresses auto-register in the IP Module.</p>
                    <div class="pt-2 border-t border-slate-200 dark:border-[#232b3d] mt-2 flex flex-col gap-1.5">
                        <a href="?download_template=csv" class="inline-flex items-center gap-1.5 font-bold text-emerald-500 hover:text-emerald-400 hover:underline">
                            <span class="material-symbols-outlined text-[15px]">download</span> Download Import Template (.xlsx)
                        </a>
                        <div class="text-[10px] text-slate-400 dark:text-slate-500 pl-6 leading-5">
                            <span class="inline-flex items-center gap-1"><span class="material-symbols-outlined text-[11px] text-amber-400">arrow_drop_down_circle</span> Col A: <strong>Building</strong> dropdown</span>&nbsp;&nbsp;
                            <span class="inline-flex items-center gap-1"><span class="material-symbols-outlined text-[11px] text-amber-400">arrow_drop_down_circle</span> Col B: <strong>Floor</strong> dropdown</span><br>
                            <span class="inline-flex items-center gap-1"><span class="material-symbols-outlined text-[11px] text-amber-400">arrow_drop_down_circle</span> Col AE: <strong>Endpoint Secure</strong> (Y/N)</span>&nbsp;&nbsp;
                            <span class="inline-flex items-center gap-1"><span class="material-symbols-outlined text-[11px] text-amber-400">arrow_drop_down_circle</span> Col AF: <strong>Firewall</strong> (Y/N)</span><br>
                            <span class="inline-flex items-center gap-1"><span class="material-symbols-outlined text-[11px] text-amber-400">arrow_drop_down_circle</span> Col AJ: <strong>Status</strong> (Working/Maintenance/Transferred/Condemned)</span>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-3 border-t border-slate-200 dark:border-[#232b3d]">
                    <button type="button" onclick="toggleModal('importModal')" class="px-5 py-2 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100 dark:hover:bg-[#232b3d] transition-colors">Cancel</button>
                    <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold bg-amber-600 text-white hover:bg-amber-700 flex items-center gap-1.5 shadow-sm transition-colors">
                        <span class="material-symbols-outlined text-[16px]">upload</span> Upload &amp; Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Computer Modal -->
<div id="addComputerModal" class="hidden fixed inset-0 z-50 overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-background-dark/80 backdrop-blur-sm" onclick="toggleModal('addComputerModal')"></div>
        <div class="relative bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] rounded-2xl max-w-6xl w-full p-4 sm:p-6 shadow-2xl max-h-[90vh] overflow-y-auto custom-scrollbar">
            <div class="flex items-center justify-between mb-6 sticky top-0 bg-white dark:bg-[#1a2130] pb-3 border-b border-slate-200 dark:border-[#232b3d] z-10">
                <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary">computer</span> Add New Computer
                </h3>
                <button type="button" onclick="toggleModal('addComputerModal')" class="text-slate-400 hover:text-white"><span class="material-symbols-outlined">close</span></button>
            </div>
            <form method="POST" id="addComputerForm" onsubmit="return validateControlNumberSubmit('add')" class="space-y-5">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="add_computer">

                <!-- General Information -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">General Information</p>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Building</label>
                            <select name="building" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">Select Building</option>
                                <option>ACIS</option><option>Bayanihan</option><option>Bio Safety</option><option>Capiz</option>
                                <option>Dietary</option><option>Frontline</option><option>HOPSS</option><option>Isolation</option>
                                <option>Lingap Baga</option><option>Medicine</option><option>OB-Gyne/Pedia</option><option>OPD</option>
                                <option>Orthopaedics</option><option>Surgery</option><option>Trauma</option><option>Wellness</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Floor</label>
                            <select name="floor" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">Select Floor</option>
                                <option>GF</option><option>2F</option><option>3F</option><option>4F</option><option>5F</option><option>6F</option><option>7F</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Department / Section</label>
                            <input type="text" name="department" placeholder="e.g. Nursing Station" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">End User</label>
                            <input type="text" name="end_user" placeholder="Full name" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">MR / PAR #</label>
                            <input type="text" name="mr_par" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Control Number <span class="text-red-500">*</span></label>
                            <!-- Prefix picker: dynamically loaded from built-in defaults + DB + custom settings -->
                            <select id="ctrl_prefix_pick" onchange="onPrefixSelected(this.value)"
                                class="w-full mb-1 bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">— Pick a prefix (auto-fills next #) —</option>
                                <?php foreach (getControlNumberPrefixes($pdo) as $pfx): ?>
                                    <option value="<?= htmlspecialchars($pfx) ?>"><?= htmlspecialchars($pfx) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="flex gap-1">
                                <input type="text" name="control_number" id="add_control_number" required placeholder="e.g. JBL-IHO-PC036"
                                    class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary uppercase"
                                    oninput="onControlNumberInput(this, 'add')"
                                    onblur="autoDetectOnBlur(this)">
                                <button type="button" onclick="autoDetectControlNumber()" title="Auto-detect next control number"
                                    class="flex-shrink-0 px-2 py-2 rounded-xl bg-primary/10 hover:bg-primary/20 text-primary border border-primary/30 transition-colors">
                                    <span class="material-symbols-outlined text-[16px]">auto_fix_high</span>
                                </button>
                            </div>
                            <p id="ctrl_num_hint" class="text-[10px] text-slate-400 mt-0.5 hidden"></p>
                            <div id="ctrl_new_prefix_bar" class="hidden mt-1.5 flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-amber-500/10 border border-amber-500/30 text-[11px] text-amber-600 dark:text-amber-400">
                                <span id="ctrl_new_prefix_label" class="font-medium truncate"></span>
                                <button type="button" id="ctrl_add_prefix_btn" onclick="addDetectedPrefixToList()"
                                    class="flex-shrink-0 px-2 py-0.5 rounded bg-amber-500 hover:bg-amber-600 text-white font-bold text-[10px] transition-colors">
                                    + Add to List
                                </button>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Status</label>
                            <select name="status" id="add_status" onchange="handleAddStatusChange(this.value)" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="Working">Working</option><option value="Maintenance">Maintenance</option><option value="Transferred">Transferred</option><option value="Condemned">Condemned</option>
                            </select>
                            <input type="hidden" name="transferred_to" id="add_transferred_to" value="">
                            <span id="add_transferred_to_display" class="hidden text-xs text-amber-500 font-bold mt-1 block"></span>
                        </div>
                    </div>
                </div>

                <!-- System Unit -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">System Unit</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">System Unit</label><input type="text" name="system_unit" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">System Unit S/N</label><input type="text" name="system_unit_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                    </div>
                </div>

                <!-- Core Hardware Specs -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">Core Hardware Specifications</p>
                    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                        <div class="bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl p-3">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase mb-2">Processor</label>
                            <input type="text" name="processor" placeholder="e.g. Intel i5-12400" class="w-full bg-transparent border-b border-slate-300 dark:border-[#232b3d] text-sm font-bold text-slate-800 dark:text-white focus:ring-0 focus:border-primary pb-1 outline-none">
                        </div>
                        <div class="bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl p-3">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase mb-2">Memory (RAM)</label>
                            <input type="text" name="memory" placeholder="e.g. 8GB DDR4" class="w-full bg-transparent border-b border-slate-300 dark:border-[#232b3d] text-sm font-bold text-slate-800 dark:text-white focus:ring-0 focus:border-primary pb-1 outline-none">
                        </div>
                        <div class="bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl p-3">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase mb-2">Storage</label>
                            <input type="text" name="storage" placeholder="e.g. 256GB SSD" class="w-full bg-transparent border-b border-slate-300 dark:border-[#232b3d] text-sm font-bold text-slate-800 dark:text-white focus:ring-0 focus:border-primary pb-1 outline-none">
                        </div>
                    </div>
                </div>

                <!-- Peripherals -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">Peripheral Components</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Monitor</label><input type="text" name="monitor" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Monitor S/N</label><input type="text" name="monitor_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Mouse</label><input type="text" name="mouse" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Mouse S/N</label><input type="text" name="mouse_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Keyboard</label><input type="text" name="keyboard" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Keyboard S/N</label><input type="text" name="keyboard_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Printer</label>
                            <div class="multi-select-dropdown" id="add-printer-dropdown">
                                <div class="multi-select-trigger" onclick="toggleMultiSelect('add-printer-dropdown')"><span class="multi-select-label">-- Select Printer(s) --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                                <div class="multi-select-panel"><?php foreach ($printer_options as $opt): ?><label class="multi-select-option"><input type="checkbox" name="printer[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                            </div>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Printer S/N</label><input type="text" name="printer_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Scanner</label>
                            <div class="multi-select-dropdown" id="add-scanner-dropdown">
                                <div class="multi-select-trigger" onclick="toggleMultiSelect('add-scanner-dropdown')"><span class="multi-select-label">-- Select Scanner(s) --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                                <div class="multi-select-panel"><?php foreach ($scanner_options as $opt): ?><label class="multi-select-option"><input type="checkbox" name="scanner[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                            </div>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Scanner S/N</label><input type="text" name="scanner_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">AVR / UPS</label>
                            <div class="multi-select-dropdown" id="add-avr-dropdown">
                                <div class="multi-select-trigger" onclick="toggleMultiSelect('add-avr-dropdown')"><span class="multi-select-label">-- Select AVR/UPS --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                                <div class="multi-select-panel"><?php foreach ($avr_ups_options as $opt): ?><label class="multi-select-option"><input type="checkbox" name="avr_ups[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                            </div>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">AVR/UPS S/N</label><input type="text" name="avr_ups_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                    </div>
                </div>

                <!-- System & Software -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">System &amp; Software</p>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Operating System</label>
                            <select name="os" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">-- Select OS --</option>
                                <option>WINDOWS 11 HOME SINGLE LANGUAGE</option><option>WINDOWS 11 PROFESSIONAL</option>
                                <option>WINDOWS 10 HOME SINGLE LANGUAGE</option><option>WINDOWS 10 PROFESSIONAL</option>
                                <option>WINDOWS 10 ENTERPRISE</option><option>WINDOWS 10 EDUCATION</option>
                                <option>WINDOWS 7 ULTIMATE</option><option>WINDOWS 7 PROFESSIONAL</option>
                            </select>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">OS Product Key</label><input type="text" name="os_product_key" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">OS License</label>
                            <select name="license" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary"><option value="N">No</option><option value="Y">Yes</option></select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Microsoft Office</label>
                            <select name="microsoft_office" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">-- Select Microsoft Office --</option>
                                <option>MICROSOFT 365</option><option>PROFESSIONAL PLUS 2024</option><option>LTSC 2024</option>
                                <option>HOME &amp; STUDENT 2024</option><option>HOME BUSINESS 2024</option><option>HOME 2024</option><option>STANDARD 2024</option>
                                <option>PROFESSIONAL PLUS 2021</option><option>LTSC 2021</option><option>HOME &amp; STUDENT 2021</option>
                                <option>HOME BUSINESS 2021</option><option>STANDARD 2021</option><option>PROFESSIONAL PLUS 2019</option>
                                <option>LTSC 2019</option><option>HOME &amp; STUDENT 2019</option><option>HOME BUSINESS 2019</option>
                                <option>STANDARD 2019</option><option>PROFESSIONAL PLUS 2016</option><option>LTSC 2016</option>
                                <option>HOME &amp; STUDENT 2016</option><option>HOME BUSINESS 2016</option><option>STANDARD 2016</option>
                                <option>PROFESSIONAL PLUS 2013</option><option>MONDO 2016</option><option>WPS</option>
                            </select>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">MS Office Email</label><input type="email" name="ms_office_email" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                    </div>
                </div>

                <!-- Network & Security -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">Network &amp; Security</p>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">IP Address</label><input type="text" name="ip_address" placeholder="192.163.x.x" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">MAC Address</label><input type="text" name="mac_address" placeholder="00-1A-2B-3C-4D-5E" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Endpoint Secure <span class="text-red-500">*</span></label><select name="endpoint_secure" required class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary"><option value="">-- Select Yes/No --</option><option value="Y">Yes</option><option value="N">No</option></select></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Firewall <span class="text-red-500">*</span></label><select name="firewall" required class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary"><option value="">-- Select Yes/No --</option><option value="Y">Yes</option><option value="N">No</option></select></div>
                    </div>
                </div>

                <!-- Personnel & Remarks -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">Personnel &amp; Remarks</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Checked By <span class="text-red-500">*</span></label>
                            <select name="checked_by" required class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">-- Select --</option><?php foreach ($staff_users as $u): ?><option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Encoded By <span class="text-red-500">*</span></label>
                            <select name="encoded_by" required class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">-- Select --</option><?php foreach ($staff_users as $u): ?><option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Date</label><input type="date" name="remarks_date" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Remarks</label><textarea name="remarks" rows="2" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary resize-none"></textarea></div>
                    </div>
                </div>

                <!-- Supervisor Confirmation -->
                <div class="border border-amber-400/40 bg-amber-50 dark:bg-amber-900/10 rounded-xl p-4">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-amber-600 dark:text-amber-400 mb-3 flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[15px]">verified_user</span>
                        Supervisor Confirmation <span class="text-red-500">*</span>
                    </p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Confirmed by Supervisor <span class="text-red-500">*</span></label>
                            <select name="confirmed_by_supervisor" id="add_confirmed_by_supervisor" required
                                class="w-full bg-white dark:bg-[#101622] border border-amber-300 dark:border-amber-700/50 text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-amber-400">
                                <option value="">-- Select Supervisor --</option>
                                <?php foreach ($supervisor_users as $u): ?>
                                    <option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="flex items-end">
                            <label class="flex items-start gap-2 cursor-pointer">
                                <input type="checkbox" name="supervisor_approved" id="add_supervisor_approved" value="1" required
                                    class="mt-1 h-4 w-4 rounded border-amber-400 text-amber-500 focus:ring-amber-400">
                                <span class="text-xs text-slate-600 dark:text-slate-300">
                                    I confirm that the supervisor has reviewed and approved the addition of this computer to the inventory. <span class="text-red-500">*</span>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-slate-200 dark:border-[#232b3d]">
                    <button type="button" onclick="toggleModal('addComputerModal')" class="px-5 py-2 rounded-xl text-sm font-bold text-slate-500 hover:bg-slate-100 dark:hover:bg-[#232b3d]">Cancel</button>
                    <button type="submit" class="px-6 py-2 bg-primary text-white font-bold rounded-xl hover:bg-primary/90 flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[16px]">save</span> Save Computer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Computer Modal -->
<div id="editComputerModal" class="hidden fixed inset-0 z-50 overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-background-dark/80 backdrop-blur-sm" onclick="toggleModal('editComputerModal')"></div>
        <div class="relative bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] rounded-2xl max-w-6xl w-full p-4 sm:p-6 shadow-2xl max-h-[90vh] overflow-y-auto custom-scrollbar">
            <div class="flex items-center justify-between mb-6 sticky top-0 bg-white dark:bg-[#1a2130] pb-3 border-b border-slate-200 dark:border-[#232b3d] z-10">
                <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary">edit</span> Edit Computer
                </h3>
                <button type="button" onclick="toggleModal('editComputerModal')" class="text-slate-400 hover:text-white"><span class="material-symbols-outlined">close</span></button>
            </div>
            <form method="POST" id="editComputerForm" onsubmit="return validateControlNumberSubmit('edit')" class="space-y-5">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="edit_computer">
                <input type="hidden" name="id" id="edit_id">

                <!-- General Information -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">General Information</p>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Building</label>
                            <select name="building" id="edit_building" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">Select Building</option>
                                <option>ACIS</option><option>Bayanihan</option><option>Bio Safety</option><option>Capiz</option>
                                <option>Dietary</option><option>Frontline</option><option>HOPSS</option><option>Isolation</option>
                                <option>Lingap Baga</option><option>Medicine</option><option>OB-Gyne/Pedia</option><option>OPD</option>
                                <option>Orthopaedics</option><option>Surgery</option><option>Trauma</option><option>Wellness</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Floor</label>
                            <select name="floor" id="edit_floor" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">Select Floor</option>
                                <option>GF</option><option>2F</option><option>3F</option><option>4F</option><option>5F</option><option>6F</option><option>7F</option>
                            </select>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Department / Section</label><input type="text" name="department" id="edit_department" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">End User</label><input type="text" name="end_user" id="edit_end_user" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">MR / PAR #</label><input type="text" name="mr_par" id="edit_mr_par" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Control Number <span class="text-red-500">*</span></label>
                            <input type="text" name="control_number" id="edit_control_number" required
                                oninput="onControlNumberInput(this, 'edit')"
                                onblur="checkControlNumberLive(this.value, 'edit')"
                                class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary uppercase">
                            <p id="edit_ctrl_num_hint" class="text-[10px] text-slate-400 mt-0.5 hidden"></p>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Status</label>
                            <select name="status" id="edit_status" onchange="handleEditStatusChange(this.value)" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="Working">Working</option><option value="Maintenance">Maintenance</option><option value="Transferred">Transferred</option><option value="Condemned">Condemned</option>
                            </select>
                            <input type="hidden" name="transferred_to" id="edit_transferred_to" value="">
                            <span id="edit_transferred_to_display" class="hidden text-xs text-amber-500 font-bold mt-1 block"></span>
                        </div>
                    </div>
                </div>

                <!-- System Unit -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">System Unit</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">System Unit</label><input type="text" name="system_unit" id="edit_system_unit" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">System Unit S/N</label><input type="text" name="system_unit_sn" id="edit_system_unit_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                    </div>
                </div>

                <!-- Core Hardware Specs -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">Core Hardware Specifications</p>
                    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                        <div class="bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl p-3">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase mb-2">Processor</label>
                            <input type="text" name="processor" id="edit_processor" class="w-full bg-transparent border-b border-slate-300 dark:border-[#232b3d] text-sm font-bold text-slate-800 dark:text-white focus:ring-0 focus:border-primary pb-1 outline-none">
                        </div>
                        <div class="bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl p-3">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase mb-2">Memory (RAM)</label>
                            <input type="text" name="memory" id="edit_memory" class="w-full bg-transparent border-b border-slate-300 dark:border-[#232b3d] text-sm font-bold text-slate-800 dark:text-white focus:ring-0 focus:border-primary pb-1 outline-none">
                        </div>
                        <div class="bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl p-3">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase mb-2">Storage</label>
                            <input type="text" name="storage" id="edit_storage" class="w-full bg-transparent border-b border-slate-300 dark:border-[#232b3d] text-sm font-bold text-slate-800 dark:text-white focus:ring-0 focus:border-primary pb-1 outline-none">
                        </div>
                    </div>
                </div>

                <!-- Peripherals -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">Peripheral Components</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Monitor</label><input type="text" name="monitor" id="edit_monitor" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Monitor S/N</label><input type="text" name="monitor_sn" id="edit_monitor_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Mouse</label><input type="text" name="mouse" id="edit_mouse" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Mouse S/N</label><input type="text" name="mouse_sn" id="edit_mouse_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Keyboard</label><input type="text" name="keyboard" id="edit_keyboard" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Keyboard S/N</label><input type="text" name="keyboard_sn" id="edit_keyboard_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Printer</label>
                            <div class="multi-select-dropdown" id="edit-printer-dropdown">
                                <div class="multi-select-trigger" onclick="toggleMultiSelect('edit-printer-dropdown')"><span class="multi-select-label">-- Select Printer(s) --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                                <div class="multi-select-panel"><?php foreach ($printer_options as $opt): ?><label class="multi-select-option"><input type="checkbox" name="printer[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                            </div>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Printer S/N</label><input type="text" name="printer_sn" id="edit_printer_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Scanner</label>
                            <div class="multi-select-dropdown" id="edit-scanner-dropdown">
                                <div class="multi-select-trigger" onclick="toggleMultiSelect('edit-scanner-dropdown')"><span class="multi-select-label">-- Select Scanner(s) --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                                <div class="multi-select-panel"><?php foreach ($scanner_options as $opt): ?><label class="multi-select-option"><input type="checkbox" name="scanner[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                            </div>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Scanner S/N</label><input type="text" name="scanner_sn" id="edit_scanner_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">AVR / UPS</label>
                            <div class="multi-select-dropdown" id="edit-avr-dropdown">
                                <div class="multi-select-trigger" onclick="toggleMultiSelect('edit-avr-dropdown')"><span class="multi-select-label">-- Select AVR/UPS --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                                <div class="multi-select-panel"><?php foreach ($avr_ups_options as $opt): ?><label class="multi-select-option"><input type="checkbox" name="avr_ups[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                            </div>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">AVR/UPS S/N</label><input type="text" name="avr_ups_sn" id="edit_avr_ups_sn" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                    </div>
                </div>

                <!-- System & Software -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">System &amp; Software</p>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Operating System</label>
                            <select name="os" id="edit_os" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">-- Select OS --</option>
                                <option>WINDOWS 11 HOME SINGLE LANGUAGE</option><option>WINDOWS 11 PROFESSIONAL</option>
                                <option>WINDOWS 10 HOME SINGLE LANGUAGE</option><option>WINDOWS 10 PROFESSIONAL</option>
                                <option>WINDOWS 10 ENTERPRISE</option><option>WINDOWS 10 EDUCATION</option>
                                <option>WINDOWS 7 ULTIMATE</option><option>WINDOWS 7 PROFESSIONAL</option>
                            </select>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">OS Product Key</label><input type="text" name="os_product_key" id="edit_os_product_key" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">OS License</label>
                            <select name="license" id="edit_license" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary"><option value="N">No</option><option value="Y">Yes</option></select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Microsoft Office</label>
                            <select name="microsoft_office" id="edit_microsoft_office" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">-- Select Microsoft Office --</option>
                                <option>MICROSOFT 365</option><option>PROFESSIONAL PLUS 2024</option><option>LTSC 2024</option>
                                <option>HOME &amp; STUDENT 2024</option><option>HOME BUSINESS 2024</option><option>HOME 2024</option><option>STANDARD 2024</option>
                                <option>PROFESSIONAL PLUS 2021</option><option>LTSC 2021</option><option>HOME &amp; STUDENT 2021</option>
                                <option>HOME BUSINESS 2021</option><option>STANDARD 2021</option><option>PROFESSIONAL PLUS 2019</option>
                                <option>LTSC 2019</option><option>HOME &amp; STUDENT 2019</option><option>HOME BUSINESS 2019</option>
                                <option>STANDARD 2019</option><option>PROFESSIONAL PLUS 2016</option><option>LTSC 2016</option>
                                <option>HOME &amp; STUDENT 2016</option><option>HOME BUSINESS 2016</option><option>STANDARD 2016</option>
                                <option>PROFESSIONAL PLUS 2013</option><option>MONDO 2016</option><option>WPS</option>
                            </select>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">MS Office Email</label><input type="email" name="ms_office_email" id="edit_ms_office_email" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                    </div>
                </div>

                <!-- Network & Security -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">Network &amp; Security</p>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">IP Address</label><input type="text" name="ip_address" id="edit_ip_address" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">MAC Address</label><input type="text" name="mac_address" id="edit_mac_address" placeholder="00-1A-2B-3C-4D-5E" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Endpoint Secure <span class="text-red-500">*</span></label><select name="endpoint_secure" id="edit_endpoint_secure" required class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary"><option value="">-- Select Yes/No --</option><option value="Y">Yes</option><option value="N">No</option></select></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Firewall <span class="text-red-500">*</span></label><select name="firewall" id="edit_firewall" required class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary"><option value="">-- Select Yes/No --</option><option value="Y">Yes</option><option value="N">No</option></select></div>
                    </div>
                </div>

                <!-- Personnel & Remarks -->
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 border-b border-slate-200 dark:border-[#232b3d] pb-2 mb-4">Personnel &amp; Remarks</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Checked By <span class="text-red-500">*</span></label>
                            <select name="checked_by" id="edit_checked_by" required class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">-- Select --</option><?php foreach ($staff_users as $u): ?><option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Encoded By <span class="text-red-500">*</span></label>
                            <select name="encoded_by" id="edit_encoded_by" required class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary">
                                <option value="">-- Select --</option><?php foreach ($staff_users as $u): ?><option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Date</label><input type="date" name="remarks_date" id="edit_remarks_date" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary"></div>
                        <div><label class="block text-xs font-bold text-slate-500 uppercase mb-1">Remarks</label><textarea name="remarks" id="edit_remarks" rows="2" class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-primary resize-none"></textarea></div>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-slate-200 dark:border-[#232b3d]">
                    <button type="button" onclick="toggleModal('editComputerModal')" class="px-5 py-2 rounded-xl text-sm font-bold text-slate-500 hover:bg-slate-100 dark:hover:bg-[#232b3d]">Cancel</button>
                    <button type="submit" class="px-6 py-2 bg-primary text-white font-bold rounded-xl hover:bg-primary/90">Update Computer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>

    // ── Auto-detect Control Number, Duplicate Check & Dynamic Prefix List ────
    let pendingNewPrefix = null;
    let ctrlCheckTimers = { add: null, edit: null };

    function setCtrlHintState(hintEl, inputEl, state, text) {
        if (!hintEl || !inputEl) return;
        hintEl.classList.remove('hidden', 'text-slate-400', 'text-emerald-500', 'text-red-500', 'text-amber-500', 'font-semibold');
        inputEl.classList.remove('border-red-500', 'focus:ring-red-500');
        if (!text) {
            hintEl.classList.add('hidden');
            delete inputEl.dataset.isDuplicate;
            delete inputEl.dataset.dupMessage;
            return;
        }
        if (state === 'dup') {
            hintEl.classList.add('text-red-500', 'font-semibold');
            inputEl.classList.add('border-red-500', 'focus:ring-red-500');
            inputEl.dataset.isDuplicate = '1';
            inputEl.dataset.dupMessage = text;
        } else {
            delete inputEl.dataset.isDuplicate;
            delete inputEl.dataset.dupMessage;
            if (state === 'ok') {
                hintEl.classList.add('text-emerald-500');
            } else if (state === 'warn') {
                hintEl.classList.add('text-amber-500');
            } else {
                hintEl.classList.add('text-slate-400');
            }
        }
        hintEl.textContent = text;
    }

    function updateNewPrefixBar(detectedPrefix, isNew) {
        const bar = document.getElementById('ctrl_new_prefix_bar');
        const lbl = document.getElementById('ctrl_new_prefix_label');
        if (!bar || !lbl) return;
        if (isNew && detectedPrefix) {
            pendingNewPrefix = detectedPrefix;
            lbl.textContent = '🆕 New prefix "' + detectedPrefix + '" not in list yet';
            bar.classList.remove('hidden');
        } else {
            pendingNewPrefix = null;
            bar.classList.add('hidden');
        }
    }

    function addDetectedPrefixToList() {
        if (!pendingNewPrefix) return;
        const btn = document.getElementById('ctrl_add_prefix_btn');
        const hint = document.getElementById('ctrl_num_hint');
        const input = document.getElementById('add_control_number');
        const csrfEl = document.querySelector('#addComputerForm input[name="csrf_token"]');
        if (btn) { btn.disabled = true; btn.textContent = 'Adding...'; }

        const fd = new FormData();
        fd.append('action', 'add_control_prefix');
        fd.append('prefix', pendingNewPrefix);
        if (csrfEl) fd.append('csrf_token', csrfEl.value);

        fetch(window.location.pathname, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (btn) { btn.disabled = false; btn.textContent = '+ Add to List'; }
                if (!data || !data.success) {
                    alert(data?.error || 'Could not add prefix.');
                    return;
                }
                const select = document.getElementById('ctrl_prefix_pick');
                if (select && Array.isArray(data.prefixes)) {
                    const prev = select.value;
                    select.innerHTML = '<option value="">— Pick a prefix (auto-fills next #) —</option>';
                    data.prefixes.forEach(p => {
                        const opt = document.createElement('option');
                        opt.value = p;
                        opt.textContent = p;
                        select.appendChild(opt);
                    });
                    select.value = data.prefix || prev;
                }
                updateNewPrefixBar(null, false);
                if (!input.dataset.isDuplicate) {
                    setCtrlHintState(hint, input, 'ok', '✅ Prefix "' + data.prefix + '" added to prefix list.');
                }
            })
            .catch(() => {
                if (btn) { btn.disabled = false; btn.textContent = '+ Add to List'; }
                alert('Network error while adding prefix.');
            });
    }

    function checkControlNumberLive(val, mode = 'add') {
        const cn = (val || '').trim().toUpperCase();
        const isEdit = (mode === 'edit');
        const input = document.getElementById(isEdit ? 'edit_control_number' : 'add_control_number');
        const hint  = document.getElementById(isEdit ? 'edit_ctrl_num_hint' : 'ctrl_num_hint');
        if (!input || !hint) return;
        if (!cn) {
            setCtrlHintState(hint, input, 'info', '');
            if (!isEdit) updateNewPrefixBar(null, false);
            return;
        }
        const excludeId = isEdit ? (document.getElementById('edit_id')?.value || '0') : '0';
        fetch('?action=check_control_number&control_number=' + encodeURIComponent(cn) + '&exclude_id=' + encodeURIComponent(excludeId))
            .then(r => r.json())
            .then(data => {
                if (!data) return;
                // Only apply if input value still matches what we checked
                if (input.value.trim().toUpperCase() !== cn) return;
                if (!isEdit) {
                    updateNewPrefixBar(data.prefix, !!data.is_new_prefix);
                }
                if (data.duplicate) {
                    setCtrlHintState(hint, input, 'dup', '⛔ Duplicate: ' + data.message);
                } else {
                    delete input.dataset.isDuplicate;
                    delete input.dataset.dupMessage;
                    input.classList.remove('border-red-500', 'focus:ring-red-500');
                    if (hint.textContent.startsWith('⛔ Duplicate:')) {
                        setCtrlHintState(hint, input, 'ok', '✓ Control number is available.');
                    }
                }
            })
            .catch(() => {});
    }

    function onControlNumberInput(input, mode = 'add') {
        const start = input.selectionStart;
        const end = input.selectionEnd;
        const upper = input.value.toUpperCase();
        if (input.value !== upper) {
            input.value = upper;
            try { input.setSelectionRange(start, end); } catch (e) {}
        }
        delete input.dataset.isDuplicate;
        delete input.dataset.dupMessage;
        input.classList.remove('border-red-500', 'focus:ring-red-500');
        clearTimeout(ctrlCheckTimers[mode]);
        ctrlCheckTimers[mode] = setTimeout(() => checkControlNumberLive(upper, mode), 350);
    }

    function validateControlNumberSubmit(mode = 'add') {
        const input = document.getElementById(mode === 'edit' ? 'edit_control_number' : 'add_control_number');
        if (input && input.dataset.isDuplicate === '1') {
            alert(input.dataset.dupMessage || 'Duplicate control number detected. Please enter a unique control number.');
            input.focus();
            return false;
        }
        return true;
    }

    // ── Shared: fetch next control number for a prefix ────────────────────────
    function fetchNextControlNumber(prefix, callback) {
        if (!prefix) return;
        fetch('?action=last_control_number&prefix=' + encodeURIComponent(prefix))
            .then(r => r.json())
            .then(data => callback(data))
            .catch(() => callback(null));
    }

    // ── Prefix dropdown → instantly auto-fills next number ────────────────────
    function onPrefixSelected(prefix) {
        const input = document.getElementById('add_control_number');
        const hint  = document.getElementById('ctrl_num_hint');
        updateNewPrefixBar(null, false);
        if (!prefix) {
            input.value = '';
            setCtrlHintState(hint, input, 'info', '');
            return;
        }
        setCtrlHintState(hint, input, 'info', '⏳ Looking up last used…');
        fetchNextControlNumber(prefix, data => {
            if (!data || data.error) {
                input.value = prefix + '001';
                setCtrlHintState(hint, input, 'info', 'No existing records for "' + prefix + '". Suggested: ' + prefix + '001');
                checkControlNumberLive(input.value, 'add');
                return;
            }
            input.value = data.next;
            setCtrlHintState(
                hint, input, 'ok',
                data.last
                    ? '✅ Last used: ' + data.last + '  →  Suggested next: ' + data.next
                    : 'No existing records for "' + prefix + '". Suggested: ' + data.next
            );
            checkControlNumberLive(input.value, 'add');
        });
    }

    // ── On blur: auto-detect if still prefix, and always check duplicate/prefix ─
    function autoDetectOnBlur(input) {
        const val = input.value.trim().toUpperCase();
        if (!val) {
            setCtrlHintState(document.getElementById('ctrl_num_hint'), input, 'info', '');
            updateNewPrefixBar(null, false);
            return;
        }
        // If it already ends with 3+ digits, leave the number alone and run duplicate + new-prefix check
        if (/\d{3,}$/.test(val)) {
            checkControlNumberLive(val, 'add');
            return;
        }
        autoDetectControlNumber();
    }

    // ── Wand button / manual trigger ──────────────────────────────────────────
    function autoDetectControlNumber() {
        const input = document.getElementById('add_control_number');
        const hint  = document.getElementById('ctrl_num_hint');
        const current = input.value.trim().toUpperCase();

        if (!current) {
            alert('Please type a prefix or pick one from the dropdown first.');
            return;
        }

        // Strip trailing digits to get the alphabetic prefix
        const prefix = current.replace(/\d+$/, '') || current;

        const btn = document.querySelector('[onclick="autoDetectControlNumber()"]');
        if (btn) { btn.disabled = true; btn.classList.add('opacity-50'); }
        setCtrlHintState(hint, input, 'info', '⏳ Looking up last used…');

        fetchNextControlNumber(prefix, data => {
            if (btn) { btn.disabled = false; btn.classList.remove('opacity-50'); }
            if (!data || data.error) {
                setCtrlHintState(hint, input, 'warn', '⚠️ ' + (data?.error || 'Could not fetch. Please enter manually.'));
                return;
            }
            if (data.next) {
                input.value = data.next;
                setCtrlHintState(
                    hint, input, 'ok',
                    data.last
                        ? '✅ Last used: ' + data.last + '  →  Suggested next: ' + data.next
                        : 'No existing records for "' + (data.prefix || prefix) + '". Suggested: ' + data.next
                );
                updateNewPrefixBar(data.detected_pfx || prefix, !!data.is_new_prefix);
                checkControlNumberLive(input.value, 'add');
            }
        });
    }

    function openEditModal(item) {
        document.getElementById('edit_id').value = item.id;

        // Parse stored location (department column) → Building, Floor, Department
        const locationStr = item.department || '';
        let building = '';
        let floor = '';
        let dept = locationStr;
        const buildings = ['ACIS', 'Bayanihan', 'Bio Safety', 'Capiz', 'Dietary', 'Frontline', 'HOPSS', 'Isolation', 'Lingap Baga', 'Medicine', 'OB-Gyne/Pedia', 'OPD', 'Orthopaedics', 'Surgery', 'Trauma', 'Wellness'];
        const floors = ['GF', '2F', '3F', '4F', '5F', '6F', '7F'];
        for (const b of buildings) {
            if (dept.startsWith(b)) { building = b; dept = dept.substring(b.length).trim(); break; }
        }
        for (const f of floors) {
            if (dept.startsWith(f)) { floor = f; dept = dept.substring(f.length).trim(); break; }
        }
        document.getElementById('edit_building').value = building;
        document.getElementById('edit_floor').value = floor;
        document.getElementById('edit_department').value = dept;
        document.getElementById('edit_end_user').value = item.end_user || '';

        document.getElementById('edit_mr_par').value = item.mr_par || '';
        const editCnEl = document.getElementById('edit_control_number');
        editCnEl.value = item.control_number || '';
        setCtrlHintState(document.getElementById('edit_ctrl_num_hint'), editCnEl, 'info', '');
        document.getElementById('edit_system_unit').value = item.system_unit || '';
        document.getElementById('edit_system_unit_sn').value = item.system_unit_sn || '';
        document.getElementById('edit_monitor').value = item.monitor || '';
        document.getElementById('edit_monitor_sn').value = item.monitor_sn || '';
        document.getElementById('edit_mouse').value = item.mouse || '';
        document.getElementById('edit_mouse_sn').value = item.mouse_sn || '';
        document.getElementById('edit_keyboard').value = item.keyboard || '';
        document.getElementById('edit_keyboard_sn').value = item.keyboard_sn || '';
        // Multi-select: Printer
        setMultiSelectValues('edit-printer-dropdown', 'edit-printer-label', 'edit-printer-cb', item.printer || '', '-- Select Printer(s) --');
        document.getElementById('edit_printer_sn').value = item.printer_sn || '';
        // Multi-select: Scanner
        setMultiSelectValues('edit-scanner-dropdown', 'edit-scanner-label', 'edit-scanner-cb', item.scanner || '', '-- Select Scanner(s) --');
        document.getElementById('edit_scanner_sn').value = item.scanner_sn || '';
        // Multi-select: AVR/UPS
        setMultiSelectValues('edit-avr-dropdown', 'edit-avr-label', 'edit-avr-cb', item.avr_ups || '', '-- Select AVR/UPS --');
        document.getElementById('edit_avr_ups_sn').value = item.avr_ups_sn || '';
        document.getElementById('edit_processor').value = item.processor || '';
        document.getElementById('edit_memory').value = item.memory || '';
        document.getElementById('edit_storage').value = item.storage || '';
        document.getElementById('edit_os').value = item.os || '';
        document.getElementById('edit_os_product_key').value = item.os_product_key || item.ms_office_key || '';
        document.getElementById('edit_license').value = item.license || 'N';
        document.getElementById('edit_microsoft_office').value = item.microsoft_office || '';
        document.getElementById('edit_ms_office_email').value = item.ms_office_email || '';
        document.getElementById('edit_ip_address').value = item.ip_address || '';
        document.getElementById('edit_mac_address').value = item.mac_address || '';
        document.getElementById('edit_endpoint_secure').value = item.endpoint_secure || '';
        document.getElementById('edit_firewall').value = item.firewall || '';
        document.getElementById('edit_checked_by').value = item.checked_by || '';
        document.getElementById('edit_encoded_by').value = item.encoded_by || '';
        document.getElementById('edit_remarks').value = item.remarks || '';
        document.getElementById('edit_remarks_date').value = item.remarks_date ? item.remarks_date.substring(0, 10) : '';
        // Status & transferred_to
        document.getElementById('edit_status').value = item.status || 'Working';
        document.getElementById('edit_transferred_to').value = item.transferred_to || '';
        const dispEl = document.getElementById('edit_transferred_to_display');
        if (item.status === 'Transferred' && item.transferred_to) {
            dispEl.textContent = '→ Transferred to: ' + item.transferred_to;
            dispEl.classList.remove('hidden');
        } else {
            dispEl.textContent = '';
            dispEl.classList.add('hidden');
        }
        toggleModal('editComputerModal');
    }

    // ── Transfer Destination Dialog ──────────────────────────────────────────
    function showTransferDialog(mode) {
        // mode = 'add' or 'edit'
        document.getElementById('transferDialogMode').value = mode;
        toggleModal('transferDialog');
    }

    function confirmTransfer() {
        const dest = document.getElementById('transfer_dest_select').value;
        if (!dest) { alert('Please select a destination facility.'); return; }
        const mode = document.getElementById('transferDialogMode').value;
        if (mode === 'add') {
            document.getElementById('add_transferred_to').value = dest;
            document.getElementById('add_status').value = 'Transferred';
            const dispEl = document.getElementById('add_transferred_to_display');
            if (dispEl) {
                dispEl.textContent = '→ Transferred to: ' + dest;
                dispEl.classList.remove('hidden');
            }
        } else {
            document.getElementById('edit_transferred_to').value = dest;
            document.getElementById('edit_status').value = 'Transferred';
            const dispEl = document.getElementById('edit_transferred_to_display');
            if (dispEl) {
                dispEl.textContent = '→ Transferred to: ' + dest;
                dispEl.classList.remove('hidden');
            }
        }
        toggleModal('transferDialog');
    }

    function handleAddStatusChange(val) {
        if (val === 'Transferred') {
            showTransferDialog('add');
        } else {
            document.getElementById('add_transferred_to').value = '';
            const dispEl = document.getElementById('add_transferred_to_display');
            if (dispEl) {
                dispEl.textContent = '';
                dispEl.classList.add('hidden');
            }
        }
    }

    function handleEditStatusChange(val) {
        if (val === 'Transferred') {
            showTransferDialog('edit');
        } else {
            document.getElementById('edit_transferred_to').value = '';
            const dispEl = document.getElementById('edit_transferred_to_display');
            dispEl.textContent = '';
            dispEl.classList.add('hidden');
        }
    }

    // Live AJAX Search
    function attachSearchListener() {
        const searchInput = document.getElementById('searchInput');
        if (!searchInput) return;

        let debounceTimer;

        searchInput.addEventListener('input', function (e) {
            // Auto-convert ':' to '-' for MAC address searches
            if (this.value.includes(':')) {
                const start = this.selectionStart;
                const end = this.selectionEnd;
                this.value = this.value.replace(/:/g, '-');
                if (start !== null) this.setSelectionRange(start, end);
            }
            const searchTerm = this.value;

            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                if (searchTerm.trim() === '') {
                    // Empty search → redirect to clear results properly
                    const searchParams = new URLSearchParams(window.location.search);
                    searchParams.delete('search');
                    searchParams.set('page', '1');
                    window.location.href = '?' + searchParams.toString();
                } else {
                    fetchResults(searchTerm);
                }
            }, 300); // 300ms debounce
        });

        // Escape key clears the search box and resets view
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && this.value !== '') {
                this.value = '';
                const searchParams = new URLSearchParams(window.location.search);
                searchParams.delete('search');
                searchParams.set('page', '1');
                window.location.href = '?' + searchParams.toString();
            }
        });
    }

    attachSearchListener();

    function fetchResults(term) {
        // Auto-convert ':' to '-' for MAC address searches
        term = (term || '').replace(/:/g, '-');

        // Get the container dynamically every time because it might have been replaced
        const container = document.getElementById('computer-table-container');
        if (!container) return; // Guard clause

        // Add opacity to indicate loading
        container.classList.add('opacity-50');

        // Construct URL with current filter states
        // Construct URL cleanly
        const currentUrl = new URL(window.location.protocol + '//' + window.location.host + window.location.pathname);
        const searchParams = new URLSearchParams(window.location.search);

        searchParams.set('search', term);
        searchParams.set('page', '1');
        searchParams.set('ajax', '1');

        const fetchUrl = currentUrl.pathname + '?' + searchParams.toString();

        fetch(fetchUrl)
            .then(response => {
                if (!response.ok) throw new Error('Network response was not ok');
                return response.text();
            })
            .then(html => {
                if (html.includes('<!DOCTYPE html>')) {
                    console.warn('Full page received. Reloading...');
                    // window.location.reload(); 
                    return;
                }

                // We need to re-query the container just in case
                const currentContainer = document.getElementById('computer-table-container');
                if (currentContainer) {
                    currentContainer.outerHTML = html;
                }

                // Update Browser URL without reloading
                searchParams.delete('ajax');
                window.history.replaceState({}, '', '?' + searchParams.toString());
            })
            .catch(err => {
                console.error('Search failed', err);
                const currentContainer = document.getElementById('computer-table-container');
                if (currentContainer) currentContainer.classList.remove('opacity-50');
            });
    }

    function toggleAll(source) {
        const checkboxes = document.querySelectorAll('.item-checkbox');
        for (let i = 0; i < checkboxes.length; i++) {
            checkboxes[i].checked = source.checked;
        }
    }

    function printData() {
        const checkboxes = document.querySelectorAll('.item-checkbox:checked');
        const rows = document.querySelectorAll('tbody tr');

        // Use filtering only if SOME but NOT ALL are selected
        if (checkboxes.length > 0 && checkboxes.length < rows.length) {
            document.body.classList.add('print-filtered');
            rows.forEach(tr => {
                const cb = tr.querySelector('.item-checkbox');
                if (cb && cb.checked) {
                    tr.classList.add('print-row-selected');
                } else {
                    tr.classList.remove('print-row-selected');
                }
            });
        } else {
            document.body.classList.remove('print-filtered');
            rows.forEach(tr => tr.classList.remove('print-row-selected'));
        }

        setTimeout(() => {
            window.print();
        }, 500);
    }

    window.addEventListener('afterprint', () => {
        document.body.classList.remove('print-filtered');
        document.querySelectorAll('tbody tr').forEach(tr => tr.classList.remove('print-row-selected'));
    });

    function exportSelected() {
        const checkboxes = document.querySelectorAll('.item-checkbox:checked');
        const selectedIds = Array.from(checkboxes).map(cb => cb.value);

        if (selectedIds.length > 0) {
            // Export selected
            window.location.href = '?export=csv&ids=' + selectedIds.join(',');
        } else {
            // Export all (default behavior)
            // Optional: Ask for confirmation "No items selected. Export all?"
            if (confirm('No items selected. Do you want to export ALL computers?')) {
                window.location.href = '?export=csv';
            }
        }
    }

    // =============================================
    // Multi-Select Dropdown Helpers
    // =============================================

    function toggleMultiSelect(dropdownId) {
        const dd = document.getElementById(dropdownId);
        if (!dd) return;
        const isOpen = dd.classList.contains('open');
        // Close all open dropdowns first
        document.querySelectorAll('.multi-select-dropdown.open').forEach(d => d.classList.remove('open'));
        if (!isOpen) dd.classList.add('open');
    }

    // Update label text when checkboxes change
    function updateMultiSelectLabel(dropdownId, labelId, placeholder) {
        const dd = document.getElementById(dropdownId);
        if (!dd) return;
        const checked = Array.from(dd.querySelectorAll('input[type=checkbox]:checked')).map(cb => cb.value);
        const label = document.getElementById(labelId) || dd.querySelector('.multi-select-label');
        if (label) label.textContent = checked.length > 0 ? checked.join(', ') : placeholder;
    }

    // Attach change listeners to multi-select dropdowns (for Add modal)
    document.querySelectorAll('.multi-select-dropdown').forEach(dd => {
        dd.querySelectorAll('input[type=checkbox]').forEach(cb => {
            cb.addEventListener('change', () => {
                const label = dd.querySelector('.multi-select-label');
                const checked = Array.from(dd.querySelectorAll('input[type=checkbox]:checked')).map(c => c.value);
                if (label) label.textContent = checked.length > 0 ? checked.join(', ') : label.dataset.placeholder || '--';
            });
        });
    });

    // Set initial placeholder text
    document.querySelectorAll('.multi-select-dropdown').forEach(dd => {
        const label = dd.querySelector('.multi-select-label');
        if (label) label.dataset.placeholder = label.textContent;
    });

    // Set multi-select values from a comma-separated string (for Edit modal)
    function setMultiSelectValues(dropdownId, labelId, cbClass, valueStr, placeholder) {
        const dd = document.getElementById(dropdownId);
        if (!dd) return;
        const values = valueStr ? valueStr.split(',').map(v => v.trim()).filter(Boolean) : [];
        dd.querySelectorAll('input[type=checkbox]').forEach(cb => {
            cb.checked = values.includes(cb.value);
        });
        const label = labelId ? document.getElementById(labelId) : dd.querySelector('.multi-select-label');
        if (label) label.textContent = values.length > 0 ? values.join(', ') : placeholder;
    }

    // Close dropdowns when clicking outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.multi-select-dropdown')) {
            document.querySelectorAll('.multi-select-dropdown.open').forEach(d => d.classList.remove('open'));
        }
    });

    // Wire up change events for edit-modal checkboxes
    ['printer', 'scanner', 'avr'].forEach(type => {
        const dd = document.getElementById('edit-' + type + '-dropdown');
        if (!dd) return;
        dd.querySelectorAll('input[type=checkbox]').forEach(cb => {
            cb.addEventListener('change', () => {
                const label = document.getElementById('edit-' + type + '-label');
                const placeholder = type === 'avr' ? '-- Select AVR/UPS --' : (type === 'printer' ? '-- Select Printer(s) --' : '-- Select Scanner(s) --');
                const checked = Array.from(dd.querySelectorAll('input[type=checkbox]:checked')).map(c => c.value);
                if (label) label.textContent = checked.length > 0 ? checked.join(', ') : placeholder;
            });
        });
    });

    // Auto-convert ':' to '-' on MAC address input fields
    document.querySelectorAll('input[name="mac_address"], #edit_mac_address').forEach(el => {
        el.addEventListener('input', function() {
            if (this.value.includes(':')) {
                const start = this.selectionStart, end = this.selectionEnd;
                this.value = this.value.replace(/:/g, '-').toUpperCase();
                if (start !== null) this.setSelectionRange(start, end);
            }
        });
    });

</script>


<!-- Print Styles -->
<style>
    @media print {
        @page {
            size: landscape;
            margin: 10mm;
        }

        body {
            zoom: 75%;
            /* Shrink to fit */
        }

        /* Hide logic for selective printing */
        body.print-filtered tbody tr:not(.print-row-selected) {
            display: none !important;
        }

        /* Hide specific no-print elements (checkboxes) */
        .no-print {
            display: none !important;
        }

        /* Hide first column (checkboxes) - Legacy fallback */
        th:first-child,
        td:first-child {
            display: none !important;
        }

        /* Hide sidebar */
        aside,
        .sidebar {
            display: none !important;
        }

        /* Hide header buttons */
        header .flex.items-center.gap-3 {
            display: none !important;
        }

        /* Hide stats cards */
        .grid.grid-cols-1.md\:grid-cols-3.gap-4.mb-8 {
            display: none !important;
        }

        /* Hide control bar (search, filters, pagination) */
        .mb-6.flex.gap-3,
        #search-controls {
            display: none !important;
        }

        /* Hide action buttons in table */
        td:last-child,
        th:last-child {
            display: none !important;
        }

        /* Hide bottom pagination */
        .px-6.py-4.border-t {
            display: none !important;
        }

        /* Reset ALL overflow containers — catches overflow-y-auto and any flex containers */
        *,
        *::before,
        *::after {
            overflow: visible !important;
            max-height: none !important;
            height: auto !important;
        }

        /* Re-apply only what the table itself needs */
        table {
            height: unset !important;
        }

        /* Remove scrollable wrappers styling */
        .overflow-x-auto,
        .overflow-y-auto,
        .overflow-hidden,
        .custom-scrollbar,
        .rounded-2xl,
        .flex-1 {
            overflow: visible !important;
            height: auto !important;
            max-height: none !important;
            border-radius: 0 !important;
            box-shadow: none !important;
        }

        /* Show only main content */
        body,
        html {
            background: white !important;
            height: auto !important;
            overflow: visible !important;
        }

        .p-8 {
            padding: 20px !important;
        }

        /* Keep title visible */
        header h2,
        header p {
            color: black !important;
        }

        /* Table styling for print */
        table {
            width: 100% !important;
            border-collapse: collapse !important;
            table-layout: auto !important;
        }

        th,
        td {
            border: 1px solid #ddd !important;
            padding: 6px 8px !important;
            color: black !important;
            background: white !important;
            white-space: normal !important;
        }

        th {
            background-color: #f2f2f2 !important;
            font-weight: bold !important;
        }

        /* Remove hover effects */
        tr:hover {
            background: transparent !important;
        }

        /* Prevent rows from being split across page breaks */
        tbody tr {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        /* Repeat table header on every printed page */
        thead {
            display: table-header-group !important;
        }

        tbody {
            display: table-row-group !important;
        }
    }
</style>

<script>
/* ── Print: strip overflow from every ancestor so page-break-inside works in Chrome ── */
(function () {
    var _saved = [];

    function prepareForPrint() {
        // Walk every element and strip overflow / max-height / height constraints
        var all = document.querySelectorAll('*');
        _saved = [];
        all.forEach(function (el) {
            var cs = window.getComputedStyle(el);
            var ov = cs.overflow + cs.overflowX + cs.overflowY;
            if (/auto|scroll|hidden/.test(ov) || el.style.overflow || el.style.overflowX || el.style.overflowY || el.style.maxHeight) {
                _saved.push({
                    el: el,
                    overflow: el.style.overflow,
                    overflowX: el.style.overflowX,
                    overflowY: el.style.overflowY,
                    maxHeight: el.style.maxHeight,
                    height: el.style.height
                });
                el.style.overflow  = 'visible';
                el.style.overflowX = 'visible';
                el.style.overflowY = 'visible';
                el.style.maxHeight = 'none';
            }
        });
    }

    function restoreAfterPrint() {
        _saved.forEach(function (s) {
            s.el.style.overflow  = s.overflow;
            s.el.style.overflowX = s.overflowX;
            s.el.style.overflowY = s.overflowY;
            s.el.style.maxHeight = s.maxHeight;
            s.el.style.height    = s.height;
        });
        _saved = [];
    }

    window.addEventListener('beforeprint', prepareForPrint);
    window.addEventListener('afterprint',  restoreAfterPrint);
})();
</script>

<!-- Multi-Select Dropdown Styles -->
<style>
    /* Multi-Select Dropdown */
    .multi-select-dropdown {
        position: relative;
        width: 100%;
    }
    .multi-select-trigger {
        display: flex;
        align-items: center;
        justify-content: space-between;
        width: 100%;
        background: rgb(248 250 252);
        border: 1px solid rgb(226 232 240);
        color: rgb(15 23 42);
        border-radius: 0.75rem;
        padding: 0.625rem 1rem;
        cursor: pointer;
        user-select: none;
        font-size: 0.875rem;
        min-height: 44px;
    }
    html.dark .multi-select-trigger {
        background: #101622;
        border-color: #232b3d;
        color: white;
    }
    .multi-select-label {
        flex: 1;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: 0.8rem;
    }
    .multi-select-arrow {
        font-size: 18px;
        color: #94a3b8;
        transition: transform 0.2s;
        flex-shrink: 0;
    }
    .multi-select-dropdown.open .multi-select-arrow {
        transform: rotate(180deg);
    }
    .multi-select-panel {
        display: none;
        position: absolute;
        top: calc(100% + 4px);
        left: 0;
        right: 0;
        background: white;
        border: 1px solid rgb(226 232 240);
        border-radius: 0.75rem;
        overflow-y: auto;
        max-height: 200px;
        z-index: 9999;
        box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        padding: 4px 0;
    }
    html.dark .multi-select-panel {
        background: #1a2130;
        border-color: #232b3d;
    }
    .multi-select-dropdown.open .multi-select-panel {
        display: block;
    }
    .multi-select-option {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 6px 12px;
        cursor: pointer;
        font-size: 0.775rem;
        color: rgb(51 65 85);
        transition: background 0.1s;
    }
    html.dark .multi-select-option {
        color: rgb(203 213 225);
    }
    .multi-select-option:hover {
        background: rgb(241 245 249);
    }
    html.dark .multi-select-option:hover {
        background: rgba(255,255,255,0.05);
    }
    .multi-select-option input[type=checkbox] {
        accent-color: var(--color-primary, #6366f1);
        width: 13px;
        height: 13px;
        flex-shrink: 0;
    }
</style>







/* Sticky Columns CSS for Module Tables */
<style>
    /* First column: Checkbox - sticky */
    thead tr th:nth-child(1),
    tbody tr td:nth-child(1) {
        position: sticky !important;
        left: 0;
        z-index: 20;
        background-color: white;
    }

    html.dark thead tr th:nth-child(1),
    html.dark tbody tr td:nth-child(1) {
        background-color: #1a2130;
    }
</style>

<!-- Transfer Destination Dialog -->
<div id="transferDialog" class="hidden fixed inset-0 z-[60] overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-background-dark/80 backdrop-blur-sm"></div>
        <div class="relative bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] rounded-2xl max-w-sm w-full p-6 shadow-2xl">
            <div class="flex items-center gap-3 mb-4">
                <div class="p-2 bg-blue-500/10 rounded-lg text-blue-500">
                    <span class="material-symbols-outlined">swap_horiz</span>
                </div>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white">Transfer Computer</h3>
            </div>
            <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Select the destination facility for this transfer:</p>
            <input type="hidden" id="transferDialogMode" value="edit">
            <select id="transfer_dest_select"
                class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white rounded-xl px-4 py-2.5 mb-6">
                <option value="">-- Select Destination --</option>
                <option value="JASMC-ST">JASMC-ST (Sto. Tomas)</option>
                <option value="JASMC-VT">JASMC-VT (Victoria Tarlac)</option>
                <option value="DOH-JBL-CMC">DOH-JBL-CMC (Children's Medical Center)</option>
            </select>
            <div class="flex justify-end gap-3">
                <button type="button" onclick="cancelTransferDialog()"
                    class="px-4 py-2 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-medium">Cancel</button>
                <button type="button" onclick="confirmTransfer()"
                    class="px-6 py-2 bg-blue-600 text-white font-bold rounded-xl hover:bg-blue-700 transition-colors">
                    <span class="material-symbols-outlined text-[16px] align-middle mr-1">check</span>Confirm Transfer
                </button>
            </div>
        </div>
    </div>
</div>
<script>
function cancelTransferDialog() {
    const mode = document.getElementById('transferDialogMode').value;
    // Revert status back to Working if user cancels
    if (mode === 'add') {
        document.getElementById('add_status').value = 'Working';
        document.getElementById('add_transferred_to').value = '';
        const dispEl = document.getElementById('add_transferred_to_display');
        if (dispEl) { dispEl.textContent = ''; dispEl.classList.add('hidden'); }
    } else {
        document.getElementById('edit_status').value = 'Working';
        document.getElementById('edit_transferred_to').value = '';
        const dispEl = document.getElementById('edit_transferred_to_display');
        if (dispEl) { dispEl.textContent = ''; dispEl.classList.add('hidden'); }
    }
    toggleModal('transferDialog');
}
</script>

<?php require_once '../../includes/footer.php'; ?>
