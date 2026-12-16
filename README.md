# Hardware & Security Network Management (HSNM)

[![Version](https://img.shields.io/badge/version-1.16.x-blue.svg)](modules/changelog/)
[![PHP](https://img.shields.io/badge/PHP-8.1+-777BB4.svg?logo=php&logoColor=white)](https://www.php.net/)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-15+-336791.svg?logo=postgresql&logoColor=white)](https://www.postgresql.org/)
[![TailwindCSS](https://img.shields.io/badge/TailwindCSS-v3-38B2AC.svg?logo=tailwind-css&logoColor=white)](https://tailwindcss.com/)
[![Status](https://img.shields.io/badge/Status-Production%20Ready-emerald.svg)]()

**HSNM** is an enterprise healthcare IT infrastructure, network operations, and asset lifecycle platform engineered to unify hardware inventory, satellite branch facilities, IPv4 subnet allocation, DHCP lease auditing, network diagnostics, software licensing, and preventive maintenance audits across hospital environments.

---

## 🚀 Quick Navigation

### Documentation & Guides
- 📖 [Technical Architecture & System Manual (SYSTEM_DOCUMENTATION.md)](SYSTEM_DOCUMENTATION.md)
- 📘 [Operations & Standard Operating Procedures (USER_MANUAL.md)](USER_MANUAL.md)
- 🧭 [Developer & Architecture Walkthrough (walkthrough.md)](walkthrough.md) &middot; [System Walkthrough Guide.md](System%20Walkthrough%20Guide.md)
- 🔍 [System Diagnostics & Bug Check Report (bug_check_report.md)](bug_check_report.md)

### Workstation & Satellite Inventories
- 🏥 **Central Computer Inventory**: `http://ihoms/HSNM/modules/computers/`
- 🛰️ **Satellite Computer Facilities**:
  - **JASMC-ST** (Sto. Tomas): `http://ihoms/HSNM/modules/jasmc_st/`
  - **JASMC-VT** (Victoria Tarlac): `http://ihoms/HSNM/modules/jasmc_vt/`
  - **DOH-JBL-CMC** (Children's Medical Center): `http://ihoms/HSNM/modules/doh_jbl_cmc/`
  - 🤝 **Outsourced Computers**: `http://ihoms/HSNM/modules/outsourced/`
- ✅ **Supervisor Approval Queue**: `http://ihoms/HSNM/modules/supervisor_approval/` *(Admin/Supervisor only)*
- 🗑️ **Trash / Recycle Bin**: `http://ihoms/HSNM/modules/trash/` *(Admin/Editor only)*

### IP Address Management & Satellite Subnets
- 🌐 **Hospital Main IP Space**: `http://ihoms/HSNM/modules/ips/`
- 📡 **Satellite & Scoped IP Inventories**:
  - **JASMC-ST IPs**: `http://ihoms/HSNM/modules/ips_jasmc_st/`
  - **JASMC-VT IPs**: `http://ihoms/HSNM/modules/ips_jasmc_vt/`
  - **DOH-JBL-CMC IPs**: `http://ihoms/HSNM/modules/ips_doh_jbl_cmc/`
  - 🤝 **Outsourced IPs**: `http://ihoms/HSNM/modules/ips_outsourced/`
  - 🔌 **DHCP Computers**: `http://ihoms/HSNM/modules/ips_dhcp/`

### Property, Maintenance & Network Hardware
- 📦 **Asset Registry & Valuation**: `http://ihoms/HSNM/modules/assets/`
- 🔧 **Preventive Maintenance (PM) Suite**: `http://ihoms/HSNM/modules/maintenance/`
- 🔀 **Reconciliation (Compare & Sync)**: `http://ihoms/HSNM/modules/reconciliation/`
- 🖧 **Network Routers**: `http://ihoms/HSNM/modules/routers/`
- 🎛️ **Network Switches**: `http://ihoms/HSNM/modules/switches/`
- 🛡️ **Endpoint & Firewall Compliance**: `http://ihoms/HSNM/modules/firewall/`
- 🔑 **Microsoft Office Licenses**: `http://ihoms/HSNM/modules/office/`

### Auxiliaries & System Administration
- 🖨️ **Printer Inventory**: `http://ihoms/HSNM/modules/printers/`
- 📞 **PABX Hospital Telephone Directory**: `http://ihoms/HSNM/modules/pabx/`
- 📺 **Queueing TV Displays**: `http://ihoms/HSNM/modules/queueing_tv/`
- 📄 **Inventory Custodian Slips (ICS)**: `http://ihoms/HSNM/modules/ics/`
- 🔗 **iHOMS Quick Links**: `http://ihoms/HSNM/modules/ihoms_links/`
- 📊 **Tabular Reports Engine**: `http://ihoms/HSNM/modules/reports/`
- 📜 **Audit Logs**: `http://ihoms/HSNM/modules/logs/`
- 📋 **System Changelog**: `http://ihoms/HSNM/modules/changelog/`
- 🔄 **Cloud Data Sync (Neon)**: `http://ihoms/HSNM/sync_neon.php` *(Admin only)*
- ⚙️ **User Settings & Access Control**: `http://ihoms/HSNM/modules/settings/` *(Admin only)*

---

## 💻 Tech Stack & Architecture

- **Backend Language**: PHP 8.1+ with native `PDO_PGSQL`, `ZipArchive`, `OpenSSL`, and `mbstring`.
- **Primary Database**: PostgreSQL 15+ (`unified_network_inventory`) hosted locally via XAMPP.
- **Cloud Disaster Recovery**: Neon Serverless PostgreSQL with SSL pooling, output-buffered JSON responses, and bi-directional deletion reconciliation.
- **Frontend & Styling**: Tailwind CSS with Material Design 3 semantic tokens (`light-*` / `dark-*` surfaces, dark/light theme persistence), Vanilla JS (`includes/hsnm-inline.js` inline AJAX panels & toasts, `includes/bulk_edit.js` persistent multi-search selection).
- **Offline Assets**: Self-hosted WOFF2 fonts (`Inter` and `Material Symbols Outlined`) and local Tailwind JavaScript runtime for complete air-gapped intranet operation.
- **Local DNS & Networking**: Acrylic DNS Proxy broadcasting `ihoms` across the hospital `/21` subnet (`192.163.8.0/21`).

---

## 🌟 Key Features

1. **Command Split Login & Supervisor Access Control**:
   - Split-screen login portal (`login.php`) featuring live infrastructure telemetry on the left and Sign In / Request Approval (`?mode=register`) / Forgot Password (`?mode=forgot`) workflows on the right.
   - Access requests queue in `access_requests` and are reviewed in **Settings → Access Control** (`modules/settings/?tab=access_control`), with automatic user provisioning, temporary password generation, facility routing, and audit logging.

2. **Inline AJAX Panels & Persistent Bulk Edit**:
   - Modals across all modules are converted into collapsible `.hsnm-inline-panel` workspaces powered by `includes/hsnm-inline.js`, with focus mode (`body.hsnm-panel-open`) hiding background tables, filters, and pagination while forms are open.
   - `includes/bulk_edit.js` persists checked selections across multiple live searches and pages via `sessionStorage`, allowing sequential Prev/Next bulk editing with auto-save on dirty forms.

3. **Central, Satellite, Outsourced & DHCP Workstation Management**:
   - Lifecycle tracking (`Working`, `Maintenance`, `Transferred`, `Condemned`), soft-delete **Trash / Recycle Bin** (`modules/trash/`), and four-eyes **Supervisor Approval Queue** (`modules/supervisor_approval/`) with atomic transactional promotion and automatic IP/asset/firewall sync.
   - Smart Control Number validation (`checkDuplicateComputerFields()`) prevents duplicates across both active `computers` and `pending_computers`, `registerControlNumberPrefixIfNew()` auto-detects custom department prefixes, and **Skipped Control Number Detection & Scanner** (`analyzeControlNumberSequence()`, `findAllSkippedControlNumbers()`) detects gaps in sequential control numbers and suggests clickable replacements in Add/Edit Computer and via the **Skipped #s** toolbar scanner.
   - Dedicated **Outsourced** (`JBL-OS-%`) and **DHCP Computers** (`modules/ips_dhcp/`) views with one-click static IP assignment.

4. **Capital Asset Registry & Digital Preventive Maintenance (PM)**:
   - Automated `syncComputerToAsset()` hook and one-click migration runner (`run_computers_to_assets_sync.php`).
   - 22-point digital PM inspection checklist with real-time scoring (0–100%) and printable official Asset & PM forms.

5. **Multi-Facility IP Address Management & Non-ICMP Discovery**:
   - Dedicated IP views for Hospital Main, `JASMC-ST`, `JASMC-VT`, `DOH-JBL-CMC`, `Outsourced IPs`, and `DHCP`.
   - Single/batch ICMP ping diagnostics plus ARP, NBTSTAT, and GETMAC discovery for firewalled endpoints.

6. **Compare & Sync (Reconciliation Engine) & Auto-Versioning Changelog**:
   - Bi-directional IP-to-Computer mismatch/conflict detection excluding empty-side and DHCP false positives.
   - Automatic file checksum scanner (`detectSystemChanges()` in `config.php`) that auto-increments semantic patch versions in `changelog`.

7. **Bi-Directional Cloud Data Synchronization 2.0**:
   - Admin-guarded, sidebar-integrated `sync_neon.php` bridging local PostgreSQL and Neon Cloud PostgreSQL with 512M memory limit, 300s timeout, shutdown fatal-error JSON protection, column intersection, and match-key upserts.

---

## 🛠️ Installation & Setup

### 1. Place Project in XAMPP Root
```
c:\xampp\htdocs\HSNM
```

### 2. Configure Apache Environment Variable
In `C:\xampp\apache\conf\httpd.conf`, inject the server's LAN IP address:
```apache
SetEnv LOCAL_HOST_IP 192.163.10.11
```

### 3. Setup Apache VirtualHost
In `C:\xampp\apache\conf\extra\httpd-vhosts.conf`:
```apache
<VirtualHost *:80>
    DocumentRoot "C:/xampp/htdocs"
    ServerName ihoms
    ServerAlias 192.163.10.11
    <Directory "C:/xampp/htdocs">
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

### 4. Configure Acrylic DNS Proxy
1. In `C:\Program Files (x86)\Acrylic DNS Proxy\AcrylicHosts.txt`:
   ```
   192.163.10.11 ihoms
   ```
2. In `C:\Program Files (x86)\Acrylic DNS Proxy\AcrylicConfiguration.ini`, allow hospital IP ranges (`192.163.8.*` through `192.163.15.*`).
3. Restart Acrylic DNS Proxy service:
   ```powershell
   Restart-Service -Name "AcrylicDNSProxySvc"
   ```

### 5. Execute Database Migrations
Open your browser and navigate to:
```
http://localhost/HSNM/run_status_migration.php
```
Or execute the SQL migrations in `c:\xampp\htdocs\HSNM\database\` via `psql`:
```bash
psql -U postgres -d unified_network_inventory -f database/add_status_and_satellite_tables.sql
psql -U postgres -d unified_network_inventory -f database/add_assets_maintenance_tables.sql
psql -U postgres -d unified_network_inventory -f database/add_satellite_ip_tables.sql
psql -U postgres -d unified_network_inventory -f database/add_maintenance_status_option.sql
psql -U postgres -d unified_network_inventory -f database/add_supervisor_approval.sql
psql -U postgres -d unified_network_inventory -f database/add_trash_module.sql
psql -U postgres -d unified_network_inventory -f database/add_access_control_tables.sql
```

### 6. Populate Asset Registry & PMS Audits
Navigate to:
```
http://localhost/HSNM/run_computers_to_assets_sync.php
```
Click **Execute One-Click Sync** to synchronize all workstation records to the Asset Registry and seed historical PM inspection logs.

---

## 🔒 Default Access & Roles

| Role | Access Level | Permitted Actions |
|---|---|---|
| **Admin** | Full System Access | CRUD on all modules, Settings & Access Control (`?tab=access_control`), User Management, Supervisor Approval, Cloud Data Sync (`sync_neon.php`), Permanent Delete / Empty Trash, Audit Logs. |
| **Supervisor** | Approval & Operational Access | Review, approve, or reject pending computer submissions in Supervisor Approval Queue alongside permitted operational modules. |
| **Editor** | Operational CRUD | Create, edit, and export across permitted modules; soft-delete and restore computers in Trash; view Audit Logs; no access to Settings or DB Sync. |
| **Viewer** | Read-Only Access | Search, filter, view details, and export reports in permitted modules; cannot make edits or view audit trails. |

*Per-user module permissions, facility scope, and department assignments are managed in **Sidebar → Settings**.*

---

## 📁 Repository Directory Structure

```
c:/xampp/htdocs/HSNM/
├── config.php                     # Central bootstrap: DB, RBAC, CSRF, audit, prefix & change detection
├── index.php                      # Redesigned Executive Dashboard with deep-link quick actions
├── login.php / logout.php         # Command Split login (Sign In, Request Access, Forgot Password)
├── sync_neon.php                  # Cloud database sync engine 2.0 (sidebar-integrated, JSON-hardened)
├── db_compare.php                 # Schema & row-count comparator (Local vs. Cloud)
├── run_status_migration.php       # Web runner for database schema updates
├── run_computers_to_assets_sync.php # One-click workstation to asset registry synchronization runner
├── README.md                      # System overview and quick-start guide (this document)
├── SYSTEM_DOCUMENTATION.md        # Detailed technical architecture and system manual
├── USER_MANUAL.md                 # User operations and standard operating procedures (SOP)
├── walkthrough.md                 # In-depth architectural and developer walkthrough guide
├── System Walkthrough Guide.md    # Canonical developer guide mirror
├── assets/                        # Offline styling, local fonts, and icons
│   ├── css/fonts.css              # Self-hosted typography stylesheets
│   ├── fonts/                     # WOFF2 binaries (Inter, Material Symbols)
│   └── js/tailwind.js             # Standalone Tailwind CSS JavaScript bundle
├── database/                      # SQL schema definitions, migrations, and backups
│   ├── add_access_control_tables.sql        # Access Requests & users.facility/department columns
│   ├── add_supervisor_approval.sql          # pending_computers staging queue
│   ├── add_trash_module.sql                 # Soft-delete columns & trash_log table
│   └── ...
├── includes/                      # Global UI components & shared partials
│   ├── header.php / footer.php    # Material token Tailwind config, focus mode CSS, inline toggles
│   ├── sidebar.php                # Navigation tree with live pending/trash/DHCP badges
│   ├── hsnm-inline.js             # Shared inline AJAX form, toast, & live filter controller
│   ├── bulk_edit.js               # Persistent multi-search selection & sequential bulk edit
│   ├── satellite_computer_tabs.php # Switcher tabs for computer inventories
│   └── satellite_ip_tabs.php      # Switcher tabs for IP & DHCP inventories
└── modules/                       # Functional business modules
    ├── computers/                 # Central Workstations (_main_comp_panels.php, _satellite_comp_workspace.php)
    ├── jasmc_st/                  # JASMC-ST Satellite Computer Inventory
    ├── jasmc_vt/                  # JASMC-VT Satellite Computer Inventory
    ├── doh_jbl_cmc/               # DOH-JBL-CMC Satellite Computer Inventory
    ├── outsourced/                # Outsourced Computer Inventory (JBL-OS-* control numbers)
    ├── supervisor_approval/       # Four-eyes approval queue for new computers
    ├── trash/                     # Soft-delete Recycle Bin with restore & forensic snapshots
    ├── ips/                       # Hospital IPv4 space (_ip_workspace.php, _satellite_ip_template.php)
    ├── ips_jasmc_st/              # JASMC-ST Satellite IP Inventory
    ├── ips_jasmc_vt/              # JASMC-VT Satellite IP Inventory
    ├── ips_doh_jbl_cmc/           # DOH-JBL-CMC Satellite IP Inventory
    ├── ips_outsourced/            # Outsourced IP Address Inventory (JBL-OS-* control numbers)
    ├── ips_dhcp/                  # DHCP Computers tracker & static IP assignment
    ├── assets/                    # Asset Registry, valuation, & print forms
    ├── maintenance/               # 22-point PM audit checklist & certificates
    ├── routers/                   # Network Routers & gateway monitoring
    ├── switches/                  # Network Switchgear & port allocation
    ├── firewall/                  # Endpoint security & firewall compliance
    ├── office/                    # Microsoft Office License management
    ├── reconciliation/            # Compare & Sync: IP-to-Computer drift detection
    ├── printers/                  # Standalone Printer Inventory
    ├── pabx/                      # Hospital Telephone Directory
    ├── queueing_tv/               # OPD / Waiting Area Queue Display TV management
    ├── ics/                       # Inventory Custodian Slip (ICS) tracking
    ├── ihoms_links/               # Hospital Operations Management portal links
    ├── reports/                   # Cross-module tabular reporting engine
    ├── logs/                      # Centralized audit trails & diff logging
    ├── changelog/                 # File checksum differential scanner & release history
    └── settings/                  # User Management & Access Control (Supervisor Approval)
```

---

## 📄 License & Attribution

Developed and maintained by **IHOMS-MIKE** for hospital IT infrastructure operations. Internal enterprise use only.

---

## 📋 Recent Changelog

### Monthly Update — December 2026 (`v1.16.x`, Dec 1 – Dec 16, 2026)
**Skipped Control Number Detector, Supervisor Approval AJAX & Transaction Fixes, Command Split Login, Supervisor Access Control, Material Design Inline AJAX UI, DHCP Computers & Persistent Bulk Edit**

- **Skipped Control Number Detection & Scanner (`config.php`, `modules/computers/index.php`, `modules/computers/_main_comp_panels.php`)**: Added `splitControlNumberPrefixAndDigits()`, `analyzeControlNumberSequence()`, and `findAllSkippedControlNumbers()` to detect missing sequential control numbers across active `computers` and `pending_computers`. Selecting a prefix, triggering auto-detect, or typing a number that skips ahead surfaces clickable suggestion chips (`Use JBL-IHO-PC033`) inside Add/Edit Computer, while a new **Skipped #s** toolbar button opens `#skippedCtrlPanel` to scan all prefixes inventory-wide.
- **Supervisor Approval & Inline AJAX Form Fixes (`includes/hsnm-inline.js`, `modules/supervisor_approval/index.php`, `includes/sidebar.php`, `modules/trash/index.php`, `modules/reconciliation/index.php`)**: Fixed `hsnm-inline.js` disabling the submit button before `new FormData(form, e.submitter)` (which had caused `action=approve` / `reject` to be omitted), standardized JSON responses to include both `success` and `ok`, hardened `ensureToastElement()` for empty `#ajax-toast` containers, wrapped `Pending → Approved` promotion in a DB transaction (`beginTransaction()` / `commit()` / `rollBack()`), added IP sync on approval, and added live sidebar/header badge refresh regions (`supervisor-badge`, `supervisor-header-badge`).
- **Command Split Login & Access Requests (`login.php`, `database/add_access_control_tables.sql`)**: Redesigned authentication page into a two-column Command Split layout with live infrastructure telemetry cards (Devices across 4 facilities, Access Points online, PM Health %) and three modes: Sign In (`login`), Request Supervisor Approval (`?mode=register`), and Credential Recovery (`?mode=forgot`), plus facility-aware post-login redirects.
- **Settings → Access Control (`modules/settings/?tab=access_control`)**: Added an Access Control tab for administrators to review `access_requests` (`#SA-XXXX`), assign/override facility & role, provision user accounts with auto-generated temporary passwords (`HSNM-XXXXXX`), or reject requests—complete with live pending badge counts in the sidebar.
- **Persistent Multi-Search Selection & Bulk Edit (`includes/bulk_edit.js`)**: Upgraded row selection to persist across multiple live searches and pages via `sessionStorage`, with a floating selection bar, inspectable item popover, and sequential Prev/Next bulk editing that auto-saves dirty forms.
- **Unified Computer & Outsourced Filter UI (`modules/computers/`, `modules/outsourced/`)**: Consolidated multi-dropdown filter controls into a clean single-category + value filter bar alongside sort and page-limit controls.
- **Material Design Tokens & Inline AJAX Panels (`includes/header.php`, `includes/hsnm-inline.js`, all modules)**: Replaced blocking modals with collapsible `.hsnm-inline-panel` AJAX forms, inline toast banners (`showHsnmToast()`), focus mode (`body.hsnm-panel-open`) that hides background tables/filters/pagination during edits, and scrollable `<main data-hsnm-workspace>` containers.
- **Dashboard Overview Redesign (`index.php`)**: Rebuilt with Material tokens, top system status & deep-link quick actions (`?open=addRouterPanel`, `?open=addComputerPanel`), 4-card Top Metric & Alert Strip, and a 2-column Operations Grid.
- **New Module: DHCP Computers (`modules/ips_dhcp/`)**: Dedicated module under IP Addresses tracking active workstations configured for `DHCP` (`ip_address ILIKE '%DHCP%'`), supporting static IPv4 assignment with duplicate verification, auto-sync to `ips` & `assets`, live sidebar/tab counters, and Excel/CSV export.
- **Duplicate Guard & Dynamic Prefix Auto-Detect (`config.php`)**: Added `checkDuplicateComputerFields()` across both `computers` and `pending_computers`, plus `getControlNumberPrefixes()` and `registerControlNumberPrefixIfNew()` to automatically detect and persist new control number prefixes in `settings`.
- **Auto-Incrementing Patch Version Scanner (`config.php`, `modules/changelog/`)**: Moved `detectSystemChanges()` into `config.php` with `hsnmIncrementPatchVersion()` and Windows path normalization so core/module/partial updates automatically bump patch versions cleanly.
- **Cloud Sync Sidebar Integration (`sync_neon.php`)**: Integrated standard header, sidebar, admin auth guard, and Back to App navigation.

### v1.16.0 — 2026-11-23
**Supervisor Approval Workflow, Trash/Recycle Bin, Smart Control Number Auto-Detect & Security Hardening**

- **New: `modules/supervisor_approval/`** — Pending queue (`pending_computers`) for newly submitted computers requiring admin/supervisor approval before entering `computers`.
- **New: `modules/trash/`** — Soft-delete Recycle Bin (`deleted_at`, `deleted_by`, `trash_log` JSONB snapshots) with Restore, Permanent Delete, Restore All, and Empty Trash.
- **Control Number & Validation Hardening** — Required Control Number, Endpoint Secure, Firewall, and Supervisor Confirmation fields; regex fix for alphanumeric suffixes.

### v1.15.6 — 2026-11-11
**Outsourced Inventory Modules, Filter UX Fixes & MAC Search Normalization**

- **New: `modules/outsourced/` & `modules/ips_outsourced/`** — Violet-themed `JBL-OS-%` scoped views on `computers` and `ips` with prefix enforcement and scoped exports.
- **Fixes** — Auto-submit filter selects in satellite computer modules, colon-to-hyphen MAC search normalization, and reconciliation empty-side false-positive exclusion.
