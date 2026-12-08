# NHA FIMS System - Complete Presentation Guide

**Financial Information Management System**  
*Comprehensive overview for process owners and stakeholders*  
*Created: 2026-12-05*

---

## Table of Contents

1. [What is FIMS?](#what-is-fims)
2. [Visual Process Flow (All 10 Phases)](#visual-process-flow)
3. [Phase 0: Originating / Document Creation](#phase-0-originating--document-creation)
4. [Three Core Departments & Workflows](#three-core-departments--workflows)
5. [Where Users Start (By Role)](#where-users-start-by-role)
6. [All Built Modules by Department](#all-built-modules-by-department)
7. [Key System Principles](#key-system-principles)
8. [Meeting Presentation Tips](#meeting-presentation-tips)
9. [Discussion Topics for Process Owners](#discussion-topics-for-process-owners)

---

## What is FIMS?

**FIMS** (Financial Information Management System), also known as **AFIMS** (Accounting and Financial Information Management System), is the National Housing Authority's unified financial system that manages:

- **Budget Planning & Tracking** — From annual planning to fund allocation
- **Accounting & Transactions** — Vouchers, journals, ledgers, financial statements
- **Cash & Treasury Management** — Check processing, bank accounts, cash position
- **Financial Reporting** — Balance sheets, income statements, trial balances
- **Integration** — Links payroll, procurement, and collections

---

## Visual Process Flow

### Complete System: 10 Phases from Creation to Report

```
START: DOCUMENT CREATION
        ↓
PHASE 0: Originating / Document Creation (WHO creates)
        ├─ Budget Encoder → Corporate Operating Budget
        ├─ Procurement Officer → Purchase Order
        ├─ Voucher Clerk → Disbursement Voucher
        ├─ Accountant → Journal Entry Voucher
        ├─ Payroll Officer → Payroll DV
        ├─ Collections Officer → Collections Entry
        ├─ Check Processor → Check
        └─ Treasury Officer → Fund Transfer
        ↓
PHASE 1: Budget Planning (FMD - Financial Management Department)
        ├─ Corporate Operating Budget (COB)
        ├─ Budget Revision
        └─ Type of Fund / Fund Source
        ↓
PHASE 2: Fund Allocation (FMD)
        ├─ Memo Request (CBA/RFA/LAA)
        ├─ RFA/LAA Monitoring
        └─ Fund Tracking (SARO/NCA/Trust/Supplemental)
        ↓
PHASE 3: Procurement (FMD)
        ├─ Purchase Order
        └─ Vendors (master data)
        ↓
PHASE 4: Voucher Posting (Accounting)
        ├─ Disbursement Voucher (DV)
        ├─ Chart of Accounts (COA/UACS)
        └─ General Ledger / Subsidiary Ledger (GL/SL posting)
        ↓
PHASE 5: Adjustments (Accounting)
        ├─ Journal Entry Voucher (JEV)
        ├─ Payroll DV
        ├─ Withholding Tax (BIR 2307/2316)
        └─ Collections tracking
        ↓
PHASE 6: Payment Processing (Treasury)
        ├─ Check Processing
        ├─ Check Registry
        └─ Bank Account Management
        ↓
PHASE 7: Cash & Fund Management (Treasury)
        ├─ Cash Position (daily dashboard)
        ├─ FTLA Fund Transfer
        └─ Fund Sweeping
        ↓
PHASE 8: Month-End Close (Accounting)
        ├─ Bank Reconciliation
        ├─ Opening / Closing Balance
        ├─ Trial Balance
        └─ Journals (CKDJ/ADADJ/CRDJ)
        ↓
PHASE 9: Financial Statements & Reporting
        ├─ Financial Statements (BS, IS, CF, SOC)
        ├─ Ledger Budget Allocation
        ├─ Status of Funds (FMD)
        ├─ FMR (Fund Management Report)
        ├─ BUR (Budget Utilization Report)
        └─ GCG Report (Government Finance Report)
        ↓
END: CYCLE COMPLETE - Ready for next period
```

### Department Color Legend

| Color | Department | Phases |
|-------|-----------|--------|
| 🟠 Orange/Yellow | **Originating** (Document Creation) | Phase 0 |
| 🔵 Blue | **Financial Management Department (FMD)** | Phases 1-3 |
| 🔴 Red | **Accounting Department** | Phases 4-5, 8-9 |
| 🟢 Green | **Treasury Department** | Phases 6-7 |

---

## Phase 0: Originating / Document Creation

**Key Insight:** FIMS is an **originating system**. Users CREATE documents (DV, JEV, PO, Checks, etc.), and the system automatically routes, posts, and reports on them.

### Who Creates What?

| Creator / Role | Module | Document Created | What It Contains | Flows To |
|---|---|---|---|---|
| **Budget Encoder (FMD)** | Corporate Operating Budget | Budget Request | Annual allocations by dept/program/fund source | Budget Review → Approval |
| **Procurement Officer (FMD)** | Purchase Order | PO | Vendor, item, qty, cost from approved budget | Voucher Creation |
| **Voucher Clerk (Accounting)** | Disbursement Voucher | DV | Payment obligation from approved PO | GL Posting → Check Processing |
| **Accountant (Accounting)** | Journal Entry Voucher | JEV | Adjusting entries, corrections, transfers | GL Posting → Financial Statements |
| **Payroll Officer (Accounting)** | Payroll Management | Payroll DV | Employee payments + deductions | Check Processing → Bank |
| **Collections Officer (Accounting)** | Collections | Collections Entry | Receivable collection record | GL Posting → Cash Account |
| **Check Processor (Treasury)** | Check Processing | Check | Check from approved DV | Check Registry → Bank Delivery |
| **Treasury Officer (Treasury)** | FTLA / Fund Sweeping | Fund Transfer | Transfer between accounts/funds | GL Posting → Reallocation |

---

## Three Core Departments & Workflows

### 📋 Financial Management Department (FMD)

**Purpose:** Budget planning, allocation, and fund tracking

**Key Responsibilities:**
- Corporate Operating Budget (COB) preparation and approval
- Budget Revision and Allocation cycles
- Fund allocation requests (RFA/LAA)
- Fund Tracking (SARO/NCA/Trust/Supplemental)
- Procurement (Purchase Orders)

**Entry Points:**
- Budget Director → Budget Dashboard (approve budgets)
- Budget Encoder → Budget Request Page (encode COB)
- Fund Allocator → Memo Request Page (issue RFA/LAA)
- Procurement Officer → Purchase Order (create PO)

---

### 📊 Accounting Department

**Purpose:** Record, reconcile, and report all financial transactions

**Key Responsibilities:**
- Disbursement Vouchers (DV) — payment processing
- Journal Entry Vouchers (JEV) — adjusting entries
- Chart of Accounts and Subsidiary Ledger management
- General Ledger posting and Trial Balance
- Bank Reconciliation
- Financial Statements (Balance Sheet, Income Statement, Cash Flow)
- Withholding Tax and Collections tracking
- Payroll integration
- Month-end close procedures

**Entry Points:**
- Accounting Manager → Accounting Dashboard (review vouchers, manage close)
- Voucher Clerk → Disbursement Voucher (create DV from PO)
- Accountant → General Ledger (post JEV, reconcile)

---

### 💰 Treasury Department

**Purpose:** Manage liquidity, checks, and fund transfers

**Key Responsibilities:**
- Check Processing and Check Registry
- Bank Account Management
- Cash Position (daily liquidity dashboard)
- Fund Transfers (FTLA)
- Fund Sweeping
- Fidelity Bond management

**Entry Points:**
- Treasury Manager → Cash Position (monitor daily cash)
- Check Processor → Check Processing (generate checks)

---

## Where Users Start (By Role)

| User Role | Primary Entry Point | Key Tasks |
|---|---|---|
| **FMD Director** | Budget Dashboard | Approve COB, allocations, fund transfers |
| **Budget Encoder** | Budget Request Page | Create/encode annual budgets, revisions |
| **Fund Allocator** | Memo Request Page | Issue RFA (fund requests), LAA (allocations) |
| **Procurement Officer** | Purchase Order | Create, encode, track purchase orders |
| **Accounting Manager** | Accounting Dashboard | Review vouchers, manage ledger, close books |
| **Voucher Clerk** | Disbursement Voucher | Create DV from PO, post to GL |
| **Accountant** | General Ledger | Post JEV, reconcile accounts |
| **Treasury Manager** | Cash Position | Monitor cash, process checks, manage transfers |
| **Check Processor** | Check Processing | Generate checks from DVs, track registry |

---

## All Built Modules by Department

### FMD Modules (Built)

✅ Corporate Operating Budget (COB)  
✅ Budget Revision  
✅ Memo Request (CBA/RFA/LAA)  
✅ RFA/LAA Monitoring  
✅ Fund Tracking (SARO/NCA/Trust/Supplemental)  
✅ Purchase Order (PO)  
✅ Status of Funds  
✅ FMR (Fund Management Report)  
✅ BUR (Budget Utilization Report)  
✅ Ledger Budget Allocation  
✅ Fund Sourcing Dashboard  

### Accounting Modules (Built)

✅ Chart of Accounts (COA/UACS)  
✅ Disbursement Voucher (DV)  
✅ Journal Entry Voucher (JEV)  
✅ General Ledger / Subsidiary Ledger  
✅ Journals (CKDJ/ADADJ/CRDJ)  
✅ Trial Balance  
✅ Opening / Closing Balance  
✅ Financial Statements (BS, IS, CF, SOC)  
✅ Bank Reconciliation  
✅ Deduction Remittance / Withholding Tax (BIR 2307/2316)  
✅ Collections  
✅ Accountable Officers / Fidelity Bond  
✅ Property Records (PIS intake)  
✅ PPE/Inventory (WIP/CIP/Fixed Assets/Merchandise/Investment Property)  
✅ Payroll Management  
✅ Vendors  
✅ GCG Report (Government Finance and Accountability Report)  

### Treasury Modules (Built)

✅ Check Processing  
✅ Check Registry  
✅ Cash Position  
✅ Bank Account Management  
✅ FTLA (Fund Transfer)  
✅ Fund Sweeping  
✅ Fidelity Bond  
✅ Accountable Officers (shared with Accounting)  

**Total: 30+ working modules across all three departments**

---

## Key System Principles

### Budget Integrity
All spending must be backed by allocated budget. The system validates this at DV posting and prevents over-spending.

### Separation of Duties
Different roles handle budget, procurement, voucher, and payment to prevent fraud. Approvals flow through role hierarchy.

### Chart of Accounts (COA)
All transactions are classified by UACS code (unified object/account structure). Enables ledger tracking and reporting.

### General Ledger (GL)
Source of truth for financial reporting. All vouchers post to GL automatically, creating journals, ledgers, and statements.

### Bank Reconciliation
Monthly process to match GL cash accounts against bank statements. Identifies errors, timing differences, and missing items.

### Month-End Close
Accounting posts all adjusting entries, reconciles accounts, generates trial balance and financial statements.

---

## Meeting Presentation Tips

✓ **Start with the goal:** "FIMS ensures budget is tracked from planning to spending to reporting"

✓ **Use the 3-department model:** Budget (FMD) → Accounting (DV/JEV) → Treasury (Checks/Cash)

✓ **Show the visual flowchart:** Walk through the 10-phase process to show how modules connect

✓ **Explain originating documents:** "Every transaction starts with someone creating a document"

✓ **Answer "where do I start?":** Use the entry points table for each role

✓ **Explain the why:** Controls exist to prevent errors, unauthorized spending, and audit gaps

✓ **Highlight key workflows:**
   - Budget cycle (Planning → Allocation → Spending)
   - Voucher processing (DV/JEV creation → GL posting)
   - Cash management (Position → Checks → Bank)
   - Financial close (Reconcile → Adjust → Report)

✓ **Invite questions:** "If you're doing X task, here's how the system supports it"

---

## Discussion Topics for Process Owners

Ask your audience:

1. **What is your department's main responsibility?**
   - Budget planning?
   - Posting transactions?
   - Cash management?
   - Reporting?

2. **What decisions do you make based on system data?**
   - Fund allocation?
   - Payment approval?
   - Financial close?
   - Cash forecasting?

3. **What reports do you need?**
   - Budget utilization?
   - General Ledger?
   - Financial statements?
   - Cash position?

4. **Where do you see friction in the current process?**
   - Manual data entry?
   - Approval delays?
   - Reconciliation gaps?
   - Report generation delays?

5. **What would make your job easier?**
   - Faster GL posting?
   - Automated checks?
   - Dashboard visibility?
   - Better reporting?

---

## Key Takeaways

| Aspect | Detail |
|--------|--------|
| **System Type** | Originating system — users CREATE documents |
| **Number of Phases** | 10 phases from document creation to financial reporting |
| **Number of Modules** | 30+ built, working modules |
| **Number of Departments** | 3 core departments (FMD, Accounting, Treasury) |
| **Workflow** | Automatic routing, posting, and reporting after document creation |
| **Core Principle** | Budget integrity + Separation of duties + Automatic GL posting |
| **Month-End** | Bank reconciliation → Adjusting entries → Trial balance → Statements |
| **Reporting** | Automated from GL posting — Balance Sheet, Income Statement, Cash Flow, Status of Funds |

---

## For More Information

- **System Code:** `D:\projects\fims-nha`
- **Developer Guide:** `system_docs/developerguide/DEVELOPER-GUIDE.md`
- **Module List:** `system_docs/MODULES-VERIFIED-README.md`
- **SQL Schema:** `_assets/sql/`
- **Routes & APIs:** `app/routes/README.md`

---

*This guide is for presentation to process owners and stakeholders.*  
*Last updated: 2026-12-05*
