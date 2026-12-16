<?php
require_once '../../config.php';
requireModuleAccess('ips');

// Excel Export (.xlsx with Building/Floor dropdowns)
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    try {
        $buildings = ['ACIS','Bayanihan','Bio Safety','Capiz','Dietary','Frontline','HOPSS','Isolation','Lingap Baga','Medicine','OB-Gyne/Pedia','OPD','Orthopaedics','Surgery','Trauma','Wellness'];
        $floors    = ['GF','2F','3F','4F','5F','6F','7F'];

        $parse_loc = function(string $loc) use ($buildings, $floors): array {
            $rem = $loc; $b = ''; $f = '';
            foreach ($buildings as $bld) { if (str_starts_with($rem, $bld)) { $b = $bld; $rem = ltrim(substr($rem, strlen($bld))); break; } }
            foreach ($floors as $fl)    { if (str_starts_with($rem, $fl))  { $f = $fl;  $rem = ltrim(substr($rem, strlen($fl)));  break; } }
            return [$b, $f, $rem];
        };

        $stmt = $pdo->prepare("SELECT * FROM ips ORDER BY id ASC");
        $stmt->execute();
        $items = $stmt->fetchAll();

        $xmlEsc = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $sharedStrings = [];
        $ssi = function(string $s) use (&$sharedStrings): int {
            $key = array_search($s, $sharedStrings, true);
            if ($key === false) { $sharedStrings[] = $s; $key = count($sharedStrings) - 1; }
            return $key;
        };

        // 13 columns: A=Building, B=Floor, C=Location(Dept), D=IP, E=MAC, F=Hostname, G=Control#, H=OM Name, I=Status, J=Device Type, K=Description, L=Remarks, M=Last Seen
        $headers = ['Building','Floor','Department','IP Address','MAC Address','Hostname','Control Number','OM Name','Status','Device Type','Description','Remarks','Last Seen'];
        $cols = ['A','B','C','D','E','F','G','H','I','J','K','L','M'];

        $rows = [];
        $headerRow = []; foreach ($headers as $h) { $headerRow[] = ['t'=>'s','v'=>$ssi($h)]; }
        $rows[] = $headerRow;

        foreach ($items as $item) {
            [$bld, $fl, $dept] = $parse_loc($item['location'] ?? '');
            $rows[] = [
                ['t'=>'s','v'=>$ssi($bld)],
                ['t'=>'s','v'=>$ssi($fl)],
                ['t'=>'s','v'=>$ssi($dept)],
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
                $sheetXml .= $cell['t'] === 's'
                    ? "<c r=\"$ref\" t=\"s\"><v>{$cell['v']}</v></c>"
                    : "<c r=\"$ref\"><v>{$cell['v']}</v></c>";
            }
            $sheetXml .= '</row>';
        }
        $sheetXml .= '</sheetData>';

        // Dropdown: col A = Building, col B = Floor
        $lastRow = max(count($items) + 51, 200);
        $buildingFormula = '"' . implode(',', $buildings) . '"';
        $floorFormula    = '"' . implode(',', $floors) . '"';
        $sheetXml .= '<dataValidations count="2">';
        $sheetXml .= '<dataValidation type="list" allowBlank="1" showDropDown="0" sqref="A2:A'.$lastRow.'">';
        $sheetXml .= '<formula1>'.$xmlEsc($buildingFormula).'</formula1></dataValidation>';
        $sheetXml .= '<dataValidation type="list" allowBlank="1" showDropDown="0" sqref="B2:B'.$lastRow.'">';
        $sheetXml .= '<formula1>'.$xmlEsc($floorFormula).'</formula1></dataValidation>';
        $sheetXml .= '</dataValidations></worksheet>';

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
        $workbookXml .= '<sheets><sheet name="IP Addresses" sheetId="1" r:id="rId1"/></sheets></workbook>';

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

        $filename = 'ips_export_' . date('Y-m-d_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        header('Content-Length: ' . filesize($tmpFile));
        readfile($tmpFile);
        unlink($tmpFile);
    } catch (Exception $e) {
        header('HTTP/1.1 500 Internal Server Error');
        echo 'Export error: ' . htmlspecialchars($e->getMessage());
    }
    exit;
}

// Handle CSV Export
// --- CSV Template Download ---
if (isset($_GET['download_template']) && $_GET['download_template'] === 'csv') {
    $tpl_headers = ['ID','IP Address','MAC Address','Hostname','Control Number','Location','OM Name','Status','Device Type','Description','Remarks','Subnet ID'];
    $tpl_sample  = [
        '','192.168.1.50','00-1A-2B-3C-4D-5E','PC-ACCTG01','JBL-PC001',
        'Capiz 2F Accounting','OM-01','active','Workstation','Accounting Desktop','In service',''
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
    $tpl_tmp=tempnam(sys_get_temp_dir(),'ips_tpl_').'.xlsx'; $tpl_z=new ZipArchive(); $tpl_z->open($tpl_tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE);
    $tpl_z->addFromString('[Content_Types].xml',$tpl_ct); $tpl_z->addFromString('_rels/.rels',$tpl_rr);
    $tpl_z->addFromString('xl/workbook.xml',$tpl_wb); $tpl_z->addFromString('xl/_rels/workbook.xml.rels',$tpl_wbr);
    $tpl_z->addFromString('xl/worksheets/sheet1.xml',$tpl_sxml); $tpl_z->addFromString('xl/sharedStrings.xml',$tpl_ssxml);
    $tpl_z->addFromString('xl/styles.xml',$tpl_styles); $tpl_z->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="ips_import_template.xlsx"');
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

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    try {
        // Safe sort: try inet cast but fall back gracefully for non-standard IPs
        $stmt = $pdo->prepare("SELECT * FROM ips ORDER BY id ASC");
        $stmt->execute();
        $ips = $stmt->fetchAll();

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="ips_export_' . date('Y-m-d_His') . '.csv"');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['ID', 'IP Address', 'MAC Address', 'Hostname', 'Control Number', 'Location', 'OM Name', 'Status', 'Device Type', 'Description', 'Remarks', 'Subnet ID', 'Last Seen']);

        foreach ($ips as $ip) {
            fputcsv($output, [
                escapeCsvField($ip['id']),
                escapeCsvField($ip['ip_address']),
                escapeCsvField($ip['mac_address']),
                escapeCsvField($ip['hostname']),
                escapeCsvField($ip['control_number']),
                escapeCsvField($ip['location']),
                escapeCsvField($ip['om_name']),
                escapeCsvField($ip['status']),
                escapeCsvField($ip['device_type']),
                escapeCsvField($ip['description']),
                escapeCsvField($ip['remarks']),
                escapeCsvField($ip['subnet_id']),
                escapeCsvField($ip['last_seen'])
            ]);
        }

        fclose($output);
    } catch (Exception $e) {
        header('HTTP/1.1 500 Internal Server Error');
        echo 'Export error: ' . htmlspecialchars($e->getMessage());
    }
    exit;
}


// Handle Actions
$success_msg = '';
$error_msg = '';
$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_POST['ajax']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    // CSRF verification
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_msg = "Security validation failed. Please refresh the page and try again.";
    } elseif ($_POST['action'] === 'import_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === 0) {
            try {
                $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
                $header = fgetcsv($file); // Skip header
                $imported = 0;
                $duplicates = 0;
                $errors = [];

                while (($row = fgetcsv($file)) !== false) {
                    if (count($row) < 2)
                        continue;

                    $ip = $row[1] ?? '';
                    if (!empty($ip)) {
                        $check = $pdo->prepare("SELECT COUNT(*) FROM ips WHERE ip_address = ?");
                        $check->execute([$ip]);
                        if ($check->fetchColumn() > 0) {
                            $duplicates++;
                            continue;
                        }
                    }

                    try {
                        // Validate subnet_id exists, set to null if invalid
                        $subnet_id = !empty($row[10]) ? $row[10] : null;
                        if ($subnet_id !== null) {
                            $check = $pdo->prepare("SELECT id FROM subnets WHERE id = ?");
                            $check->execute([$subnet_id]);
                            if (!$check->fetch()) {
                                $subnet_id = null; // Subnet doesn't exist, set to null
                            }
                        }

                        $control_number = $row[4] ?? '';
                        $device_type = $row[8] ?? '';

                        // Auto-set Device Type if Control Number starts with jbl-
                        if (stripos(trim($control_number), 'jbl-') === 0) {
                            $device_type = 'Workstation';
                        }

                        $stmt = $pdo->prepare("INSERT INTO ips (ip_address, mac_address, hostname, control_number, location, om_name, status, device_type, description, remarks, subnet_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([
                            $ip, // ip_address
                            $row[2] ?? '', // mac_address
                            $row[3] ?? '', // hostname
                            $control_number, // control_number
                            $row[5] ?? '', // location (mapped from department column in CSV)
                            $row[6] ?? '', // om_name
                            $row[7] ?? 'offline', // status
                            $device_type, // device_type
                            $row[9] ?? '', // description
                            $row[10] ?? '', // remarks
                            $subnet_id // subnet_id (validated or null)
                        ]);
                        $imported++;
                    } catch (Exception $e) {
                        $errors[] = "Row " . ($imported + $duplicates + 1) . ": " . $e->getMessage();
                    }
                }

                fclose($file);

                $msg_parts = ["Imported $imported IPs"];
                if ($duplicates > 0)
                    $msg_parts[] = "$duplicates duplicates skipped";
                if (!empty($errors))
                    $msg_parts[] = count($errors) . " failed";

                $success_msg = implode(", ", $msg_parts) . ".";
                logAudit($pdo, 'import_ips', "Imported $imported IPs (Skipped $duplicates)", 'ip', null);
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error importing CSV');
            }
        } else {
            $error_msg = "Please upload a valid CSV file.";
        }
    } elseif ($_POST['action'] === 'add_ip') {
        $ip = $_POST['ip_address'] ?? '';
        $mac = strtoupper(str_replace(':', '-', $_POST['mac_address'] ?? ''));
        $subnet_id = $_POST['subnet_id'] ?? null;
        if ($subnet_id === '') {
            $subnet_id = null;
        }
        $hostname = $_POST['hostname'] ?? '';
        $control_num = $_POST['control_number'] ?? '';

        // Merge Location Fields
        $building = $_POST['building'] ?? '';
        $floor = $_POST['floor'] ?? '';
        $dept_input = $_POST['department'] ?? '';
        $location = trim("$building $floor $dept_input");

        $om = $_POST['om_name'] ?? '';
        $status = $_POST['status'] ?? 'active';
        $desc = $_POST['description'] ?? '';
        $type = $_POST['device_type'] ?? 'Other';
        $remarks = $_POST['remarks'] ?? '';

        if ($ip) {
            // Check Duplicates
            $dupe_errors = [];

            // Special IP values that are allowed to appear on multiple records
            $ip_exempt = ['dhcp', 'obtain', 'wifi', 'n/a'];

            // Check IP - Allow duplicate for special/non-routable values
            if (!in_array(strtolower(trim($ip)), $ip_exempt)) {
                $c = $pdo->prepare("SELECT hostname, control_number FROM ips WHERE ip_address = ? LIMIT 1");
                $c->execute([$ip]);
                $existing = $c->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $ctx = $existing['hostname'] ?: $existing['control_number'] ?: 'Unknown';
                    $dupe_errors[] = "IP Address '$ip' (assigned to $ctx)";
                }
            }

            // Check MAC
            if (!empty($mac)) {
                $c = $pdo->prepare("SELECT hostname, control_number FROM ips WHERE mac_address = ? LIMIT 1");
                $c->execute([$mac]);
                $existing = $c->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $ctx = $existing['hostname'] ?: $existing['control_number'] ?: 'Unknown';
                    $dupe_errors[] = "MAC Address '$mac' (assigned to $ctx)";
                }
            }

            if (!empty($dupe_errors)) {
                $error_msg = "Error: Duplicate found for " . implode(' and ', $dupe_errors) . ".";
            } else {
                try {
                    // Auto-set Device Type if Control Number starts with jbl-
                    if (stripos(trim($control_num), 'jbl-') === 0) {
                        $type = 'Workstation';
                    }

                    $stmt = $pdo->prepare("INSERT INTO ips (ip_address, mac_address, hostname, control_number, location, om_name, status, description, remarks, device_type, subnet_id, last_seen) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                    $stmt->execute([$ip, $mac, $hostname, $control_num, $location, $om, $status, $desc, $remarks, $type, $subnet_id]);
                    $new_ip_id = $pdo->lastInsertId();
                    $add_detail = "Added IP | IP: $ip | MAC: $mac | Hostname: $hostname | Control #: $control_num | Location: $location | OM: $om | Status: $status | Type: $type";
                    if ($desc)
                        $add_detail .= " | Desc: $desc";
                    if ($remarks)
                        $add_detail .= " | Remarks: $remarks";
                    logAudit($pdo, 'add_ip', $add_detail, 'ip', $new_ip_id);
                    /* logChangelog($pdo, 'feature', 'IP Address Inventory', "Added IP: $ip ($hostname)", "Control #: $control_num | Location: $location | Status: $status | Type: $type"); removed */
                    $success_msg = "IP added successfully.";
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error adding IP');
                }
            }
        }
    } elseif ($_POST['action'] === 'edit_ip') {
        $id = $_POST['id'] ?? 0;
        $ip = $_POST['ip_address'] ?? '';
        $mac = strtoupper(str_replace(':', '-', $_POST['mac_address'] ?? ''));
        $hostname = $_POST['hostname'] ?? '';
        $control_num = $_POST['control_number'] ?? '';

        // Merge Location Fields
        $building = $_POST['building'] ?? '';
        $floor = $_POST['floor'] ?? '';
        $dept_input = $_POST['department'] ?? '';
        $location = trim("$building $floor $dept_input");

        $om = $_POST['om_name'] ?? '';
        $status = $_POST['status'] ?? 'active';
        $desc = $_POST['description'] ?? '';
        $type = $_POST['device_type'] ?? 'Other';
        $remarks = $_POST['remarks'] ?? '';

        if ($id) {
            // Check Duplicates (excluding current ID)
            $dupe_errors = [];

            // Special IP values that are allowed to appear on multiple records
            $ip_exempt = ['dhcp', 'obtain', 'wifi', 'n/a'];

            // Check IP - Allow duplicate for special/non-routable values
            if (!in_array(strtolower(trim($ip)), $ip_exempt)) {
                $c = $pdo->prepare("SELECT hostname, control_number FROM ips WHERE ip_address = ? AND id != ? LIMIT 1");
                $c->execute([$ip, $id]);
                $existing = $c->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $ctx = $existing['hostname'] ?: $existing['control_number'] ?: 'Unknown';
                    $dupe_errors[] = "IP Address '$ip' (assigned to $ctx)";
                }
            }

            // Check MAC
            if (!empty($mac)) {
                $c = $pdo->prepare("SELECT hostname, control_number FROM ips WHERE mac_address = ? AND id != ? LIMIT 1");
                $c->execute([$mac, $id]);
                $existing = $c->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $ctx = $existing['hostname'] ?: $existing['control_number'] ?: 'Unknown';
                    $dupe_errors[] = "MAC Address '$mac' (assigned to $ctx)";
                }
            }

            if (!empty($dupe_errors)) {
                $error_msg = "Error: Duplicate found for " . implode(' and ', $dupe_errors) . ".";
            } else {
                try {
                    // Fetch old data
                    $stmt_old = $pdo->prepare("SELECT * FROM ips WHERE id = ?");
                    $stmt_old->execute([$id]);
                    $old_data = $stmt_old->fetch(PDO::FETCH_ASSOC);

                    // Auto-set Device Type if Control Number starts with jbl-
                    if (stripos(trim($control_num), 'jbl-') === 0) {
                        $type = 'Workstation';
                    }

                    $stmt = $pdo->prepare("UPDATE ips SET ip_address=?, mac_address=?, hostname=?, control_number=?, location=?, om_name=?, status=?, description=?, remarks=?, device_type=? WHERE id=?");
                    if ($stmt->execute([$ip, $mac, $hostname, $control_num, $location, $om, $status, $desc, $remarks, $type, $id])) {
                        // Track changes
                        $changes = [];
                        if ($old_data['ip_address'] !== $ip)
                            $changes[] = "IP: '{$old_data['ip_address']}' -> '$ip'";
                        if ($old_data['mac_address'] !== $mac)
                            $changes[] = "MAC: '{$old_data['mac_address']}' -> '$mac'";
                        if ($old_data['hostname'] !== $hostname)
                            $changes[] = "Hostname: '{$old_data['hostname']}' -> '$hostname'";
                        if ($old_data['status'] !== $status)
                            $changes[] = "Status: '{$old_data['status']}' -> '$status'";
                        if ($old_data['location'] !== $location)
                            $changes[] = "Location: '{$old_data['location']}' -> '$location'";
                        if ($old_data['control_number'] !== $control_num)
                            $changes[] = "Control #: '{$old_data['control_number']}' -> '$control_num'";
                        if ($old_data['om_name'] !== $om)
                            $changes[] = "OM Name: '{$old_data['om_name']}' -> '$om'";
                        if ($old_data['device_type'] !== $type)
                            $changes[] = "Device Type: '{$old_data['device_type']}' -> '$type'";
                        if ($old_data['description'] !== $desc)
                            $changes[] = "Description: '{$old_data['description']}' -> '$desc'";
                        if (($old_data['remarks'] ?? '') !== $remarks)
                            $changes[] = "Remarks updated";

                        $log_details = empty($changes) ? "Updated IP details (minor changes)" : "Updated fields: " . implode(', ', $changes);
                        logAudit($pdo, 'update_ip', $log_details, 'ip', $id);
                        /* logChangelog($pdo, 'enhancement', 'IP Address Inventory', "Updated IP: $ip", $log_details); removed — data changes not tracked in changelog */

                        $success_msg = "IP updated successfully.";
                    } else {
                        $error_msg = "Failed to update IP.";
                    }
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error updating IP');
                }
            }
        }
    } elseif ($_POST['action'] === 'delete_ip') {
        $id = $_POST['id'] ?? 0;
        if ($id) {
            try {
                // Snapshot record before deleting
                $snap = $pdo->prepare("SELECT * FROM ips WHERE id = ?");
                $snap->execute([$id]);
                $del_record = $snap->fetch(PDO::FETCH_ASSOC);
                $del_detail = "Deleted IP ID $id";
                if ($del_record) {
                    $del_detail = "Deleted IP | ID: $id | IP: {$del_record['ip_address']} | MAC: {$del_record['mac_address']} | Hostname: {$del_record['hostname']} | Control #: {$del_record['control_number']} | Location: {$del_record['location']} | OM: {$del_record['om_name']} | Status: {$del_record['status']} | Type: {$del_record['device_type']}";
                    if ($del_record['description'])
                        $del_detail .= " | Desc: {$del_record['description']}";
                    if ($del_record['remarks'])
                        $del_detail .= " | Remarks: {$del_record['remarks']}";
                }
                $stmt = $pdo->prepare("DELETE FROM ips WHERE id = ?");
                $stmt->execute([$id]);
                logAudit($pdo, 'delete_ip', $del_detail, 'ip', $id);
                /* if ($del_record) logChangelog($pdo, 'bugfix', 'IP Address Inventory', "Removed IP: {$del_record['ip_address']}", ...); removed — data changes not tracked in changelog */
                $success_msg = "IP deleted successfully.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error deleting IP');
            }
        }
    } elseif ($_POST['action'] === 'ping_ip') {
        $ip = trim((string)($_POST['ip_address'] ?? ''));
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
            // Determine OS and set count flag
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                $cmd = "ping -n 4 " . escapeshellarg($ip);
            } else {
                $cmd = "ping -c 4 " . escapeshellarg($ip);
            }

            // Execute Ping
            $output = [];
            $return_var = 0;
            exec($cmd, $output, $return_var);
            $output_str = implode("\n", $output);

            // Check Ping Success
            $ping_success = (stripos($output_str, 'TTL=') !== false);

            // --- ADVANCED MAC SCANNER (Run regardless of ping result) ---
            $mac_found = false;
            $mac = '';
            $output_str .= "\n\n[System] Starting Advanced MAC Scan...";

            // Method 1: ARP (Standard, Local Subnet)
            $arp_cmd = "arp -a " . escapeshellarg($ip);
            $arp_output = [];
            exec($arp_cmd, $arp_output);
            $arp_str = implode("\n", $arp_output);

            if (preg_match('/([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})/', $arp_str, $matches)) {
                $mac = strtoupper(str_replace(':', '-', $matches[0]));
                $mac_found = true;
                $output_str .= "\n[System] ✓ MAC found via ARP: $mac";
            }

            // Method 2: NBTSTAT (NetBIOS, Windows Networks)
            if (!$mac_found && strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                $nbt_cmd = "nbtstat -A " . escapeshellarg($ip);
                $nbt_output = [];
                exec($nbt_cmd, $nbt_output);
                $nbt_str = implode("\n", $nbt_output);

                if (preg_match('/MAC Address\s*=\s*([0-9A-Fa-f-]{17})/i', $nbt_str, $matches)) {
                    $mac = strtoupper(str_replace(':', '-', $matches[1]));
                    $mac_found = true;
                    $output_str .= "\n[System] ✓ MAC found via NBTSTAT: $mac";
                }
            }

            // Method 3: GETMAC (RPC, Admin Access)
            if (!$mac_found && strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                $getmac_cmd = "getmac /s " . escapeshellarg($ip) . " /nh /fo csv 2>&1";
                $getmac_output = [];
                exec($getmac_cmd, $getmac_output);
                $getmac_str = implode("\n", $getmac_output);

                if (preg_match('/"([0-9A-Fa-f-]{17})"/', $getmac_str, $matches)) {
                    $mac = strtoupper(str_replace(':', '-', $matches[1]));
                    $mac_found = true;
                    $output_str .= "\n[System] ✓ MAC found via GETMAC: $mac";
                }
            }

            if (!$mac_found) {
                $output_str .= "\n[System] ⚠ Could not retrieve MAC address via ARP, NBTSTAT, or GETMAC.";
            }

            // --- DECIDE STATUS & UPDATE DB ---
            if ($ping_success || $mac_found) {
                // Device is ALIVE
                try {
                    // Check for OM Name to auto-tag
                    $check_stmt = $pdo->prepare("SELECT om_name FROM ips WHERE ip_address = ?");
                    $check_stmt->execute([$ip]);
                    $om_name = $check_stmt->fetchColumn();

                    // 1. Update Status
                    $status_sql = "UPDATE ips SET status = 'active', last_seen = NOW()";
                    if (!empty($om_name)) {
                        $status_sql .= ", device_type = 'Workstation'";
                    }
                    $status_sql .= " WHERE ip_address = ?";
                    $pdo->prepare($status_sql)->execute([$ip]);

                    $reason = $ping_success ? "Ping Reply" : "MAC Found";
                    $output_str .= "\n[System] Status updated to 'Active' ($reason).";
                    logAudit($pdo, 'ping_update', "IP $ip set to Active ($reason)", 'ip', null);

                    // 2. Update MAC if found
                    if ($mac_found) {
                        $pdo->prepare("UPDATE ips SET mac_address = ? WHERE ip_address = ?")->execute([$mac, $ip]);
                        logAudit($pdo, 'mac_update', "MAC for $ip updated to $mac", 'ip', null);
                    }

                    // 3. Hostname Scan
                    $hostname_cmd = "nslookup " . escapeshellarg($ip);
                    $hostname_output = [];
                    exec($hostname_cmd, $hostname_output);
                    $hostname_str = implode("\n", $hostname_output);

                    if (preg_match('/Name:\s+(.+)$/m', $hostname_str, $hostname_matches)) {
                        $hostname = trim($hostname_matches[1]);
                        $hostname = rtrim($hostname, '.');
                        // Validate hostname
                        if (!empty($hostname) && $hostname !== $ip) {
                            $pdo->prepare("UPDATE ips SET hostname = ? WHERE ip_address = ?")->execute([$hostname, $ip]);
                            $output_str .= "\n[System] Hostname updated: $hostname";
                        }
                    }

                } catch (Exception $e) {
                    $output_str .= "\n[System] Error updating DB: " . $e->getMessage();
                }

            } else {
                // Device is OFFLINE
                try {
                    $pdo->prepare("UPDATE ips SET status = 'offline' WHERE ip_address = ?")->execute([$ip]);
                    logAudit($pdo, 'ping_update', "IP $ip set to Offline (No Ping, No MAC)", 'ip', null);
                    $output_str .= "\n[System] Status updated to 'Offline' (Unreachable).";
                } catch (Exception $e) {
                    $output_str .= "\n[System] Error: " . $e->getMessage();
                }
            }

            // Fetch latest data to return for UI update
            $stmt_latest = $pdo->prepare("SELECT * FROM ips WHERE ip_address = ?");
            $stmt_latest->execute([$ip]);
            $latest_data = $stmt_latest->fetch(PDO::FETCH_ASSOC);

            ob_clean();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'output' => $output_str, 'data' => $latest_data]);
            exit;
        } else {
            ob_clean();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Invalid IP address']);
            exit;
        }

    } elseif ($_POST['action'] === 'arp_scan') {
        // Execute ARP command
        $arp_cmd = "arp -a";
        $arp_output = [];
        exec($arp_cmd, $arp_output);

        $updates = [];
        $new_entries = [];
        $errors = [];

        foreach ($arp_output as $line) {
            // Parse ARP output for IP and MAC address
            // Windows format: "  192.168.1.1      00-11-22-33-44-55     dynamic"
            // Linux format: "192.168.1.1 (192.168.1.1) at 00:11:22:33:44:55 [ether] on eth0"

            // Try Windows format first
            if (preg_match('/\s*([0-9.]+)\s+([0-9A-Fa-f]{2}[:-][0-9A-Fa-f]{2}[:-][0-9A-Fa-f]{2}[:-][0-9A-Fa-f]{2}[:-][0-9A-Fa-f]{2}[:-][0-9A-Fa-f]{2})/', $line, $matches)) {
                $ip = trim($matches[1]);
                $mac = strtoupper(str_replace(':', '-', $matches[2])); // Standardize to XX-XX-XX-XX-XX-XX

                // Check if IP exists in database
                try {
                    $check_stmt = $pdo->prepare("SELECT id, mac_address FROM ips WHERE ip_address = ?");
                    $check_stmt->execute([$ip]);
                    $existing = $check_stmt->fetch(PDO::FETCH_ASSOC);

                    if ($existing) {
                        // Update existing record
                        $old_mac = $existing['mac_address'];
                        if ($old_mac !== $mac) {
                            $update_stmt = $pdo->prepare("UPDATE ips SET mac_address = ? WHERE ip_address = ?");
                            $update_stmt->execute([$mac, $ip]);
                            $updates[] = "Updated $ip: MAC changed from $old_mac to $mac";
                            logAudit($pdo, 'arp_update', "MAC for $ip updated to $mac via ARP scan", 'ip', $existing['id']);
                        }
                    } else {
                        // New entry found in ARP but not in database
                        $new_entries[] = "Found new device: $ip ($mac) - Not in inventory";
                    }
                } catch (Exception $e) {
                    $errors[] = "Error processing $ip: " . $e->getMessage();
                }
            }
        }

        // Prepare result summary
        $result_summary = [];
        $result_summary[] = "ARP Scan Results:";
        $result_summary[] = "=================";
        $result_summary[] = "";

        if (!empty($updates)) {
            $result_summary[] = "Updated Entries (" . count($updates) . "):";
            foreach ($updates as $update) {
                $result_summary[] = "  ✓ " . $update;
            }
            $result_summary[] = "";
        }

        if (!empty($new_entries)) {
            $result_summary[] = "New Devices Found (" . count($new_entries) . "):";
            foreach ($new_entries as $entry) {
                $result_summary[] = "  ℹ " . $entry;
            }
            $result_summary[] = "";
        }

        if (!empty($errors)) {
            $result_summary[] = "Errors (" . count($errors) . "):";
            foreach ($errors as $error) {
                $result_summary[] = "  ✗ " . $error;
            }
            $result_summary[] = "";
        }

        if (empty($updates) && empty($new_entries) && empty($errors)) {
            $result_summary[] = "No changes detected. All MAC addresses are up to date.";
        }

        $result_summary[] = "";
        $result_summary[] = "Raw ARP Output:";
        $result_summary[] = "===============";
        $result_summary = array_merge($result_summary, $arp_output);

        ob_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'output' => implode("\n", $result_summary), 'updates' => count($updates)]);
        exit;
    } elseif ($_POST['action'] === 'batch_update_device_types') {
        try {
            $stmt = $pdo->query("UPDATE ips SET device_type = 'Workstation' WHERE control_number LIKE 'jbl-%' AND (device_type != 'Workstation' OR device_type IS NULL OR device_type = '')");
            $count = $stmt->rowCount();

            if ($count > 0) {
                logAudit($pdo, 'batch_update_device_types', "Auto-set Device Type to 'Workstation' for $count IPs with JBL- control number", 'system', null);
                $success_msg = "Successfully updated Device Type for $count records.";
            } else {
                $success_msg = "No records needed updating.";
            }
        } catch (Exception $e) {
            $error_msg = hsnmSafeError($e, 'Error updating Device Types');
        }
    } elseif ($_POST['action'] === 'batch_update_available_status') {
        // Auto-set status to 'available' for records where all key identity fields are empty,
        // and convert any stale 'conflict' status to 'available'.
        try {
            $empty_fields_sql = "
                UPDATE ips
                SET status = 'available'
                WHERE (
                    (status = 'conflict')
                    OR (
                        status NOT IN ('active', 'reserved')
                        AND (mac_address IS NULL OR mac_address = '')
                        AND (hostname IS NULL OR hostname = '')
                        AND (control_number IS NULL OR control_number = '')
                        AND (location IS NULL OR location = '')
                        AND (om_name IS NULL OR om_name = '')
                        AND (remarks IS NULL OR remarks = '')
                    )
                )
            ";
            $stmt = $pdo->query($empty_fields_sql);
            $count = $stmt->rowCount();

            if ($count > 0) {
                logAudit($pdo, 'batch_update_available_status', "Auto-set status to 'available' for $count IP records (empty identity fields or conflict status)", 'system', null);
                $success_msg = "Updated $count record(s) to 'Available' status.";
            } else {
                $success_msg = "No records needed updating. All statuses are correct.";
            }
        } catch (Exception $e) {
            $error_msg = hsnmSafeError($e, 'Error updating Available status');
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        $ipStats = [
            'total'     => (int) $pdo->query("SELECT COUNT(*) FROM ips")->fetchColumn(),
            'active'    => (int) $pdo->query("SELECT COUNT(*) FROM ips WHERE status = 'active'")->fetchColumn(),
            'available' => (int) $pdo->query("SELECT COUNT(*) FROM ips WHERE status = 'available'")->fetchColumn(),
            'offline'   => (int) $pdo->query("SELECT COUNT(*) FROM ips WHERE status = 'offline'")->fetchColumn(),
            'reserved'  => (int) $pdo->query("SELECT COUNT(*) FROM ips WHERE status = 'reserved'")->fetchColumn(),
        ];
        echo json_encode([
            'success' => empty($error_msg),
            'message' => $error_msg ?: ($success_msg ?: 'Action completed.'),
            'stats'   => $ipStats,
        ]);
        exit;
    }
}

// Fetch Subnets
$subnets = $pdo->query("SELECT * FROM subnets ORDER BY name ASC")->fetchAll();

// Stats
$total_ips     = $pdo->query("SELECT COUNT(*) FROM ips")->fetchColumn();
$active_ips    = $pdo->query("SELECT COUNT(*) FROM ips WHERE status = 'active'")->fetchColumn();
$available_ips = $pdo->query("SELECT COUNT(*) FROM ips WHERE status = 'available'")->fetchColumn();
$offline_ips   = $pdo->query("SELECT COUNT(*) FROM ips WHERE status = 'offline'")->fetchColumn();
$reserved_ips  = $pdo->query("SELECT COUNT(*) FROM ips WHERE status = 'reserved'")->fetchColumn();

// Filters
$search_term = trim($_GET['search'] ?? '');
// Convert colons to hyphens when searching (for MAC addresses e.g. 00:1A:2B:3C:4D:5E -> 00-1A-2B-3C-4D-5E)
if (strpos($search_term, ':') !== false) {
    $search_term = str_replace(':', '-', $search_term);
}
$filter_subnet = $_GET['subnet'] ?? 'All';
$filter_status = $_GET['status'] ?? 'All';
$sort_by = $_GET['sort'] ?? 'ip_asc';

$where_clauses = ["1=1"];
$params = [];

if ($search_term) {
    // using ILIKE for case-insensitive search in PostgreSQL
    $where_clauses[] = "(ip_address ILIKE ? OR hostname ILIKE ? OR mac_address ILIKE ? OR control_number ILIKE ? OR location ILIKE ? OR om_name ILIKE ? OR status ILIKE ? OR device_type ILIKE ? OR description ILIKE ? OR remarks ILIKE ?)";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
}

if ($filter_subnet !== 'All' && !empty($filter_subnet)) {
    $where_clauses[] = "subnet_id = ?";
    $params[] = $filter_subnet;
}

if ($filter_status !== 'All' && !empty($filter_status)) {
    $where_clauses[] = "status = ?";
    $params[] = $filter_status;
}

$where_sql = implode(' AND ', $where_clauses);

// Sorting
$order_by = "CASE WHEN ip_address ~ '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$' THEN LPAD(split_part(ip_address,'.',1),3,'0')||'.'||LPAD(split_part(ip_address,'.',2),3,'0')||'.'||LPAD(split_part(ip_address,'.',3),3,'0')||'.'||LPAD(split_part(ip_address,'.',4),3,'0') ELSE ip_address END ASC NULLS LAST"; // Default
switch ($sort_by) {
    case 'ip_desc':
        $order_by = "CASE WHEN ip_address ~ '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$' THEN LPAD(split_part(ip_address,'.',1),3,'0')||'.'||LPAD(split_part(ip_address,'.',2),3,'0')||'.'||LPAD(split_part(ip_address,'.',3),3,'0')||'.'||LPAD(split_part(ip_address,'.',4),3,'0') ELSE ip_address END DESC NULLS LAST";
        break;
    case 'hostname_asc':
        $order_by = "hostname ASC";
        break;
    case 'hostname_desc':
        $order_by = "hostname DESC";
        break;
    case 'status_asc':
        $order_by = "status ASC";
        break;
    case 'status_desc':
        $order_by = "status DESC";
        break;
    case 'location_asc':
        $order_by = "location ASC";
        break;
    case 'location_desc':
        $order_by = "location DESC";
        break;
    case 'ip_asc':
    default:
        // Use CASE to safe-cast: only cast if it looks like an IP
        $order_by = "CASE WHEN ip_address ~ '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$' THEN LPAD(split_part(ip_address,'.',1),3,'0')||'.'||LPAD(split_part(ip_address,'.',2),3,'0')||'.'||LPAD(split_part(ip_address,'.',3),3,'0')||'.'||LPAD(split_part(ip_address,'.',4),3,'0') ELSE ip_address END ASC NULLS LAST";
        break;
}

// Pagination
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
if ($page < 1)
    $page = 1;
$limit_param = $_GET['limit'] ?? '15';
$limit = ($limit_param === 'all') ? 999999 : (int) $limit_param;
$offset = ($page - 1) * $limit;

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM ips WHERE $where_sql");
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();
$total_pages = ceil($total_items / $limit);

$sql = "SELECT * FROM ips WHERE $where_sql ORDER BY $order_by LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$ips = $stmt->fetchAll();

// Fetch last-edit info in a separate batch query to avoid PostgreSQL planner issues
if (!empty($ips)) {
    $ids = array_map('strval', array_column($ips, 'id'));
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $edit_stmt = $pdo->prepare(
        "SELECT DISTINCT ON (al.resource_id) al.resource_id, u.username, al.created_at
         FROM audit_logs al
         LEFT JOIN users u ON al.user_id = u.id
         WHERE al.resource_type = 'ip' AND al.resource_id IN ($ph)
         ORDER BY al.resource_id, al.created_at DESC"
    );
    $edit_stmt->execute($ids);
    $last_edits = [];
    foreach ($edit_stmt->fetchAll() as $row) {
        $last_edits[$row['resource_id']] = $row;
    }
    foreach ($ips as &$ip) {
        $edit = $last_edits[(string)$ip['id']] ?? null;
        $ip['last_edited_by'] = $edit['username'] ?? null;
        $ip['last_edited_at'] = $edit['created_at'] ?? null;
    }
    unset($ip);
}

$page_title = "IP Address Inventory";
$active_ip_tab = 'main';
$is_outsourced_ip = false;
$ip_badge_text = 'NETWORK IP';
$ip_heading = 'IP Address Inventory';
$ip_subtitle_html = '<span>Hospital Main IP address inventory pool and allocations.</span><span class="opacity-40">&bull;</span><a href="../computers/index.php" class="text-light-primary dark:text-dark-primary hover:underline font-label text-label-sm inline-flex items-center gap-1"><span>View Computer Inventory</span><span class="material-symbols-outlined text-[14px]">arrow_forward</span></a>';
$ip_pool_desc = 'Hospital main address pool';
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
require __DIR__ . '/_ip_workspace.php';