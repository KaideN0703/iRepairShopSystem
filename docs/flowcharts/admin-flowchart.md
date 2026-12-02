# Administrator Flowchart Documentation

**System:** iRepair Gadget Service Center — Repair Shop Management System  
**Role:** Administrator (`Administrator`)  
**Document:** Role-Based Workflow Specification & Flowchart  
**Target Audience:** Academic Panel, System Auditors, Software Engineering Evaluators

---

## 1. Role Overview & Scope of Authority

The **Administrator** holds unrestricted access across all system modules within the authenticated staff workspace (`/login`). In addition to performing standard daily repair, customer, and counter operations, the Administrator is the sole role authorized to:
1. **Manage Staff Accounts & Security:** Provision user accounts, edit account attributes (contact number, specialty, role), toggle active status, reset credentials, safely delete user profiles (with protections preserving the sole Administrator and unassigning active repairs), and configure fine-grained module access in the `RolePermission` matrix (`/users`), including the restricted `Settings` module.
2. **Execute Database Backups & Disaster Recovery:** Generate on-demand SQLite database snapshots (`Local`, `Email`, `Amazon S3`, or `Both`), configure automated daily off-site schedules (schedule time, delivery channel, recipient email, retention days with automated pruning of expired snapshots), download backup snapshot files (`.sqlite` / `.sql`), and restore system states with PDO reconnection (`/backups`).
3. **Oversee Shop Configuration & Email Delivery:** Configure business profile, communication channel (`Email` or `None`), default warranty duration, global low-stock inventory reorder thresholds, dynamic SMTP delivery settings (`mailer`, `host`, `port`, `encryption`, `from_address`, `from_name`, `username`, `password`), and send live test emails (`/settings`).
4. **Monitor System Governance:** Inspect chronological event logs across four distinct audit categories (`User activity`, `Inventory changes`, `Repair history`, and `Login history`) under `/audit`.

---

## 2. Visual Flowchart (Mermaid)

```mermaid
%%{init: {"theme": "base", "themeVariables": {"background": "#ffffff", "primaryColor": "#ffffff", "primaryTextColor": "#000000", "primaryBorderColor": "#000000", "lineColor": "#000000", "secondaryColor": "#ffffff", "tertiaryColor": "#ffffff", "clusterBkg": "#ffffff", "clusterBorder": "#000000", "edgeLabelBackground": "#ffffff", "fontFamily": "Arial, Helvetica, sans-serif", "fontSize": "13px"}, "flowchart": {"curve": "linear", "nodeSpacing": 30, "rankSpacing": 38, "padding": 10, "htmlLabels": true}}}%%
flowchart TD
    S(["Start"]) --> L1[/"Input Administrator email and password"/]
    L1 --> L2{"Credentials valid and<br>account active?"}
    L2 -->|No| L3[/"Display authentication error message"/]
    L3 --> L1
    L2 -->|Yes| L4["Start session and record sign-in<br>in Login History audit log"]
    L4 --> DASH[/"Display Dashboard KPIs, bench queue,<br>low-stock parts and YTD income"/]
    DASH --> SEL[/"Select administrative or shop module"/]

    %% ---------- 1. Users and Roles Management ----------
    SEL --> D1{"Manage Users<br>and Roles?"}
    D1 -->|Yes| U_ACT{"Select user action?"}
    U_ACT -->|Add Staff| U_ADD[/"Input name, email, role, contact,<br>specialty and password"/]
    U_ADD --> U_SAVE["Create active user account and<br>assign default role permissions"]
    U_SAVE --> LOG_ACT

    U_ACT -->|Edit User| U_EDIT[/"Edit name, email, role, contact,<br>specialty, active status or reset password"/]
    U_EDIT --> U_SAFE1{"Demoting sole active<br>Administrator?"}
    U_SAFE1 -->|Yes| U_ERR1[/"Display error: at least one active<br>Administrator must remain"/]
    U_ERR1 --> NEXT_TASK
    U_SAFE1 -->|No| U_UPD["Update user record and audit changes"]
    U_UPD --> LOG_ACT

    U_ACT -->|Delete User| U_DEL{"Is target user self or<br>sole Administrator?"}
    U_DEL -->|Yes| U_ERR2[/"Display error: cannot delete self<br>or sole Administrator"/]
    U_ERR2 --> NEXT_TASK
    U_DEL -->|No| U_REM["Unassign repairs from user<br>and delete account"]
    U_REM --> LOG_ACT

    U_ACT -->|Permissions Matrix| U_MAT[/"Select module (including Settings)<br>and role in RolePermission matrix"/]
    U_MAT --> U_TOGGLE["Toggle module permission<br>(enable or disable for role)"]
    U_TOGGLE --> LOG_ACT

    %% ---------- 2. Technicians and Reports ----------
    D1 -->|No| D2{"Manage Technicians<br>or view Reports?"}
    D2 -->|Yes| TR1{"Open Technicians<br>module?"}
    TR1 -->|Yes| T1[/"Display technician workload,<br>assigned jobs and performance"/]
    T1 --> T2{"Add or update<br>technician profile?"}
    T2 -->|Yes| T3[/"Input name, email, contact<br>number and specialty"/]
    T3 --> T4["Save technician account<br>or profile changes"]
    T4 --> LOG_ACT
    T2 -->|No| NEXT_TASK
    TR1 -->|No| R1[/"Select report tab (Repairs, Tech,<br>Inventory, Best-selling, Income,<br>Customers, Analytics) and period"/]
    R1 --> R2[/"Display report metrics and CSV preview"/]
    R2 --> R3{"Export report<br>to CSV?"}
    R3 -->|Yes| R4[/"Download generated CSV file"/]
    R4 --> NEXT_TASK
    R3 -->|No| NEXT_TASK

    %% ---------- 3. Audit Trail and Notifications ----------
    D2 -->|No| D3{"Review Audit Trail<br>or Notifications?"}
    D3 -->|Yes| AN1{"Open Audit<br>Trail?"}
    AN1 -->|Yes| AT1[/"Filter User activity, Inventory changes,<br>Repair history or Login history"/]
    AT1 --> AT2[/"Display matching audit records"/]
    AT2 --> NEXT_TASK
    AN1 -->|No| NT1[/"Display System Notifications by category"/]
    NT1 --> NT2{"Mark all alerts<br>as read?"}
    NT2 -->|Yes| NT3["Update unread notifications to read"]
    NT3 --> NEXT_TASK
    NT2 -->|No| NEXT_TASK

    %% ---------- 4. Database Backup and Disaster Recovery ----------
    D3 -->|No| D4{"Manage Database<br>Backups?"}
    D4 -->|Yes| B_ACT{"Select backup operation?"}
    B_ACT -->|Manual Snapshot| B_MAN[/"Select destination: Local, Email,<br>Amazon S3, or Both (Email + S3)"/]
    B_MAN --> B_RUN["Generate database snapshot,<br>dispatch offsite and record backup entry"]
    B_RUN --> LOG_ACT

    B_ACT -->|Auto-Backup Settings| B_AUTO[/"Configure daily auto-backup time,<br>channel, recipient email and retention days"/]
    B_AUTO --> B_SAVECFG["Save settings; scheduler runs daily<br>and prunes expired snapshots"]
    B_SAVECFG --> LOG_ACT

    B_ACT -->|Download| B_DL[/"Select backup and click download"/]
    B_DL --> B_DLF[/"Stream backup file (.sqlite / .sql)<br>to administrator machine"/]
    B_DLF --> NEXT_TASK

    B_ACT -->|Restore Snapshot| B_RES[/"Select existing backup to restore"/]
    B_RES --> B_CONF{"Confirm database<br>restore?"}
    B_CONF -->|Yes| B_RESTORE["Restore database file and<br>preserve backup metadata registry"]
    B_RESTORE --> LOG_ACT
    B_CONF -->|No| NEXT_TASK

    %% ---------- 5. Shop Settings & Mail / Operational Modules ----------
    D4 -->|No| D5{"Configure Shop Settings<br>or Email Delivery?"}
    D5 -->|Yes| S_ACT{"Update Settings or<br>test email delivery?"}
    S_ACT -->|Save Settings| ST1[/"Input shop name, contact, warranty days,<br>reorder level and mail configuration<br>(mailer, host, port, encryption, user/pass)"/]
    ST1 --> ST2["Save configuration in ShopSetting and<br>reconfigure dynamic mail transport"]
    ST2 --> LOG_ACT

    S_ACT -->|Test Email| ST3[/"Enter recipient email address and click<br>Send Test Email (or artisan mail:test)"/]
    ST3 --> ST4{"SMTP connection and<br>dispatch successful?"}
    ST4 -->|Yes| ST5[/"Display success: test email accepted by host"/]
    ST5 --> LOG_ACT
    ST4 -->|No| ST6[/"Display error: connection or auth failure"/]
    ST6 --> NEXT_TASK

    D5 -->|No| OP1["Execute permitted shop operations:<br>Customers, Repairs (resend status email),<br>Inventory, Suppliers, Invoices (email receipt), Warranty"]
    OP1 --> LOG_ACT

    %% ---------- Audit Recording and Continuation ----------
    LOG_ACT["Record administrative action<br>in Audit Trail"] --> NEXT_TASK{"Perform another<br>task?"}
    NEXT_TASK -->|Yes| DASH
    NEXT_TASK -->|No| LO["Log out and invalidate session"]
    LO --> E(["End"])

    classDef default fill:#ffffff,stroke:#000000,stroke-width:1.2px,color:#000000;
```

---

## 3. Step-by-Step Workflow Walkthrough

1. **Authentication & Session Start:** The Administrator enters system credentials on the login screen (`/login`). The controller verifies that the email and hashed password match an existing user record and checks that `is_active` evaluates to `true`. If successful, the session is regenerated and a sign-in event is dispatched to `RecordUserLoginAudit`.
2. **Dashboard Overview:** Upon login, the Dashboard displays live shop indicators: counts for `Pending`, `Ongoing`, `Ready for pickup`, `Completed`, and `Claimed` jobs; active bench tickets sorted by due date; critical low-stock inventory alerts; and cumulative Year-To-Date (YTD) income.
3. **Users & Role Permissions (`AdminController::users`, `updateUser`, `destroyUser`):**
   - **User Provisioning:** Inputs name, role, email, contact number, technical specialty, and password. Default permissions are assigned per role.
   - **User Modification:** Modifies existing accounts, updates technical specialties and contact numbers, toggles account active state, or updates passwords. Prevents demoting the sole active Administrator.
   - **User Deletion:** Safely removes staff accounts after unassigning active repair ticket allocations (`technician_id = null`), preventing self-deletion or deleting the last active Administrator.
   - **Permission Matrix Control:** Modifies `RolePermission` entries for any role across system modules (including the newly added `Settings` module toggle).
4. **Team & Analytics Oversight (`TeamReportController`):**
   - **Technician Management:** Inspects active workloads, contact information, and specialties. Allows registering new technicians or modifying existing profiles.
   - **Analytical Reporting:** Provides seven dedicated reporting views (`Repairs`, `Technician performance`, `Inventory`, `Best-selling parts`, `Income`, `Customers`, and `Analytics`) filtered by `ytd`, `6m`, or `3m`, with streamed CSV generation (`TeamReportController::exportCsv`).
5. **Audit Trail Review (`AdminController::audit`):**
   - Filters historical logs categorized into `User activity`, `Inventory changes`, `Repair history`, and `Login history`, with full text search and CSV export preview.
6. **Database Backup & Disaster Recovery (`BackupService`, `AdminController`):**
   - **Manual Snapshots:** Creates on-demand point-in-time copies of the database stored locally or dispatched off-site via `Email`, `Amazon S3`, or `Both`.
   - **Automated Scheduling:** Configures daily off-site automation time, channel, recipient email, and retention days. Expired snapshots older than the retention threshold are automatically pruned from disk and database records.
   - **Download:** Directly streams snapshot files (`.sqlite` / `.sql`) to the administrator's local workstation.
   - **Restore:** Replaces the active database with a selected historical backup file with safety confirmation while maintaining backup history metadata.
7. **Shop Settings & Dynamic SMTP Mail Delivery (`AdminController::settings`, `updateSettings`, `sendTestEmail`):**
   - Configures store identity, branch, contact numbers, notification preferences (`Email` or `None`), warranty duration in days, and default reorder threshold.
   - Configures live SMTP credentials: mail driver (`smtp`, `log`, `sendmail`), SMTP host, port, TLS/SSL encryption, sender email, sender name, username, and password.
   - Executes live test emails (`/settings/test-email` or `php artisan mail:test`) to immediately verify mail transport functionality.
8. **Logging & Session Termination:** All administrative actions automatically log to `AuditLog` before returning to the dashboard or terminating the session via `/logout`.

---

## 4. Key Inputs, Outputs, and Decisions

| Step / Decision | Type | Inputs / Conditions | Outputs / System Impact |
| :--- | :--- | :--- | :--- |
| **Credentials valid & active?** | Decision | Email, Password, `is_active == true` | Successful session creation or error redirect with flash message |
| **User Provisioning & Update** | Process | Name, Role, Email, Contact, Specialty, Password, `is_active` | Updates `User` record; enforces sole administrator safeguard; audit logged |
| **User Deletion** | Decision | Selected `User` ID, self-check, sole-admin check | Unassigns active repair jobs; deletes user record |
| **Toggle Permission** | Decision | Selected `module` (incl. `Settings`) and `role` | Inverts `RolePermission.is_allowed`; updates gate authorization |
| **Manual Snapshot** | Process | Destination: `Local`, `Email`, `S3`, or `Both` | Generates snapshot file; sends email/S3 upload; records `DatabaseBackup` row |
| **Automate Backups** | Process | Daily time, channel, recipient email, retention days | Updates scheduler preferences in `ShopSetting`; prunes expired files |
| **Download Backup** | Process | `DatabaseBackup` model ID | Streams physical snapshot file to client browser |
| **Confirm Restore** | Decision | Selected `DatabaseBackup` model ID | Overwrites live database file; disconnects & reconnects database PDO |
| **Update Settings & SMTP** | Process | Shop info, warranty days, SMTP host/port/credentials | Updates `ShopSetting`; dynamically reconfigures Laravel mailer transport |
| **Send Test Email** | Decision | Recipient email address, SMTP settings | Connects to mail server, dispatches verification email, displays live status |

---

## 5. Exporting for Academic Papers & Slides

- **High-Resolution PNG (300 DPI):**
  ```bash
  npx -y @mermaid-js/mermaid-cli -i docs/flowcharts/admin-flowchart.mmd -o docs/flowcharts/admin-flowchart.png -b white -s 3
  ```
- **Vector Graphics (SVG):**
  ```bash
  npx -y @mermaid-js/mermaid-cli -i docs/flowcharts/admin-flowchart.mmd -o docs/flowcharts/admin-flowchart.svg -b white
  ```
