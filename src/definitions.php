<?php

namespace PHPMaker2024\FIMS;

use Slim\Views\PhpRenderer;
use Slim\Csrf\Guard;
use Slim\HttpCache\CacheProvider;
use Slim\Flash\Messages;
use Psr\Container\ContainerInterface;
use Monolog\Logger;
use Monolog\Handler\RotatingFileHandler;
use Doctrine\DBAL\Logging\LoggerChain;
use Doctrine\DBAL\Logging\DebugStack;
use Doctrine\DBAL\Platforms;
use Doctrine\Common\Cache\Psr6\DoctrineProvider;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Tools\Setup;
use Doctrine\ORM\Events;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Mime\MimeTypes;
use FastRoute\RouteParser\Std;
use Illuminate\Encryption\Encrypter;
use HTMLPurifier_Config;
use HTMLPurifier;

// Connections and entity managers
$definitions = [];
$dbids = array_keys(Config("Databases"));
foreach ($dbids as $dbid) {
    $definitions["connection." . $dbid] = \DI\factory(function (string $dbid) {
        return ConnectDb(Db($dbid));
    })->parameter("dbid", $dbid);
    $definitions["entitymanager." . $dbid] = \DI\factory(function (ContainerInterface $c, string $dbid) {
        $cache = IsDevelopment()
            ? DoctrineProvider::wrap(new ArrayAdapter())
            : DoctrineProvider::wrap(new FilesystemAdapter(directory: Config("DOCTRINE.CACHE_DIR")));
        $config = Setup::createAttributeMetadataConfiguration(
            Config("DOCTRINE.METADATA_DIRS"),
            IsDevelopment(),
            null,
            $cache
        );
        $conn = $c->get("connection." . $dbid);
        return new EntityManager($conn, $config);
    })->parameter("dbid", $dbid);
}

return [
    "app.cache" => \DI\create(CacheProvider::class),
    "app.flash" => fn(ContainerInterface $c) => new Messages(),
    "app.view" => fn(ContainerInterface $c) => new PhpRenderer($GLOBALS["RELATIVE_PATH"] . "views/"),
    "email.view" => fn(ContainerInterface $c) => new PhpRenderer($GLOBALS["RELATIVE_PATH"] . "lang/"),
    "sms.view" => fn(ContainerInterface $c) => new PhpRenderer($GLOBALS["RELATIVE_PATH"] . "lang/"),
    "app.audit" => fn(ContainerInterface $c) => (new Logger("audit"))->pushHandler(new AuditTrailHandler($GLOBALS["RELATIVE_PATH"] . "log/audit.log")), // For audit trail
    "app.logger" => fn(ContainerInterface $c) => (new Logger("log"))->pushHandler(new RotatingFileHandler($GLOBALS["RELATIVE_PATH"] . "log/log.log")),
    "sql.logger" => function (ContainerInterface $c) {
        $loggers = [];
        if (Config("DEBUG")) {
            $loggers[] = $c->get("debug.stack");
        }
        return (count($loggers) > 0) ? new LoggerChain($loggers) : null;
    },
    "app.csrf" => fn(ContainerInterface $c) => new Guard($GLOBALS["ResponseFactory"], Config("CSRF_PREFIX")),
    "html.purifier.config" => fn(ContainerInterface $c) => HTMLPurifier_Config::createDefault(),
    "html.purifier" => fn(ContainerInterface $c) => new HTMLPurifier($c->get("html.purifier.config")),
    "debug.stack" => \DI\create(DebugStack::class),
    "debug.sql.logger" => \DI\create(DebugSqlLogger::class),
    "debug.timer" => \DI\create(Timer::class),
    "app.security" => \DI\create(AdvancedSecurity::class),
    "user.profile" => \DI\create(UserProfile::class),
    "app.session" => \DI\create(HttpSession::class),
    "mime.types" => \DI\create(MimeTypes::class),
    "app.language" => \DI\create(Language::class),
    PermissionMiddleware::class => \DI\create(PermissionMiddleware::class),
    ApiPermissionMiddleware::class => \DI\create(ApiPermissionMiddleware::class),
    JwtMiddleware::class => \DI\create(JwtMiddleware::class),
    Std::class => \DI\create(Std::class),
    Encrypter::class => fn(ContainerInterface $c) => new Encrypter(AesEncryptionKey(base64_decode(Config("AES_ENCRYPTION_KEY"))), Config("AES_ENCRYPTION_CIPHER")),

    // Tables
    "systems" => \DI\create(Systems::class),
    "user_level_assignments" => \DI\create(UserLevelAssignments::class),
    "user_level_permissions" => \DI\create(UserLevelPermissions::class),
    "_user_levels" => \DI\create(UserLevels::class),
    "users" => \DI\create(Users::class),
    "MainDashboard" => \DI\create(MainDashboard::class),
    "departments" => \DI\create(Departments::class),
    "notifications" => \DI\create(Notifications::class),
    "UserManagement" => \DI\create(UserManagement::class),
    "UserAccess" => \DI\create(UserAccess::class),
    "psgc" => \DI\create(Psgc::class),
    "PSGCMap" => \DI\create(PsgcMap::class),
    "FileManager" => \DI\create(FileManager::class),
    "PageEditor" => \DI\create(PageEditor::class),
    "AiAssistant" => \DI\create(AiAssistant::class),
    "position_categories" => \DI\create(PositionCategories::class),
    "positions" => \DI\create(Positions::class),
    "plantilla_items" => \DI\create(PlantillaItems::class),
    "WorkflowManager" => \DI\create(WorkflowManager::class),
    "DocumentTypeEditor" => \DI\create(DocumentTypeEditor::class),
    "DocumentTypeManager" => \DI\create(DocumentTypeManager::class),
    "IDGenerator" => \DI\create(IdGenerator::class),
    "DepartmentManagement" => \DI\create(DepartmentManagement::class),
    "EventPlayground" => \DI\create(EventPlayground::class),
    "department_systems" => \DI\create(DepartmentSystems::class),
    "offices" => \DI\create(Offices::class),
    "user_offices" => \DI\create(UserOffices::class),
    "PositionManagement" => \DI\create(PositionManagement::class),
    "SignatoryManagement" => \DI\create(SignatoryManagement::class),
    "document_asset_types" => \DI\create(DocumentAssetTypes::class),
    "document_header_assets" => \DI\create(DocumentHeaderAssets::class),
    "document_header_slots" => \DI\create(DocumentHeaderSlots::class),
    "jwt_sessions" => \DI\create(JwtSessions::class),
    "project_page" => \DI\create(ProjectPage::class),
    "program_page" => \DI\create(ProgramPage::class),
    "budget_req_page" => \DI\create(BudgetReqPage::class),
    "sub_program_page" => \DI\create(SubProgramPage::class),
    "chart_of_accounts_page" => \DI\create(ChartOfAccountsPage::class),
    "responsibility_center_page" => \DI\create(ResponsibilityCenterPage::class),
    "permission_module_captions" => \DI\create(PermissionModuleCaptions::class),
    "budget_revision_page" => \DI\create(BudgetRevisionPage::class),
    "budget_rev_form" => \DI\create(BudgetRevForm::class),
    "budget_rev_review" => \DI\create(BudgetRevReview::class),
    "memo_req_page" => \DI\create(MemoReqPage::class),
    "IARModule" => \DI\create(IarModule::class),
    "Voucher" => \DI\create(Voucher::class),
    "JournalEntryVoucher" => \DI\create(JournalEntryVoucher::class),
    "ChangePass" => \DI\create(ChangePass::class),
    "general_ledger_page" => \DI\create(GeneralLedgerPage::class),
    "subsidiary_ledger_page" => \DI\create(SubsidiaryLedgerPage::class),
    "journals_page" => \DI\create(JournalsPage::class),
    "trial_balance_page" => \DI\create(TrialBalancePage::class),
    "notification_reads" => \DI\create(NotificationReads::class),
    "saro_registry_page" => \DI\create(SaroRegistryPage::class),
    "supplemental_funds_page" => \DI\create(SupplementalFundsPage::class),
    "trust_funds_page" => \DI\create(TrustFundsPage::class),
    "pricing_page" => \DI\create(PricingPage::class),
    "cash_position_page" => \DI\create(CashPositionPage::class),
    "bank_management_page" => \DI\create(BankManagementPage::class),
    "property_record_page" => \DI\create(PropertyRecordPage::class),
    "vendors_page" => \DI\create(VendorsPage::class),
    "fund_sourcing_dashboard_page" => \DI\create(FundSourcingDashboardPage::class),
    "ftla_page" => \DI\create(FtlaPage::class),
    "ledger_budget_allocation" => \DI\create(LedgerBudgetAllocation::class),
    "cob_page" => \DI\create(CobPage::class),
    "cba_memo_request_page" => \DI\create(CbaMemoRequestPage::class),
    "rfa_laa_memo_request_page" => \DI\create(RfaLaaMemoRequestPage::class),
    "liquidation_voucher_page" => \DI\create(LiquidationVoucherPage::class),
    "check_registry_page" => \DI\create(CheckRegistryPage::class),
    "accountable_forms_registry_page" => \DI\create(AccountableFormsRegistryPage::class),
    "fmr_page" => \DI\create(FmrPage::class),
    "remittance_list_page" => \DI\create(RemittanceListPage::class),
    "fund_source_page" => \DI\create(FundSourcePage::class),
    "program_sources_page" => \DI\create(ProgramSourcesPage::class),
    "ledger_page" => \DI\create(LedgerPage::class),
    "accountable_officer_page" => \DI\create(AccountableOfficerPage::class),
    "rfa_laa_monitoring_page" => \DI\create(RfaLaaMonitoringPage::class),
    "collections_page" => \DI\create(CollectionsPage::class),
    "check_disbursement_voucher_page" => \DI\create(CheckDisbursementVoucherPage::class),
    "payroll_setup_page" => \DI\create(PayrollSetupPage::class),
    "fidelity_bond_page" => \DI\create(FidelityBondPage::class),
    "payroll_page" => \DI\create(PayrollPage::class),
    "remittance_page" => \DI\create(RemittancePage::class),
    "balance_sheet_page" => \DI\create(BalanceSheetPage::class),
    "income_statement_page" => \DI\create(IncomeStatementPage::class),
    "opening_balance_page" => \DI\create(OpeningBalancePage::class),
    "work_in_process_page" => \DI\create(WorkInProcessPage::class),
    "statement_of_changes_page" => \DI\create(StatementOfChangesPage::class),
    "cash_flow_page" => \DI\create(CashFlowPage::class),
    "closing_balance_page" => \DI\create(ClosingBalancePage::class),
    "bank_reconciliation_page" => \DI\create(BankReconciliationPage::class),
    "fund_sweeping_page" => \DI\create(FundSweepingPage::class),
    "construction_in_progress_page" => \DI\create(ConstructionInProgressPage::class),
    "property_and_equipment_for_distribution_page" => \DI\create(PropertyAndEquipmentForDistributionPage::class),
    "fixed_assets_page" => \DI\create(FixedAssetsPage::class),
    "merchandise_inventory_page" => \DI\create(MerchandiseInventoryPage::class),
    "bur_page" => \DI\create(BurPage::class),
    "status_of_fund_page" => \DI\create(StatusOfFundPage::class),
    "soa_generator_page" => \DI\create(SoaGeneratorPage::class),
    "admin_fee_page" => \DI\create(AdminFeePage::class),
    "admin_fee_rates_page" => \DI\create(AdminFeeRatesPage::class),
    "investment_property_page" => \DI\create(InvestmentPropertyPage::class),
    "financial_schedules_page" => \DI\create(FinancialSchedulesPage::class),
    "project_costing_page" => \DI\create(ProjectCostingPage::class),
    "cibr_page" => \DI\create(CibrPage::class),
    "treasury_reports_page" => \DI\create(TreasuryReportsPage::class),
    "cross_access_and_reversion_page" => \DI\create(CrossAccessAndReversionPage::class),
    "coe_budget_allocation_dashboard_page" => \DI\create(CoeBudgetAllocationDashboardPage::class),
    "project_ledger_page" => \DI\create(ProjectLedgerPage::class),
    "asset_disposal_page" => \DI\create(AssetDisposalPage::class),
    "far_reports_page" => \DI\create(FarReportsPage::class),
    "ndrrmc_registry_page" => \DI\create(NdrrmcRegistryPage::class),
    "far1_reports_page" => \DI\create(Far1ReportsPage::class),
    "far1a_reports_page" => \DI\create(Far1aReportsPage::class),
    "far3_reports_page" => \DI\create(Far3ReportsPage::class),
    "far4_reportspage" => \DI\create(Far4Reportspage::class),
    "far5_reportspage" => \DI\create(Far5Reportspage::class),
    "funding_registry_page" => \DI\create(FundingRegistryPage::class),
    "fund_utilization_monitoring_page" => \DI\create(FundUtilizationMonitoringPage::class),
    "cob_report" => \DI\create(CobReport::class),
    "pcf_page" => \DI\create(PcfPage::class),
    "expense_processing_page" => \DI\create(ExpenseProcessingPage::class),
    "special_program_fund_ledger_page" => \DI\create(SpecialProgramFundLedgerPage::class),
    "fund_adjustment_and_realignment_page" => \DI\create(FundAdjustmentAndRealignmentPage::class),
    "funding_agency_page" => \DI\create(FundingAgencyPage::class),
    "or_si_registry_page" => \DI\create(OrSiRegistryPage::class),
    "certificate_of_accomplishment_page" => \DI\create(CertificateOfAccomplishmentPage::class),
    "supplies_and_materials_page" => \DI\create(SuppliesAndMaterialsPage::class),
    "scbaa_page" => \DI\create(ScbaaPage::class),
    "dof_cash_flow_page" => \DI\create(DofCashFlowPage::class),
    "dof_financing_page" => \DI\create(DofFinancingPage::class),
    "dof_operations_page" => \DI\create(DofOperationsPage::class),
    "income_expense_monitoring" => \DI\create(IncomeExpenseMonitoring::class),
    "actual_fund_receipt_page" => \DI\create(ActualFundReceiptPage::class),
    "trial_balance_print_history_page" => \DI\create(TrialBalancePrintHistoryPage::class),
    "balance_sheet_print_history_page" => \DI\create(BalanceSheetPrintHistoryPage::class),
    "income_statement_print_history_page" => \DI\create(IncomeStatementPrintHistoryPage::class),
    "statement_of_changes_print_history_page" => \DI\create(StatementOfChangesPrintHistoryPage::class),
    "cash_flow_print_history_page" => \DI\create(CashFlowPrintHistoryPage::class),
    "ca_page" => \DI\create(CaPage::class),
    "investmentmgmt_page" => \DI\create(InvestmentmgmtPage::class),
    "index_of_payment_page" => \DI\create(IndexOfPaymentPage::class),
    "status_of_payment_page" => \DI\create(StatusOfPaymentPage::class),
    "far1_print_history_page" => \DI\create(Far1PrintHistoryPage::class),
    "far2_print_history_page" => \DI\create(Far2PrintHistoryPage::class),
    "far3_print_history_page" => \DI\create(Far3PrintHistoryPage::class),
    "far4_print_history_page" => \DI\create(Far4PrintHistoryPage::class),
    "far5_print_history_page" => \DI\create(Far5PrintHistoryPage::class),

    // User table
    "usertable" => \DI\get("users"),
] + $definitions;
