# Hardware & Security Network Management (HSNM)
## Official Operations & User Manual (SOP Manual)
**Version:** v1.16.x (`v1.16.0+`)  
**Last Updated:** December 16, 2026  
**Target Audience:** Hospital IT Staff, Network Administrators, Property Custodians, and Technical Support Personnel  
**Web Portal:** `http://ihoms/HSNM` *(or `http://192.163.10.11/HSNM`)*

---

## Table of Contents
1. [Introduction & System Navigation](#1-introduction--system-navigation)
   - [1.1 Accessing the Portal](#11-accessing-the-portal)
   - [1.2 Executive Dashboard Overview](#12-executive-dashboard-overview)
2. [Authentication & Session Security](#2-authentication--session-security)
3. [Central Computer Inventory](#3-central-computer-inventory)
   - [3.1 Searching, Filtering & Pagination](#31-searching-filtering--pagination)
   - [3.2 Adding a New Computer](#32-adding-a-new-computer)
   - [3.3 Standard Operating Procedure: Transferring a Computer to a Satellite](#33-standard-operating-procedure-transferring-a-computer-to-a-satellite)
   - [3.4 Computer Lifecycle & Maintenance Status](#34-computer-lifecycle--maintenance-status)
   - [3.5 Excel & CSV Exporting & Printing](#35-excel--csv-exporting--printing)
   - [3.6 Bulk CSV Importing](#36-bulk-csv-importing)
   - [3.7 Supervisor Approval Queue (SOP)](#37-supervisor-approval-queue-sop)
   - [3.8 Trash & Restore (Soft-Delete Recycle Bin)](#38-trash--restore-soft-delete-recycle-bin)
   - [3.9 Persistent Multi-Search Selection & Bulk Edit](#39-persistent-multi-search-selection--bulk-edit)
   - [3.10 Detecting & Using Skipped Control Numbers](#310-detecting--using-skipped-control-numbers)
4. [Multi-Facility Satellite Management (JASMC-ST, JASMC-VT, DOH-JBL-CMC)](#4-multi-facility-satellite-management-jasmc-st-jasmc-vt-doh-jbl-cmc)
   - [4.1 Satellite Workstation Inventories](#41-satellite-workstation-inventories)
   - [4.2 Satellite IP Address Inventories](#42-satellite-ip-address-inventories)
   - [4.3 Cross-Facility Top Switcher Tabs](#43-cross-facility-top-switcher-tabs)
   - [4a. Outsourced / Donated Equipment Inventories](#4a-outsourced--donated-equipment-inventories)
   - [4b. DHCP Computers Management (`/modules/ips_dhcp/`)](#4b-dhcp-computers-management-modulesips_dhcp)
5. [Capital Asset Inventory Management](#5-capital-asset-inventory-management)
   - [5.1 One-Click Computer to Asset Synchronization](#51-one-click-computer-to-asset-synchronization)
   - [5.2 Managing Property Assets & Financial Valuation](#52-managing-property-assets--financial-valuation)
   - [5.3 Printing Official Computer Unit Inventory Forms](#53-printing-official-computer-unit-inventory-forms)
6. [Preventive Maintenance (PM) Checklist & Inspection](#6-preventive-maintenance-pm-checklist--inspection)
   - [6.1 Conducting a 22-Point Digital Audit](#61-conducting-a-22-point-digital-audit)
   - [6.2 Real-Time Health Scoring & Findings](#62-real-time-health-scoring--findings)
   - [6.3 Printing Official PM Inspection Certificates](#63-printing-official-pm-inspection-certificates)
7. [IP Address Management & Diagnostic Scanners](#7-ip-address-management--diagnostic-scanners)
   - [7.1 Single & Batch Ping Diagnostics](#71-single--batch-ping-diagnostics)
   - [7.2 Non-ICMP Discovery (ARP & MAC Scanning)](#72-non-icmp-discovery-arp--mac-scanning)
8. [Reconciliation: Compare & Sync Engine](#8-reconciliation-compare--sync-engine)
9. [Software Licensing: Microsoft Office Tracking](#9-software-licensing-microsoft-office-tracking)
10. [Network Infrastructure & Endpoint Security](#10-network-infrastructure--endpoint-security)
11. [Hospital Auxiliaries (Printers, PABX, Queueing TV, ICS, Links)](#11-hospital-auxiliaries-printers-pabx-queueing-tv-ics-links)
12. [Reports, Audit Logs & System Changelog](#12-reports-audit-logs--system-changelog)
13. [Administrator Guide: User Management & Cloud Data Sync 2.0](#13-administrator-guide-user-management--cloud-data-sync-20)
14. [Troubleshooting & Frequently Asked Questions (FAQ)](#14-troubleshooting--frequently-asked-questions-faq)

---

## 1. Introduction & System Navigation

The **Hardware & Security Network Management (HSNM)** platform unifies IT infrastructure tracking, physical hardware custody, network IP allocation, and preventive maintenance compliance across the central hospital and its affiliated satellite healthcare facilities.

```mermaid
flowchart LR
    A["Web Browser"] --> B["Portal Login<br/>http://ihoms/HSNM"]
    B --> C["Executive Dashboard"]
    C --> D["Computers & Satellites"]
    C --> E["Assets & Maintenance"]
    C --> F["IP Space & Networks"]
    C --> G["Software & Auxiliaries"]
```

### 1.1 Accessing the Portal
1. Open Google Chrome, Microsoft Edge, or Mozilla Firefox.
2. In the URL address bar, enter:
   ```
   http://ihoms/HSNM
   ```
   *(If your workstation has not yet acquired the local DNS settings, use `http://192.163.10.11/HSNM`).*

### Interface Layout
- **Left Navigation Sidebar**: Contains categorized links to all authorized modules with live badge counters (DHCP count, Pending Supervisor Approvals, Trash items, Pending Access Requests). The bottom includes a **Theme Toggle** (Dark / Light mode) and your user profile with the current version badge (`v1.16.x`).
- **Top Control Bar & Inline Focus Mode**: Displays contextual action buttons (`+ Add`, `Export Excel`, `Export CSV`, `Import CSV`, `Print`) alongside summary KPI cards. Clicking **+ Add**, **Edit**, or **Import** opens an **Inline AJAX Panel** directly inside the workspace and automatically hides the background filter bar, data table, and pagination so you can focus cleanly without modal popups.
- **Search & Filter Bar**: Real-time keyword filter and unified category/value filter controls alongside sort order and rows-per-page selectors.
- **Data Table**: Features sticky header columns, 15 records per page default pagination, row checkboxes for persistent bulk editing, interactive status badges, and action toolbars.

### 1.2 Executive Dashboard Overview
The central dashboard (`/`) acts as the operations command center:
- **Top Header & Deep-Link Quick Actions**: System operational status indicator plus one-click shortcuts (`Add Router`, `Sync Check`, `Add Computer`) that jump straight into the target module with its Add inline panel already open.
- **Top Metric & Alert Strip**: Real-time 4-card summary of **Tracked Devices** (main vs. satellite), **IP Allocation** percentage bar, **Offline Routers** alert card, and **Sync Discrepancies** counter.
- **Isolated Query Resilience**: Metric counts run in isolated evaluation blocks, ensuring that temporary modifications or single-table maintenance tasks never cascade or zero out other dashboard cards.
- **Operations Grid**: Organized cards for **Network Infrastructure** (Routers, Switches, IP & DHCP Pools), **Central & Satellite Computers** (`JASMC-ST`, `JASMC-VT`, `DOH-JBL-CMC`), **Asset Inventory & Valuation**, **Preventive Maintenance Health**, and **Recent Activity**.

---

## 2. Authentication & Session Security

### 2.1 Command Split Login & Facility Routing
1. Navigate to `http://ihoms/HSNM/login`.
2. The **Command Split** login screen displays live infrastructure metrics (Tracked Devices, Access Points online, PM Health) on the left and the authentication form on the right:
   - **Sign In**: Enter your **Username**, **Password**, and select your target **Facility** (`Main Facility`, `JASMC-ST`, `JASMC-VT`, or `DOH-JBL-CMC`), then click **Sign In**. You are routed directly to that facility's workspace if authorized.
   - **Request Approval (`?mode=register`)**: New staff without credentials can click **Request Approval**, submit their Full Name, Preferred Username, Facility, Requested Role, and Department, and receive a `#SA-XXXX` tracking ticket for supervisor review in **Settings → Access Control**.
   - **Forgot Password (`?mode=forgot`)**: Submit your username or registered IHOMS email to log a credential recovery request for your IHOMS supervisor / Support Desk (Ext. 132).

### 2.2 Session Security & Timeout
- **30-Minute Idle Timeout**: To comply with healthcare information security standards, inactive sessions expire after 30 minutes. You will be redirected to the login screen with an expiration alert.
- **Anti-Caching Protection**: Browsers are prohibited from storing authenticated pages in disk cache; clicking "Back" after logout will never expose sensitive patient area equipment details.

### 2.3 Logging Out
Always log out before stepping away from your terminal:
1. Locate your user card at the bottom of the left sidebar.
2. Click the **Logout** button.
3. The server immediately invalidates your session cookie.

---

## 3. Central Computer Inventory

Accessible via **Sidebar → Computers** (`/modules/computers/`).

### 3.1 Searching, Filtering & Pagination
- **Live Search**: Type into the search input box. Workstations matching the user name, control number, serial number, IP address, or MAC address filter dynamically. **MAC addresses can be searched using either colon (`00:1A:2B:3C:4D:5E`) or hyphen (`00-1A-2B-3C-4D-5E`) notation** — the system normalizes the format automatically.
- **Unified Category Filter Bar**: Choose a filter category (`Status`, `Department`, `Printer`, `Printer S/N`, `Memory`, `OS`, `MS Office`, or `Checked By`) and select the matching value from the adjacent dropdown; selections apply cleanly alongside Sort and Rows Per Page (`15`, `50`, `100`, `200`, `500`, `All`).
- **Status Values**:
  - `Working` (Workstations active in headquarters)
  - `Maintenance` (Units currently in repair or undergoing PMS)
  - `Transferred` (Units relocated to satellite branches)
  - `Condemned` (Decommissioned or scrap units)

---

### 3.2 Adding a New Computer
1. Click **+ Add Computer** in the top right.
2. Fill out the sectioned modal:
   - **General Information**: Select Building, Floor, enter Department, End User full name, MR/PAR number, and unique **Control Number**.
     - Use the **Control Number prefix dropdown** to select a department prefix (e.g., `JBL-IHO-PC`). The system **auto-detects** the next available sequential number for that prefix and alerts you if any earlier control numbers in that sequence were **skipped** (with clickable `Use ...` suggestion chips). You can also click the **🪄 wand button** to trigger auto-detect manually.
   - **Status**: Choose `Working` or `Maintenance`.
   - **System Unit**: Enter Brand/Model (*e.g., Lenovo ThinkCentre M70q*) and Serial Number.
   - **Core Specs**: Specify Processor (*e.g., Intel Core i7-11700*), RAM Memory (*e.g., 16GB DDR4*), and Storage (*e.g., 512GB NVMe SSD*).
   - **Peripherals**: Enter Monitor model/serial, Keyboard/Mouse, and select assigned Printers, Scanners, and AVR/UPS units.
   - **Software & Licenses**: Choose Operating System, enter OS Key, License status, and Microsoft Office details.
   - **Network & Security**: Assign static IP address, physical MAC address, **Endpoint Secure** status (required), and **Firewall** compliance (required).
   - **Personnel**: Select **Encoded By** and **Checked By**, audit date, and remarks.
   - **Supervisor Confirmation** *(Admin users only)*: Select the confirming supervisor from the dropdown (admin-role users only) and check the confirmation checkbox. Both are **required** before submission.
3. Click **Add Computer**.
4. **Pending Approval**: The submission is placed in the **Supervisor Approval Queue** (`pending_computers` table) with status `Pending`. It does **not** appear in the main inventory until an admin approves it.

> [!IMPORTANT]
> Control Number is a required field. It must be unique across all active (non-deleted) records. The auto-detect feature suggests the next available number for the selected prefix — always verify before submitting.

---

### 3.3 Standard Operating Procedure: Transferring a Computer to a Satellite

When equipment is physically relocated from headquarters to an external branch facility:

```mermaid
sequenceDiagram
    autonumber
    actor Tech as IT Technician
    participant Modal as Add/Edit Modal
    participant Dialog as Transfer Dialog
    participant CentralDB as Central Computers Table
    participant SatDB as Satellite Table

    Tech->>Modal: Selects Status: "Transferred"
    Modal->>Dialog: Automatically Opens Transfer Dialog
    Tech->>Dialog: Selects Destination Facility (e.g., JASMC-ST)
    Tech->>Dialog: Clicks "Confirm Transfer"
    Dialog-->>Modal: Injects Facility & Displays Visual Badge
    Tech->>Modal: Clicks "Save Changes" / "Add Computer"
    Modal->>CentralDB: Updates Status='Transferred', Transferred_To='JASMC-ST'
    Modal->>SatDB: Copies Record with Status='Working' & Source_ID
    CentralDB-->>Tech: Success Notification
```

#### Step-by-Step Instructions:
1. Locate the computer in the table and click its **Control Number** or **Edit (✏️)**.
2. In **General Information**, change **Status** to **`Transferred`**.
3. The **Transfer Computer** modal dialog opens immediately:
   - Select the target facility:
     - **`JASMC-ST`** (JASMC &mdash; Sto. Tomas)
     - **`JASMC-VT`** (JASMC &mdash; Victoria Tarlac)
     - **`DOH-JBL-CMC`** (DOH-JBL Children's Medical Center)
   - Click **Confirm Transfer**.
4. A yellow badge confirms the destination:
   ```
   → Transferred to: JASMC-ST
   ```
5. Click **Save Changes**.
6. **Automated Cross-Table Replication**:
   - The headquarters record is updated to `Transferred` with a blue badge.
   - An exact clone of the workstation specification is created in the satellite's database table (`computers_jasmc_st`).
   - At the satellite site, the record is initialized as **`Working`** and linked back to its original `source_computer_id`.

> [!NOTE]
> If you click **Cancel** on the Transfer Dialog, the status reverts to **`Working`** to prevent accidental misclassification.

---

### 3.4 Computer Lifecycle & Maintenance Status
Workstations can now be explicitly placed into **`Maintenance`** status:
- Use this when a computer is temporarily removed from service for hardware replacement, OS reinstallation, or preventive maintenance.
- In the Asset Registry, computers flagged as `Maintenance` or `Transferred` automatically update to their corresponding lifecycle state.

---

### 3.5 Excel & CSV Exporting & Printing
- **Export All to Excel**: Generates a formatted OpenXML `.xlsx` spreadsheet with styled headers and column widths.
- **Export Selected Rows**: Check row checkboxes and click **Export CSV**.
- **Print Roster**: Opens the browser print preview with sidebars and action chrome hidden.

---

### 3.6 Bulk CSV Importing
1. Click **Import CSV**.
2. Download the CSV template to verify expected header columns.
3. Select your `.csv` file and click **Upload & Import**.
4. The system validates unique control numbers and imports valid rows with duplicate warnings.

---

### 3.7 Supervisor Approval Queue (SOP)

The Supervisor Approval Queue is accessible from the **sidebar** (amber badge shows the number of pending submissions). Access requires **Admin** or **Supervisor** role.

```mermaid
flowchart TD
    A["User Submits Add Computer Form"] --> B["Row saved in pending_computers\n(status = Pending)"]
    B --> C["Admin opens Supervisor Approval Queue"]
    C --> D{Review Decision}
    D -->|Approve| E["Row promoted to computers table\nAsset & IP modules auto-synced"]
    D -->|Reject| F["approval_status = Rejected\nReview note recorded"]
```

**Step-by-Step:**
1. Navigate to **Supervisor Approval** in the sidebar.
2. The queue lists all submissions with status **Pending**, **Approved**, or **Rejected**.
3. Click **Approve** on a pending row:
   - The computer is added to the main inventory.
   - IP address module and Asset Registry are automatically synchronized.
4. Click **Reject** on a pending row:
   - Enter a mandatory **Review Note** explaining the reason.
   - The submission remains in the queue with status `Rejected` for the submitter to reference.

> [!NOTE]
> Only admin-role users appear in the **Confirmed-by-Supervisor** dropdown when adding a computer. Regular editor/viewer accounts do not appear in that list.

---

### 3.8 Trash & Restore (Soft-Delete Recycle Bin)

The **Trash** module is accessible from the **sidebar** (red badge shows the number of deleted items). Access requires **Admin** or **Editor** role.

**How Soft-Delete Works:**
- Clicking the **Delete** button on a computer does NOT permanently remove it. The record is marked with `deleted_at` and `deleted_by` and hidden from all views, exports, and duplicate checks.
- The record appears in the **Trash** module until restored or permanently deleted.

**Step-by-Step — Restoring a Deleted Computer:**
1. Navigate to **Trash** in the sidebar.
2. Find the computer to restore (use search or scroll by deletion date).
3. Click **Restore** — the computer reappears in the main inventory immediately. IP and Asset records are re-synced automatically.

**Step-by-Step — Permanently Deleting (Admin Only):**
1. Navigate to **Trash** in the sidebar.
2. Click **Permanent Delete** on a row — a confirmation dialog appears.
3. Confirm deletion. The row is **irreversibly removed** from the database and logged to the audit trail.

**Bulk Actions (Admin Only):**
- **Restore All** — restores every item in the trash in a single operation.
- **Empty Trash** — permanently deletes every item in the trash. Use with caution.

> [!CAUTION]
> **Empty Trash** and **Permanent Delete** are irreversible. Always verify the records before using these actions. Only administrators have access to permanent delete operations.

---

### 3.9 Persistent Multi-Search Selection & Bulk Edit
HSNM allows you to gather rows across **multiple different searches or pages** before editing or exporting them:
1. Check one or more rows on the current table view.
2. Perform another live search or switch pages — your earlier checked items remain saved in your browser session (`sessionStorage`) and appear in the floating **Bulk Bar** at the bottom of the screen.
3. Click the **selected count pill** in the floating bar to inspect all collected items or remove individual items without losing the rest.
4. Click **Edit Selected** to open the inline edit panel in sequential **Bulk Edit Mode**:
   - Step through selected records using **Prev** and **Next** buttons.
   - If you modified any fields, clicking **Prev** or **Next** automatically saves the current record via AJAX before loading the next one.
   - Saving the final record completes the bulk edit session and clears the selection.

---

### 3.10 Detecting & Using Skipped Control Numbers
HSNM automatically checks for gaps in sequential control numbers (across both active Computer Inventory and the Supervisor Approval queue):
1. **Inline Suggestion Chips (Add / Edit Computer)**:
   - Whenever you pick a prefix from the dropdown, click the **🪄 wand button**, or type a control number that skips ahead of the last used number, a blue **Skipped Control # Detected** banner appears directly below the Control Number field.
   - Click any **`Use <CONTROL-NUMBER>`** chip (e.g., `Use JBL-IHO-PC033`) to fill the field with that skipped number and verify its availability automatically.
2. **Inventory-Wide Skipped #s Scanner**:
   - In the **Computer Inventory** top toolbar, click **Skipped #s** to open the **Skipped Control Number Detector** panel.
   - Review every department prefix that currently has missing sequential numbers, along with its last used and next number.
   - Click **Use `<CONTROL-NUMBER>`** on any gap to jump directly into the **Add Computer** panel with that prefix and skipped control number pre-filled.

---

## 4. Multi-Facility Satellite Management (JASMC-ST, JASMC-VT, DOH-JBL-CMC)

HSNM provides dedicated subsystems for each affiliated health facility:
- **JASMC-ST**: Sto. Tomas Branch
- **JASMC-VT**: Victoria Tarlac Branch
- **DOH-JBL-CMC**: Children's Medical Center

### 4.1 Satellite Workstation Inventories
- Located in sidebar under **Computers**:
  - ↳ **JASMC-ST** (`/modules/jasmc_st/`)
  - ↳ **JASMC-VT** (`/modules/jasmc_vt/`)
  - ↳ **DOH-JBL-CMC** (`/modules/doh_jbl_cmc/`)
  - ↳ 🤝 **Outsourced** (`/modules/outsourced/`)
- Each branch maintains an independent database table (`computers_jasmc_st`, `computers_jasmc_vt`, `computers_doh_jbl_cmc`).
- The **Outsourced** module filters the central `computers` table by `JBL-OS-` control number prefix — no separate DB table is used.
- Satellite technicians can add local purchases directly or manage equipment transferred from headquarters.
- **Filter Dropdowns Auto-Apply**: In the JASMC-ST, JASMC-VT, and DOH-JBL-CMC satellite modules, the **Status**, **Sort**, and **Show** (rows per page) dropdowns now apply immediately on selection — no need to click the "Filter" button separately.

### 4.2 Satellite IP Address Inventories
- Located in sidebar under **IP Addresses**:
  - ↳ **JASMC-ST** (`/modules/ips_jasmc_st/`)
  - ↳ **JASMC-VT** (`/modules/ips_jasmc_vt/`)
  - ↳ **DOH-JBL-CMC** (`/modules/ips_doh_jbl_cmc/`)
  - ↳ 🤝 **Outsourced IPs** (`/modules/ips_outsourced/`)
  - ↳ **DHCP** (`/modules/ips_dhcp/`)
- Tracks local static IP allocations, MAC addresses, device types, and departments at each remote facility.
- The **Outsourced IPs** module filters the main `ips` table by `JBL-OS-` control number prefix.

### 4.3 Cross-Facility Top Switcher Tabs
Both Computer and IP modules feature unified top navigation tabs (`satellite_computer_tabs.php` and `satellite_ip_tabs.php`):
- Switch between **Hospital (Main)**, **JASMC-ST**, **JASMC-VT**, **DOH-JBL-CMC**, **Outsourced**, and **DHCP** *(on IP tabs)* with 1 click.
- Each tab displays a live, real-time counter pill showing total registered units.
- The **Main** IP tab counter includes all records (including JBL-OS- outsourced records). The **Outsourced** tab shows only the JBL-OS- subset, and the **DHCP** tab shows active computers currently set to DHCP.

---

## 4a. Outsourced / Donated Equipment Inventories

The **Outsourced** modules track equipment and IP addresses managed by external service providers or received through donation/outsourcing arrangements. These records are identified by the `JBL-OS-` control number prefix.

### Accessing Outsourced Computers
1. Click **Computers → Outsourced** in the sidebar, or click the **Outsourced** tab in the top switcher bar.
2. URL: `http://ihoms/HSNM/modules/outsourced/`
3. The list shows all computers from the central `computers` table whose control number starts with `JBL-OS-`.

### Accessing Outsourced IPs
1. Click **IP Addresses → Outsourced IPs** in the sidebar, or click the **Outsourced** tab in the IP switcher bar.
2. URL: `http://ihoms/HSNM/modules/ips_outsourced/`
3. The list shows all IP records from the `ips` table whose control number starts with `JBL-OS-`.

### Understanding the `JBL-OS-` Prefix
- `JBL-OS-` stands for **JBL Outsourced** — it identifies equipment not owned by the hospital but tracked within the inventory system.
- The prefix is **auto-enforced**: the control number field in the Add and Edit forms is pre-filled with `JBL-OS-` and cannot be removed.
- Server-side PHP also validates the prefix before saving, rejecting any submission that does not conform.
- The `JBL-OS-` filter is intentionally strict and **excludes** other similarly-prefixed namespaces (e.g., `JBL-OSM-`).

### Adding a New Outsourced Record
1. Click **+ Add Computer** (or **+ Add IP**) in the respective Outsourced module.
2. The **Control Number** field is pre-filled with `JBL-OS-`. Type the rest of the identifier after the prefix (e.g., `JBL-OS-HS-PC005`).
3. Fill in all other fields as normal.
4. Click **Add**. The record is saved in the shared `computers` or `ips` table and will appear in both the Outsourced module and the main inventory.

### Exporting Outsourced Records
- **Export Excel / Export CSV** in the Outsourced modules are **scoped to `JBL-OS-%` records only** — exports will not include non-outsourced equipment.
- To export the full inventory including outsourced records, use the main **Computers** or **IP Addresses** module export instead.

---

## 4b. DHCP Computers Management (`/modules/ips_dhcp/`)

The **DHCP** module under **IP Addresses** tracks all active (non-deleted) workstations in Computer Inventory whose IP address is set to `DHCP`.

### Accessing DHCP Computers
1. Click **IP Addresses → DHCP** in the sidebar (live badge displays the current DHCP workstation count), or click the **DHCP** tab in the IP switcher bar.
2. URL: `http://ihoms/HSNM/modules/ips_dhcp/`

### Assigning a Static IP to a DHCP Workstation
1. Locate the workstation using Search, Status, or Department filters.
2. Click **Assign Static IP** on the row to open the inline assignment panel.
3. Enter the new **IPv4 Address** (or keep `'DHCP'`/`'Obtain'`/`'WiFi'`), verify/update the **MAC Address**, and add optional **Remarks**.
4. Click **Save Assignment**:
   - The system verifies the IP/MAC against both active computers and pending approvals.
   - Updates the workstation record, registers the IP in **IP Addresses**, and updates the **Asset Registry** automatically.
5. Click **Export Excel** or **Export CSV** to export the scoped DHCP workstation roster.

---

## 5. Capital Asset Inventory Management

Accessible via **Sidebar → Asset Inventory** (`/modules/assets/`).

Manages capital equipment, property valuations, and Property Transfer Receipts (PTR).

### 5.1 One-Click Computer to Asset Synchronization
To import or refresh all central computer records into the Asset Registry:
1. Navigate to **Asset Inventory**.
2. Click the blue **Sync Computers** button in the header bar.
3. The **Computers &rarr; Assets &amp; Maintenance Migration Runner** opens:
   - Displays real-time counts of source computers (872), current assets, and PMS records (574).
   - Check **Seed Historical PM Audits** to link historical inspections.
4. Click **Execute One-Click Sync**.
5. The runner executes transactional upserts (`ON CONFLICT (control_id) DO UPDATE`), updating hardware specifications while preserving manually entered financial costs and PTR numbers.

### 5.2 Managing Property Assets & Financial Valuation
1. Click **+ Add Asset** to manually register non-workstation assets or specialized medical IT gear.
2. Enter **Control ID**, **PTR Number**, **Item Code**, **Procurement Source** (*Purchased*, *Donated*, *Transferred*), and acquisition **Cost (PHP)**.
3. On any row, click the **Wrench (🔧)** icon to launch a new Preventive Maintenance inspection with asset details pre-filled.

### 5.3 Printing Official Computer Unit Inventory Forms
1. Select one or more assets using the row checkboxes (or click Print on an individual row).
2. Click **Print Form** (`/modules/assets/print.php`).
3. The system renders an official government/hospital formatted Computer Unit Inventory Sheet ready for signature and filing.

---

## 6. Preventive Maintenance (PM) Checklist & Inspection

Accessible via **Sidebar → Maintenance** (`/modules/maintenance/`).

HSNM digitizes hospital IT preventive maintenance with a 22-point audit.

```mermaid
flowchart TD
    Start["Initiate PM Inspection"] --> InspectHW["Step 1: 11-Point Hardware Audit<br/>(Monitor, Case, Fans, Paste, Storage, Cables...)"]
    InspectHW --> InspectSW["Step 2: 11-Point Software Audit<br/>(OS Updates, Antivirus, Temp Files, Event Logs...)"]
    InspectSW --> AutoScore["Step 3: Real-Time Score Calculation<br/>(0% to 100% Performance Metric)"]
    AutoScore --> Signoff["Step 4: Findings, Actions & Dual Sign-Off<br/>(Checked By + Verified By)"]
    Signoff --> Save["Save Maintenance Record"]
```

### 6.1 Conducting a 22-Point Digital Audit
1. Click **+ New Inspection**.
2. Select the **Asset** or **Computer** being inspected.
3. Complete the **11-Point Hardware Checklist** (Pass / Fail / N/A):
   - Monitor Display & Casing Cleanliness
   - System Unit Interior (Dust/Debris)
   - Keyboard Key Action
   - Mouse Tracking & Buttons
   - Storage Drive S.M.A.R.T. Health
   - Cable Routing & Condition
   - Power Supply & AVR Output Voltage
   - Cooling Fans & Airflow
   - CPU Thermal Paste Integrity
   - Physical Casing & Screws
   - USB, Audio & Network Ports
4. Complete the **11-Point Software Checklist** (Pass / Fail / N/A):
   - Operating System Security Patches
   - Antivirus Definitions Up-to-Date
   - Antivirus Full System Scan Completed
   - Temporary Files Cleaned
   - Disk Defragmentation / TRIM Performed
   - Startup Programs Optimized
   - Browser Cache Cleared
   - Unauthorized Software Removed
   - Windows Firewall Active
   - Critical Data Backup Verified
   - Event Viewer Error Logs Inspected

### 6.2 Real-Time Health Scoring & Findings
- The real-time meter updates automatically as you check boxes:
  - **90% – 100%**: Optimal Health (Green badge)
  - **75% – 89%**: Satisfactory / Routine Attention (Yellow badge)
  - **Below 75%**: Needs Action / Critical Attention (Red badge)
- Document **Environmental Observations**, **Actions Taken**, and **Recommendations**.
- Enter **Checked By** (Technician) and **Verified By** (Supervisor).
- Click **Save Inspection Report**.

### 6.3 Printing Official PM Inspection Certificates
1. Check the box next to one or more completed maintenance records.
2. Click **Print Checklist** (`/modules/maintenance/print.php`).
3. The system renders the official **Computer Preventive Maintenance Checklist** form complete with individual checkmarks, performance score, technician findings, and signature blocks.

---

## 7. IP Address Management & Diagnostic Scanners

Accessible via **Sidebar → IP Addresses** (`/modules/ips/`).

### 7.1 Single & Batch Ping Diagnostics
- **Single Ping**: Click the **Ping (⚡)** button on any row. An interactive modal sends ICMP packets, reports round-trip latency, updates online status, and resolves the NetBIOS hostname.
- **Batch Ping**:
  1. Check multiple rows.
  2. Click **Batch Ping** in the control bar.
  3. The system concurrently pings the selected IP pool and updates hostnames and statuses in the database.

### 7.2 Non-ICMP Discovery (ARP & MAC Scanning)
If client firewalls block ICMP echo packets:
- HSNM automatically invokes ARP, NBTSTAT, and GETMAC scrapers.
- If an active MAC address or NetBIOS responder is detected, the device is flagged as **Active** even if ping returns no response.

---

## 8. Reconciliation: Compare & Sync Engine

Accessible via **Sidebar → Compare & Sync** (`/modules/reconciliation/`).

Identifies discrepancies between physical **Computers** and network **IP Addresses**:
- **Data Mismatches**: Devices sharing a `control_number` but having diverging IP or MAC addresses.
  - Click **Sync to IP** to push computer records into IP space.
  - Click **Sync to Computer** to pull verified IP records into computer inventory.
- **Identity Conflicts**: Two different control numbers claiming the exact same IP or MAC.

---

## 9. Software Licensing: Microsoft Office Tracking

Accessible via **Sidebar → MS Office** (`/modules/office/`).
- Tracks Office 2016, 2019, 2021, and Microsoft 365 ProPlus licenses.
- Associates license keys with departmental login emails (`@hospital.gov.ph`).
- Workstations with Office details entered in the Computer module are synchronized here automatically.

---

## 10. Network Infrastructure & Endpoint Security

- **Routers (`/modules/routers/`)**: Tracks edge routers, LAN/WAN gateways, SSID, and admin passwords.
- **Switches (`/modules/switches/`)**: Tracks switch models, port density, management IPs, and rack locations.
- **Firewall Compliance (`/modules/firewall/`)**: Monitors antivirus agent installation and Windows Firewall status across workstations.

---

## 11. Hospital Auxiliaries (Printers, PABX, Queueing TV, ICS, Links)

- **Printers (`/modules/printers/`)**: Standalone printer inventory tracking toner models and serial numbers.
- **PABX Directory (`/modules/pabx/`)**: Hospital telephone extension directory with fast search by name, department, or floor.
- **Queueing TV (`/modules/queueing_tv/`)**: Manages TV display displays and queue numbering for outpatient lobbies.
- **ICS Inventory (`/modules/ics/`)**: Generates and prints official Inventory Custodian Slips for tangible property.
- **iHOMS Links (`/modules/ihoms_links/`)**: Central bookmark launchpad for internal medical portals and lab systems.

---

## 12. Reports, Audit Logs & System Changelog

- **Reports (`/modules/reports/`)**: Cross-tabular analytics by department, building, floor, and hardware specs.
- **Audit Logs (`/modules/logs/`)**: Complete audit trail showing who made changes, the exact before-and-after diffs, and IP addresses.
- **Changelog (`/modules/changelog/`)**: Displays active system version (`v1.16.x`) and tracks codebase modifications using MD5 checksum scans that automatically increment semantic patch versions.

---

## 13. Administrator Guide: User Management, Access Control & Cloud Data Sync 2.0

### 13.1 User Management & Access Control (Supervisor Approval)
*(Restricted to Admin role)*
1. Navigate to **Sidebar → Settings** (`/modules/settings/`).
2. **Users Tab**:
   - Click **Add User** or **Edit** on an existing user to open the inline user panel.
   - Assign **Username**, **Password**, **Role** (`Admin`, `Editor`, `Viewer`), **Facility** (`Main Facility`, `JASMC-ST`, `JASMC-VT`, `DOH-JBL-CMC`), **Department**, and check authorized **Modules**.
3. **Access Control Tab (`?tab=access_control`)**:
   - Located directly under **Settings → Access Control** in the sidebar (live badge displays pending requests from `login.php?mode=register`).
   - Review pending requests (`#SA-XXXX`), optionally adjust the assigned **Facility** or **Role**, and click **Approve** (auto-provisions the user account and generates a temporary password `HSNM-XXXXXX` to share securely) or **Reject** with a review note.

### 13.2 Cloud Data Synchronization Protocol (`sync_neon.php`)
1. Click **Data Sync** in the sidebar (integrated inside the standard HSNM layout with Admin role protection).
2. Review the multi-table comparison summary (Local vs. Neon Cloud records).
3. If syncing deletions, check **Allow Deletion Sync**.
4. Click **Execute Synchronization**.
5. The engine executes schema checks, column type intersections, match-key updates, and deletion reconciliation with live terminal logs.

---

## 14. Troubleshooting & Frequently Asked Questions (FAQ)

### Q1: Workstations cannot resolve `http://ihoms/HSNM`
**Solution**:
1. Verify the client PC has DNS set to `192.163.10.11`.
2. On the server, restart Acrylic DNS Proxy:
   ```powershell
   Restart-Service -Name "AcrylicDNSProxySvc"
   ```
3. Ensure Windows Firewall allows incoming UDP/TCP port 53.
4. Immediate workaround: Open `http://192.163.10.11/HSNM`.

### Q2: I marked a computer as "Transferred", but the status went back to "Working"
**Explanation**:
- If you cancel or close the Transfer Dialog without picking a destination facility (`JASMC-ST`, `JASMC-VT`, `DOH-JBL-CMC`), the system reverts the status to `Working` to protect against orphaned records.

### Q3: A computer is powered on, but ICMP Ping reports "Offline"
**Explanation**:
- Windows Firewall on client machines blocks ICMP echo packets by default.
- Click **Scan MAC / ARP** in the IP Address module to verify if the machine responds via ARP or NetBIOS.
