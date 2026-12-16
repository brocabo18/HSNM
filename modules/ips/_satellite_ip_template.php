<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(403); exit('Forbidden'); }
/**
 * Shared Satellite IP Address Module Controller & View Template
 * Included by:
 *   - modules/ips_jasmc_st/index.php
 *   - modules/ips_jasmc_vt/index.php
 *   - modules/ips_doh_jbl_cmc/index.php
 *
 * Required variables from caller:
 *   $MODULE_TABLE     - e.g. 'ips_jasmc_st'
 *   $MODULE_LABEL     - e.g. 'JASMC-ST'
 *   $MODULE_FULL_NAME - e.g. 'JASMC &mdash; Sto. Tomas'
 *   $MODULE_SLUG      - e.g. 'ips_jasmc_st'
 *   $SATELLITE_KEY    - e.g. 'jasmc_st'
 *   $MODULE_PATH      - e.g. BASE_URL . '/modules/ips_jasmc_st/'
 *   $COMPUTERS_TABLE  - e.g. 'computers_jasmc_st'
 *   $COMPUTERS_PATH   - e.g. BASE_URL . '/modules/jasmc_st/'
 */

if (!defined('BASE_URL')) {
    exit('Direct access not permitted.');
}

// ── 1. Excel Export (.xlsx) ───────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    try {
        $stmt = $pdo->prepare("SELECT * FROM $MODULE_TABLE ORDER BY id ASC");
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $xmlEsc = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $sharedStrings = [];
        $ssi = function(string $s) use (&$sharedStrings): int {
            $key = array_search($s, $sharedStrings, true);
            if ($key === false) { $sharedStrings[] = $s; $key = count($sharedStrings) - 1; }
            return $key;
        };

        $headers = ['Department', 'Location', 'IP Address', 'MAC Address', 'Hostname', 'Control Number', 'End User / OM Name', 'Status', 'Device Type', 'Description', 'Remarks', 'Last Seen'];
        $cols = ['A','B','C','D','E','F','G','H','I','J','K','L'];

        $rows = [];
        $headerRow = [];
        foreach ($headers as $h) { $headerRow[] = ['t'=>'s','v'=>$ssi($h)]; }
        $rows[] = $headerRow;

        foreach ($items as $item) {
            $rows[] = [
                ['t'=>'s','v'=>$ssi($item['department']     ?? '')],
                ['t'=>'s','v'=>$ssi($item['location']       ?? '')],
                ['t'=>'s','v'=>$ssi($item['ip_address']     ?? '')],
                ['t'=>'s','v'=>$ssi($item['mac_address']    ?? '')],
                ['t'=>'s','v'=>$ssi($item['hostname']       ?? '')],
                ['t'=>'s','v'=>$ssi($item['control_number'] ?? '')],
                ['t'=>'s','v'=>$ssi($item['om_name']        ?? '')],
                ['t'=>'s','v'=>$ssi($item['status']         ?? '')],
                ['t'=>'s','v'=>$ssi($item['device_type']    ?? '')],
                ['t'=>'s','v'=>$ssi($item['description']    ?? '')],
                ['t'=>'s','v'=>$ssi($item['remarks']        ?? '')],
                ['t'=>'s','v'=>$ssi($item['last_seen']      ?? '')],
            ];
        }

        $sheetXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        $sheetXml .= '<sheetData>';
        foreach ($rows as $ri => $row) {
            $rIdx = $ri + 1;
            $sheetXml .= "<row r=\"$rIdx\">";
            foreach ($row as $ci => $cell) {
                $ref = $cols[$ci] . $rIdx;
                $sheetXml .= "<c r=\"$ref\" t=\"s\"><v>{$cell['v']}</v></c>";
            }
            $sheetXml .= '</row>';
        }
        $sheetXml .= '</sheetData></worksheet>';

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
        $workbookXml .= '<sheets><sheet name="'.$MODULE_LABEL.' IPs" sheetId="1" r:id="rId1"/></sheets></workbook>';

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

        $tmpFile = tempnam(sys_get_temp_dir(), 'ips_') . '.xlsx';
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

        $filename = strtolower($MODULE_LABEL) . '_ips_export_' . date('Y-m-d_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        header('Content-Length: ' . filesize($tmpFile));
        readfile($tmpFile);
        unlink($tmpFile);
        exit;
    } catch (Exception $e) {
        header('HTTP/1.1 500 Internal Server Error');
        echo 'Export error: ' . htmlspecialchars($e->getMessage());
        exit;
    }
}

// ── 3. CSV Export (.csv) ──────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    try {
        $stmt = $pdo->prepare("SELECT * FROM $MODULE_TABLE ORDER BY id ASC");
        $stmt->execute();
        $ips = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $filename = strtolower($MODULE_LABEL) . '_ips_export_' . date('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $output = fopen('php://output', 'w');
        fputs($output, "\xEF\xBB\xBF");
        fputcsv($output, ['ID', 'Department', 'Location', 'IP Address', 'MAC Address', 'Hostname', 'Control Number', 'End User', 'Status', 'Device Type', 'Description', 'Remarks', 'Last Seen']);

        foreach ($ips as $ip) {
            fputcsv($output, [
                $ip['id'],
                $ip['department']     ?? '',
                $ip['location']       ?? '',
                $ip['ip_address']     ?? '',
                $ip['mac_address']    ?? '',
                $ip['hostname']       ?? '',
                $ip['control_number'] ?? '',
                $ip['om_name']        ?? '',
                $ip['status']         ?? '',
                $ip['device_type']    ?? '',
                $ip['description']    ?? '',
                $ip['remarks']        ?? '',
                $ip['last_seen']      ?? '',
            ]);
        }
        fclose($output);
        exit;
    } catch (Exception $e) {
        header('HTTP/1.1 500 Internal Server Error');
        echo 'Export error: ' . htmlspecialchars($e->getMessage());
        exit;
    }
}

// ── 4. CSV Template Download ──────────────────────────────────────────────────
if (isset($_GET['download_template']) && $_GET['download_template'] === 'csv') {
    $tpl_headers = ['IP Address','MAC Address','Hostname','Control Number','Department','Location','End User','Status','Device Type','Description','Remarks'];
    $tpl_sample  = [
        '192.170.10.100','00-1A-2B-3C-4D-5E','SATELLITE-PC01',$MODULE_LABEL.'-PC01',
        $MODULE_LABEL.' / ADMIN',$MODULE_LABEL.' GF','Juan Dela Cruz','active','Workstation','Admin PC','In service'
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
    $tpl_sxml.='<dataValidations count="2">';
    $tpl_sxml.='<dataValidation type="list" allowBlank="1" showDropDown="0" showErrorMessage="1" errorTitle="Invalid Status" error="Select a valid status." sqref="H2:H1001"><formula1>'.$tpl_xmlEsc('"'.implode(',',['active','available','offline','maintenance','reserved']).'"').'</formula1></dataValidation>';
    $tpl_sxml.='<dataValidation type="list" allowBlank="1" showDropDown="0" showErrorMessage="1" errorTitle="Invalid Device Type" error="Select a device type." sqref="I2:I1001"><formula1>'.$tpl_xmlEsc('"'.implode(',',['Workstation','Laptop','Printer','Server','Switch','Router','IP Phone','CCTV','Other']).'"').'</formula1></dataValidation>';
    $tpl_sxml.='</dataValidations>';
    $tpl_sxml.='</worksheet>';
    $tpl_ssxml='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($tpl_ss).'" uniqueCount="'.count($tpl_ss).'">'; foreach($tpl_ss as $s) $tpl_ssxml.='<si><t xml:space="preserve">'.$tpl_xmlEsc($s).'</t></si>'; $tpl_ssxml.='</sst>';
    $tpl_styles='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs></styleSheet>';
    $tpl_wb='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="IP Template" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $tpl_wbr='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $tpl_rr='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    $tpl_ct='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';
    $tpl_tmp=tempnam(sys_get_temp_dir(),'$SATELLITE_KEY_tpl_').'.xlsx'; $tpl_z=new ZipArchive(); $tpl_z->open($tpl_tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE);
    $tpl_z->addFromString('[Content_Types].xml',$tpl_ct); $tpl_z->addFromString('_rels/.rels',$tpl_rr);
    $tpl_z->addFromString('xl/workbook.xml',$tpl_wb); $tpl_z->addFromString('xl/_rels/workbook.xml.rels',$tpl_wbr);
    $tpl_z->addFromString('xl/worksheets/sheet1.xml',$tpl_sxml); $tpl_z->addFromString('xl/sharedStrings.xml',$tpl_ssxml);
    $tpl_z->addFromString('xl/styles.xml',$tpl_styles); $tpl_z->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'.$SATELLITE_KEY.'_ips_import_template.xlsx"');
    header('Content-Length: '.filesize($tpl_tmp)); readfile($tpl_tmp); unlink($tpl_tmp); exit;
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

// ── 5. AJAX Ping Handler ──────────────────────────────────────────────────────
if (isset($_GET['ajax_ping'])) {
    header('Content-Type: application/json');
    $ip = trim($_GET['ajax_ping']);
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid IP address']);
        exit;
    }
    // Ping (OS-aware)
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        $cmd = "ping -n 1 -w 1000 " . escapeshellarg($ip);
    } else {
        $cmd = "ping -c 1 -W 1 " . escapeshellarg($ip);
    }
    exec($cmd, $ping_output, $ping_result);
    $is_online = ($ping_result === 0);

    // Update status in satellite table
    if ($is_online) {
        $up = $pdo->prepare("UPDATE $MODULE_TABLE SET status = 'active', last_seen = NOW() WHERE ip_address = ?");
        $up->execute([$ip]);
    } else {
        $up = $pdo->prepare("UPDATE $MODULE_TABLE SET status = CASE WHEN status = 'available' THEN 'available' ELSE 'offline' END WHERE ip_address = ?");
        $up->execute([$ip]);
    }
    echo json_encode([
        'status'  => 'success',
        'online'  => $is_online,
        'ip'      => $ip,
        'message' => $is_online ? "IP $ip is ONLINE" : "IP $ip is OFFLINE / unreachable"
    ]);
    exit;
}

// ── 6. Form Handlers (POST) ───────────────────────────────────────────────────
$success_msg = $error_msg = '';
$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_POST['ajax']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_msg = "Security validation failed. Please refresh the page and try again.";
    } elseif ($_POST['action'] === 'add_ip') {
        $ip_addr   = trim($_POST['ip_address'] ?? '');
        $mac_addr  = strtoupper(str_replace(':', '-', trim($_POST['mac_address'] ?? '')));
        $hostname  = trim($_POST['hostname'] ?? '');
        $control_num = trim($_POST['control_number'] ?? '');
        $dept      = trim($_POST['department'] ?? '');
        $loc       = trim($_POST['location'] ?? '');
        $om_name   = trim($_POST['om_name'] ?? '');
        $status    = trim($_POST['status'] ?? 'available');
        $dev_type  = trim($_POST['device_type'] ?? 'Workstation');
        $desc      = trim($_POST['description'] ?? '');
        $remarks   = trim($_POST['remarks'] ?? '');

        if (empty($ip_addr) || !filter_var($ip_addr, FILTER_VALIDATE_IP)) {
            $error_msg = "Please enter a valid IPv4 address.";
        } else {
            // Check uniqueness in satellite table
            $check = $pdo->prepare("SELECT COUNT(*) FROM $MODULE_TABLE WHERE ip_address = ?");
            $check->execute([$ip_addr]);
            if ($check->fetchColumn() > 0) {
                $error_msg = "IP Address $ip_addr already exists in $MODULE_LABEL IP inventory.";
            } else {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO $MODULE_TABLE (
                            ip_address, mac_address, hostname, control_number, department, location, om_name, status, device_type, description, remarks, last_seen
                        ) VALUES (
                            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()
                        )
                    ");
                    $stmt->execute([$ip_addr, $mac_addr, $hostname, $control_num, $dept, $loc, $om_name, $status, $dev_type, $desc, $remarks]);

                    // Sync to Satellite Computer Inventory if control number provided
                    if (!empty($control_num)) {
                        $comp_check = $pdo->prepare("SELECT id FROM $COMPUTERS_TABLE WHERE control_number = ? LIMIT 1");
                        $comp_check->execute([$control_num]);
                        $comp_id = $comp_check->fetchColumn();
                        if ($comp_id) {
                            $comp_up = $pdo->prepare("UPDATE $COMPUTERS_TABLE SET ip_address = ?, mac_address = CASE WHEN ? != '' THEN ? ELSE mac_address END WHERE id = ?");
                            $comp_up->execute([$ip_addr, $mac_addr, $mac_addr, $comp_id]);
                        }
                    }

                    logAudit($pdo, 'add_satellite_ip', "[$MODULE_LABEL] Added IP $ip_addr (Ctrl: $control_num, Status: $status, Type: $dev_type)", 'satellite_ip');
                    $success_msg = "IP address $ip_addr added successfully.";
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error adding IP');
                }
            }
        }
    } elseif ($_POST['action'] === 'edit_ip') {
        $id        = (int)($_POST['id'] ?? 0);
        $ip_addr   = trim($_POST['ip_address'] ?? '');
        $mac_addr  = strtoupper(str_replace(':', '-', trim($_POST['mac_address'] ?? '')));
        $hostname  = trim($_POST['hostname'] ?? '');
        $control_num = trim($_POST['control_number'] ?? '');
        $dept      = trim($_POST['department'] ?? '');
        $loc       = trim($_POST['location'] ?? '');
        $om_name   = trim($_POST['om_name'] ?? '');
        $status    = trim($_POST['status'] ?? 'available');
        $dev_type  = trim($_POST['device_type'] ?? 'Workstation');
        $desc      = trim($_POST['description'] ?? '');
        $remarks   = trim($_POST['remarks'] ?? '');

        if (!$id || empty($ip_addr) || !filter_var($ip_addr, FILTER_VALIDATE_IP)) {
            $error_msg = "Invalid IP ID or address.";
        } else {
            // Check uniqueness if IP changed
            $check = $pdo->prepare("SELECT id FROM $MODULE_TABLE WHERE ip_address = ? AND id != ?");
            $check->execute([$ip_addr, $id]);
            if ($check->fetchColumn()) {
                $error_msg = "IP Address $ip_addr is already in use by another record.";
            } else {
                try {
                    $old_stmt = $pdo->prepare("SELECT * FROM $MODULE_TABLE WHERE id = ?");
                    $old_stmt->execute([$id]);
                    $old_row = $old_stmt->fetch(PDO::FETCH_ASSOC);

                    $stmt = $pdo->prepare("
                        UPDATE $MODULE_TABLE SET
                            ip_address     = ?,
                            mac_address    = ?,
                            hostname       = ?,
                            control_number = ?,
                            department     = ?,
                            location       = ?,
                            om_name        = ?,
                            status         = ?,
                            device_type    = ?,
                            description    = ?,
                            remarks        = ?,
                            last_seen      = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$ip_addr, $mac_addr, $hostname, $control_num, $dept, $loc, $om_name, $status, $dev_type, $desc, $remarks, $id]);

                    // Sync to Satellite Computer Inventory if control number exists
                    if (!empty($control_num)) {
                        $comp_check = $pdo->prepare("SELECT id FROM $COMPUTERS_TABLE WHERE control_number = ? LIMIT 1");
                        $comp_check->execute([$control_num]);
                        $comp_id = $comp_check->fetchColumn();
                        if ($comp_id) {
                            $comp_up = $pdo->prepare("UPDATE $COMPUTERS_TABLE SET ip_address = ?, mac_address = CASE WHEN ? != '' THEN ? ELSE mac_address END WHERE id = ?");
                            $comp_up->execute([$ip_addr, $mac_addr, $mac_addr, $comp_id]);
                        }
                    }

                    logAudit($pdo, 'edit_satellite_ip', "[$MODULE_LABEL] Updated IP $ip_addr (ID: $id, Ctrl: $control_num, Status: $status, Type: $dev_type)", 'satellite_ip', $id);
                    $success_msg = "IP address $ip_addr updated successfully.";
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error updating IP');
                }
            }
        }
    } elseif ($_POST['action'] === 'delete_ip') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            try {
                $stmt = $pdo->prepare("SELECT ip_address, control_number FROM $MODULE_TABLE WHERE id = ?");
                $stmt->execute([$id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($row) {
                    $pdo->prepare("DELETE FROM $MODULE_TABLE WHERE id = ?")->execute([$id]);

                    // Release in computer table if it held this IP
                    if (!empty($row['control_number'])) {
                        $pdo->prepare("UPDATE $COMPUTERS_TABLE SET ip_address = NULL WHERE control_number = ? AND ip_address = ?")
                            ->execute([$row['control_number'], $row['ip_address']]);
                    }

                    logAudit($pdo, 'delete_satellite_ip', "[$MODULE_LABEL] Deleted IP {$row['ip_address']} (ID: $id)", 'satellite_ip', $id);
                    $success_msg = "IP address {$row['ip_address']} deleted successfully.";
                }
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error deleting IP');
            }
        }
    } elseif ($_POST['action'] === 'batch_delete') {
        $ids = array_filter(array_map('intval', explode(',', $_POST['selected_ids'] ?? '')));
        if (!empty($ids)) {
            try {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $del_stmt = $pdo->prepare("DELETE FROM $MODULE_TABLE WHERE id IN ($ph)");
                $del_stmt->execute($ids);
                $count = $del_stmt->rowCount();
                logAudit($pdo, 'batch_delete_satellite_ip', "[$MODULE_LABEL] Bulk deleted $count IPs", 'satellite_ip');
                $success_msg = "Successfully deleted $count IP addresses.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error deleting selected IPs');
            }
        }
    } elseif ($_POST['action'] === 'batch_update_status') {
        $ids = array_filter(array_map('intval', explode(',', $_POST['selected_ids'] ?? '')));
        $new_status = trim($_POST['batch_status'] ?? '');
        if (!empty($ids) && in_array($new_status, ['active', 'available', 'offline', 'maintenance', 'reserved'])) {
            try {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $params = array_merge([$new_status], $ids);
                $up_stmt = $pdo->prepare("UPDATE $MODULE_TABLE SET status = ?, last_seen = NOW() WHERE id IN ($ph)");
                $up_stmt->execute($params);
                $count = $up_stmt->rowCount();
                logAudit($pdo, 'batch_update_satellite_ip_status', "[$MODULE_LABEL] Updated status to $new_status for $count IPs", 'satellite_ip');
                $success_msg = "Updated status to " . ucfirst($new_status) . " for $count IP addresses.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error updating status');
            }
        }
    } elseif ($_POST['action'] === 'import_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
            $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
            if ($handle !== false) {
                // Strip UTF-8 BOM if present
                $bom = fread($handle, 3);
                if ($bom !== "\xEF\xBB\xBF") {
                    rewind($handle);
                }

                $header = fgetcsv($handle);
                if ($header !== false) {
                    $header_map = [];
                    foreach ($header as $idx => $col_name) {
                        $col_clean = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $col_name)));
                        $header_map[$col_clean] = $idx;
                    }

                    $imported = 0;
                    $updated = 0;
                    $skipped = 0;

                    while (($row = fgetcsv($handle)) !== false) {
                        if (empty(array_filter($row))) continue;

                        $get = fn($keys) => (function() use ($keys, $header_map, $row) {
                            foreach ((array)$keys as $k) {
                                if (isset($header_map[$k]) && isset($row[$header_map[$k]])) {
                                    return trim($row[$header_map[$k]]);
                                }
                            }
                            return '';
                        })();

                        $ip_val   = $get(['ip_address', 'ip', 'ipaddress']);
                        $mac_val  = strtoupper(str_replace(':', '-', $get(['mac_address', 'mac', 'macaddress'])));
                        $ctrl_val = $get(['control_number', 'control', 'control_no', 'control_id']);
                        $dept_val = $get(['department', 'dept']);
                        $loc_val  = $get(['location', 'loc']) ?: $dept_val;
                        $user_val = $get(['end_user', 'om_name', 'user_name', 'user', 'om']);
                        $host_val = $get(['hostname', 'host']);
                        $stat_val = strtolower($get(['status'])) ?: 'active';
                        $dev_val  = $get(['device_type', 'type']) ?: 'Workstation';
                        $desc_val = $get(['description', 'desc']);
                        $rem_val  = $get(['remarks', 'remark']);

                        if (empty($ip_val) || !filter_var($ip_val, FILTER_VALIDATE_IP)) {
                            $skipped++;
                            continue;
                        }

                        if (!in_array($stat_val, ['active', 'available', 'offline', 'maintenance', 'reserved'])) {
                            $stat_val = 'active';
                        }

                        try {
                            // Upsert into satellite table
                            $check = $pdo->prepare("SELECT id FROM $MODULE_TABLE WHERE ip_address = ?");
                            $check->execute([$ip_val]);
                            $existing_id = $check->fetchColumn();

                            if ($existing_id) {
                                $up = $pdo->prepare("
                                    UPDATE $MODULE_TABLE SET
                                        mac_address    = CASE WHEN ? != '' THEN ? ELSE mac_address END,
                                        hostname       = CASE WHEN ? != '' THEN ? ELSE hostname END,
                                        control_number = CASE WHEN ? != '' THEN ? ELSE control_number END,
                                        department     = CASE WHEN ? != '' THEN ? ELSE department END,
                                        location       = CASE WHEN ? != '' THEN ? ELSE location END,
                                        om_name        = CASE WHEN ? != '' THEN ? ELSE om_name END,
                                        status         = ?,
                                        device_type    = ?,
                                        description    = CASE WHEN ? != '' THEN ? ELSE description END,
                                        remarks        = CASE WHEN ? != '' THEN ? ELSE remarks END,
                                        last_seen      = NOW()
                                    WHERE id = ?
                                ");
                                $up->execute([
                                    $mac_val, $mac_val, $host_val, $host_val, $ctrl_val, $ctrl_val,
                                    $dept_val, $dept_val, $loc_val, $loc_val, $user_val, $user_val,
                                    $stat_val, $dev_val, $desc_val, $desc_val, $rem_val, $rem_val, $existing_id
                                ]);
                                $updated++;
                            } else {
                                $ins = $pdo->prepare("
                                    INSERT INTO $MODULE_TABLE (
                                        ip_address, mac_address, hostname, control_number, department, location, om_name, status, device_type, description, remarks, last_seen
                                    ) VALUES (
                                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()
                                    )
                                ");
                                $ins->execute([$ip_val, $mac_val, $host_val, $ctrl_val, $dept_val, $loc_val, $user_val, $stat_val, $dev_val, $desc_val, $rem_val]);
                                $imported++;
                            }

                            // Sync computer inventory if control number present
                            if (!empty($ctrl_val)) {
                                $comp_up = $pdo->prepare("UPDATE $COMPUTERS_TABLE SET ip_address = ?, mac_address = CASE WHEN ? != '' THEN ? ELSE mac_address END WHERE control_number = ?");
                                $comp_up->execute([$ip_val, $mac_val, $mac_val, $ctrl_val]);
                            }
                        } catch (Exception $e) {
                            $skipped++;
                        }
                    }
                    fclose($handle);
                    logAudit($pdo, 'import_satellite_csv', "[$MODULE_LABEL] Imported $imported new, updated $updated, skipped $skipped records", 'satellite_ip');
                    $success_msg = "CSV Processed: $imported new IPs imported, $updated updated" . ($skipped > 0 ? ", $skipped skipped" : "") . ".";
                }
            } else {
                $error_msg = "Unable to open uploaded CSV file.";
            }
        } else {
            $error_msg = "Please select a valid CSV file to upload.";
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        $satStats = [
            'total'     => (int)$pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE")->fetchColumn(),
            'active'    => (int)$pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE status = 'active'")->fetchColumn(),
            'available' => (int)$pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE status = 'available'")->fetchColumn(),
            'workstn'   => (int)$pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE device_type = 'Workstation'")->fetchColumn(),
            'offline'   => (int)$pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE status = 'offline'")->fetchColumn(),
        ];
        echo json_encode([
            'success' => empty($error_msg),
            'message' => $error_msg ?: ($success_msg ?: 'Action completed.'),
            'stats'   => $satStats,
        ]);
        exit;
    }
}

// ── 7. Filtering, Searching & Pagination ──────────────────────────────────────
$search      = trim($_GET['search'] ?? '');
if (strpos($search, ':') !== false) {
    $search = str_replace(':', '-', $search);
}
$status_f    = trim($_GET['status'] ?? 'All');
$dev_type_f  = trim($_GET['device_type'] ?? 'All');
$dept_f      = trim($_GET['department'] ?? 'All');
$sort_col    = trim($_GET['sort'] ?? 'id_asc');
$limit       = isset($_GET['limit']) ? ($_GET['limit'] === 'all' ? 1000 : max(5, (int)$_GET['limit'])) : 15;
$page        = max(1, (int)($_GET['page'] ?? 1));
$offset      = ($page - 1) * $limit;

$where_clauses = ['1=1'];
$params = [];

if ($search !== '') {
    $where_clauses[] = "(
        ip_address ILIKE ? OR 
        mac_address ILIKE ? OR 
        hostname ILIKE ? OR 
        control_number ILIKE ? OR 
        om_name ILIKE ? OR 
        department ILIKE ? OR 
        location ILIKE ? OR
        remarks ILIKE ?
    )";
    $term = "%$search%";
    for ($i = 0; $i < 8; $i++) $params[] = $term;
}

if ($status_f !== 'All') {
    $where_clauses[] = "status = ?";
    $params[] = $status_f;
}

if ($dev_type_f !== 'All') {
    $where_clauses[] = "device_type = ?";
    $params[] = $dev_type_f;
}

if ($dept_f !== 'All') {
    $where_clauses[] = "department = ?";
    $params[] = $dept_f;
}

$where_sql = implode(' AND ', $where_clauses);

// Sort order
$order_by = match ($sort_col) {
    'ip_asc'       => 'ip_address ASC',
    'ip_desc'      => 'ip_address DESC',
    'ctrl_asc'     => 'control_number ASC',
    'dept_asc'     => 'department ASC',
    'status_asc'   => 'status ASC',
    'last_seen'    => 'last_seen DESC NULLS LAST',
    'id_desc'      => 'id DESC',
    default        => 'id ASC',
};

// Total count matching query
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM $MODULE_TABLE WHERE $where_sql");
$count_stmt->execute($params);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages = max(1, ceil($total_records / $limit));

// Fetch records
$sql = "SELECT * FROM $MODULE_TABLE WHERE $where_sql ORDER BY $order_by LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Overall Stats for Cards
$stat_total     = (int)$pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE")->fetchColumn();
$stat_active    = (int)$pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE status = 'active'")->fetchColumn();
$stat_available = (int)$pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE status = 'available'")->fetchColumn();
$stat_offline   = (int)$pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE status = 'offline'")->fetchColumn();
$stat_workstn   = (int)$pdo->query("SELECT COUNT(*) FROM $MODULE_TABLE WHERE device_type = 'Workstation'")->fetchColumn();

// Unique departments for filter dropdown
$departments = $pdo->query("SELECT DISTINCT department FROM $MODULE_TABLE WHERE department IS NOT NULL AND department != '' ORDER BY department")->fetchAll(PDO::FETCH_COLUMN);

// ── 8. Render View ────────────────────────────────────────────────────────────
$page_title = "$MODULE_LABEL IP Addresses";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';

$satDeviceTypes = ['Workstation', 'Server', 'Printer', 'Switch', 'Router', 'Access Point', 'Other'];
$satStatuses = ['active' => 'Active', 'available' => 'Available', 'offline' => 'Offline', 'maintenance' => 'Maintenance', 'reserved' => 'Reserved'];
$inputClass = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
$monoInputClass = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md tabular-nums text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
?>

<main data-hsnm-workspace class="flex-1 min-w-0 p-gutter-lg overflow-y-auto custom-scrollbar flex flex-col gap-gutter-lg bg-light-background dark:bg-dark-background">
    <?php
    $active_ip_tab = $SATELLITE_KEY;
    require __DIR__ . '/../../includes/satellite_ip_tabs.php';
    ?>

    <!-- Header -->
    <header class="flex flex-wrap items-center justify-between gap-gutter-md">
        <div class="flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm flex-wrap">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary">SATELLITE IP</span>
                <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface"><?= $MODULE_LABEL ?> IP Address Inventory</h1>
            </div>
            <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant flex items-center gap-2 flex-wrap">
                <span>Satellite IP addresses for <?= $MODULE_FULL_NAME ?>.</span>
                <a href="<?= $COMPUTERS_PATH ?>" class="text-light-primary dark:text-dark-primary hover:underline font-label text-label-sm inline-flex items-center gap-1">
                    <span>View <?= $MODULE_LABEL ?> Computer Inventory</span>
                    <span class="material-symbols-outlined text-[14px]">arrow_forward</span>
                </a>
            </p>
        </div>
        <div class="no-print flex flex-wrap items-center gap-gutter-sm">
            <button type="button" onclick="toggleInlinePanel('addIpPanel')" aria-expanded="false" aria-controls="addIpPanel"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 font-label text-label-lg cursor-pointer">
                <span class="material-symbols-outlined text-title-md">add</span>
                <span>Add IP</span>
            </button>
            <button type="button" onclick="toggleInlinePanel('importIpPanel')" aria-expanded="false" aria-controls="importIpPanel"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                <span>Import CSV</span>
            </button>
            <a href="?export=excel"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">table_chart</span>
                <span>Export Excel</span>
            </a>
            <a href="?export=csv"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md">
                <span class="material-symbols-outlined text-title-md text-sky-500">download</span>
                <span>Export CSV</span>
            </a>
            <button type="button" onclick="window.print()"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                <span class="material-symbols-outlined text-title-md">print</span>
                <span>Print</span>
            </button>
        </div>
    </header>

    <?php if ($success_msg): ?>
        <div class="p-3 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary text-light-on-surface dark:text-dark-on-surface font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
                <span><?= htmlspecialchars($success_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md">error</span>
                <span><?= htmlspecialchars($error_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>
    <?php endif; ?>

    <!-- AJAX Toast -->
    <div id="ajax-toast" role="status" aria-live="polite" class="hidden items-center justify-between px-gutter-md py-2.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary no-print">
        <div class="flex items-center gap-gutter-sm min-w-0">
            <span id="ajax-toast-icon" class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary shrink-0">check_circle</span>
            <span id="ajax-toast-text" class="font-body text-body-md text-light-on-surface dark:text-dark-on-surface truncate"></span>
        </div>
        <button type="button" onclick="document.getElementById('ajax-toast').classList.add('hidden');document.getElementById('ajax-toast').classList.remove('flex');" class="ml-3 text-light-outline dark:text-dark-outline cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
    </div>

    <!-- Stats Cards -->
    <section data-hsnm-refresh="kpis" class="grid grid-cols-2 md:grid-cols-5 gap-gutter-md">
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total <?= $MODULE_LABEL ?> IPs</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">dns</span>
            </div>
            <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($stat_total) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Satellite inventory pool</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Active IPs</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
            </div>
            <span data-kpi="active" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($stat_active) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Assigned &amp; online</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Available IPs</span>
                <span class="material-symbols-outlined text-title-md text-sky-500">radio_button_unchecked</span>
            </div>
            <span data-kpi="available" class="font-headline text-headline-md tabular-nums text-sky-500"><?= number_format($stat_available) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Ready for assignment</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Workstations</span>
                <span class="material-symbols-outlined text-title-md text-indigo-400">computer</span>
            </div>
            <span data-kpi="workstn" class="font-headline text-headline-md tabular-nums text-indigo-400"><?= number_format($stat_workstn) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Connected workstations</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm col-span-2 md:col-span-1">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Offline / Other</span>
                <span class="material-symbols-outlined text-title-md text-light-outline dark:text-dark-outline">power_off</span>
            </div>
            <span data-kpi="offline" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($stat_offline) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Unreachable / maintenance</span>
        </div>
    </section>

    <!-- Inline AJAX Panel 1: Add IP -->
    <section id="addIpPanel" data-panel-group="sat-ips" aria-labelledby="inline-add-satip-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">add_circle</span>
                <h2 id="inline-add-satip-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Add <?= $MODULE_LABEL ?> IP Address</h2>
            </div>
            <button type="button" data-close-panel="addIpPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-title-md">close</span></button>
        </div>
        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="add_ip">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Address *</span>
                    <input type="text" name="ip_address" required placeholder="192.170.10.x" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">MAC Address</span>
                    <input type="text" name="mac_address" placeholder="00-11-22-33-44-55" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Control Number</span>
                    <input type="text" name="control_number" placeholder="<?= $MODULE_LABEL ?>-PC01" class="<?= $monoInputClass ?> uppercase">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Hostname</span>
                    <input type="text" name="hostname" placeholder="e.g. WORKSTATION-01" class="<?= $inputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-5 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Department</span>
                    <input type="text" name="department" placeholder="<?= $MODULE_LABEL ?> / ADMIN" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Location</span>
                    <input type="text" name="location" placeholder="<?= $MODULE_LABEL ?> GF" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">End User</span>
                    <input type="text" name="om_name" placeholder="Full name" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Device Type</span>
                    <select name="device_type" class="<?= $inputClass ?> cursor-pointer">
                        <?php foreach ($satDeviceTypes as $dt): ?><option value="<?= $dt ?>"><?= $dt ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Status</span>
                    <select name="status" class="<?= $inputClass ?> cursor-pointer">
                        <?php foreach ($satStatuses as $k => $v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>

            <label class="flex flex-col gap-gutter-xs">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Remarks</span>
                <textarea name="remarks" rows="2" placeholder="Optional notes..." class="<?= $inputClass ?> resize-y"></textarea>
            </label>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="addIpPanel" class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 font-label text-label-lg cursor-pointer">Add IP</button>
            </footer>
        </form>
    </section>

    <!-- Inline AJAX Panel 2: Edit IP -->
    <section id="editIpPanel" data-panel-group="sat-ips" data-inline-edit-panel aria-labelledby="inline-edit-satip-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">edit_square</span>
                <h2 id="inline-edit-satip-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit <?= $MODULE_LABEL ?> IP Address</h2>
            </div>
            <button type="button" data-close-panel="editIpPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-title-md">close</span></button>
        </div>
        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="edit_ip">
            <input type="hidden" name="id" id="edit_id">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Address *</span>
                    <input type="text" name="ip_address" id="edit_ip" required class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">MAC Address</span>
                    <input type="text" name="mac_address" id="edit_mac" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Control Number</span>
                    <input type="text" name="control_number" id="edit_ctrl" class="<?= $monoInputClass ?> uppercase">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Hostname</span>
                    <input type="text" name="hostname" id="edit_hostname" class="<?= $inputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-5 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Department</span>
                    <input type="text" name="department" id="edit_dept" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Location</span>
                    <input type="text" name="location" id="edit_loc" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">End User</span>
                    <input type="text" name="om_name" id="edit_user" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Device Type</span>
                    <select name="device_type" id="edit_dev_type" class="<?= $inputClass ?> cursor-pointer">
                        <?php foreach ($satDeviceTypes as $dt): ?><option value="<?= $dt ?>"><?= $dt ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Status</span>
                    <select name="status" id="edit_status" class="<?= $inputClass ?> cursor-pointer">
                        <?php foreach ($satStatuses as $k => $v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>

            <label class="flex flex-col gap-gutter-xs">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Remarks</span>
                <textarea name="remarks" id="edit_remarks" rows="2" class="<?= $inputClass ?> resize-y"></textarea>
            </label>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="editIpPanel" class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 font-label text-label-lg cursor-pointer">Save Changes</button>
            </footer>
        </form>
    </section>

    <!-- Inline AJAX Panel 3: Import CSV -->
    <section id="importIpPanel" data-panel-group="sat-ips" aria-labelledby="inline-import-satip-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-amber-500/60 p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                <h2 id="inline-import-satip-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Import <?= $MODULE_LABEL ?> IPs from CSV</h2>
            </div>
            <button type="button" data-close-panel="importIpPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-title-md">close</span></button>
        </div>
        <form method="POST" enctype="multipart/form-data" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="import_csv">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-gutter-md items-start">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Select CSV / XLSX File</span>
                    <input type="file" name="csv_file" accept=".csv,.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required
                        class="w-full text-body-sm text-light-on-surface-variant dark:text-dark-on-surface-variant file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-label-sm file:font-semibold file:bg-amber-500/15 file:text-amber-500 border border-light-outline-variant dark:border-dark-outline-variant rounded p-2 bg-light-surface-container dark:bg-dark-surface-container">
                </label>
                <div class="p-3 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-sm text-light-on-surface-variant dark:text-dark-on-surface-variant space-y-1">
                    <p class="font-label text-label-md text-light-on-surface dark:text-dark-on-surface">Supported Format</p>
                    <p>Standard IP Inventory or <?= $MODULE_LABEL ?> Computer Inventory CSV. Existing IPs are updated automatically.</p>
                    <a href="?download_template=csv" class="inline-flex items-center gap-1 font-label text-label-sm text-light-primary dark:text-dark-primary hover:underline pt-1">
                        <span class="material-symbols-outlined text-[15px]">download</span> Download Sample CSV Template
                    </a>
                </div>
            </div>
            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="importIpPanel" class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit" class="inline-flex items-center gap-gutter-xs px-gutter-lg py-2 rounded bg-amber-600 text-white hover:bg-amber-700 font-label text-label-lg cursor-pointer">
                    <span class="material-symbols-outlined text-title-md">upload</span> Upload &amp; Import
                </button>
            </footer>
        </form>
    </section>

    <!-- Control Bar -->
    <section class="no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-sm">
        <form method="GET" data-hsnm-filter-form class="flex flex-wrap items-center gap-gutter-sm">
            <div class="relative flex-1 min-w-60 flex items-center">
                <span class="material-symbols-outlined absolute left-3 text-title-md text-light-outline dark:text-dark-outline pointer-events-none">search</span>
                <input type="search" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search IP, MAC, Ctrl#, User, Dept..."
                    class="w-full pl-10 pr-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary">
            </div>

            <select name="status" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="All" <?= $status_f === 'All' ? 'selected' : '' ?>>All Status</option>
                <?php foreach ($satStatuses as $k => $v): ?>
                    <option value="<?= $k ?>" <?= $status_f === $k ? 'selected' : '' ?>><?= $v ?></option>
                <?php endforeach; ?>
            </select>

            <select name="device_type" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="All" <?= $dev_type_f === 'All' ? 'selected' : '' ?>>All Devices</option>
                <?php foreach ($satDeviceTypes as $dt): ?>
                    <option value="<?= $dt ?>" <?= $dev_type_f === $dt ? 'selected' : '' ?>><?= $dt ?></option>
                <?php endforeach; ?>
            </select>

            <?php if (!empty($departments)): ?>
                <select name="department" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer max-w-[180px]">
                    <option value="All" <?= $dept_f === 'All' ? 'selected' : '' ?>>All Depts</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= htmlspecialchars($d) ?>" <?= $dept_f === $d ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <select name="sort" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="id_asc" <?= $sort_col === 'id_asc' ? 'selected' : '' ?>>ID (Asc)</option>
                <option value="id_desc" <?= $sort_col === 'id_desc' ? 'selected' : '' ?>>ID (Desc)</option>
                <option value="ip_asc" <?= $sort_col === 'ip_asc' ? 'selected' : '' ?>>IP Address (Asc)</option>
                <option value="ip_desc" <?= $sort_col === 'ip_desc' ? 'selected' : '' ?>>IP Address (Desc)</option>
                <option value="ctrl_asc" <?= $sort_col === 'ctrl_asc' ? 'selected' : '' ?>>Control #</option>
                <option value="dept_asc" <?= $sort_col === 'dept_asc' ? 'selected' : '' ?>>Department</option>
                <option value="last_seen" <?= $sort_col === 'last_seen' ? 'selected' : '' ?>>Last Seen</option>
            </select>

            <select name="limit" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="15" <?= $limit == 15 ? 'selected' : '' ?>>15</option>
                <option value="25" <?= $limit == 25 ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100</option>
                <option value="all" <?= $limit >= 1000 ? 'selected' : '' ?>>All</option>
            </select>

            <button type="submit" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest cursor-pointer">Filter</button>
            <?php if ($search !== '' || $status_f !== 'All' || $dev_type_f !== 'All' || $dept_f !== 'All'): ?>
                <a href="<?= $MODULE_PATH ?>" class="px-3 py-2 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 text-light-error dark:text-dark-error font-label text-label-md hover:opacity-80">Clear</a>
            <?php endif; ?>
        </form>
    </section>

    <!-- Table -->
    <section data-hsnm-refresh="table" class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden flex flex-col">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container dark:bg-dark-surface-container">
                        <th class="no-print py-3 px-3 w-10 text-center">
                            <input type="checkbox" id="selectAllCheckbox" onchange="toggleSelectAll(this)"
                                class="rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary">
                        </th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">IP Address</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">MAC Address</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Hostname</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Control #</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Department / Location</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">End User</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Device Type</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Status</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Last Seen</th>
                        <th class="no-print py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-light-outline-variant dark:divide-dark-outline-variant font-body text-body-sm">
                    <?php if (empty($records)): ?>
                        <tr>
                            <td colspan="11" class="px-6 py-12 text-center text-light-outline dark:text-dark-outline">No IP addresses found matching your filters.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($records as $r): ?>
                            <?php
                            $r_json = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
                            $status_class = match (strtolower($r['status'] ?? '')) {
                                'active'      => 'bg-emerald-500/10 text-emerald-500 border border-emerald-500/20',
                                'available'   => 'bg-slate-500/10 text-slate-400 border border-slate-500/20',
                                'offline'     => 'bg-red-500/10 text-red-400 border border-red-500/20',
                                'maintenance' => 'bg-amber-500/10 text-amber-500 border border-amber-500/20',
                                'reserved'    => 'bg-purple-500/10 text-purple-400 border border-purple-500/20',
                                default       => 'bg-slate-500/10 text-slate-400 border border-slate-500/20',
                            };
                            ?>
                            <tr class="hover:bg-light-surface-container dark:hover:bg-dark-surface-container transition-colors" id="row-<?= $r['id'] ?>" data-item='<?= $r_json ?>'>
                                <td class="no-print py-2.5 px-3 text-center">
                                    <input type="checkbox" name="row_select[]" value="<?= $r['id'] ?>" onchange="updateSelectedCount()"
                                        class="row-checkbox rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary">
                                </td>
                                <td class="py-2.5 px-3 font-mono font-bold text-light-on-surface dark:text-dark-on-surface cursor-pointer hover:text-light-primary dark:hover:text-dark-primary" onclick='openEditModal(<?= $r_json ?>)'>
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full <?= $r['status'] === 'active' ? 'bg-emerald-500' : ($r['status'] === 'available' ? 'bg-slate-400' : 'bg-red-500') ?>" id="dot-<?= $r['id'] ?>"></span>
                                        <span><?= htmlspecialchars($r['ip_address']) ?></span>
                                    </div>
                                </td>
                                <td class="py-2.5 px-3 font-mono text-light-outline dark:text-dark-outline"><?= htmlspecialchars($r['mac_address'] ?: '—') ?></td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= htmlspecialchars($r['hostname'] ?: '—') ?></td>
                                <td class="py-2.5 px-3 font-mono font-semibold text-light-primary dark:text-dark-primary">
                                    <?php if (!empty($r['control_number'])): ?>
                                        <a href="<?= $COMPUTERS_PATH ?>?search=<?= urlencode($r['control_number']) ?>" title="View in computer inventory" class="hover:underline">
                                            <?= htmlspecialchars($r['control_number']) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-light-outline dark:text-dark-outline">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-2.5 px-3">
                                    <div class="text-light-on-surface dark:text-dark-on-surface"><?= htmlspecialchars($r['department'] ?: '—') ?></div>
                                    <?php if (!empty($r['location']) && $r['location'] !== $r['department']): ?>
                                        <div class="text-[11px] text-light-outline dark:text-dark-outline"><?= htmlspecialchars($r['location']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= htmlspecialchars($r['om_name'] ?: '—') ?></td>
                                <td class="py-2.5 px-3">
                                    <span class="px-2 py-0.5 rounded text-[11px] bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface-variant dark:text-dark-on-surface-variant">
                                        <?= htmlspecialchars($r['device_type'] ?: 'Workstation') ?>
                                    </span>
                                </td>
                                <td class="py-2.5 px-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider <?= $status_class ?>" id="status-badge-<?= $r['id'] ?>">
                                        <?= htmlspecialchars($r['status'] ?: 'available') ?>
                                    </span>
                                </td>
                                <td class="py-2.5 px-3 text-light-outline dark:text-dark-outline">
                                    <?= !empty($r['last_seen']) ? date('M j, Y H:i', strtotime($r['last_seen'])) : '—' ?>
                                </td>
                                <td class="no-print py-2.5 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 text-light-outline dark:text-dark-outline">
                                        <button type="button" onclick="pingSingleIp('<?= htmlspecialchars($r['ip_address'], ENT_QUOTES) ?>', <?= $r['id'] ?>)" title="Ping IP"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary cursor-pointer">
                                            <span class="material-symbols-outlined text-title-sm">sensors</span>
                                        </button>
                                        <button type="button" onclick='openEditModal(<?= $r_json ?>)' title="Edit IP"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary cursor-pointer">
                                            <span class="material-symbols-outlined text-title-sm">edit</span>
                                        </button>
                                        <form method="POST" data-ajax-form data-ajax-confirm="Delete IP <?= htmlspecialchars($r['ip_address'], ENT_QUOTES) ?>?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="delete_ip">
                                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                            <button type="submit" title="Delete IP"
                                                class="p-1 rounded hover:bg-light-error-container/30 dark:hover:bg-dark-error-container/30 hover:text-light-error dark:hover:text-dark-error cursor-pointer">
                                                <span class="material-symbols-outlined text-title-sm">delete</span>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($total_records > 0): ?>
            <footer data-hsnm-pagination class="no-print px-gutter-md py-3 border-t border-light-outline-variant dark:border-dark-outline-variant flex items-center justify-between flex-wrap gap-2">
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline tabular-nums">
                    Showing <?= number_format($offset + 1) ?> - <?= number_format(min($offset + $limit, $total_records)) ?> of <?= number_format($total_records) ?> IPs
                </span>
                <?php if ($total_pages > 1): ?>
                    <div class="flex items-center gap-gutter-xs">
                        <?php if ($page > 1): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="px-2.5 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-sm">&larr; Prev</a>
                        <?php endif; ?>
                        <?php for ($p = max(1, $page - 2); $p <= min($total_pages, $page + 2); $p++): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
                               class="px-2.5 py-1 rounded font-label text-label-sm tabular-nums <?= $p === $page ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
                                <?= $p ?>
                            </a>
                        <?php endfor; ?>
                        <?php if ($page < $total_pages): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="px-2.5 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-sm">Next &rarr;</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </footer>
        <?php endif; ?>
    </section>
</main>

<!-- Floating Bulk Bar -->
<div id="floatingBulkBar" class="no-print fixed bottom-6 left-1/2 -translate-x-1/2 z-30 hidden bg-dark-surface-container/95 backdrop-blur text-dark-on-surface px-5 py-2.5 rounded-full shadow-2xl border border-dark-outline-variant flex items-center gap-3 text-xs">
    <span class="font-bold"><span id="selectedCountText">0</span> selected</span>
    <button type="button" onclick="if(window.HSNMSelection) window.HSNMSelection.startBulkEdit();" class="px-2.5 py-1 rounded-full bg-emerald-600 hover:bg-emerald-500 text-white font-semibold cursor-pointer">Edit Selected</button>
    <button type="button" onclick="bulkSetStatus('available')" class="px-2.5 py-1 rounded-full bg-dark-surface-container-high hover:bg-dark-surface-container-highest text-dark-on-surface font-semibold cursor-pointer">Set Available</button>
    <button type="button" onclick="bulkSetStatus('active')" class="px-2.5 py-1 rounded-full bg-dark-primary-container text-dark-on-primary-container font-semibold cursor-pointer">Set Active</button>
    <button type="button" onclick="bulkDelete()" class="px-2.5 py-1 rounded-full bg-red-600 hover:bg-red-500 text-white font-semibold cursor-pointer">Delete</button>
    <button type="button" onclick="clearSelection()" title="Deselect All" class="text-dark-outline hover:text-white cursor-pointer"><span class="material-symbols-outlined text-[16px]">close</span></button>
</div>

<script>
function openEditModal(data) {
    document.getElementById('edit_id').value        = data.id || '';
    document.getElementById('edit_ip').value        = data.ip_address || '';
    document.getElementById('edit_mac').value       = data.mac_address || '';
    document.getElementById('edit_ctrl').value      = data.control_number || '';
    document.getElementById('edit_hostname').value  = data.hostname || '';
    document.getElementById('edit_dept').value      = data.department || '';
    document.getElementById('edit_loc').value       = data.location || '';
    document.getElementById('edit_user').value      = data.om_name || '';
    document.getElementById('edit_dev_type').value  = data.device_type || 'Workstation';
    document.getElementById('edit_status').value    = data.status || 'available';
    document.getElementById('edit_remarks').value   = data.remarks || '';
    toggleInlinePanel('editIpPanel', true, { open: true });
}

function pingSingleIp(ip, id) {
    const dot = document.getElementById('dot-' + id);
    const badge = document.getElementById('status-badge-' + id);
    if (dot) dot.className = 'w-2 h-2 rounded-full bg-amber-400 animate-pulse';

    fetch('?ajax_ping=' + encodeURIComponent(ip))
        .then(r => r.json())
        .then(res => {
            if (res.online) {
                if (dot) dot.className = 'w-2 h-2 rounded-full bg-emerald-500';
                if (badge) {
                    badge.className = 'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-500/10 text-emerald-500 border border-emerald-500/20';
                    badge.textContent = 'active';
                }
            } else {
                if (dot) dot.className = 'w-2 h-2 rounded-full bg-red-500';
                if (badge) {
                    badge.className = 'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-red-500/10 text-red-400 border border-red-500/20';
                    badge.textContent = 'offline';
                }
            }
            if (typeof window.showHsnmToast === 'function') {
                window.showHsnmToast(res.message || ('Pinged ' + ip), res.online ? 'success' : 'warning');
            }
        })
        .catch(() => {
            if (dot) dot.className = 'w-2 h-2 rounded-full bg-slate-400';
        });
}

function toggleSelectAll(master) {
    document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = master.checked);
    updateSelectedCount();
}
function updateSelectedCount() {
    const count = (window.HSNMSelection && typeof window.HSNMSelection.count === 'function')
        ? window.HSNMSelection.count()
        : document.querySelectorAll('.row-checkbox:checked').length;
    const bar = document.getElementById('floatingBulkBar');
    const text = document.getElementById('selectedCountText');
    if (window.HSNM_BULK_ACTIVE) {
        if (bar) bar.classList.add('hidden');
        return;
    }
    if (count > 0) {
        if (text) text.textContent = count;
        if (bar) bar.classList.remove('hidden');
    } else {
        if (bar) bar.classList.add('hidden');
    }
}
function clearSelection() {
    if (window.HSNMSelection && typeof window.HSNMSelection.clear === 'function') {
        window.HSNMSelection.clear();
        return;
    }
    document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = false);
    const master = document.getElementById('selectAllCheckbox');
    if (master) master.checked = false;
    updateSelectedCount();
}
function getSelectedIds() {
    if (window.HSNMSelection && typeof window.HSNMSelection.getIds === 'function') {
        return window.HSNMSelection.getIds().join(',');
    }
    return Array.from(document.querySelectorAll('.row-checkbox:checked')).map(cb => cb.value).join(',');
}
function sendBulkAjax(fd) {
    fd.append('csrf_token', '<?= generateCsrfToken() ?>');
    fd.append('ajax', '1');
    fetch('', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(data => {
            if (data.stats && typeof window.updateHsnmKpis === 'function') window.updateHsnmKpis(data.stats);
            if (typeof window.showHsnmToast === 'function') window.showHsnmToast(data.message || 'Done', data.success ? 'success' : 'error');
            clearSelection();
            if (typeof window.refreshHsnmWorkspace === 'function') window.refreshHsnmWorkspace();
        });
}
function bulkSetStatus(status) {
    const ids = getSelectedIds();
    if (!ids) return;
    if (!confirm('Change status to ' + status + ' for ' + ids.split(',').length + ' IP(s)?')) return;
    const fd = new FormData();
    fd.append('action', 'batch_update_status');
    fd.append('selected_ids', ids);
    fd.append('batch_status', status);
    sendBulkAjax(fd);
}
function bulkDelete() {
    const ids = getSelectedIds();
    if (!ids) return;
    if (!confirm('Are you sure you want to DELETE ' + ids.split(',').length + ' IP address(es)?')) return;
    const fd = new FormData();
    fd.append('action', 'batch_delete');
    fd.append('selected_ids', ids);
    sendBulkAjax(fd);
}
document.addEventListener('hsnm:workspace-refreshed', updateSelectedCount);
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
