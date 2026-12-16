# NHA FIMS Modules - Presentation Schedule 12/09/2026

**Presentation Date:** December 9, 2026  
**Status:** All modules ready for presentation to CPA  
**Document:** Module Rollout & Presentation Roadmap

---

## Complete Process Flow Diagram

```mermaid
graph TD
    Start["<b>FIMS COMPLETE PROCESS FLOW</b><br/>All 35 Modules"]
    Start --> P0["<b>PHASE 0: ORIGINATING / CREATION</b>"]
    P0 --> P1["<b>PHASE 1: COB PREPARATION (FMD)</b>"]
    
    P1 --> P1A["COB Preparation<br/>Budget Proposal<br/>Budget Amendment"]
    P1 --> P1B["Program/Sub-Program<br/>Responsibility Center"]
    
    P1A --> P2
    P1B --> P2

    P2["<b>PHASE 2: BUDGET ALLOCATION (FMD)</b>"]
    P2 --> P2A["Funding Registry<br/>SARO / NCA / Trust Fund / NDRRMC"]
    P2A --> P2B["Allocation CBA<br/>Allotment RFA/LAA"]
    P2B --> P2C["Status of Funds"]
    P2B --> P2D["COB Monitoring<br/>RFA/LAA Monitoring"]

    P2C --> P3
    P2D --> P3

    P3["<b>PHASE 3: VOUCHER Processing (ACCOUNTING)</b>"]
    P3 --> P3A["Disbursement Voucher<br/>IAR Modules"]
    P3 --> P3B["Property Records<br/>Accountable Officers"]
    P3 --> P3C["Asset Management:<br/>WIP, CIP, Fixed Assets<br/>Merchandise, Investment<br/>Property & Distribution"]

    P3A --> P4
    P3B --> P4
    P3C --> P4

    P4["<b>PHASE 4: REMITTANCES (ACCOUNTING)</b>"]
    P4 --> P4A["Journal Entry Voucher<br/>Payroll Management"]
    P4 --> P4B["Remittance List<br/>Collections & Deposits<br/>Payroll Remittance"]

    P4A --> P5
    P4B --> P5

    P5["<b>PHASE 5: PAYMENT PROCESSING (TREASURY)</b>"]
    P5 --> P5A["Disbursement Preparation<br/>Check Generation<br/>Check Registry<br/>Bank Accounts"]

    P5A --> P6

    P6["<b>PHASE 6: CASH & FUND MANAGEMENT (TREASURY)</b>"]
    P6 --> P6A["Cash Position<br/>Fund Sweeping<br/>Cross Access & Reversion<br/>Fidelity Bond"]

    P6A --> P7

    P7["<b>PHASE 7: MONTH-END CLOSE (ACCOUNTING)</b>"]
    P7 --> P7A["Trial Balance"]

    P7A --> P8

    P8["<b>PHASE 8: FINANCIAL STATEMENTS & REPORTING</b>"]
    P8 --> P8A["Financial Schedules<br/>Treasury Reports"]

    P8A --> End

    End["<b>✓ CYCLE COMPLETE</b><br/>Ready for next period"]

    style Start fill:#2c3e50,stroke:#1a252f,color:#fff,stroke-width:3px
    style P0 fill:#f39c12,stroke:#e67e22,color:#fff,stroke-width:3px
    
    style P1 fill:#e8f4f8,stroke:#3498db,color:#2c5aa0,stroke-width:2px
    style P1A fill:#e8f4f8,stroke:#3498db,color:#2c5aa0
    style P1B fill:#e8f4f8,stroke:#3498db,color:#2c5aa0
    
    style P2 fill:#e8f4f8,stroke:#3498db,color:#2c5aa0,stroke-width:2px
    style P2A fill:#e8f4f8,stroke:#3498db,color:#2c5aa0
    style P2B fill:#e8f4f8,stroke:#3498db,color:#2c5aa0
    style P2C fill:#e8f4f8,stroke:#3498db,color:#2c5aa0
    style P2D fill:#e8f4f8,stroke:#3498db,color:#2c5aa0
    
    style P3 fill:#fadbd8,stroke:#e74c3c,color:#a93226,stroke-width:2px
    style P3A fill:#fadbd8,stroke:#e74c3c,color:#a93226
    style P3B fill:#fadbd8,stroke:#e74c3c,color:#a93226
    style P3C fill:#fadbd8,stroke:#e74c3c,color:#a93226
    
    style P4 fill:#fadbd8,stroke:#e74c3c,color:#a93226,stroke-width:2px
    style P4A fill:#fadbd8,stroke:#e74c3c,color:#a93226
    style P4B fill:#fadbd8,stroke:#e74c3c,color:#a93226
    
    style P5 fill:#d5f4e6,stroke:#27ae60,color:#145a32,stroke-width:2px
    style P5A fill:#d5f4e6,stroke:#27ae60,color:#145a32
    
    style P6 fill:#d5f4e6,stroke:#27ae60,color:#145a32,stroke-width:2px
    style P6A fill:#d5f4e6,stroke:#27ae60,color:#145a32
    
    style P7 fill:#fadbd8,stroke:#e74c3c,color:#a93226,stroke-width:2px
    style P7A fill:#fadbd8,stroke:#e74c3c,color:#a93226
    
    style P8 fill:#fadbd8,stroke:#e74c3c,color:#a93226,stroke-width:2px
    style P8A fill:#fadbd8,stroke:#e74c3c,color:#a93226
    
    style End fill:#27ae60,stroke:#1e8449,color:#fff,stroke-width:3px
```

**Color Legend:**
- 🟠 **Orange/Yellow** = Phase 0: Originating / Document Creation
- 🔵 **Blue** = Phases 1-2: FMD (Financial Management Department)
- 🔴 **Red** = Phases 3-4, 7-8: Accounting Department
- 🟢 **Green** = Phases 5-6: Treasury Department

---

## Overview

This document outlines all FIMS modules scheduled for presentation on **12/09/2026**. All modules listed have been presented to CPA and are ready for the stakeholder presentation.

| Category | Module Count | Status |
|----------|--------------|--------|
| **COB Preparation** | 3 | ✅ For Presentation |
| **DV Processing** | 4 | ✅ For Presentation |
| **Inventory** | 8 | ✅ For Presentation |
| **Monitoring** | 3 | ✅ For Presentation |
| **Transaction** | 3 | ✅ For Presentation |
| **Fund Management** | 3 | ✅ For Presentation |
| **Payroll** | 2 | ✅ For Presentation |
| **Reports** | 3 | ✅ For Presentation |
| **Accounts Set-up** | 5 | ✅ For Presentation |
| **TOTAL** | **34 Modules** | ✅ All Ready |

---

## Module Details by Category

### 1. COB PREPARATION (Corporate Operating Budget)

| Module | Description | Status | FIMS Phase |
|--------|-------------|--------|-----------|
| COB Preparation | Annual COB preparation and encoding | ✅ For Presentation | Phase 1 |
| Budget Proposal | Budget proposal submission to CPA | ✅ For Presentation | Phase 1 |
| Budget Amendment | Amendment, Realignment, Supplemental budget handling | ✅ For Presentation | Phase 1 |

---

### 2. DV PROCESSING (Disbursement & Voucher)

| Module | Description | Status | FIMS Phase |
|--------|-------------|--------|-----------|
| Disbursement Voucher | DV creation, GL posting, and SL posting (payee's Accounts Payable sub-ledger account) | ✅ For Presentation | Phase 4 |
| Remittance List (Deductions) | Withholding taxes | ✅ For Presentation | Phase 5 |
| Journal Entry Voucher | JEV for adjustments and corrections | ✅ For Presentation | Phase 5 |
| Disbursement Preparation | Check generation and FTLA preparation | ✅ For Presentation | Phase 6 |

---

### 3. INVENTORY (Asset & Property Management)

| Module | Description | Status | FIMS Phase |
|--------|-------------|--------|-----------|
| IAR Modules | Inspection & Acceptance Report - **Deliveries** tab (PO deliveries, Delivery Acceptance, pro-forma JEV) and **Infrastructure** tab (SWA accomplishments feeding Work In Process / Construction in Progress) | ✅ For Presentation | Phase 3 |
| Property Record | Property records from the PIS (search a PO, pick items) and from the IAR module; **Donated Assets** (PIS donations, Deed of Donation, JEV); **Depreciation Entries** (quarterly depreciation JEV); Lapsing, Quarterly Depreciation and Fully Depreciated reports | ✅ For Presentation | Phase 3 |
| Work In Process (WIP) | Financial view of work-in-process assets | ✅ For Presentation | Phase 4 |
| Merchandise Inventory | Financial inventory valuation and tracking | ✅ For Presentation | Phase 4 |
| Property & Equipment for Distribution | PPE available for distribution | ✅ For Presentation | Phase 4 |
| Construction in Progress (CIP) | Financial tracking of construction projects | ✅ For Presentation | Phase 4 |
| Fixed Assets | Fixed asset financial records | ✅ For Presentation | Phase 4 |
| Investment Property | Investment property financial records | ✅ For Presentation | Phase 4 |

---

### 4. MONITORING (Dashboard & Reports)

| Module | Description | Status | FIMS Phase |
|--------|-------------|--------|-----------|
| COB Monitoring | Monitor COB | ✅ For Presentation | Phase 2 |
| RFA/LAA Monitoring | Track fund allocation requests and issuances | ✅ For Presentation | Phase 2 |
| Cash Position | Daily cash balance dashboard by account & fund | ✅ For Presentation | Phase 7 |

---

### 5. TRANSACTION (Cash & Fund Movements)

| Module | Description | Status | FIMS Phase |
|--------|-------------|--------|-----------|
| Fund Sweeping | Excess fund redistribution and monitoring | ✅ For Presentation | Phase 7 |
| Collections and Deposits | Receivable collection and deposit tracking | ✅ For Presentation | Phase 5 |
| Cross Access and Reversion | Cash movement, cash pooling, fund transfers | ✅ For Presentation | Phase 7 |

---

### 6. FUND MANAGEMENT

| Module | Description | Status | FIMS Phase |
|--------|-------------|--------|-----------|
| Funding Registry | SARO, NCA, Trust Fund, Official Receipt, NDRRMC tracking | ✅ For Presentation | Phase 2 |
| Check Registry | Centralized check record and tracking | ✅ For Presentation | Phase 6 |
| Status of Funds | Budget utilization and commitment reports | ✅ For Presentation | Phase 2 |

---

### 7. PAYROLL

| Module | Description | Status | FIMS Phase |
|--------|-------------|--------|-----------|
| Payroll Management | Importing, Year-to-Date, GCG Reports, Annualization, File Templates | ✅ For Presentation | Phase 5 |
| Remittance List | Tax and deduction remittance tracking | ✅ For Presentation | Phase 5 |

---

### 8. REPORTS (Financial & Operational)

| Module | Description | Status | FIMS Phase |
|--------|-------------|--------|-----------|
| Trial Balance | Account verification and balancing | ✅ For Presentation | Phase 8 |
| Financial Schedules | Balance Sheet, Income Statement, Cash Flow, Statement of Changes | ✅ For Presentation | Phase 9 |
| Treasury Reports | Cash flow, fund transfer, check reports | ✅ For Presentation | Phase 9 |

---

### 9. ACCOUNTS SET-UP (Master Data & Configuration)

| Module | Description | Status | FIMS Phase |
|--------|-------------|--------|-----------|
| Program / Sub Program | Program and sub-program master data | ✅ For Presentation | Phase 1 |
| Chart of Accounts (COA) | UACS classification and account master | ✅ For Presentation | Phase 4 |
| Responsibility Center | Department/center responsibility tracking | ✅ For Presentation | Phase 1 |
| Bank Accounts | Bank account master data and balances | ✅ For Presentation | Phase 6 |
| Accountable Officer | Officer designation and accountability | ✅ For Presentation | Phase 4 |
| Fidelity Bond | Bond registry and coverage tracking | ✅ For Presentation | Phase 7 |

---

## Originating Diagrams (Phase 0: Document Creation)

**Every transaction in FIMS starts with someone CREATING a document.**

---

### Creator Roles & Their Documents (Visual Diagrams)

#### 🔵 FMD Department (Financial Management)

```mermaid
graph TD
    A1["<b>Budget Encoder</b><br/>(FMD Department)"]
    B1["<b>CREATES:</b><br/>Corporate Operating Budget<br/>Budget Proposal<br/>Budget Amendment"]
    C1["<b>Flows To:</b><br/>Budget Review → Approval"]
    
    A1 --> B1 --> C1
    
    style A1 fill:#ffeaa7,stroke:#f39c12,color:#333,stroke-width:3px
    style B1 fill:#e8f4f8,stroke:#3498db,color:#2c5aa0,stroke-width:2px
    style C1 fill:#fff,stroke:#999,color:#666,stroke-width:1px
```

---

#### 🔴 Accounting Department

```mermaid
graph TD
    A3["<b>Voucher Clerk</b><br/>(Accounting Department)"]
    B3["<b>CREATES:</b><br/>Disbursement Voucher (DV)<br/>from approved PO"]
    C3["<b>Flows To:</b><br/>GL Posting → Check"]
    
    A3 --> B3 --> C3
    
    style A3 fill:#ffeaa7,stroke:#f39c12,color:#333,stroke-width:3px
    style B3 fill:#fadbd8,stroke:#e74c3c,color:#a93226,stroke-width:2px
    style C3 fill:#fff,stroke:#999,color:#666,stroke-width:1px
```

```mermaid
graph TD
    A4["<b>Accountant</b><br/>(Accounting Department)"]
    B4["<b>CREATES:</b><br/>Journal Entry Voucher (JEV)<br/>for adjustments & corrections"]
    C4["<b>Flows To:</b><br/>GL Posting → Statements"]
    
    A4 --> B4 --> C4
    
    style A4 fill:#ffeaa7,stroke:#f39c12,color:#333,stroke-width:3px
    style B4 fill:#fadbd8,stroke:#e74c3c,color:#a93226,stroke-width:2px
    style C4 fill:#fff,stroke:#999,color:#666,stroke-width:1px
```

```mermaid
graph TD
    A5["<b>Payroll Officer</b><br/>(Accounting Department)"]
    B5["<b>CREATES:</b><br/>Payroll DV<br/>Employee Payments + Deductions"]
    C5["<b>Flows To:</b><br/>Check Processing → Bank"]
    
    A5 --> B5 --> C5
    
    style A5 fill:#ffeaa7,stroke:#f39c12,color:#333,stroke-width:3px
    style B5 fill:#fadbd8,stroke:#e74c3c,color:#a93226,stroke-width:2px
    style C5 fill:#fff,stroke:#999,color:#666,stroke-width:1px
```

```mermaid
graph TD
    A6["<b>Collections Officer</b><br/>(Accounting Department)"]
    B6["<b>CREATES:</b><br/>Collections Entry<br/>Receivable Collection"]
    C6["<b>Flows To:</b><br/>GL Posting → Cash"]
    
    A6 --> B6 --> C6
    
    style A6 fill:#ffeaa7,stroke:#f39c12,color:#333,stroke-width:3px
    style B6 fill:#fadbd8,stroke:#e74c3c,color:#a93226,stroke-width:2px
    style C6 fill:#fff,stroke:#999,color:#666,stroke-width:1px
```

---

#### 🟢 Treasury Department

```mermaid
graph TD
    A7["<b>Check Processor</b><br/>(Treasury Department)"]
    B7["<b>CREATES:</b><br/>Check<br/>from approved DV"]
    C7["<b>Flows To:</b><br/>Check Registry → Bank"]
    
    A7 --> B7 --> C7
    
    style A7 fill:#ffeaa7,stroke:#f39c12,color:#333,stroke-width:3px
    style B7 fill:#d5f4e6,stroke:#27ae60,color:#145a32,stroke-width:2px
    style C7 fill:#fff,stroke:#999,color:#666,stroke-width:1px
```

```mermaid
graph TD
    A8["<b>Treasury Officer</b><br/>(Treasury Department)"]
    B8["<b>CREATES:</b><br/>Fund Transfer (FTLA)<br/>OR Fund Sweep"]
    C8["<b>Flows To:</b><br/>GL Posting → Reallocation"]
    
    A8 --> B8 --> C8
    
    style A8 fill:#ffeaa7,stroke:#f39c12,color:#333,stroke-width:3px
    style B8 fill:#d5f4e6,stroke:#27ae60,color:#145a32,stroke-width:2px
    style C8 fill:#fff,stroke:#999,color:#666,stroke-width:1px
```

---

### Phase 0 Summary Table

| Creator / Role | Department | Creates (Document) | Flows To |
|---|---|---|---|
| **Budget Encoder** | FMD | COB / Budget Proposal / Amendment | Budget Review → Approval |
| **Voucher Clerk** | Accounting | Disbursement Voucher (DV) | GL Posting → Check |
| **Accountant** | Accounting | Journal Entry Voucher (JEV) | GL Posting → Statements |
| **Payroll Officer** | Accounting | Payroll DV | Check Processing → Bank |
| **Collections Officer** | Accounting | Collections Entry | GL Posting → Cash |
| **Check Processor** | Treasury | Check | Check Registry → Bank |
| **Treasury Officer** | Treasury | Fund Transfer / Sweep | GL Posting → Reallocation |

### Key Principle

🔑 **FIMS is an Originating System**
- **Phase 0:** User CREATES document (originating action)
- **Phases 1-9:** System AUTOMATICALLY routes, posts, and reports
- **Result:** One created document automatically flows through entire system

---

## Mapping to FIMS Phases

### Phase 1: Budget Planning (FMD)
- COB Preparation
- Budget Proposal
- Budget Amendment
- Program / Sub Program
- Responsibility Center

### Phase 2: Fund Allocation (FMD)
- Funding Registry (SARO / NCA / Trust Fund / NDRRMC)
- Allocation (CBA)
- Allotment (RFA/LAA)
- Status of Funds
- COB Monitoring
- RFA/LAA Monitoring

### Phase 3: Voucher Processing (Accounting)
- Disbursement Voucher
- Chart of Accounts
- IAR Modules
- Property Record
- WIP / CIP / Fixed Assets / Merchandise / Investment Property
- Accountable Officer

### Phase 5: Remittances (Accounting)
- Remittance List (Deductions)
- Journal Entry Voucher
- Collections and Deposits
- Payroll Management
- Payroll Remittance List

### Phase 6: Payment Processing (Treasury)
- Disbursement Preparation (Check / FTLA)
- Check Registry
- Bank Accounts

### Phase 7: Cash & Fund Management (Treasury)
- Cash Position
- Fund Sweeping
- Cross Access and Reversion
- Fidelity Bond

### Phase 8: Month-End Close (Accounting)
- Trial Balance

### Phase 9: Financial Statements & Reporting
- Financial Schedules
- Treasury Reports

---

## Presentation Structure (12/09/2026)

### Recommended Presentation Order

#### **Morning Session (COB Process)**
1. **COB Preparation Module**
   - Budget Proposal
   - Budget Amendment/Realignment/Supplemental
   - Program/Sub Program setup
   - Responsibility Center setup

2. **Budget Allocation Process**
   - Allocation (CBA)
   - Allotment (RFA/LAA)
   - COB Monitoring
   - RFA/LAA Monitoring

#### **Mid-Morning (Procurement)**
3. **Procurement Foundation**
   - Vendors (Suppliers & Contractors)
   - Chart of Accounts (UACS)
   - Bank Accounts

#### **Late Morning (DV Processing)**
4. **Voucher Processing**
   - Disbursement Voucher creation & posting
   - Journal Entry Voucher (adjustments)
   - IAR (Inspection & Acceptance Report)
   - Property Records

#### **Afternoon (Inventory & Assets)**
5. **Asset & Inventory Management**
   - Work In Process (WIP)
   - Construction in Progress (CIP)
   - Fixed Assets
   - Merchandise Inventory
   - Investment Property
   - Property and Equipment for Distribution

#### **Late Afternoon (Payments & Collections)**
6. **Payment & Collection Processing**
   - Disbursement Preparation (Check generation)
   - Check Registry
   - Collections and Deposits
   - Remittance List (Deductions)

7. **Payroll Integration**
   - Payroll Management (Importing, YTD, GCG, Annualization)
   - Payroll Remittance List

#### **End of Day (Monitoring & Reports)**
8. **Cash & Fund Management**
   - Cash Position (daily dashboard)
   - Fund Sweeping
   - Cross Access and Reversion (FTLA)
   - Funding Registry (SARO/NCA/Trust/NDRRMC)

9. **Financial Close & Reporting**
   - Trial Balance
   - Financial Schedules (BS, IS, CF, SOC)
   - Treasury Reports

10. **Administration**
    - Accountable Officers
    - Fidelity Bond

---

## Key Points for Presentation

### ✅ All 34 Modules Ready
Every module listed has been reviewed and approved for presentation to the CPA.

### ✅ Complete Financial Cycle Coverage
- **Budget Phase:** COB, Allocation, Monitoring (5 modules)
- **Execution Phase:** DV, Payroll, Collections (7 modules)
- **Asset Management:** 8 inventory/property modules
- **Treasury:** Cash position, fund transfers, checks (6 modules)
- **Closing:** Trial balance, financial statements, reports (3 modules)
- **Master Data:** 6 configuration modules

### ✅ Integrated Workflows
All modules work together in the FIMS system:
- Budget controls DV spending
- DV automatically posts to GL and to the payee's SL (sub-ledger account)
- GL feeds all reports; SL feeds the subsidiary (per-payee) balances
- Monthly close reconciles all accounts

### ✅ Separation of Duties
- FMD handles budget
- Accounting handles posting/close
- Treasury handles payments/cash
- Each has distinct entry points and responsibilities

---

## Success Criteria for 12/09/2026 Presentation

- [ ] All 34 modules demonstrated to CPA
- [ ] Process flow explanation using 9-phase model
- [ ] Role-based entry points clarified
- [ ] Integration between modules shown
- [ ] Monthly cycle walkthrough completed
- [ ] Q&A with process owners addressed
- [ ] Next steps and training schedule confirmed

---

## Related Documentation

- **Main Presentation:** `FIMS-PRESENTATION.md`
- **Visual Diagram:** See HTML artifacts
- **Developer Guide:** `system_docs/developerguide/DEVELOPER-GUIDE.md`
- **Module Verification:** `system_docs/MODULES-VERIFIED-README.md`

---

**Prepared for:** NHA Leadership & CPA  
**Presentation Date:** December 9, 2026  
**Status:** ✅ All Modules Ready for Presentation
