<?php
require_once '../../config.php';
requireModuleAccess('jasmc_vt');

// â”€â”€ Module config â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$MODULE_TABLE  = 'computers_jasmc_vt';
$MODULE_LABEL  = 'JASMC-VT';
$MODULE_SLUG   = 'jasmc_vt';
$MODULE_PATH   = BASE_URL . '/modules/jasmc_vt/';

$success_msg = $error_msg = '';
$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_POST['ajax']) && $_POST['ajax'] === '1');

// â”€â”€ Excel Export â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    $where_sql = '1=1'; $params = [];
    if (isset($_GET['ids']) && !empty($_GET['ids'])) {
        $ids = array_filter(explode(',', $_GET['ids']), 'is_numeric');
        if (!empty($ids)) { $placeholders = implode(',', array_fill(0, count($ids), '?')); $where_sql = "id IN ($placeholders)"; $params = array_values($ids); }
    }
    $stmt = $pdo->prepare("SELECT * FROM $MODULE_TABLE WHERE $where_sql ORDER BY id DESC");
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    $xmlEsc = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $sharedStrings = [];
    $ssi = function(string $s) use (&$sharedStrings): int {
        $key = array_search($s, $sharedStrings, true);
        if ($key === false) { $sharedStrings[] = $s; $key = count($sharedStrings) - 1; }
        return $key;
    };

    $headers = ['Department','End User','MR/PAR','Status','Control Number','System Unit','System Unit S/N','Monitor','Monitor S/N','Mouse','Mouse S/N','Keyboard','Keyboard S/N','Printer','Printer S/N','Scanner','Scanner S/N','AVR/UPS','AVR/UPS S/N','Processor','Memory','Storage','OS','OS Product Key','License','Microsoft Office','MS Office Email','IP Address','MAC Address','Endpoint Secure','Firewall','Checked By','Encoded By','Remarks'];
    $colLetters = [];
    for ($i = 0; $i < count($headers); $i++) { $colLetters[] = $i < 26 ? chr(65+$i) : 'A'.chr(65+$i-26); }

    $rows = [];
    $headerRow = []; foreach ($headers as $h) { $headerRow[] = ['t'=>'s','v'=>$ssi($h)]; }
    $rows[] = $headerRow;
    foreach ($items as $item) {
        $rows[] = [
            ['t'=>'s','v'=>$ssi($item['department']       ?? '')],
            ['t'=>'s','v'=>$ssi($item['end_user']         ?? '')],
            ['t'=>'s','v'=>$ssi($item['mr_par']           ?? '')],
            ['t'=>'s','v'=>$ssi($item['status']           ?? '')],
            ['t'=>'s','v'=>$ssi($item['control_number']   ?? '')],
            ['t'=>'s','v'=>$ssi($item['system_unit']      ?? '')],
            ['t'=>'s','v'=>$ssi($item['system_unit_sn']   ?? '')],
            ['t'=>'s','v'=>$ssi($item['monitor']          ?? '')],
            ['t'=>'s','v'=>$ssi($item['monitor_sn']       ?? '')],
            ['t'=>'s','v'=>$ssi($item['mouse']            ?? '')],
            ['t'=>'s','v'=>$ssi($item['mouse_sn']         ?? '')],
            ['t'=>'s','v'=>$ssi($item['keyboard']         ?? '')],
            ['t'=>'s','v'=>$ssi($item['keyboard_sn']      ?? '')],
            ['t'=>'s','v'=>$ssi($item['printer']          ?? '')],
            ['t'=>'s','v'=>$ssi($item['printer_sn']       ?? '')],
            ['t'=>'s','v'=>$ssi($item['scanner']          ?? '')],
            ['t'=>'s','v'=>$ssi($item['scanner_sn']       ?? '')],
            ['t'=>'s','v'=>$ssi($item['avr_ups']          ?? '')],
            ['t'=>'s','v'=>$ssi($item['avr_ups_sn']       ?? '')],
            ['t'=>'s','v'=>$ssi($item['processor']        ?? '')],
            ['t'=>'s','v'=>$ssi($item['memory']           ?? '')],
            ['t'=>'s','v'=>$ssi($item['storage']          ?? '')],
            ['t'=>'s','v'=>$ssi($item['os']               ?? '')],
            ['t'=>'s','v'=>$ssi($item['os_product_key']   ?? '')],
            ['t'=>'s','v'=>$ssi($item['license']          ?? '')],
            ['t'=>'s','v'=>$ssi($item['microsoft_office'] ?? '')],
            ['t'=>'s','v'=>$ssi($item['ms_office_email']  ?? '')],
            ['t'=>'s','v'=>$ssi($item['ip_address']       ?? '')],
            ['t'=>'s','v'=>$ssi($item['mac_address']      ?? '')],
            ['t'=>'s','v'=>$ssi($item['endpoint_secure']  ?? 'N')],
            ['t'=>'s','v'=>$ssi($item['firewall']         ?? 'N')],
            ['t'=>'s','v'=>$ssi($item['checked_by']       ?? '')],
            ['t'=>'s','v'=>$ssi($item['encoded_by']       ?? '')],
            ['t'=>'s','v'=>$ssi($item['remarks']          ?? '')],
        ];
    }

    $sheetXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach ($rows as $ri => $row) {
        $rIdx = $ri + 1;
        $sheetXml .= "<row r=\"$rIdx\">";
        foreach ($row as $ci => $cell) {
            $ref = $colLetters[$ci] . $rIdx;
            $sheetXml .= $cell['t'] === 's' ? "<c r=\"$ref\" t=\"s\"><v>{$cell['v']}</v></c>" : "<c r=\"$ref\"><v>{$cell['v']}</v></c>";
        }
        $sheetXml .= '</row>';
    }
    $sheetXml .= '</sheetData></worksheet>';

    $ssXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $ssXml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($sharedStrings).'" uniqueCount="'.count($sharedStrings).'">';
    foreach ($sharedStrings as $s) { $ssXml .= '<si><t xml:space="preserve">'.$xmlEsc($s).'</t></si>'; }
    $ssXml .= '</sst>';

    $stylesXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs></styleSheet>';
    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$MODULE_LABEL.'" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $wbRels  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';

    $tmpFile = tempnam(sys_get_temp_dir(), $MODULE_SLUG.'_') . '.xlsx';
    $zip = new ZipArchive();
    $zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rootRels);
    $zip->addFromString('xl/workbook.xml', $workbookXml);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
    $zip->addFromString('xl/sharedStrings.xml', $ssXml);
    $zip->addFromString('xl/styles.xml', $stylesXml);
    $zip->close();

    $filename = $MODULE_SLUG . '_export_' . date('Y-m-d_His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Content-Length: ' . filesize($tmpFile));
    readfile($tmpFile);
    unlink($tmpFile);
    exit;
}

// â”€â”€ CSV Export â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="'.$MODULE_SLUG.'_export_' . date('Y-m-d_His') . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Department','End User','MR/PAR','Status','Control Number','System Unit','System Unit S/N','Monitor','Monitor S/N','Mouse','Mouse S/N','Keyboard','Keyboard S/N','Printer','Printer S/N','Scanner','Scanner S/N','AVR/UPS','AVR/UPS S/N','Processor','Memory','Storage','OS','OS Product Key','License','Microsoft Office','MS Office Email','IP Address','MAC Address','Endpoint Secure','Firewall','Checked By','Encoded By','Remarks']);
    $where_sql = '1=1'; $params = [];
    if (isset($_GET['ids']) && !empty($_GET['ids'])) {
        $ids = array_filter(explode(',', $_GET['ids']), 'is_numeric');
        if (!empty($ids)) { $placeholders = implode(',', array_fill(0, count($ids), '?')); $where_sql = "id IN ($placeholders)"; $params = array_values($ids); }
    }
    $stmt = $pdo->prepare("SELECT * FROM $MODULE_TABLE WHERE $where_sql ORDER BY id DESC");
    $stmt->execute($params);
    while ($row = $stmt->fetch()) {
        fputcsv($output, [$row['department']??'',$row['end_user']??'',$row['mr_par']??'',$row['status']??'',$row['control_number']??'',$row['system_unit']??'',$row['system_unit_sn']??'',$row['monitor']??'',$row['monitor_sn']??'',$row['mouse']??'',$row['mouse_sn']??'',$row['keyboard']??'',$row['keyboard_sn']??'',$row['printer']??'',$row['printer_sn']??'',$row['scanner']??'',$row['scanner_sn']??'',$row['avr_ups']??'',$row['avr_ups_sn']??'',$row['processor']??'',$row['memory']??'',$row['storage']??'',$row['os']??'',$row['os_product_key']??'',$row['license']??'',$row['microsoft_office']??'',$row['ms_office_email']??'',$row['ip_address']??'',$row['mac_address']??'',$row['endpoint_secure']??'N',$row['firewall']??'N',$row['checked_by']??'',$row['encoded_by']??'',$row['remarks']??'']);
    }
    fclose($output);
    exit;
}

// ── CSV Template Download ─────────────────────────────────────────────────────
if (isset($_GET['download_template']) && $_GET['download_template'] === 'csv') {
    $tpl_headers = ['Department','End User','MR/PAR','Status','Control Number','System Unit','System Unit S/N','Monitor','Monitor S/N','Mouse','Mouse S/N','Keyboard','Keyboard S/N','Printer','Printer S/N','Scanner','Scanner S/N','AVR/UPS','AVR/UPS S/N','Processor','Memory','Storage','OS','OS Product Key','License','Microsoft Office','MS Office Email','IP Address','MAC Address','Endpoint Secure','Firewall','Checked By','Encoded By','Remarks'];
    $tpl_sample  = [
        $MODULE_LABEL.' - Main','Juan Dela Cruz','PAR-001','Working',$MODULE_SLUG.'-PC001','Dell OptiPlex 7090','SN12345678',
        'Dell 24"','MON1234','Logitech Optical','MS1234','Logitech USB','KB1234','Canon PIXMA G3010','PRN1234',
        'None','None','APC 650VA','UPS1234','Intel Core i5-11400','16GB DDR4','512GB SSD','Windows 11 Pro 64-bit',
        'XXXXX-XXXXX-XXXXX-XXXXX','Yes','Microsoft Office 2021','user@hospital.gov.ph','192.168.1.50','00:1A:2B:3C:4D:5E',
        'Athena EPP','Yes','IHOMS Staff','Admin','Active workstation'
    ];
    $tpl_xmlEsc = fn($v) => htmlspecialchars((string)$v, ENT_XML1|ENT_QUOTES,'UTF-8');
    $tpl_ss=[]; $tpl_ssi=function(string $s) use (&$tpl_ss):int{ $k=array_search($s,$tpl_ss,true); if($k===false){$tpl_ss[]=$s;$k=count($tpl_ss)-1;} return $k; };
    $tpl_numCols=count($tpl_headers); $tpl_cols=[];
    for($i=0;$i<$tpl_numCols;$i++) $tpl_cols[]=$i<26?chr(65+$i):'A'.chr(65+$i-26);
    $tpl_rows=[]; $tpl_hr=[]; foreach($tpl_headers as $h) $tpl_hr[]=$tpl_ssi($h); $tpl_rows[]=$tpl_hr;
    $tpl_sr=[]; foreach($tpl_sample as $s) $tpl_sr[]=$tpl_ssi((string)$s); $tpl_rows[]=$tpl_sr;
    $tpl_sxml='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $tpl_sxml.='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach($tpl_rows as $ri=>$row){ $rI=$ri+1; $tpl_sxml.="<row r=\"$rI\">";
        foreach($row as $ci=>$v) $tpl_sxml.='<c r="'.$tpl_cols[$ci].$rI.'" t="s"><v>'.$v.'</v></c>'; $tpl_sxml.='</row>'; }
    $tpl_sxml.='</sheetData>';
    $tpl_sxml.='<dataValidations count="3">';
    $tpl_sxml.='<dataValidation type="list" allowBlank="1" showDropDown="0" showErrorMessage="1" errorTitle="Invalid Status" error="Select a valid status." sqref="D2:D1001"><formula1>'.$tpl_xmlEsc('"'.implode(',',['Working','Maintenance','Transferred','Condemned']).'"').'</formula1></dataValidation>';
    $tpl_sxml.='<dataValidation type="list" allowBlank="1" showDropDown="0" showErrorMessage="1" errorTitle="Invalid Value" error="Enter Yes or No." sqref="Z2:Z1001"><formula1>'.$tpl_xmlEsc('"'.implode(',',['Yes','No']).'"').'</formula1></dataValidation>';
    $tpl_sxml.='<dataValidation type="list" allowBlank="1" showDropDown="0" showErrorMessage="1" errorTitle="Invalid Value" error="Enter Yes or No." sqref="AA2:AA1001"><formula1>'.$tpl_xmlEsc('"'.implode(',',['Yes','No']).'"').'</formula1></dataValidation>';
    $tpl_sxml.='</dataValidations>';
    $tpl_sxml.='</worksheet>';
    $tpl_ssxml='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($tpl_ss).'" uniqueCount="'.count($tpl_ss).'">'; foreach($tpl_ss as $s) $tpl_ssxml.='<si><t xml:space="preserve">'.$tpl_xmlEsc($s).'</t></si>'; $tpl_ssxml.='</sst>';
    $tpl_styles='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs></styleSheet>';
    $tpl_wb='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Computer Template" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $tpl_wbr='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $tpl_rr='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    $tpl_ct='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';
    $tpl_tmp=tempnam(sys_get_temp_dir(),'jasmc_vt_tpl_').'.xlsx'; $tpl_z=new ZipArchive(); $tpl_z->open($tpl_tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE);
    $tpl_z->addFromString('[Content_Types].xml',$tpl_ct); $tpl_z->addFromString('_rels/.rels',$tpl_rr);
    $tpl_z->addFromString('xl/workbook.xml',$tpl_wb); $tpl_z->addFromString('xl/_rels/workbook.xml.rels',$tpl_wbr);
    $tpl_z->addFromString('xl/worksheets/sheet1.xml',$tpl_sxml); $tpl_z->addFromString('xl/sharedStrings.xml',$tpl_ssxml);
    $tpl_z->addFromString('xl/styles.xml',$tpl_styles); $tpl_z->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'.$MODULE_SLUG.'_import_template.xlsx"');
    header('Content-Length: '.filesize($tpl_tmp)); readfile($tpl_tmp); unlink($tpl_tmp); exit;
}

// â”€â”€ CSRF â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_msg = "Security validation failed. Please refresh the page and try again.";
        $_POST['action'] = 'invalid';
    }
}

if (!function_exists('readXlsxRows')) {
    function readXlsxRows(string $path): array {
        $z = new ZipArchive();
        if ($z->open($path) !== true) return [];
        $ssXml = $z->getFromName('xl/sharedStrings.xml');
        $ss = [];
        if ($ssXml !== false) {
            $dom = new SimpleXMLElement($ssXml);
            foreach ($dom->si as $si) { $ss[] = (string)($si->t ?? implode('', (array)$si->r->t)); }
        }
        $wsXml = $z->getFromName('xl/worksheets/sheet1.xml');
        $z->close();
        if ($wsXml === false) return [];
        $rows = [];
        $dom2 = new SimpleXMLElement($wsXml);
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        foreach ($dom2->children($ns)->sheetData->children($ns)->row as $row) {
            $cells = []; $prevCol = -1;
            foreach ($row->children($ns)->c as $c) {
                $ref = (string)$c['r'];
                preg_match('/^([A-Z]+)/', $ref, $m);
                $col = 0; foreach (str_split($m[1]) as $ch) $col = $col*26 + (ord($ch)-64);
                $col--;
                while ($prevCol < $col-1) { $cells[] = ''; $prevCol++; }
                $t = (string)($c['t'] ?? '');
                $v = (string)($c->children($ns)->v ?? '');
                $cells[] = ($t === 's') ? ($ss[(int)$v] ?? '') : $v;
                $prevCol = $col;
            }
            $rows[] = $cells;
        }
        return $rows;
    }
}

// ── Import CSV ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'import_csv' || (isset($_FILES['csv_file']) && ($_POST['action'] ?? '') !== 'invalid'))) {
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $error_msg = 'Please upload a valid CSV file.';
    } else {
        $file_path = $_FILES['csv_file']['tmp_name'];
        $orig_name = strtolower($_FILES['csv_file']['name'] ?? '');
        $is_xlsx   = str_ends_with($orig_name, '.xlsx');
        if ($is_xlsx) {
            $xlsx_rows   = readXlsxRows($file_path);
            $raw_headers = array_shift($xlsx_rows) ?: [];
        }
        if ((!$is_xlsx && ($handle = fopen($file_path, 'r')) !== FALSE) || $is_xlsx) {
            if (!$is_xlsx) {
                $bom = fread($handle, 3);
                if ($bom !== "\xEF\xBB\xBF") rewind($handle);
                $raw_headers = fgetcsv($handle);
            }
            if (empty($raw_headers)) {
                $error_msg = 'The uploaded file is empty.';
                if (!$is_xlsx) fclose($handle);
            } else {
                $imported = 0;
                $updated = 0;
                $skipped = 0;

                $first_hdr = strtolower(trim($raw_headers[0] ?? ''));
                $is_new_format = ($first_hdr === 'building');

                $header_map = [];
                foreach ($raw_headers as $idx => $hdr) {
                    $header_map[$idx] = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $hdr)));
                }

                $alias_to_col = [
                    'department' => 'department', 'dept' => 'department', 'location' => 'department',
                    'enduser' => 'end_user', 'user' => 'end_user', 'employee' => 'end_user',
                    'mrpar' => 'mr_par', 'mr' => 'mr_par', 'par' => 'mr_par', 'mrics' => 'mr_par',
                    'status' => 'status',
                    'controlnumber' => 'control_number', 'controlno' => 'control_number', 'controlid' => 'control_number',
                    'systemunit' => 'system_unit', 'brandmodel' => 'system_unit', 'brand' => 'system_unit', 'model' => 'system_unit',
                    'systemunitsn' => 'system_unit_sn', 'serialnumber' => 'system_unit_sn', 'sn' => 'system_unit_sn',
                    'monitor' => 'monitor',
                    'monitorsn' => 'monitor_sn',
                    'mouse' => 'mouse',
                    'mousesn' => 'mouse_sn',
                    'keyboard' => 'keyboard',
                    'keyboardsn' => 'keyboard_sn',
                    'printer' => 'printer',
                    'printersn' => 'printer_sn',
                    'scanner' => 'scanner',
                    'scannersn' => 'scanner_sn',
                    'avrups' => 'avr_ups', 'upsavr' => 'avr_ups', 'avr' => 'avr_ups', 'ups' => 'avr_ups',
                    'avrupssn' => 'avr_ups_sn', 'upsavrsn' => 'avr_ups_sn',
                    'processor' => 'processor', 'cpu' => 'processor',
                    'memory' => 'memory', 'ram' => 'memory',
                    'storage' => 'storage', 'hdd' => 'storage', 'ssd' => 'storage',
                    'os' => 'os', 'osversion' => 'os',
                    'osproductkey' => 'os_product_key', 'productkey' => 'os_product_key',
                    'license' => 'license',
                    'microsoftoffice' => 'microsoft_office', 'msoffice' => 'microsoft_office', 'office' => 'microsoft_office',
                    'msofficeemail' => 'ms_office_email', 'officeemail' => 'ms_office_email',
                    'ipaddress' => 'ip_address', 'ip' => 'ip_address',
                    'macaddress' => 'mac_address', 'mac' => 'mac_address',
                    'endpointsecure' => 'endpoint_secure', 'antivirus' => 'endpoint_secure',
                    'firewall' => 'firewall',
                    'checkedby' => 'checked_by',
                    'encodedby' => 'encoded_by',
                    'remarks' => 'remarks',
                    'remarksdate' => 'remarks_date'
                ];

                $xlsx_row_idx = 0;
                while (true) {
                    if ($is_xlsx) {
                        if ($xlsx_row_idx >= count($xlsx_rows)) break;
                        $row = $xlsx_rows[$xlsx_row_idx++];
                    } else {
                        $row = fgetcsv($handle);
                        if ($row === FALSE) break;
                    }
                    $row = array_map(function($val) {
                        $val = trim((string)$val);
                        if (!mb_check_encoding($val, 'UTF-8')) {
                            return mb_convert_encoding($val, 'UTF-8', 'Windows-1252');
                        }
                        return $val;
                    }, $row);
                    if (empty(array_filter($row, fn($v) => $v !== ''))) continue;
                    $col_count = count($row);

                    $record = [];
                    if ($is_new_format && $col_count >= 30) {
                        $imp_bld = trim($row[0] ?? '');
                        $imp_flr = trim($row[1] ?? '');
                        $imp_dep = trim($row[2] ?? '');
                        $record['department'] = trim("$imp_bld $imp_flr $imp_dep");
                        $record['end_user'] = trim($row[3] ?? '');
                        $record['mr_par'] = trim($row[4] ?? '');
                        $record['control_number'] = trim($row[5] ?? '');
                        $record['system_unit'] = trim($row[6] ?? '');
                        $record['system_unit_sn'] = trim($row[7] ?? '');
                        $record['monitor'] = trim($row[8] ?? '');
                        $record['monitor_sn'] = trim($row[9] ?? '');
                        $record['mouse'] = trim($row[10] ?? '');
                        $record['mouse_sn'] = trim($row[11] ?? '');
                        $record['keyboard'] = trim($row[12] ?? '');
                        $record['keyboard_sn'] = trim($row[13] ?? '');
                        $record['printer'] = trim($row[14] ?? '');
                        $record['printer_sn'] = trim($row[15] ?? '');
                        $record['scanner'] = trim($row[16] ?? '');
                        $record['scanner_sn'] = trim($row[17] ?? '');
                        $record['avr_ups'] = trim($row[18] ?? '');
                        $record['avr_ups_sn'] = trim($row[19] ?? '');
                        $record['processor'] = trim($row[20] ?? '');
                        $record['memory'] = trim($row[21] ?? '');
                        $record['storage'] = trim($row[22] ?? '');
                        $record['os'] = trim($row[23] ?? '');
                        $record['os_product_key'] = trim($row[24] ?? '');
                        $record['license'] = trim($row[25] ?? 'N');
                        $record['microsoft_office'] = trim($row[26] ?? '');
                        $record['ms_office_email'] = trim($row[27] ?? '');
                        $record['ip_address'] = trim($row[28] ?? '');
                        $record['mac_address'] = trim($row[29] ?? '');
                        $record['endpoint_secure'] = trim($row[30] ?? 'N');
                        $has_fw = ($col_count >= 35);
                        $fw_off = $has_fw ? 1 : 0;
                        $record['firewall'] = $has_fw ? trim($row[31] ?? 'N') : 'N';
                        $record['checked_by'] = trim($row[31 + $fw_off] ?? '');
                        $record['encoded_by'] = trim($row[32 + $fw_off] ?? '');
                        $record['remarks'] = trim($row[33 + $fw_off] ?? '');
                        $record['status'] = 'Working';
                    } elseif (isset($header_map[4]) && $header_map[4] === 'controlnumber') {
                        $record['department'] = trim($row[0] ?? '');
                        $record['end_user'] = trim($row[1] ?? '');
                        $record['mr_par'] = trim($row[2] ?? '');
                        $record['status'] = trim($row[3] ?? 'Working');
                        $record['control_number'] = trim($row[4] ?? '');
                        $record['system_unit'] = trim($row[5] ?? '');
                        $record['system_unit_sn'] = trim($row[6] ?? '');
                        $record['monitor'] = trim($row[7] ?? '');
                        $record['monitor_sn'] = trim($row[8] ?? '');
                        $record['mouse'] = trim($row[9] ?? '');
                        $record['mouse_sn'] = trim($row[10] ?? '');
                        $record['keyboard'] = trim($row[11] ?? '');
                        $record['keyboard_sn'] = trim($row[12] ?? '');
                        $record['printer'] = trim($row[13] ?? '');
                        $record['printer_sn'] = trim($row[14] ?? '');
                        $record['scanner'] = trim($row[15] ?? '');
                        $record['scanner_sn'] = trim($row[16] ?? '');
                        $record['avr_ups'] = trim($row[17] ?? '');
                        $record['avr_ups_sn'] = trim($row[18] ?? '');
                        $record['processor'] = trim($row[19] ?? '');
                        $record['memory'] = trim($row[20] ?? '');
                        $record['storage'] = trim($row[21] ?? '');
                        $record['os'] = trim($row[22] ?? '');
                        $record['os_product_key'] = trim($row[23] ?? '');
                        $record['license'] = trim($row[24] ?? 'N');
                        $record['microsoft_office'] = trim($row[25] ?? '');
                        $record['ms_office_email'] = trim($row[26] ?? '');
                        $record['ip_address'] = trim($row[27] ?? '');
                        $record['mac_address'] = trim($row[28] ?? '');
                        $record['endpoint_secure'] = trim($row[29] ?? 'N');
                        $record['firewall'] = trim($row[30] ?? 'N');
                        $record['checked_by'] = trim($row[31] ?? '');
                        $record['encoded_by'] = trim($row[32] ?? '');
                        $record['remarks'] = trim($row[33] ?? '');
                    } else {
                        foreach ($row as $idx => $val) {
                            $h_key = $header_map[$idx] ?? '';
                            if (isset($alias_to_col[$h_key])) {
                                $record[$alias_to_col[$h_key]] = trim($val);
                            }
                        }
                    }

                    $ctrl = $record['control_number'] ?? '';
                    if (empty($ctrl)) {
                        continue;
                    }

                    $chk = $pdo->prepare("SELECT id FROM $MODULE_TABLE WHERE control_number = ? LIMIT 1");
                    $chk->execute([$ctrl]);
                    $existing_id = $chk->fetchColumn();

                    $st_val = !empty($record['status']) ? $record['status'] : 'Working';
                    $lic_val = (!empty($record['license']) && in_array(strtolower($record['license']), ['y','yes','1','true'])) ? 'Y' : 'N';
                    $ep_val = (!empty($record['endpoint_secure']) && in_array(strtolower($record['endpoint_secure']), ['y','yes','1','true'])) ? 'Y' : 'N';
                    $fw_val = (!empty($record['firewall']) && in_array(strtolower($record['firewall']), ['y','yes','1','true'])) ? 'Y' : 'N';

                    try {
                        if ($existing_id) {
                            $stmt = $pdo->prepare("
                                UPDATE $MODULE_TABLE SET
                                    department = COALESCE(NULLIF(?,''), department),
                                    end_user = COALESCE(NULLIF(?,''), end_user),
                                    mr_par = COALESCE(NULLIF(?,''), mr_par),
                                    status = ?,
                                    system_unit = COALESCE(NULLIF(?,''), system_unit),
                                    system_unit_sn = COALESCE(NULLIF(?,''), system_unit_sn),
                                    monitor = COALESCE(NULLIF(?,''), monitor),
                                    monitor_sn = COALESCE(NULLIF(?,''), monitor_sn),
                                    mouse = COALESCE(NULLIF(?,''), mouse),
                                    mouse_sn = COALESCE(NULLIF(?,''), mouse_sn),
                                    keyboard = COALESCE(NULLIF(?,''), keyboard),
                                    keyboard_sn = COALESCE(NULLIF(?,''), keyboard_sn),
                                    printer = COALESCE(NULLIF(?,''), printer),
                                    printer_sn = COALESCE(NULLIF(?,''), printer_sn),
                                    scanner = COALESCE(NULLIF(?,''), scanner),
                                    scanner_sn = COALESCE(NULLIF(?,''), scanner_sn),
                                    avr_ups = COALESCE(NULLIF(?,''), avr_ups),
                                    avr_ups_sn = COALESCE(NULLIF(?,''), avr_ups_sn),
                                    processor = COALESCE(NULLIF(?,''), processor),
                                    memory = COALESCE(NULLIF(?,''), memory),
                                    storage = COALESCE(NULLIF(?,''), storage),
                                    os = COALESCE(NULLIF(?,''), os),
                                    os_product_key = COALESCE(NULLIF(?,''), os_product_key),
                                    license = ?,
                                    microsoft_office = COALESCE(NULLIF(?,''), microsoft_office),
                                    ms_office_email = COALESCE(NULLIF(?,''), ms_office_email),
                                    ip_address = COALESCE(NULLIF(?,''), ip_address),
                                    mac_address = COALESCE(NULLIF(?,''), mac_address),
                                    endpoint_secure = ?,
                                    firewall = ?,
                                    checked_by = COALESCE(NULLIF(?,''), checked_by),
                                    encoded_by = COALESCE(NULLIF(?,''), encoded_by),
                                    remarks = COALESCE(NULLIF(?,''), remarks)
                                WHERE id = ?
                            ");
                            $stmt->execute([
                                $record['department'] ?? '',
                                $record['end_user'] ?? '',
                                $record['mr_par'] ?? '',
                                $st_val,
                                $record['system_unit'] ?? '',
                                $record['system_unit_sn'] ?? '',
                                $record['monitor'] ?? '',
                                $record['monitor_sn'] ?? '',
                                $record['mouse'] ?? '',
                                $record['mouse_sn'] ?? '',
                                $record['keyboard'] ?? '',
                                $record['keyboard_sn'] ?? '',
                                $record['printer'] ?? '',
                                $record['printer_sn'] ?? '',
                                $record['scanner'] ?? '',
                                $record['scanner_sn'] ?? '',
                                $record['avr_ups'] ?? '',
                                $record['avr_ups_sn'] ?? '',
                                $record['processor'] ?? '',
                                $record['memory'] ?? '',
                                $record['storage'] ?? '',
                                $record['os'] ?? '',
                                $record['os_product_key'] ?? '',
                                $lic_val,
                                $record['microsoft_office'] ?? '',
                                $record['ms_office_email'] ?? '',
                                $record['ip_address'] ?? '',
                                $record['mac_address'] ?? '',
                                $ep_val,
                                $fw_val,
                                $record['checked_by'] ?? '',
                                $record['encoded_by'] ?? '',
                                $record['remarks'] ?? '',
                                $existing_id
                            ]);
                            $updated++;
                        } else {
                            $stmt = $pdo->prepare("
                                INSERT INTO $MODULE_TABLE (
                                    department, end_user, mr_par, status, control_number, system_unit, system_unit_sn,
                                    monitor, monitor_sn, mouse, mouse_sn, keyboard, keyboard_sn, printer, printer_sn,
                                    scanner, scanner_sn, avr_ups, avr_ups_sn, processor, memory, storage, os,
                                    os_product_key, license, microsoft_office, ms_office_email, ip_address,
                                    mac_address, endpoint_secure, firewall, checked_by, encoded_by, remarks
                                ) VALUES (
                                    ?, ?, ?, ?, ?, ?, ?,
                                    ?, ?, ?, ?, ?, ?, ?, ?,
                                    ?, ?, ?, ?, ?, ?, ?, ?,
                                    ?, ?, ?, ?, ?,
                                    ?, ?, ?, ?, ?, ?
                                )
                            ");
                            $stmt->execute([
                                $record['department'] ?? '',
                                $record['end_user'] ?? '',
                                $record['mr_par'] ?? '',
                                $st_val,
                                $ctrl,
                                $record['system_unit'] ?? '',
                                $record['system_unit_sn'] ?? '',
                                $record['monitor'] ?? '',
                                $record['monitor_sn'] ?? '',
                                $record['mouse'] ?? '',
                                $record['mouse_sn'] ?? '',
                                $record['keyboard'] ?? '',
                                $record['keyboard_sn'] ?? '',
                                $record['printer'] ?? '',
                                $record['printer_sn'] ?? '',
                                $record['scanner'] ?? '',
                                $record['scanner_sn'] ?? '',
                                $record['avr_ups'] ?? '',
                                $record['avr_ups_sn'] ?? '',
                                $record['processor'] ?? '',
                                $record['memory'] ?? '',
                                $record['storage'] ?? '',
                                $record['os'] ?? '',
                                $record['os_product_key'] ?? '',
                                $lic_val,
                                $record['microsoft_office'] ?? '',
                                $record['ms_office_email'] ?? '',
                                $record['ip_address'] ?? '',
                                $record['mac_address'] ?? '',
                                $ep_val,
                                $fw_val,
                                $record['checked_by'] ?? '',
                                $record['encoded_by'] ?? '',
                                $record['remarks'] ?? ''
                            ]);
                            $imported++;
                        }

                        if (!empty($record['ip_address'])) {
                            syncSatelliteComputerIpToIpModule($pdo, $MODULE_SLUG, $record['ip_address'], $record['mac_address'] ?? '', $ctrl, $record['department'] ?? '', $record['department'] ?? '', null, $record['end_user'] ?? '');
                        }
                    } catch (Exception $e) {
                        $skipped++;
                    }
                }
                if (!$is_xlsx) fclose($handle);

                $msg_parts = ["Imported $imported new computers"];
                if ($updated > 0) $msg_parts[] = "$updated existing computers updated";
                if ($skipped > 0) $msg_parts[] = "$skipped records skipped";
                $success_msg = implode(', ', $msg_parts) . '.';
                logAudit($pdo, 'import_csv', "[$MODULE_LABEL] Imported $imported new computers, updated $updated existing computers", 'computer');
            }
        } else {
            $error_msg = 'Unable to open uploaded CSV file.';
        }
    }
}

// â”€â”€ Add â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_computer') {
    $encoded_by = trim($_POST['encoded_by'] ?? '');
    $checked_by = trim($_POST['checked_by'] ?? '');
    if (empty($encoded_by) || empty($checked_by)) {
        $error_msg = "Error: 'Encoded By' and 'Checked By' are required fields.";
    } else {
        try {
            $printer_val = isset($_POST['printer']) && is_array($_POST['printer']) ? implode(', ', $_POST['printer']) : ($_POST['printer'] ?? '');
            $scanner_val = isset($_POST['scanner']) && is_array($_POST['scanner']) ? implode(', ', $_POST['scanner']) : ($_POST['scanner'] ?? '');
            $avr_ups_val = isset($_POST['avr_ups']) && is_array($_POST['avr_ups']) ? implode(', ', $_POST['avr_ups']) : ($_POST['avr_ups'] ?? '');
            $stmt = $pdo->prepare("INSERT INTO $MODULE_TABLE (department, end_user, mr_par, status, control_number, system_unit, system_unit_sn, monitor, monitor_sn, mouse, mouse_sn, keyboard, keyboard_sn, printer, printer_sn, scanner, scanner_sn, avr_ups, avr_ups_sn, processor, memory, storage, os, os_product_key, license, microsoft_office, ms_office_email, ip_address, mac_address, endpoint_secure, firewall, checked_by, encoded_by, remarks, remarks_date) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([
                $_POST['department'] ?? '',
                $_POST['end_user'] ?? '',
                $_POST['mr_par'] ?? '',
                $_POST['status'] ?? 'Working',
                $_POST['control_number'] ?? '',
                $_POST['system_unit'] ?? '',
                $_POST['system_unit_sn'] ?? '',
                $_POST['monitor'] ?? '',
                $_POST['monitor_sn'] ?? '',
                $_POST['mouse'] ?? '',
                $_POST['mouse_sn'] ?? '',
                $_POST['keyboard'] ?? '',
                $_POST['keyboard_sn'] ?? '',
                $printer_val,
                $_POST['printer_sn'] ?? '',
                $scanner_val,
                $_POST['scanner_sn'] ?? '',
                $avr_ups_val,
                $_POST['avr_ups_sn'] ?? '',
                $_POST['processor'] ?? '',
                $_POST['memory'] ?? '',
                $_POST['storage'] ?? '',
                $_POST['os'] ?? '',
                $_POST['os_product_key'] ?? '',
                $_POST['license'] ?? 'N',
                $_POST['microsoft_office'] ?? '',
                $_POST['ms_office_email'] ?? '',
                $_POST['ip_address'] ?? '',
                $_POST['mac_address'] ?? '',
                $_POST['endpoint_secure'] ?? 'N',
                $_POST['firewall'] ?? 'N',
                $checked_by,
                $encoded_by,
                $_POST['remarks'] ?? '',
                !empty($_POST['remarks_date']) ? $_POST['remarks_date'] : null,
            ]);
            logAudit($pdo, 'add_computer', "[$MODULE_LABEL] Added computer control#: " . ($_POST['control_number'] ?? ''), 'computer');
            syncSatelliteComputerIpToIpModule($pdo, $MODULE_SLUG, $_POST['ip_address'] ?? '', $_POST['mac_address'] ?? '', $_POST['control_number'] ?? '', $_POST['department'] ?? '', $_POST['department'] ?? '', null, $_POST['end_user'] ?? '');
            $success_msg = "Computer added successfully.";
        } catch (Exception $e) {
            $error_msg = hsnmSafeError($e, 'Error adding computer');
        }
    }
}

// â”€â”€ Edit â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit_computer') {
    $encoded_by = trim($_POST['encoded_by'] ?? '');
    $checked_by = trim($_POST['checked_by'] ?? '');
    if (empty($encoded_by) || empty($checked_by)) {
        $error_msg = "Error: 'Encoded By' and 'Checked By' are required fields.";
    } else {
        try {
            $snap = $pdo->prepare("SELECT ip_address, control_number FROM $MODULE_TABLE WHERE id = ?");
            $snap->execute([$_POST['id']]);
            $old_comp = $snap->fetch(PDO::FETCH_ASSOC) ?: [];
            $printer_val = isset($_POST['printer']) && is_array($_POST['printer']) ? implode(', ', $_POST['printer']) : ($_POST['printer'] ?? '');
            $scanner_val = isset($_POST['scanner']) && is_array($_POST['scanner']) ? implode(', ', $_POST['scanner']) : ($_POST['scanner'] ?? '');
            $avr_ups_val = isset($_POST['avr_ups']) && is_array($_POST['avr_ups']) ? implode(', ', $_POST['avr_ups']) : ($_POST['avr_ups'] ?? '');
            $stmt = $pdo->prepare("UPDATE $MODULE_TABLE SET department=?,end_user=?,mr_par=?,status=?,control_number=?,system_unit=?,system_unit_sn=?,monitor=?,monitor_sn=?,mouse=?,mouse_sn=?,keyboard=?,keyboard_sn=?,printer=?,printer_sn=?,scanner=?,scanner_sn=?,avr_ups=?,avr_ups_sn=?,processor=?,memory=?,storage=?,os=?,os_product_key=?,license=?,microsoft_office=?,ms_office_email=?,ip_address=?,mac_address=?,endpoint_secure=?,firewall=?,checked_by=?,encoded_by=?,remarks=?,remarks_date=? WHERE id=?");
            $stmt->execute([
                $_POST['department'] ?? '',
                $_POST['end_user'] ?? '',
                $_POST['mr_par'] ?? '',
                $_POST['status'] ?? 'Working',
                $_POST['control_number'] ?? '',
                $_POST['system_unit'] ?? '',
                $_POST['system_unit_sn'] ?? '',
                $_POST['monitor'] ?? '',
                $_POST['monitor_sn'] ?? '',
                $_POST['mouse'] ?? '',
                $_POST['mouse_sn'] ?? '',
                $_POST['keyboard'] ?? '',
                $_POST['keyboard_sn'] ?? '',
                $printer_val,
                $_POST['printer_sn'] ?? '',
                $scanner_val,
                $_POST['scanner_sn'] ?? '',
                $avr_ups_val,
                $_POST['avr_ups_sn'] ?? '',
                $_POST['processor'] ?? '',
                $_POST['memory'] ?? '',
                $_POST['storage'] ?? '',
                $_POST['os'] ?? '',
                $_POST['os_product_key'] ?? '',
                $_POST['license'] ?? 'N',
                $_POST['microsoft_office'] ?? '',
                $_POST['ms_office_email'] ?? '',
                $_POST['ip_address'] ?? '',
                $_POST['mac_address'] ?? '',
                $_POST['endpoint_secure'] ?? 'N',
                $_POST['firewall'] ?? 'N',
                $checked_by,
                $encoded_by,
                $_POST['remarks'] ?? '',
                !empty($_POST['remarks_date']) ? $_POST['remarks_date'] : null,
                $_POST['id'],
            ]);
            logAudit($pdo, 'update_computer', "[$MODULE_LABEL] Updated computer ID: " . ($_POST['id'] ?? '') . " control#: " . ($_POST['control_number'] ?? ''), 'computer', $_POST['id']);
            syncSatelliteComputerIpToIpModule($pdo, $MODULE_SLUG, $_POST['ip_address'] ?? '', $_POST['mac_address'] ?? '', $_POST['control_number'] ?? '', $_POST['department'] ?? '', $_POST['department'] ?? '', $old_comp['ip_address'] ?? null, $_POST['end_user'] ?? '');
            $success_msg = "Computer updated successfully.";
        } catch (Exception $e) {
            $error_msg = hsnmSafeError($e, 'Error updating computer');
        }
    }
}

// â”€â”€ Delete â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_computer') {
    try {
        $id = $_POST['id'];
        $del_snap = $pdo->prepare("SELECT ip_address, control_number FROM $MODULE_TABLE WHERE id = ?");
        $del_snap->execute([$id]);
        $del_comp = $del_snap->fetch(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("DELETE FROM $MODULE_TABLE WHERE id = ?");
        $stmt->execute([$id]);
        if ($del_comp && !empty($del_comp['ip_address'])) {
            releaseSatelliteComputerIp($pdo, $MODULE_SLUG, $del_comp['control_number'] ?? '', $del_comp['ip_address'] ?? '');
        }
        logAudit($pdo, 'delete_computer', "[$MODULE_LABEL] Deleted computer ID: $id", 'computer', $id);
        $success_msg = "Computer deleted successfully.";
    } catch (Exception $e) {
        $error_msg = hsnmSafeError($e, 'Error deleting computer');
    }
}

if ($isAjax && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $ok = empty($error_msg);
    $total_c = (int)($pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE")->fetchColumn() ?: 0);
    $work_c  = (int)($pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE status = 'Working' OR status IS NULL OR status = ''")->fetchColumn() ?: 0);
    $maint_c = (int)($pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE status = 'Maintenance'")->fetchColumn() ?: 0);
    $ip_c    = (int)($pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE ip_address IS NOT NULL AND ip_address != ''")->fetchColumn() ?: 0);
    echo json_encode([
        'ok' => $ok,
        'message' => $ok ? ($success_msg ?: 'Saved successfully.') : $error_msg,
        'stats' => ['total' => $total_c, 'working' => $work_c, 'maint' => $maint_c, 'with_ip' => $ip_c],
    ]);
    exit;
}

// â”€â”€ Fetch / Filters / Pagination â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$search_term      = trim($_GET['search'] ?? '');
if (strpos($search_term, ':') !== false) {
    $search_term = str_replace(':', '-', $search_term);
}
$status_filter    = $_GET['status']     ?? 'All';
$sort_by          = $_GET['sort']       ?? 'id_desc';
$page             = max(1, (int)($_GET['page']  ?? 1));
$limit_param      = $_GET['limit']      ?? '15';
$limit            = ($limit_param === 'all') ? 999999 : (int)$limit_param;
$offset           = ($page - 1) * $limit;

$where_clauses = ['1=1'];
$params = [];

if ($search_term) {
    $where_clauses[] = "(control_number ILIKE ? OR end_user ILIKE ? OR department ILIKE ? OR ip_address ILIKE ? OR mac_address ILIKE ? OR system_unit ILIKE ? OR processor ILIKE ? OR mr_par ILIKE ? OR remarks ILIKE ?)";
    $sp = "%$search_term%";
    for ($i = 0; $i < 9; $i++) $params[] = $sp;
}
if ($status_filter !== 'All' && !empty($status_filter)) {
    $where_clauses[] = "status = ?";
    $params[] = $status_filter;
}

$where_sql = implode(' AND ', $where_clauses);
$order_by = match($sort_by) {
    'id_asc'    => 'id ASC',
    'user_asc'  => 'end_user ASC',
    'user_desc' => 'end_user DESC',
    'dept_asc'  => 'department ASC',
    'dept_desc' => 'department DESC',
    default     => 'id DESC',
};

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM $MODULE_TABLE WHERE $where_sql");
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();
$total_pages = ceil($total_items / $limit);
$page_params = "&search=" . urlencode($search_term) . "&status=" . urlencode($status_filter) . "&sort=" . urlencode($sort_by) . "&limit=" . urlencode($limit_param);

$stmt = $pdo->prepare("SELECT * FROM $MODULE_TABLE WHERE $where_sql ORDER BY $order_by LIMIT $limit OFFSET $offset");
$stmt->execute($params);
$computers = $stmt->fetchAll();

$total_computers = (int)($pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE")->fetchColumn() ?: 0);
$working_count = (int)($pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE status = 'Working' OR status IS NULL OR status = ''")->fetchColumn() ?: 0);
$maint_count = (int)($pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE status = 'Maintenance'")->fetchColumn() ?: 0);
$with_ip_count = (int)($pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE ip_address IS NOT NULL AND ip_address != ''")->fetchColumn() ?: 0);

$departments = $pdo->query("SELECT DISTINCT department FROM $MODULE_TABLE WHERE department IS NOT NULL AND department != '' ORDER BY department")->fetchAll(PDO::FETCH_COLUMN);

$staff_users = $pdo->query("SELECT full_name FROM users WHERE username NOT IN ('Editor_Test','Viewer_Test','admin') AND full_name IS NOT NULL AND TRIM(full_name) != '' ORDER BY full_name")->fetchAll(PDO::FETCH_COLUMN);

$printer_options = ['MAGICCARD D ID','CANON PIXMA G1010','CANON PIXMA G2010','CANON PIXMA G3010','CANON LBP 2900','CANON LBP 6030','EPSON LX-310','EPSON LQ-310','EPSON L120','EPSON L121','EPSON L220','EPSON L360','EPSON L565','EPSON L3110','EPSON L3210','EPSON L4150','EPSON L5190','EPSON L5290','EPSON L8050','EPSON L805','EPSON L15150','EPSON L18150','HP LASERJET M428FDN','HP SMART TANK 500','BROTHER DCP-T420W','BROTHER DCP-T700W','BROTHER MFC-T810W','ZEBRA GC420T'];
$scanner_options = ['HP SCANJET PRO 4500 FNW1','HP SCANJET PRO 4600 FNW1','HP SCANJET PRO N4000 SNW1','HP SCANJET PRO N4000 S4','HP SCANJET PRO 7000 S3','HP SCANJET PRO 3000 S4','HP SCANJET PRO 3000 S3','HP SCANJET PRO 2000 S2','HP LASERJET PRO N4500','HP SMART TANK 500','CANON LIDE 110','CANON PIXMA G1010','CANON PIXMA G2010','CANON PIXMA G3010','EPSON ES-60W','EPSON L565','EPSON L3110','EPSON L3210','EPSON L4150','EPSON L5190','EPSON L5290','EPSON L8050','EPSON L15150','EPSON L18150','BROTHER DCP-T420W','BROTHER DCP-T700W','BROTHER MFC-T810W'];
$avr_ups_options = ['APC','AWD','DELKIN AVR','EATON','ECO POWER','GENERIC AVR','ICUTE AVR','INTEX','KEBOS','KSTAR','LOGIC SUPREME','MICROPULSE','PANTHER AVR','PAWERGUARD PLUS','PROTEC AVR','SECURE AVR','SOLOMEC','STAVOL AVR'];

$page_title = "$MODULE_LABEL Computer Inventory";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
require __DIR__ . '/../computers/_satellite_comp_workspace.php';
