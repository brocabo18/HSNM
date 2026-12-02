<?php
require_once '../../config.php';
requireLogin();

// --- Auto-generate next Printer No. helper ---
function getNextPrinterNo($pdo)
{
    $stmt = $pdo->query("SELECT printer_no FROM printers ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetchColumn();
    if (!$last) {
        return 'PRI-OS-001';
    }
    // Extract numeric part from e.g. PRI-OS-042
    if (preg_match('/PRI-OS-(\d+)$/', $last, $m)) {
        $next = (int) $m[1] + 1;
        return 'PRI-OS-' . str_pad($next, 3, '0', STR_PAD_LEFT);
    }
    return 'PRI-OS-001';
}

// --- Excel Export (xlsx via SpreadsheetML + ZipArchive) ---
// --- CSV Template Download ---
if (isset($_GET['download_template']) && $_GET['download_template'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="printers_template.csv"');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['No.', 'Printer No.', 'Building', 'Floor', 'Department', 'Person Responsible', 'Date Issued', 'Signature', 'Remarks']);
    fputcsv($output, ['1', 'PRN-001', 'Main Building', '2F', 'Accounting', 'Juan Dela Cruz', '2026-01-15', '', 'Operational']);
    fclose($output);
    exit;
}

if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    $stmt = $pdo->query("SELECT * FROM printers ORDER BY id ASC");
    $items = $stmt->fetchAll();

    // Lists that drive dropdowns in the Add Printer form
    $buildings = ['ACIS','Bayanihan','Bio Safety','Capiz','Dietary','Frontline','HOPSS','Isolation','Lingap Baga','Medicine','OB-Gyne/Pedia','OPD','Orthopaedics','Surgery','Trauma','Wellness'];
    $floors    = ['GF','2F','3F','4F','5F','6F','7F'];

    // Helper: parse "Building Floor Department" back to its parts
    $parse_location = function(string $loc) use ($buildings, $floors): array {
        $remaining = $loc;
        $foundBuilding = '';
        $foundFloor    = '';
        foreach ($buildings as $b) {
            if (str_starts_with($remaining, $b)) {
                $foundBuilding = $b;
                $remaining     = ltrim(substr($remaining, strlen($b)));
                break;
            }
        }
        foreach ($floors as $f) {
            if (str_starts_with($remaining, $f)) {
                $foundFloor = $f;
                $remaining  = ltrim(substr($remaining, strlen($f)));
                break;
            }
        }
        return [$foundBuilding, $foundFloor, $remaining];
    };

    // ---- Build SpreadsheetML XML ----
    $xmlEsc = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

    // Shared strings
    $sharedStrings = [];
    $ssi = function(string $s) use (&$sharedStrings): int {
        $key = array_search($s, $sharedStrings, true);
        if ($key === false) { $sharedStrings[] = $s; $key = count($sharedStrings) - 1; }
        return $key;
    };

    // Column headers
    $headers = ['No.','Printer No.','Building','Floor','Department','Person Responsible','Date Issued','Signature','Remarks'];
    $rows = [];
    // header row
    $headerRow = [];
    foreach ($headers as $h) { $headerRow[] = ['t'=>'s','v'=>$ssi($h)]; }
    $rows[] = $headerRow;

    // data rows
    $rowNum = 1;
    foreach ($items as $item) {
        [$building, $floor, $dept] = $parse_location($item['location'] ?? '');
        $dateVal = '';
        if (!empty($item['date_issued'])) {
            // Excel date serial (days since 1899-12-30)
            $ts = strtotime($item['date_issued']);
            $dateVal = ($ts !== false) ? floor(($ts / 86400) + 25569) : '';
        }
        $row = [
            ['t'=>'n','v'=>$rowNum++],
            ['t'=>'s','v'=>$ssi($item['printer_no'] ?? '')],
            ['t'=>'s','v'=>$ssi($building)],
            ['t'=>'s','v'=>$ssi($floor)],
            ['t'=>'s','v'=>$ssi($dept)],
            ['t'=>'s','v'=>$ssi($item['person_responsible'] ?? '')],
            ['t'=>(!empty($dateVal) ? 'date' : 's'),'v'=>(!empty($dateVal) ? $dateVal : $ssi(''))],
            ['t'=>'s','v'=>$ssi($item['signature'] ?? '')],
            ['t'=>'s','v'=>$ssi($item['remarks'] ?? '')],
        ];
        $rows[] = $row;
    }

    // worksheet XML
    $cols = ['A','B','C','D','E','F','G','H','I'];
    $sheetXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
    $sheetXml .= ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
    $sheetXml .= '<sheetData>';
    foreach ($rows as $ri => $row) {
        $rIdx = $ri + 1;
        $sheetXml .= "<row r=\"$rIdx\">";
        foreach ($row as $ci => $cell) {
            $colLetter = $cols[$ci];
            $ref = $colLetter . $rIdx;
            if ($cell['t'] === 's') {
                $sheetXml .= "<c r=\"$ref\" t=\"s\"><v>{$cell['v']}</v></c>";
            } elseif ($cell['t'] === 'date') {
                $sheetXml .= "<c r=\"$ref\" s=\"1\"><v>{$cell['v']}</v></c>";
            } else {
                $sheetXml .= "<c r=\"$ref\"><v>{$cell['v']}</v></c>";
            }
        }
        $sheetXml .= '</row>';
    }
    $sheetXml .= '</sheetData>';

    // Data validation for Building (column C) and Floor (column D)
    $totalDataRows = count($items) + 1; // +1 for header
    $lastRow = max($totalDataRows + 50, 200); // extend validation range
    $buildingFormula = '"' . implode(',', $buildings) . '"';
    $floorFormula    = '"' . implode(',', $floors) . '"';
    $sheetXml .= '<dataValidations count="2">';
    $sheetXml .= '<dataValidation type="list" allowBlank="1" showDropDown="0" sqref="C2:C' . $lastRow . '">';
    $sheetXml .= '<formula1>' . $xmlEsc($buildingFormula) . '</formula1>';
    $sheetXml .= '</dataValidation>';
    $sheetXml .= '<dataValidation type="list" allowBlank="1" showDropDown="0" sqref="D2:D' . $lastRow . '">';
    $sheetXml .= '<formula1>' . $xmlEsc($floorFormula) . '</formula1>';
    $sheetXml .= '</dataValidation>';
    $sheetXml .= '</dataValidations>';
    $sheetXml .= '</worksheet>';

    // shared strings XML
    $ssXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $ssXml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($sharedStrings) . '" uniqueCount="' . count($sharedStrings) . '">';
    foreach ($sharedStrings as $s) {
        $ssXml .= '<si><t xml:space="preserve">' . $xmlEsc($s) . '</t></si>';
    }
    $ssXml .= '</sst>';

    // styles XML (cell format index 1 = date)
    $stylesXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $stylesXml .= '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    $stylesXml .= '<numFmts count="1"><numFmt numFmtId="164" formatCode="YYYY-MM-DD"/></numFmts>';
    $stylesXml .= '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>';
    $stylesXml .= '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>';
    $stylesXml .= '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>';
    $stylesXml .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>';
    $stylesXml .= '<cellXfs count="2">';
    $stylesXml .= '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>';
    $stylesXml .= '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>';
    $stylesXml .= '</cellXfs>';
    $stylesXml .= '</styleSheet>';

    // workbook XML
    $workbookXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $workbookXml .= '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
    $workbookXml .= '<sheets><sheet name="Printers" sheetId="1" r:id="rId1"/></sheets>';
    $workbookXml .= '</workbook>';

    // relationships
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

    // Write to temp zip
    $tmpFile = tempnam(sys_get_temp_dir(), 'printers_') . '.xlsx';
    $zip = new ZipArchive();
    $zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml',          $contentTypes);
    $zip->addFromString('_rels/.rels',                   $rootRels);
    $zip->addFromString('xl/workbook.xml',               $workbookXml);
    $zip->addFromString('xl/_rels/workbook.xml.rels',    $wbRels);
    $zip->addFromString('xl/worksheets/sheet1.xml',      $sheetXml);
    $zip->addFromString('xl/sharedStrings.xml',          $ssXml);
    $zip->addFromString('xl/styles.xml',                 $stylesXml);
    $zip->close();

    $filename = 'printers_export_' . date('Y-m-d_His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tmpFile));
    readfile($tmpFile);
    unlink($tmpFile);
    exit;
}

// --- Handle Actions ---
$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_msg = "Security validation failed. Please refresh and try again.";

    } elseif ($_POST['action'] === 'add_printer') {
        $printer_no = trim($_POST['printer_no'] ?? '');
        // Merge location fields
        $building = trim($_POST['building'] ?? '');
        $floor = trim($_POST['floor'] ?? '');
        $dept_input = trim($_POST['department'] ?? '');
        $location = trim("$building $floor $dept_input");
        $person_responsible = trim($_POST['person_responsible'] ?? '');
        $date_issued = $_POST['date_issued'] ?? null;
        if (empty($date_issued))
            $date_issued = null;
        $signature = trim($_POST['signature'] ?? '');
        $remarks = trim($_POST['remarks'] ?? '');

        if (empty($printer_no)) {
            $error_msg = "Printer No. is required.";
        } else {
            // Check duplicate
            $chk = $pdo->prepare("SELECT COUNT(*) FROM printers WHERE printer_no = ?");
            $chk->execute([$printer_no]);
            if ($chk->fetchColumn() > 0) {
                $error_msg = "Printer No. '$printer_no' already exists.";
            } else {
                try {
                    $stmt = $pdo->prepare("INSERT INTO printers (printer_no, location, person_responsible, date_issued, signature, remarks) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$printer_no, $location, $person_responsible, $date_issued, $signature, $remarks]);
                    $new_id = $pdo->lastInsertId();
                    logAudit($pdo, 'add_printer', "Added Printer | No: $printer_no | Location: $location | Person: $person_responsible", 'printers', $new_id);
                    /* logChangelog($pdo, 'feature', 'Printers', "Added Printer: $printer_no", "Location: $location | Person: $person_responsible"); removed */
                    $success_msg = "Printer added successfully.";
                } catch (Exception $e) {
                    $error_msg = "Error adding printer: " . $e->getMessage();
                }
            }
        }

    } elseif ($_POST['action'] === 'edit_printer') {
        $id = (int) ($_POST['id'] ?? 0);
        $printer_no = trim($_POST['printer_no'] ?? '');
        // Merge location fields
        $building = trim($_POST['building'] ?? '');
        $floor = trim($_POST['floor'] ?? '');
        $dept_input = trim($_POST['department'] ?? '');
        $location = trim("$building $floor $dept_input");
        $person_responsible = trim($_POST['person_responsible'] ?? '');
        $date_issued = $_POST['date_issued'] ?? null;
        if (empty($date_issued))
            $date_issued = null;
        $signature = trim($_POST['signature'] ?? '');
        $remarks = trim($_POST['remarks'] ?? '');

        if ($id && !empty($printer_no)) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM printers WHERE printer_no = ? AND id != ?");
            $chk->execute([$printer_no, $id]);
            if ($chk->fetchColumn() > 0) {
                $error_msg = "Printer No. '$printer_no' already exists.";
            } else {
                try {
                    // Snapshot old record for field-level diff
                    $snap_pr = $pdo->prepare("SELECT * FROM printers WHERE id = ?");
                    $snap_pr->execute([$id]);
                    $old_pr = $snap_pr->fetch(PDO::FETCH_ASSOC) ?: [];

                    $stmt = $pdo->prepare("UPDATE printers SET printer_no=?, location=?, person_responsible=?, date_issued=?, signature=?, remarks=?, updated_at=NOW() WHERE id=?");
                    $stmt->execute([$printer_no, $location, $person_responsible, $date_issued, $signature, $remarks, $id]);

                    $pr_labels = [
                        'printer_no' => 'Printer No', 'location' => 'Location',
                        'person_responsible' => 'Person Responsible', 'date_issued' => 'Date Issued',
                        'signature' => 'Signature', 'remarks' => 'Remarks',
                    ];
                    $new_pr = [
                        'printer_no' => $printer_no, 'location' => $location,
                        'person_responsible' => $person_responsible, 'date_issued' => $date_issued,
                        'signature' => $signature, 'remarks' => $remarks,
                    ];
                    $pr_changes = [];
                    foreach ($pr_labels as $f => $lbl) {
                        $o = trim((string)($old_pr[$f] ?? '')); $n = trim((string)($new_pr[$f] ?? ''));
                        if ($o !== $n) $pr_changes[] = "{$lbl}: \"{$o}\" → \"{$n}\"";
                    }
                    $pr_detail = empty($pr_changes)
                        ? "Updated Printer (no field changes) | ID: $id | No: $printer_no"
                        : "Updated Printer | No: $printer_no | " . implode(' | ', $pr_changes);
                    logAudit($pdo, 'update_printer', $pr_detail, 'printers', $id);
                    /* logChangelog removed */
                    $success_msg = "Printer updated successfully.";

                } catch (Exception $e) {
                    $error_msg = "Error updating printer: " . $e->getMessage();
                }
            }
        }

    } elseif ($_POST['action'] === 'delete_printer') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id) {
            try {
                $snap = $pdo->prepare("SELECT * FROM printers WHERE id = ?");
                $snap->execute([$id]);
                $del = $snap->fetch(PDO::FETCH_ASSOC);
                $del_detail = "Deleted Printer ID $id";
                if ($del) {
                    $del_detail = "Deleted Printer | ID: $id | No: {$del['printer_no']} | Location: {$del['location']} | Person: {$del['person_responsible']}";
                }
                $stmt = $pdo->prepare("DELETE FROM printers WHERE id = ?");
                $stmt->execute([$id]);
                logAudit($pdo, 'delete_printer', $del_detail, 'printers', $id);
                /* if ($del) logChangelog($pdo, 'bugfix', 'Printers', "Removed Printer: ...", ...); removed — data changes not tracked in changelog */
                $success_msg = "Printer deleted successfully.";
            } catch (Exception $e) {
                $error_msg = "Error deleting printer: " . $e->getMessage();
            }
        }

    } elseif ($_POST['action'] === 'import_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === 0) {
            try {
                $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
                $header = fgetcsv($file); // Skip header row
                $imported = 0;
                $duplicates = 0;
                $errors = [];

                while (($row = fgetcsv($file)) !== false) {
                    if (count($row) < 2)
                        continue;

                    $printer_no = trim($row[1] ?? '');
                    if (empty($printer_no))
                        continue;

                    // Skip duplicates
                    $chk = $pdo->prepare("SELECT COUNT(*) FROM printers WHERE printer_no = ?");
                    $chk->execute([$printer_no]);
                    if ($chk->fetchColumn() > 0) {
                        $duplicates++;
                        continue;
                    }

                    try {
                        // New column layout: No. | Printer No. | Building | Floor | Department | Person Responsible | Date Issued | Signature | Remarks
                        $building           = trim($row[2] ?? '');
                        $floor              = trim($row[3] ?? '');
                        $dept               = trim($row[4] ?? '');
                        $location           = trim("$building $floor $dept");
                        $person_responsible = trim($row[5] ?? '');
                        $date_raw           = trim($row[6] ?? '');
                        $date_issued        = !empty($date_raw) ? $date_raw : null;
                        $signature          = trim($row[7] ?? '');
                        $remarks            = trim($row[8] ?? '');

                        $ins = $pdo->prepare("INSERT INTO printers (printer_no, location, person_responsible, date_issued, signature, remarks) VALUES (?, ?, ?, ?, ?, ?)");
                        $ins->execute([$printer_no, $location, $person_responsible, $date_issued, $signature, $remarks]);
                        $imported++;
                    } catch (Exception $e) {
                        $errors[] = "Row " . ($imported + $duplicates + 1) . ": " . $e->getMessage();
                    }
                }

                fclose($file);

                $msg_parts = ["Imported $imported printers"];
                if ($duplicates > 0)
                    $msg_parts[] = "$duplicates duplicates skipped";
                if (!empty($errors))
                    $msg_parts[] = count($errors) . " failed";

                $success_msg = implode(", ", $msg_parts) . ".";
                logAudit($pdo, 'import_printers', "Imported $imported printers (Skipped $duplicates)", 'printers', null);
            } catch (Exception $e) {
                $error_msg = "Error importing CSV: " . $e->getMessage();
            }
        } else {
            $error_msg = "Please upload a valid CSV file.";
        }
    }
}

$isAjaxPost = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_POST['ajax']) && $_POST['ajax'] === '1');
if ($isAjaxPost && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $ok = empty($error_msg);
    $tp = (int)($pdo->query("SELECT COUNT(*) FROM printers")->fetchColumn() ?: 0);
    $ip = (int)($pdo->query("SELECT COUNT(*) FROM printers WHERE date_issued IS NOT NULL")->fetchColumn() ?: 0);
    $up = max(0, $tp - $ip);
    $tl = (int)($pdo->query("SELECT COUNT(DISTINCT location) FROM printers WHERE location IS NOT NULL AND location != ''")->fetchColumn() ?: 0);
    $wu = (int)($pdo->query("SELECT COUNT(*) FROM printers WHERE person_responsible IS NOT NULL AND person_responsible != ''")->fetchColumn() ?: 0);
    echo json_encode([
        'ok' => $ok,
        'message' => $ok ? ($success_msg ?: 'Saved successfully.') : $error_msg,
        'stats' => [
            'total'     => $tp,
            'issued'    => $ip,
            'unissued'  => $up,
            'locations' => $tl,
            'with_user' => $wu,
        ],
    ]);
    exit;
}

// --- Filtering & Sorting ---
$search_term = $_GET['search'] ?? '';
$sort_by = $_GET['sort'] ?? 'id_asc';

$where_clauses = ["1=1"];
$params = [];

if ($search_term) {
    $where_clauses[] = "(printer_no ILIKE ? OR location ILIKE ? OR person_responsible ILIKE ? OR remarks ILIKE ?)";
    $term = "%$search_term%";
    for ($i = 0; $i < 4; $i++)
        $params[] = $term;
}

$where_sql = implode(' AND ', $where_clauses);
$order_by = "id ASC";
switch ($sort_by) {
    case 'id_desc':
        $order_by = "id DESC";
        break;
    case 'date_asc':
        $order_by = "date_issued ASC NULLS LAST";
        break;
    case 'date_desc':
        $order_by = "date_issued DESC NULLS LAST";
        break;
    case 'office_asc':
        $order_by = "location ASC";
        break;
}

// --- Pagination ---
$page = max(1, (int) ($_GET['page'] ?? 1));
$is_ajax = isset($_GET['ajax']);
$limit_param = $_GET['limit'] ?? '15';
$limit = ($limit_param === 'all') ? 999999 : (int) $limit_param;
$offset = ($page - 1) * $limit;

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM printers WHERE $where_sql");
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();
$total_pages = $limit < 999999 ? ceil($total_items / $limit) : 1;

$sql = "SELECT t.*, last_edit.username AS last_edited_by, last_edit.created_at AS last_edited_at
    FROM printers t
    LEFT JOIN LATERAL (
        SELECT u.username, al.created_at
        FROM audit_logs al
        LEFT JOIN users u ON al.user_id = u.id
        WHERE al.resource_type = 'printers' AND al.resource_id::text = t.id::text
        ORDER BY al.created_at DESC
        LIMIT 1
    ) last_edit ON true
    WHERE $where_sql ORDER BY $order_by LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$printers = $stmt->fetchAll();

// Row offset for "No." column
$row_offset = $offset;

$next_printer_no = getNextPrinterNo($pdo);

// Stats
$total_printers   = (int)$pdo->query("SELECT COUNT(*) FROM printers")->fetchColumn();
$issued_printers  = (int)$pdo->query("SELECT COUNT(*) FROM printers WHERE date_issued IS NOT NULL")->fetchColumn();
$unissued_printers = max(0, $total_printers - $issued_printers);
$total_locations  = (int)$pdo->query("SELECT COUNT(DISTINCT location) FROM printers WHERE location IS NOT NULL AND location != ''")->fetchColumn();
$with_user        = (int)$pdo->query("SELECT COUNT(*) FROM printers WHERE person_responsible IS NOT NULL AND person_responsible != ''")->fetchColumn();

$page_title = "Canon LBP 2900 Printers";
if (!$is_ajax) {
    require_once '../../includes/header.php';
    require_once '../../includes/sidebar.php';
}
?>

<?php if (!$is_ajax): ?>
    <main data-hsnm-workspace class="flex-1 min-w-0 overflow-y-auto custom-scrollbar bg-light-background dark:bg-dark-background print:overflow-visible">
    <div class="w-full max-w-[1680px] mx-auto px-gutter-md lg:px-page-margin py-gutter-lg flex flex-col gap-gutter-lg relative z-10">
        <!-- Header -->
        <header class="flex flex-col md:flex-row md:items-center justify-between gap-gutter-md no-print">
            <div>
                <div class="flex items-center gap-gutter-sm mb-1">
                    <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary uppercase">Printer Inventory</span>
                </div>
                <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Canon LBP 2900 Printers</h1>
                <p class="font-body text-body-md text-light-outline dark:text-dark-outline mt-0.5">Printer inventory, deployments, and issuance records.</p>
            </div>
            <div class="no-print flex flex-wrap items-center gap-gutter-sm">
                <button type="button" onclick="toggleInlinePanel('addPrinterPanel')"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer transition-all">
                    <span class="material-symbols-outlined text-title-md">add</span>
                    <span>Add Printer</span>
                </button>
                <button type="button" onclick="toggleInlinePanel('importPrinterPanel')"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                    <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                    <span>Import CSV</span>
                </button>
                <a href="?export=excel"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md">
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">table_chart</span>
                    <span>Export Excel</span>
                </a>
                <button type="button" onclick="printData()"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                    <span class="material-symbols-outlined text-title-md">print</span>
                    <span>Print</span>
                </button>
            </div>
        </header>

        <!-- Alerts -->
        <?php if ($success_msg): ?>
            <div class="p-3 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary text-light-on-surface dark:text-dark-on-surface font-body text-body-md flex items-center justify-between no-print">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
                    <span><?= htmlspecialchars($success_msg) ?></span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
            </div>
        <?php endif; ?>
        <?php if ($error_msg): ?>
            <div class="p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md flex items-center justify-between no-print">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md">error</span>
                    <span><?= htmlspecialchars($error_msg) ?></span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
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
        <section data-hsnm-refresh="kpis" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-gutter-md no-print">
            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total Printers</span>
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">print</span>
                </div>
                <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_printers) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Total registered units</span>
            </div>
            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Issued Units</span>
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">task_alt</span>
                </div>
                <span data-kpi="issued" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($issued_printers) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Deployed to wards/offices</span>
            </div>
            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">In Stock / Pool</span>
                    <span class="material-symbols-outlined text-title-md text-sky-500">inventory_2</span>
                </div>
                <span data-kpi="unissued" class="font-headline text-headline-md tabular-nums text-sky-500"><?= number_format($unissued_printers) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Available for assignment</span>
            </div>
            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Locations</span>
                    <span class="material-symbols-outlined text-title-md text-indigo-400">location_on</span>
                </div>
                <span data-kpi="locations" class="font-headline text-headline-md tabular-nums text-indigo-400"><?= number_format($total_locations) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Offices with units</span>
            </div>
            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm col-span-2 sm:col-span-1">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Assigned Users</span>
                    <span class="material-symbols-outlined text-title-md text-amber-500">person</span>
                </div>
                <span data-kpi="with_user" class="font-headline text-headline-md tabular-nums text-amber-500"><?= number_format($with_user) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">With designated custodian</span>
            </div>
        </section>

        <?php
        $prfc = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
        $prlbl = 'font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant';
        $pr_buildings = ['ACIS','Bayanihan','Bio Safety','Capiz','Dietary','Frontline','HOPSS','Isolation','Lingap Baga','Medicine','OB-Gyne/Pedia','OPD','Orthopaedics','Surgery','Trauma','Wellness'];
        ?>

        <!-- Inline AJAX Panel 1: Add Printer -->
        <section id="addPrinterPanel" data-panel-group="printers" aria-labelledby="inline-add-printer-heading"
            class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
            <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">print</span>
                    <h2 id="inline-add-printer-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Add Printer</h2>
                </div>
                <button type="button" data-close-panel="addPrinterPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">close</span> Close
                </button>
            </div>
            <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
            <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="add_printer">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-md">
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Printer No. <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="printer_no" id="add_printer_no" value="<?= htmlspecialchars($next_printer_no) ?>" required placeholder="e.g. PRI-OS-001" class="<?= $prfc ?> font-mono"></label>
                    <label class="flex flex-col gap-gutter-xs">
                        <span class="<?= $prlbl ?>">Building</span>
                        <select name="building" class="<?= $prfc ?> cursor-pointer">
                            <option value="">Select Building</option>
                            <?php foreach ($pr_buildings as $b): ?><option value="<?= $b ?>"><?= $b ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="flex flex-col gap-gutter-xs">
                        <span class="<?= $prlbl ?>">Floor</span>
                        <select name="floor" class="<?= $prfc ?> cursor-pointer">
                            <option value="">Select Floor</option>
                            <?php foreach (['GF','2F','3F','4F','5F','6F','7F'] as $fl): ?><option value="<?= $fl ?>"><?= $fl ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Department</span><input type="text" name="department" placeholder="Department / Section" class="<?= $prfc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Person Responsible</span><input type="text" name="person_responsible" placeholder="Full Name" class="<?= $prfc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Date Issued</span><input type="date" name="date_issued" class="<?= $prfc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Signature</span><input type="text" name="signature" placeholder="Optional" class="<?= $prfc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Remarks</span><input type="text" name="remarks" placeholder="Optional" class="<?= $prfc ?>"></label>
                </div>
                <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                    <button type="button" data-close-panel="addPrinterPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                    <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Save Printer</button>
                </div>
            </form>
        </section>

        <!-- Inline AJAX Panel 2: Edit Printer -->
        <section id="editPrinterPanel" data-panel-group="printers" data-inline-edit-panel aria-labelledby="inline-edit-printer-heading"
            class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
            <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">edit</span>
                    <h2 id="inline-edit-printer-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit Printer</h2>
                    <span id="editPrinterBadge" class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-mono text-body-sm text-light-primary dark:text-dark-primary"></span>
                </div>
                <button type="button" data-close-panel="editPrinterPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">close</span> Close
                </button>
            </div>
            <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
            <form method="POST" data-ajax-form data-reset-on-success="false" class="flex flex-col gap-gutter-md">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="edit_printer">
                <input type="hidden" name="id" id="edit_id">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-md">
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Printer No. <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="printer_no" id="edit_printer_no" required class="<?= $prfc ?> font-mono"></label>
                    <label class="flex flex-col gap-gutter-xs">
                        <span class="<?= $prlbl ?>">Building</span>
                        <select name="building" id="edit_building" class="<?= $prfc ?> cursor-pointer">
                            <option value="">Select Building</option>
                            <?php foreach ($pr_buildings as $b): ?><option value="<?= $b ?>"><?= $b ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="flex flex-col gap-gutter-xs">
                        <span class="<?= $prlbl ?>">Floor</span>
                        <select name="floor" id="edit_floor" class="<?= $prfc ?> cursor-pointer">
                            <option value="">Select Floor</option>
                            <?php foreach (['GF','2F','3F','4F','5F','6F','7F'] as $fl): ?><option value="<?= $fl ?>"><?= $fl ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Department</span><input type="text" name="department" id="edit_department" class="<?= $prfc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Person Responsible</span><input type="text" name="person_responsible" id="edit_person_responsible" class="<?= $prfc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Date Issued</span><input type="date" name="date_issued" id="edit_date_issued" class="<?= $prfc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Signature</span><input type="text" name="signature" id="edit_signature" class="<?= $prfc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $prlbl ?>">Remarks</span><input type="text" name="remarks" id="edit_remarks" class="<?= $prfc ?>"></label>
                </div>
                <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                    <button type="button" data-close-panel="editPrinterPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                    <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Save Changes</button>
                </div>
            </form>
        </section>

        <!-- Inline AJAX Panel 3: Import CSV -->
        <section id="importPrinterPanel" data-panel-group="printers" aria-labelledby="inline-import-printer-heading"
            class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-amber-500/60 p-gutter-lg">
            <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                    <h2 id="inline-import-printer-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Import Printers (CSV)</h2>
                </div>
                <button type="button" data-close-panel="importPrinterPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">close</span> Close
                </button>
            </div>
            <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
            <form method="POST" enctype="multipart/form-data" data-ajax-form class="flex flex-col md:flex-row md:items-end justify-between gap-gutter-md">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="import_csv">
                <div class="flex-1 flex flex-col gap-gutter-xs">
                    <label class="<?= $prlbl ?>">Select CSV File</label>
                    <input type="file" name="csv_file" accept=".csv" required
                        class="w-full px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-sm text-light-on-surface dark:text-dark-on-surface file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:bg-light-primary-container file:text-light-on-primary-container file:font-label file:text-label-sm">
                </div>
                <div class="flex flex-wrap items-center gap-gutter-sm shrink-0">
                    <a href="?download_template=csv" class="inline-flex items-center gap-1 px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface">
                        <span class="material-symbols-outlined text-[18px] text-amber-500">download</span> Download Template
                    </a>
                    <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Upload &amp; Import</button>
                </div>
            </form>
        </section>

        <!-- Control Bar -->
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md no-print">
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <div class="relative flex-1 min-w-[220px]">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]">search</span>
                    <input type="text" name="search" id="searchInput" value="<?= htmlspecialchars($search_term) ?>"
                        placeholder="Search Printer No, Location, Person..."
                        class="w-full pl-9 pr-3 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-800 dark:text-slate-200 focus:outline-none focus:border-primary">
                </div>

                <!-- Sort -->
                <select name="sort" onchange="this.form.submit()"
                    class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                    <option value="id_asc" <?= $sort_by === 'id_asc' ? 'selected' : '' ?>>No. (Oldest First)</option>
                    <option value="id_desc" <?= $sort_by === 'id_desc' ? 'selected' : '' ?>>No. (Newest First)</option>
                    <option value="date_asc" <?= $sort_by === 'date_asc' ? 'selected' : '' ?>>Date Issued (Asc)</option>
                    <option value="date_desc" <?= $sort_by === 'date_desc' ? 'selected' : '' ?>>Date Issued (Desc)</option>
                    <option value="office_asc" <?= $sort_by === 'office_asc' ? 'selected' : '' ?>>Location (A-Z)</option>
                </select>

                <!-- Per page -->
                <select name="limit" onchange="this.form.submit()"
                    class="px-2 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                    <option value="15" <?= $limit_param == '15' ? 'selected' : '' ?>>15</option>
                    <option value="50" <?= $limit_param == '50' ? 'selected' : '' ?>>50</option>
                    <option value="100" <?= $limit_param == '100' ? 'selected' : '' ?>>100</option>
                    <option value="all" <?= $limit_param === 'all' ? 'selected' : '' ?>>All</option>
                </select>

                <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-200 dark:bg-[#232b3d] hover:bg-slate-300 dark:hover:bg-[#2e384e] text-slate-700 dark:text-slate-300 text-xs font-bold transition-all">Filter</button>
                <?php if ($search_term !== ''): ?>
                    <a href="index.php" class="px-2.5 py-1.5 rounded-lg bg-red-500/10 text-red-500 hover:bg-red-500/20 text-xs font-semibold">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Table -->
    <?php endif; ?>

    <div id="printers-table-container" data-hsnm-refresh="table"
        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden transition-opacity duration-200">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-light-surface-container dark:bg-dark-surface-container border-b border-light-outline-variant dark:border-dark-outline-variant">
                        <th class="no-print px-3 py-3 w-8 text-center text-slate-500">
                            <input type="checkbox" onclick="toggleAll(this)"
                                class="rounded border-slate-300 dark:border-[#232b3d] bg-slate-50 dark:bg-[#101622] text-primary focus:ring-primary h-3 w-3">
                        </th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase w-12 text-center">No.</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Printer
                            No.</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Location
                        </th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Person
                            Responsible</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Date
                            Issued</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Signature
                        </th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Remarks
                        </th>
                        <th class="no-print px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Last Edited By</th>
                        <th
                            class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase text-right whitespace-nowrap no-print">
                            Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#232b3d]/50">
                    <?php if (empty($printers)): ?>
                        <tr>
                            <td colspan="9" class="px-6 py-12 text-center text-slate-500">No printers found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($printers as $i => $item): ?>
                            <tr class="hover:bg-white/5 dark:hover:bg-white/5 hover:bg-slate-50 transition-colors text-xs" data-item='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>'>
                                <td class="no-print px-3 py-3 text-center">
                                    <input type="checkbox"
                                        class="item-checkbox rounded border-slate-300 dark:border-[#232b3d] bg-slate-50 dark:bg-[#101622] text-primary focus:ring-primary h-3 w-3"
                                        value="<?= $item['id'] ?>">
                                </td>
                                <td class="px-4 py-3 text-slate-500 text-center">
                                    <?= $row_offset + $i + 1 ?>
                                </td>
                                <td class="px-4 py-3 font-medium text-slate-900 dark:text-white whitespace-nowrap">
                                    <a href="#" onclick='openEditModal(<?= json_encode($item) ?>)'
                                        class="text-primary hover:underline font-bold">
                                        <?= htmlspecialchars($item['printer_no']) ?>
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                    <?= htmlspecialchars($item['location'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                                    <?= htmlspecialchars($item['person_responsible'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                    <?= $item['date_issued'] ? date('M d, Y', strtotime($item['date_issued'])) : '-' ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['signature'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['remarks'] ?: '-') ?>
                                </td>
                                <td class="no-print px-4 py-3 whitespace-nowrap">
                                    <?php if (!empty($item['last_edited_by'])): ?>
                                        <div class="text-[10px] font-semibold text-slate-700 dark:text-slate-300"><?= htmlspecialchars($item['last_edited_by']) ?></div>
                                        <div class="text-[9px] text-slate-400"><?= date('M d, Y H:i', strtotime($item['last_edited_at'])) ?></div>
                                    <?php else: ?>
                                        <span class="text-slate-400 text-[10px]">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="no-print py-2.5 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 text-light-outline dark:text-dark-outline">
                                        <button type="button" onclick='openEditModal(<?= htmlspecialchars(json_encode($item), ENT_QUOTES) ?>)' title="Edit printer"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary cursor-pointer">
                                            <span class="material-symbols-outlined text-title-sm">edit</span>
                                        </button>
                                        <form method="POST" data-ajax-form data-ajax-confirm="Delete printer <?= htmlspecialchars($item['printer_no'], ENT_QUOTES) ?>?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="delete_printer">
                                            <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                            <button type="submit" title="Delete printer" class="p-1 rounded hover:bg-light-error-container/30 dark:hover:bg-dark-error-container/30 hover:text-light-error dark:hover:text-dark-error cursor-pointer">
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
    </div>

    <?php if (!$is_ajax): ?>
    </div>

    <script>
        function openEditModal(item) {
            document.getElementById('edit_id').value = item.id;
            const badge = document.getElementById('editPrinterBadge');
            if (badge) badge.textContent = item.printer_no || ('ID #' + item.id);
            document.getElementById('edit_printer_no').value = item.printer_no || '';

            // Parse location back into building / floor / department
            // Location stored as "Building Floor Department"
            const loc = item.location || '';
            const buildings = ['ACIS', 'Bayanihan', 'Bio Safety', 'Capiz', 'Dietary', 'Frontline', 'HOPSS', 'Isolation', 'Lingap Baga', 'Medicine', 'OB-Gyne/Pedia', 'OPD', 'Orthopaedics', 'Surgery', 'Trauma', 'Wellness'];
            const floors = ['GF', '2F', '3F', '4F', '5F', '6F', '7F'];
            let foundBuilding = '', foundFloor = '', remaining = loc;

            for (const b of buildings) {
                if (remaining.startsWith(b)) {
                    foundBuilding = b;
                    remaining = remaining.slice(b.length).trim();
                    break;
                }
            }
            for (const f of floors) {
                if (remaining.startsWith(f)) {
                    foundFloor = f;
                    remaining = remaining.slice(f.length).trim();
                    break;
                }
            }

            document.getElementById('edit_building').value = foundBuilding;
            document.getElementById('edit_floor').value = foundFloor;
            document.getElementById('edit_department').value = remaining;

            document.getElementById('edit_person_responsible').value = item.person_responsible || '';
            // date_issued may be stored as "YYYY-MM-DD HH:MM:SS" — slice to just the date part
            document.getElementById('edit_date_issued').value = (item.date_issued || '').slice(0, 10);
            document.getElementById('edit_signature').value = item.signature || '';
            document.getElementById('edit_remarks').value = item.remarks || '';
            if (typeof toggleInlinePanel === 'function') {
                toggleInlinePanel('editPrinterPanel', true, { focusSelector: '#edit_printer_no', resetDirtyFromCurrent: true });
            }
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

            // Use selective filtering only if SOME (not all) rows are checked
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
            }, 150);
        }

        // Live Search
        const searchInput = document.getElementById('searchInput');
        let searchTimeout;
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    const searchParams = new URLSearchParams(window.location.search);
                    if (this.value) {
                        searchParams.set('search', this.value);
                    } else {
                        searchParams.delete('search');
                    }
                    searchParams.delete('page');
                    window.location.search = searchParams.toString();
                }, 400);
            });
        }
    </script>

    <?php require_once '../../includes/footer.php'; ?>
<?php endif; ?>
