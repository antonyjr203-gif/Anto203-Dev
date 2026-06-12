# ZT Deviation Control System — README

## Overview

A complete web-based Deviation Control System built in PHP + MySQL.  
Manages the full lifecycle of a Deviation Request Form (DRF) from initiation to closure.

---

## Folder Structure

```
deviation_system/
├── index.php                  ← Login page
├── logout.php
├── dashboard.php              ← User dashboard (AM / MP / Approvers)
│
├── includes/
│   ├── config.php             ← ★ Edit DB + SMTP settings here
│   ├── db.php                 ← PDO database layer
│   ├── auth.php               ← Session, login, role checks
│   ├── functions.php          ← Business logic, helpers, email templates
│   ├── mailer.php             ← Socket-based SMTP mailer
│   └── layout.php             ← Shared HTML header/footer/sidebar
│
├── assets/
│   ├── css/style.css          ← Custom styles
│   └── js/app.js              ← Dynamic rows, form helpers
│
├── dv/
│   ├── create.php             ← AM: Create new deviation (basic info)
│   ├── fill.php               ← MP: Fill complete DV details
│   ├── view.php               ← View DV + approve/reject/clarify/close
│   └── list.php               ← List all deviations (with filters)
│
├── master/
│   ├── dashboard.php          ← Admin dashboard (full monitoring)
│   ├── users.php              ← Admin: List & manage all users
│   ├── user_form.php          ← Admin: Add / edit user
│   └── settings.php           ← Admin: SMTP + system settings
│
├── db/
│   └── schema.sql             ← Full database schema
│
└── setup/
    └── install.php            ← One-click web installer
```

---

## Installation

### Option A — Web Installer (Recommended)

1. Upload the `deviation_system/` folder to your web server
2. Visit `http://your-server/deviation_system/setup/install.php`
3. Fill in DB credentials and admin account details → click **Install Now**
4. **Delete the `setup/` folder** from your server after installation

### Option B — Manual

1. Create a MySQL database named `deviation_system`
2. Import `db/schema.sql`
3. Edit `includes/config.php`:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_USER', 'your_db_user');
   define('DB_PASS', 'your_db_pass');
   define('DB_NAME', 'deviation_system');
   define('BASE_URL', 'http://your-server/deviation_system');
   ```
4. Default admin login:
   - Email: `admin@zetta.com`
   - Password: `Admin@1234`
   - **Change this immediately after login**

---

## User Roles

| Role       | What They Do                                          |
|------------|-------------------------------------------------------|
| **Admin**  | Creates/manages users, monitors all DVs, settings     |
| **AM**     | Initiates deviation (basic info), assigns to MP       |
| **MP**     | Fills complete DV form, submits for approval, clarification |
| **Stores** | Approver — Step 1                                    |
| **PPC Lead** | Approver — Step 2                                  |
| **SCM Manager** | Approver — Step 3                             |
| **Program Manager** | Approver — Step 4                         |
| **Production Manager** | Approver — Step 5                    |
| **Engg Manager** | Approver — Step 6                             |
| **Quality Manager** | Approver — Step 7 (Conditional) + Step 8 (Final) |
| **General Manager** | Approver — Step 9 (Final sign-off)          |

---

## Workflow

```
Customer Request
      ↓
  AM Creates DV (basic info)
      ↓  [Email → MP]
  MP Fills Details (reason, affected parts/process, MPN table, CFT)
      ↓  [Submit for Approval]
  Sequential Approval Chain (Steps 1→9)
      ↓  [Email to each approver one-by-one]
  Any Rejection → [Email → MP] → MP Clarifies → [Email → Approver]
      ↓  [All Approved]
  [Email → AM: Fully Approved]
      ↓
  MP Records Implementation & Closes DV
```

---

## Email Configuration

Go to **Admin → Settings** to configure SMTP.

For Gmail:
- Host: `smtp.gmail.com`
- Port: `587`
- Encryption: `TLS`
- Username: your Gmail address
- Password: [Generate an App Password](https://myaccount.google.com/apppasswords) (not your regular password)

Use the **Send Test Email** button to verify before going live.

---

## DRF ID Format

- External: `ZT-DRF-EXT-2025-001`, `ZT-DRF-EXT-2025-002` …
- Internal: `ZT-DRF-INT-2025-001`, `ZT-DRF-INT-2025-002` …

Auto-generated, sequential, year-based.

---

## Security Notes

1. Change default admin password immediately
2. Delete `setup/` folder after installation
3. Use HTTPS in production
4. Never share config.php (contains DB credentials)
5. Sessions expire after 2 hours of inactivity (configurable)

---

## Requirements

- PHP 7.4 or higher
- MySQL 5.7 / MariaDB 10.3 or higher
- PDO + PDO_MySQL extension
- OpenSSL extension (for SMTP TLS)
- A web server (Apache/Nginx)

---

## Support & Customization

- To add more approval steps: edit `APPROVAL_STEPS` in `includes/functions.php`
- To change DRF prefix: edit `DRF_EXT_PREFIX` / `DRF_INT_PREFIX` in `config.php`
- To add more deviation categories: edit the `<select>` in `dv/fill.php`
- Session timeout: edit `SESSION_TIMEOUT` in `config.php` (seconds)
