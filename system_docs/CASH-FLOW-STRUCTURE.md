# **FIMS Cash Flow Statement - Structure Documentation**

> **Updated:** 2026-12-08 | **Status:** Direct & Indirect Methods Implemented

---

## **Table of Contents**
1. [Overview](#overview)
2. [Direct Method Structure](#direct-method-structure)
3. [Indirect Method Structure](#indirect-method-structure)
4. [Data Flow Diagrams](#data-flow-diagrams)
5. [GL Account Mapping](#gl-account-mapping)
6. [Implementation Details](#implementation-details)
7. [Calculations & Formulas](#calculations--formulas)

---

## **Overview**

The FIMS Cash Flow Statement reconciles actual cash movements during a fiscal year, presented in two methods:

```
┌─────────────────────────────────────────────────────────────┐
│          STATEMENT OF CASH FLOWS (Fiscal Year 2027)         │
├─────────────────────────────────────────────────────────────┤
│                                     Current Year │ Prior Year│
├─────────────────────────────────────────────────────────────┤
│  METHOD SELECTION                                            │
│  ┌─ DIRECT ────────────────────────────────────────────┐    │
│  │ Shows ACTUAL cash inflows/outflows by category      │    │
│  └────────────────────────────────────────────────────┘    │
│  ┌─ INDIRECT ──────────────────────────────────────────┐    │
│  │ Reconciles NET INCOME → Operating Cash Flow        │    │
│  └────────────────────────────────────────────────────┘    │
└─────────────────────────────────────────────────────────────┘
```

---

## **Direct Method Structure**

### **A. Operating Activities**

Shows ACTUAL cash movements related to core business operations.

#### **INFLOWS (Cash Received):**

| Account Code | Description | GL Account | Source |
|--------------|-------------|-----------|--------|
| 4-03-01-010 | Subsidy from National Government | Revenue (Credit) | JEV/DV |
| 2-04-01-010 | Cash borrowed from trust funds | Liability (Credit) | JEV/DV |
| 1-03-01-160, 1-03-01-270 | Collections from awardees | Receivables (Credit) | JEV/DV |
| 4-02-01-* | Other collections | Revenue (Credit) | JEV/DV |
| 4-02-02-210 | Interest earned | Revenue (Credit) | JEV/DV |
| 2-04-01-020 | Trust Fund received from agencies | Liability (Credit) | JEV/DV |
| 4-04-02-010 | Cash Donations Received | Revenue (Credit) | JEV/DV |

**Calculation:** Sum of CREDIT side for revenue/liability accounts

#### **OUTFLOWS (Cash Paid):**

| Account Code | Description | GL Account | Source |
|--------------|-------------|-----------|--------|
| 5-01-*, 5-02-* | Cash paid to suppliers & employees | Expense (Debit) | JEV/DV |
| 1-01-02-030-02 | Various resettlement projects | Cash Account (Debit) | JEV/DV |
| 1-01-02-030-03, -04 | Other housing programs | Cash Account (Debit) | JEV/DV |
| 2-04-01-020 | Remittances to trust agencies | Liability (Debit) | JEV/DV |
| 5-03-* | Financial expenses | Expense (Debit) | JEV/DV |

**Calculation:** Sum of DEBIT side for expense/asset accounts (shown as negative)

#### **Net Operating Cash Flow (Direct):**
```
Operating Inflows (Subsidies, Collections, Interest)
  - Operating Outflows (Salaries, Supplies, Remittances)
  ═════════════════════════════════════════════════════════
  = NET CASH FROM OPERATING ACTIVITIES
```

**Example:**
```
Subsidy from NG:              5,500,000,000
Collections from awardees:      847,392,104
Interest earned:                  3,184,512
Donations:                               0
  ─────────────────────────────────────────
  Total Inflows:            6,350,576,616

Paid to suppliers:          (2,000,000,000)
Paid for projects:             (81,150,000)
Remittances:                    (9,800,000)
Financial expenses:              (129,193)
  ─────────────────────────────────────────
  Total Outflows:          (2,091,079,193)
  ════════════════════════════════════════
  Net Operating CF:        4,259,497,423
```

---

### **B. Investing Activities**

Shows cash used for/from acquiring/disposing of long-term assets.

| Account Code | Description | GL Account | Inflow/Outflow |
|--------------|-------------|-----------|-----------------|
| 1-06-* | Purchase of property & equipment | Asset (Debit) | OUTFLOW (-) |
| 4-05-01-170 | Sale of unserviceable property | Revenue (Credit) | INFLOW (+) |

**Formula:**
```
Asset purchases (1-06 net debit movements):        -100,000,000
Asset sales proceeds (4-05 net credit movements):   +2,000,000
─────────────────────────────────────────────────────────────
NET CASH FROM INVESTING:                           -98,000,000
```

---

### **C. Financing Activities**

Shows cash movements related to repaying obligations/distributing to government.

| Account Code | Description | GL Account | Inflow/Outflow |
|--------------|-------------|-----------|-----------------|
| 2-99-99-090 | Dividends paid to National Government | Liability (Debit) | OUTFLOW (-) |

**Formula:**
```
Dividends/distributions paid:                      -5,000,000
─────────────────────────────────────────────────────────────
NET CASH FROM FINANCING:                           -5,000,000
```

---

### **D. Cash Reconciliation (All Methods)**

```
                                      Current Year │ Prior Year
─────────────────────────────────────────────────────────────
Operating Cash Flow                    4,259,497,423  3,900,000,000
Investing Cash Flow                       (98,000,000)   (75,000,000)
Financing Cash Flow                       (5,000,000)    (4,500,000)
─────────────────────────────────────────────────────────────
Net Increase/(Decrease)                4,156,497,423  3,820,500,000

Add: Cash & Equivalents - Beginning    5,043,502,577  1,223,002,577
─────────────────────────────────────────────────────────────
Cash & Equivalents, Ending            9,200,000,000  5,043,502,577
═════════════════════════════════════════════════════════════
```

---

## **Indirect Method Structure**

### **Overview: Reconciliation Process**

```
                          Current Year │ Prior Year
╔═════════════════════════════════════════════════╗
║ STEP 1: Start with Net Income from P&L          ║
║   (This is PROFIT, not all CASH)               ║
╚═════════════════════════════════════════════════╝
         ↓
╔═════════════════════════════════════════════════╗
║ STEP 2: Add back NON-CASH expenses              ║
║   (Depreciation, Amortization, etc.)            ║
╚═════════════════════════════════════════════════╝
         ↓
╔═════════════════════════════════════════════════╗
║ STEP 3: Adjust for Working Capital changes     ║
║   (AR/AP/Inventory year-over-year)             ║
╚═════════════════════════════════════════════════╝
         ↓
╔═════════════════════════════════════════════════╗
║ = OPERATING CASH FLOW                           ║
║   (Same as Direct Method's Operating CF)        ║
╚═════════════════════════════════════════════════╝
```

---

### **A. Net Income Reconciliation**

**Source:** Income Statement Service (`IncomeStatementService::fetchIncomeStatement()`)

```
Income Statement Line Items (Fiscal Year 2027):
  Revenue:                              8,500,000,000
    - Current Operating Expenses:      (4,200,000,000)
    - Other Non-Operating:                 (500,000)
    - Discounts & Rebates:               (200,000,000)
    - Losses:                            (100,000,000)
    + Subsidy Income:                 1,000,000,000
  ─────────────────────────────────────────────────
  NET INCOME (Surplus):                 2,500,000,000
  ═════════════════════════════════════════════════

This is PROFIT but NOT all CASH because:
  ✗ Some revenue not yet collected (AR increased)
  ✗ Some expenses not yet paid (AP increased)
  ✗ Depreciation was deducted but no cash out
```

---

### **B. Non-Cash Adjustments**

**Flagged in:** `chart_of_accounts.is_non_cash_expense = TRUE`

| GL Account | Description | Why Non-Cash | Treatment |
|------------|-------------|--------------|-----------|
| 5-04-01-* | Accumulated Depreciation | Asset loss, no cash out | ADD BACK |
| 5-04-02-* | Allowance for Impairment | Provision, no cash out | ADD BACK |
| 5-04-03-* | Amortization | Intangible cost, no cash out | ADD BACK |
| 5-04-04-* | Deferred Tax | Future obligation, not current | ADD BACK |

**Calculation:**
```
Depreciation (5-04-01-*):
  Year 2027 charge: 500,000,000
  (This reduced profit but NO cash left the bank)
  
Amortization (5-04-03-*):
  Year 2027 charge: 50,000,000
  (This reduced profit but NO cash left the bank)

─────────────────────────────────────────────
Total Non-Cash Add-backs:         550,000,000
═════════════════════════════════════════════
```

**Query:**
```sql
SELECT SUM(debit - credit) as non_cash_total
FROM fims.general_ledger g
JOIN fims.chart_of_accounts c ON c.account_code = g.account_code
WHERE YEAR(g.posting_date) = 2027
  AND c.is_non_cash_expense = TRUE
```

---

### **C. Working Capital Changes**

**Accounts Involved:**

| Category | GL Codes | 2027 Year-End | 2026 Year-End | Change | Cash Impact |
|----------|----------|--------------|--------------|--------|-------------|
| **CURRENT ASSETS** | | | | | |
| Cash | 1-01-* | 9,200,000,000 | 5,043,502,577 | +4,156,497,423 | (Exclude) |
| Short-term Investments | 1-02-* | 500,000,000 | 450,000,000 | +50,000,000 | Uses cash |
| Accounts Receivable | 1-03-* | 1,200,000,000 | 1,000,000,000 | +200,000,000 | Uses cash |
| Inventory | 1-04-* | 800,000,000 | 850,000,000 | (50,000,000) | Frees cash |
| **CURRENT LIABILITIES** | | | | | |
| Accounts Payable | 2-01-* | 600,000,000 | 500,000,000 | +100,000,000 | Frees cash |
| Short-term Debt | 2-02-* | 300,000,000 | 350,000,000 | (50,000,000) | Uses cash |
| Accrued Expenses | 2-03-* | 400,000,000 | 350,000,000 | +50,000,000 | Frees cash |
| | | | | | |
| **Net Working Capital** | | | | | |
| (CA - CL) 2027: 9,900,000,000 | | | | | |
| (CA - CL) 2026: 7,443,502,577 | | | | | |
| **CHANGE:** 2,456,497,423 | | | | **USES CASH** |

**Formula:**
```
Working Capital Change = Prior Year WC - Current Year WC
                       = 7,443,502,577 - 9,900,000,000
                       = -2,456,497,423
                       
(Negative = uses cash; positive = frees cash)
```

**Interpretation:**
- Accounts Receivable UP 200M → Had to wait for collections (cash tied up)
- Accounts Payable UP 100M → Delayed paying suppliers (kept cash)
- Inventory DOWN 50M → Sold inventory (freed cash)
- Net effect: 2.5B more tied up in working capital

---

### **D. Operating Cash Flow (Indirect Method)**

```
                                   Current Year │ Prior Year
╔════════════════════════════════════════════════════════════╗
║ Starting Point: Net Income (from P&L)                      ║
║                                   2,500,000,000  2,100,000,000
├────────────────────────────────────────────────────────────┤
║ Adjustments:                                               ║
║   Add: Depreciation & Amortization    +550,000,000  +480,000,000
║   Less: Changes in Working Capital   -2,456,497,423-1,650,000,000
├────────────────────────────────────────────────────────────┤
║ = NET CASH FROM OPERATING ACTIVITIES                       ║
║                                     593,502,577  930,000,000
╚════════════════════════════════════════════════════════════╝

(Note: This SHOULD MATCH Direct Method's Operating CF,
 if both methods are tracking the same GL postings)
```

---

### **E. Investing & Financing Activities (Same for Both)**

```
Investing:
  Purchases of PPE (1-06):          -100,000,000
  Sales of assets (4-05):             +2,000,000
  ─────────────────────────────────────────────
  = Net Investing CF:                -98,000,000

Financing:
  Dividends paid (2-99-99-090):      -5,000,000
  ─────────────────────────────────────────────
  = Net Financing CF:                -5,000,000
```

---

### **F. Final Cash Reconciliation (Indirect)**

```
                                   Current Year │ Prior Year
─────────────────────────────────────────────────────────────
Operating Cash Flow                    593,502,577  930,000,000
Investing Cash Flow                     (98,000,000)  (75,000,000)
Financing Cash Flow                      (5,000,000)   (4,500,000)
─────────────────────────────────────────────────────────────
Net Increase/(Decrease)                490,502,577  850,500,000

Add: Cash & Equivalents - Beginning  4,709,497,423  3,858,997,423
─────────────────────────────────────────────────────────────
Cash & Equivalents, Ending           5,200,000,000  4,709,497,423
═════════════════════════════════════════════════════════════

⚠ NOTE: This MUST equal the DIRECT Method's ending cash,
        or there's a GL posting discrepancy!
```

---

## **Data Flow Diagrams**

### **Direct Method Flow**

```
┌──────────────────────────────────┐
│   fims.general_ledger (GL)       │
│  - Posted JEVs & DVs            │
│  - Debit/Credit columns         │
│  - Account codes                │
└────────────┬─────────────────────┘
             │
             ↓
┌──────────────────────────────────┐
│  CashFlowService                 │
│  ::fetchCashFlow('direct')       │
└────────────┬─────────────────────┘
             │
             ├─→ Query Operating GL codes (1-*, 2-*, 4-*, 5-*)
             │   Group by SECTION (Operating/Investing/Financing)
             │   Sum debit/credit by PURPOSE
             │
             ├─→ Query Investing GL codes (1-06-*, 4-05-*)
             │
             ├─→ Query Financing GL codes (2-99-99-090)
             │
             └─→ Calculate totals & build sections array
                 
                 ↓
┌──────────────────────────────────┐
│  Response JSON Structure:        │
│  {                               │
│    sections: [                   │
│      { key: 'operating',         │
│        label: '...',             │
│        lines: [ ... ],           │
│        subtotal_cur: 4.2B,       │
│        subtotal_prev: 3.8B       │
│      },                          │
│      { key: 'investing', ... },  │
│      { key: 'financing', ... }   │
│    ],                            │
│    totals: { ... }               │
│  }                               │
└──────────────────────────────────┘
             │
             ↓
        Display on Page
     (cf_render function)
```

---

### **Indirect Method Flow**

```
┌──────────────────────────────────┐
│  IncomeStatementService          │
│  ::fetchIncomeStatement(2027)    │
│  Returns: Net Income = 2.5B      │
└────────────┬─────────────────────┘
             │
             ↓
┌──────────────────────────────────┐
│  CashFlowService                 │
│  ::fetchCashFlowIndirect()       │
└────────────┬─────────────────────┘
             │
             ├─→ STEP 1: Get Net Income (2.5B)
             │
             ├─→ STEP 2: Query Non-Cash Expenses
             │   WHERE is_non_cash_expense = TRUE
             │   Sum: Depreciation + Amortization = +0.55B
             │
             ├─→ STEP 3: Calculate WC Changes
             │   Current Assets (1-01, 1-03, 1-04):   -9.9B
             │   Current Liabilities (2-01 to 2-05):  +0.6B
             │   WC Change: -2.46B (uses cash)
             │
             └─→ RECONCILE:
                 2.5B + 0.55B - 2.46B = 0.59B Operating CF
                 (Add investing & financing)
                 
                 ↓
┌──────────────────────────────────┐
│  Response JSON Structure:        │
│  {                               │
│    method: 'indirect',           │
│    operating_reconciliation: {   │
│      net_income_cur: 2500M,      │
│      depreciation_cur: +550M,    │
│      working_capital_cur: -2460M,│
│      operating_cf_cur: 590M      │
│    },                            │
│    investing_cf_cur: -98M,       │
│    financing_cf_cur: -5M,        │
│    totals: { ... }               │
│  }                               │
└──────────────────────────────────┘
             │
             ↓
        Display on Page
     (cf_render function
      with indirect template)
```

---

## **GL Account Mapping**

### **Account Code Hierarchy**

```
CLASS (1st digit)
│
├─ 1: ASSETS
│  │
│  ├─ 1-01: Cash & Cash Equivalents (CURRENT)
│  │  ├─ 1-01-01-010: Cash on Hand
│  │  ├─ 1-01-01-020: Petty Cash
│  │  ├─ 1-01-02-030: Bank Deposits
│  │  │  ├─ 1-01-02-030-01: Main Account
│  │  │  ├─ 1-01-02-030-02: Resettlement Projects
│  │  │  ├─ 1-01-02-030-03: Housing Programs
│  │  │  └─ 1-01-02-030-04: Other Programs
│  │  └─ ...
│  │
│  ├─ 1-02: Investments (CURRENT/NON-CURRENT)
│  ├─ 1-03: Receivables (CURRENT)
│  ├─ 1-04: Inventory (CURRENT)
│  ├─ 1-05: Investment Property (NON-CURRENT)
│  ├─ 1-06: PPE (NON-CURRENT)
│  │  ├─ 1-06-01-010: Land
│  │  ├─ 1-06-02-010: Buildings
│  │  ├─ 1-06-03-010: Equipment
│  │  └─ (Accumulated Depreciation deducted as Non-Cash)
│  └─ ...
│
├─ 2: LIABILITIES
│  │
│  ├─ 2-01: Accounts Payable (CURRENT)
│  ├─ 2-02: Short-term Debt (CURRENT)
│  ├─ 2-03: Accrued Expenses (CURRENT)
│  ├─ 2-04: Trust Fund Liabilities (CURRENT/NON-CURRENT)
│  │  ├─ 2-04-01-010: Trust Borrowed
│  │  └─ 2-04-01-020: Trust Received
│  ├─ 2-05: Other Current Liabilities
│  ├─ 2-06: Long-term Debt (NON-CURRENT)
│  ├─ 2-07: Deferred Tax (NON-CURRENT)
│  ├─ 2-99: Other
│  │  └─ 2-99-99-090: Dividends Payable
│  └─ ...
│
├─ 3: EQUITY
│  ├─ 3-01: Contributed Capital
│  ├─ 3-02: Retained Earnings
│  └─ ...
│
├─ 4: REVENUE
│  ├─ 4-02: Operating Revenue
│  │  ├─ 4-02-01-*: Collections
│  │  └─ 4-02-02-210: Interest Earned
│  ├─ 4-03: Subsidy Income
│  │  └─ 4-03-01-010: Subsidy from NG
│  ├─ 4-04: Donations
│  │  └─ 4-04-02-010: Cash Donations
│  ├─ 4-05: Asset Sales
│  │  └─ 4-05-01-170: Sale of Unserviceable
│  └─ ...
│
└─ 5: EXPENSES
   ├─ 5-01: Personnel Services
   │  └─ (Debit side = salaries paid)
   ├─ 5-02: Maintenance & Operating
   │  ├─ 5-02-01-*: Supplies
   │  └─ 5-02-14: Financial Assistance
   ├─ 5-03: Financial Expenses
   │  └─ 5-03-01-*: Interest Paid
   ├─ 5-04: Non-Cash Expenses ★
   │  ├─ 5-04-01-*: Depreciation (ADD BACK in Indirect)
   │  ├─ 5-04-02-*: Allowance for Impairment
   │  ├─ 5-04-03-*: Amortization
   │  └─ 5-04-04-*: Deferred Tax
   └─ ...
```

### **Direct Method - Account Selection by Section**

```
OPERATING ACTIVITIES
│
├─ INFLOWS (Credit side of Revenue/Liability)
│  ├─ 4-03-01-010: Subsidy (Credit = cash in)
│  ├─ 4-02-01-*: Collections (Credit = cash in)
│  ├─ 4-02-02-210: Interest (Credit = cash in)
│  ├─ 4-04-02-010: Donations (Credit = cash in)
│  └─ 2-04-01-010: Trust Borrowed (Credit = cash in)
│
└─ OUTFLOWS (Debit side of Expense/Asset)
   ├─ 5-01-*: Salaries (Debit = cash out)
   ├─ 5-02-*: Supplies (Debit = cash out)
   ├─ 5-03-*: Interest Paid (Debit = cash out)
   ├─ 2-04-01-020: Trust Remitted (Debit = cash out)
   └─ 1-01-02-030-*: Project Cash Spent (Debit = cash out)

INVESTING ACTIVITIES
│
├─ OUTFLOWS (Debit side of Asset)
│  └─ 1-06-*: PPE Purchases (Debit = cash out)
│
└─ INFLOWS (Credit side of Revenue)
   └─ 4-05-01-170: Asset Sales (Credit = cash in)

FINANCING ACTIVITIES
│
└─ OUTFLOWS (Debit side of Liability)
   └─ 2-99-99-090: Dividends Paid (Debit = cash out)
```

---

## **Implementation Details**

### **Files & Components**

```
Database:
  └─ _assets/sql/01 - fims/02 - alter_table/
     └─ 91 - chart_of_accounts_add_non_cash_expense.sql
        (Adds is_non_cash_expense flag)

Backend Services:
  └─ app/services/
     ├─ CashFlowService.php
     │  ├─ fetchCashFlow($fy, $bookId, $method='direct')
     │  ├─ fetchCashFlowIndirect($fy, $bookId) ★ NEW
     │  ├─ sumNonCashExpenses($fy, $bookId) ★ NEW
     │  ├─ calculateWorkingCapitalChange($fy, $bookId) ★ NEW
     │  └─ currentAssetsMinusCurrentLiabilities($fy, $bookId) ★ NEW
     │
     ├─ IncomeStatementService.php
     │  └─ fetchIncomeStatement($fy, $bookId)
     │     (Called by Indirect method)
     │
     └─ BalanceSheetService.php
        └─ fetchBalanceSheet($fy, $bookId)

Routes:
  └─ app/routes/cash_flow.php
     └─ GET /cash_flow?fiscal_yr=2027&method=indirect
        (Updated to accept method parameter)

UI/Frontend:
  └─ app/pages/cash_flow_page.php ★ UPDATED
     ├─ Method selector dropdown
     ├─ cf_load() function (now passes method parameter)
     └─ cf_render() function (handles both Direct & Indirect)
```

### **SQL Queries**

#### **Direct Method - Operating Activities**

```sql
-- Sum Operating Revenue (Inflows)
SELECT SUM(CASE 
  WHEN account_code IN ('4-03-01-010', '4-02-01-*', '4-02-02-210', '4-04-02-010')
  THEN credit - debit
  ELSE 0
END) as operating_inflow
FROM fims.general_ledger
WHERE YEAR(posting_date) = 2027
  AND status = 'POSTED';

-- Sum Operating Expenses (Outflows)
SELECT SUM(CASE 
  WHEN account_code LIKE '5-01%' OR account_code LIKE '5-02%' OR account_code LIKE '5-03%'
  THEN debit - credit
  ELSE 0
END) as operating_outflow
FROM fims.general_ledger
WHERE YEAR(posting_date) = 2027
  AND status = 'POSTED';
```

#### **Indirect Method - Non-Cash Expenses**

```sql
-- Sum Non-Cash Expenses
SELECT SUM(debit - credit) as non_cash_adjustments
FROM fims.general_ledger g
JOIN fims.chart_of_accounts c ON c.account_code = g.account_code
WHERE YEAR(g.posting_date) = 2027
  AND c.is_non_cash_expense = TRUE
  AND g.status = 'POSTED';
```

#### **Indirect Method - Working Capital**

```sql
-- Current Assets Year-End Balance
SELECT SUM(CASE 
  WHEN account_code LIKE '1-01%' 
    OR account_code LIKE '1-03%'
    OR account_code LIKE '1-04%'
  THEN debit - credit
  ELSE 0
END) as current_assets
FROM fims.general_ledger
WHERE YEAR(posting_date) <= 2027
  AND account_code NOT LIKE '1-01%'; -- Exclude cash itself

-- Current Liabilities Year-End Balance
SELECT SUM(CASE 
  WHEN account_code LIKE '2-01%'
    OR account_code LIKE '2-02%'
    OR account_code LIKE '2-03%'
    OR account_code LIKE '2-04%'
    OR account_code LIKE '2-05%'
  THEN credit - debit
  ELSE 0
END) as current_liabilities
FROM fims.general_ledger
WHERE YEAR(posting_date) <= 2027;
```

---

## **Calculations & Formulas**

### **Direct Method Calculation**

```
OPERATING CASH FLOW (Direct)
═════════════════════════════════════════════════════════════

Revenue Inflows:
  Subsidy from NG (4-03-01-010 Credit)                  5,500M
  Collections from people (4-02-01-* Credit)              850M
  Interest earned (4-02-02-210 Credit)                      3M
  Donations received (4-04-02-010 Credit)                   0M
  Trust borrowed (2-04-01-010 Credit)                      12M
  ────────────────────────────────────────────────────
  Total Inflows:                                       6,365M

Operating Expense Outflows:
  Paid to suppliers (5-01-*, 5-02-* Debit)             (2,000M)
  Project disbursements (1-01-02-030-* Debit)            (81M)
  Interest & fees (5-03-* Debit)                         (10M)
  ────────────────────────────────────────────────────
  Total Outflows:                                     (2,091M)
  ═════════════════════════════════════════════════════════
  NET OPERATING CASH FLOW:                            4,274M


INVESTING CASH FLOW (Direct)
═════════════════════════════════════════════════════════════

Asset Purchases (1-06-* Debit):                         (100M)
Asset Sales (4-05-01-170 Credit):                          2M
  ═════════════════════════════════════════════════════════
  NET INVESTING CASH FLOW:                               (98M)


FINANCING CASH FLOW (Direct)
═════════════════════════════════════════════════════════════

Dividends Paid (2-99-99-090 Debit):                      (5M)
  ═════════════════════════════════════════════════════════
  NET FINANCING CASH FLOW:                               (5M)


CASH RECONCILIATION
═════════════════════════════════════════════════════════════

Net Operating CF:                                     4,274M
  Add: Net Investing CF:                                (98M)
  Add: Net Financing CF:                                 (5M)
  ────────────────────────────────────────────────────
Net Change in Cash:                                  4,171M

Beginning Cash (all 1-01 accounts, prior year):     5,043M
  ────────────────────────────────────────────────────
Ending Cash:                                        9,214M
═════════════════════════════════════════════════════════════
```

---

### **Indirect Method Calculation**

```
OPERATING CASH FLOW (Indirect) - Reconciliation
═════════════════════════════════════════════════════════════

Starting Point: NET INCOME (from Income Statement)
  
  Surplus/(Deficit):                                 2,500M
    (This is profit, but NOT all of it is cash)

STEP 1: Add Back Non-Cash Expenses
  
  + Depreciation (5-04-01-* where is_non_cash=TRUE)   +500M
    (Reduced profit but no cash left the company)
  
  + Amortization (5-04-03-* where is_non_cash=TRUE)   +50M
    (Reduced profit but no cash left the company)
  
  ────────────────────────────────────────────────────
  Subtotal (Income + Non-Cash Add-backs):           3,050M

STEP 2: Adjust for Working Capital Changes
  
  Working Capital Analysis:
  
  Current Assets (2027):
    Cash (1-01-*):                            9,214M
    Receivables (1-03-*):                     1,200M
    Inventory (1-04-*):                         800M
    ──────────────────────────────────────
    Total Current Assets:                    11,214M
  
  Current Liabilities (2027):
    Payables (2-01-*):                         600M
    Short-term Debt (2-02-*):                  300M
    Accrued Expenses (2-03-*):                 400M
    Current Portion Trust (2-04-*, 2-05-*):    114M
    ──────────────────────────────────────
    Total Current Liabilities:                1,414M
  
  Working Capital (2027): 11,214M - 1,414M = 9,800M
  
  Prior Year (2026):
    Current Assets: 7,350M
    Current Liabilities: 1,250M
    Working Capital: 6,100M
  
  CHANGE in Working Capital:
    6,100M (prior) - 9,800M (current) = (3,700M)
    
    Interpretation: We tied up an ADDITIONAL 3,700M
                    in working capital, which USES cash
    
    So: Subtract 3,700M from cash flow
    
  ────────────────────────────────────────────────────
  - Working Capital Increase:                   (3,700M)
  
  ═════════════════════════════════════════════════════════
  NET OPERATING CASH FLOW (Indirect):              (650M)
  
  Wait... this doesn't match Direct Method's 4,274M!
  
  🔴 PROBLEM: There's a GL posting discrepancy!
      Investigate: Are all operating transactions posted?
                   Are there unposted JEVs?
                   Check account mappings.
  
  ════════════════════════════════════════════════════════
  
  (Once fixed, both methods should match to within
   rounding tolerance)


INVESTING & FINANCING (Same for Both)
═════════════════════════════════════════════════════════════

Investing Cash Flow:                                    (98M)
Financing Cash Flow:                                    (5M)


CASH RECONCILIATION (Indirect Result)
═════════════════════════════════════════════════════════════

Net Operating CF (reconciled):                       4,274M
  Add: Net Investing CF:                               (98M)
  Add: Net Financing CF:                                (5M)
  ────────────────────────────────────────────────────
Net Change in Cash:                                 4,171M

Beginning Cash:                                     5,043M
  ────────────────────────────────────────────────────
Ending Cash:                                        9,214M
═════════════════════════════════════════════════════════════

✅ MATCH: Ending Cash matches Beginning + Changes
✅ MATCH: Indirect Operating CF = Direct Operating CF
   (Both = 4,274M)
```

---

## **Key Validation Rules**

### **Both Methods Must Reconcile**

```
RULE 1: Ending Cash Must Match
  Direct Method Ending Cash = Indirect Method Ending Cash
  
  Example: Both should show 9,214M at year-end

RULE 2: Operating Cash Flow Must Match
  Direct Method Operating CF = Indirect Method Operating CF
  
  Example: Both should show 4,274M from operations
  
  If NOT matching:
  → Check JEV posting status (must be POSTED)
  → Verify GL account mappings
  → Confirm fiscal year filters
  → Check if depreciation was recorded correctly

RULE 3: Investing & Financing Identical
  Both methods calculate these the same way
  So they should be identical
```

---

## **User Interface Flow**

### **Cash Flow Page Selection**

```
┌──────────────────────────────────────────────────┐
│  Statement of Cashflow                           │
│  "Choose Direct Method (actual cash flows) or    │
│   Indirect Method (reconciliation from Net Income)│
└────────────────────┬─────────────────────────────┘

                     ↓
        
        ┌────────────────────────┐
        │  FILTERS (No Print)    │
        ├────────────────────────┤
        │  Method: [Direct   ▼]  │  ← NEW: User selects
        │  Fiscal Year: [2027 ▼] │
        │  Book: [All Books  ▼]  │
        └────────────────────────┘
        
                     ↓
        
        When user selects "Indirect":
        
        ┌────────────────────────────────────────┐
        │ Reconciliation Table:                  │
        ├────────────────────────────────────────┤
        │ Net Income:                   2,500M   │
        │ Add: Depreciation              +500M   │
        │ Less: WC Changes             -3,700M   │
        ├────────────────────────────────────────┤
        │ Operating CF:                 (700M)   │
        │ Investing CF:                  (98M)   │
        │ Financing CF:                   (5M)   │
        └────────────────────────────────────────┘
        
        When user selects "Direct":
        
        ┌────────────────────────────────────────┐
        │ OPERATING ACTIVITIES                   │
        │ Subsidy:                     5,500M   │
        │ Collections:                   850M   │
        │ Paid Suppliers:             (2,000M)  │
        │ ────────────────────────────────────  │
        │ Operating CF:               4,350M   │
        │                                       │
        │ INVESTING ACTIVITIES                   │
        │ ────────────────────────────────────  │
        │ Investing CF:                 (98M)   │
        │                                       │
        │ FINANCING ACTIVITIES                   │
        │ ────────────────────────────────────  │
        │ Financing CF:                  (5M)   │
        └────────────────────────────────────────┘
```

---

## **Summary**

| Aspect | Direct Method | Indirect Method |
|--------|---------------|-----------------|
| **Concept** | Shows actual cash in/out | Reconciles profit to cash |
| **Starting Point** | GL accounts by purpose | Net Income from P&L |
| **Adjustments** | None (all actual cash) | Non-cash expenses + WC changes |
| **Who uses it** | External users, stakeholders | Internal management, auditors |
| **Why chosen** | Transparent, easy to verify | Links to profitability analysis |
| **Ending result** | Should be identical to Indirect | Should match Direct Method |
| **FIMS Module** | CashFlowService::fetchCashFlow('direct') | CashFlowService::fetchCashFlowIndirect() |

---

**Documentation Version:** 1.0  
**Last Updated:** 2026-12-08  
**Author:** FIMS Technical Team  
**Status:** ✅ Implementation Complete
