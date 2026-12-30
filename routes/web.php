<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\PerformanceEvidenceController;
use App\Http\Controllers\TicketAttachmentController;
use App\Livewire\Acc\Payroll\Allowancepayment;
use App\Livewire\Acc\Payroll\Paymentreports;
use App\Livewire\Acc\Payroll\Payrollgeneration;
use App\Livewire\Audit\Auditlog;
use App\Livewire\Chat\ChatAnalytics;
use App\Livewire\Chat\Workspace;
use App\Livewire\Chop\ActivitiesManagement;
use App\Livewire\Chop\ActivityReporting;
use App\Livewire\Chop\BudgetRequestItems;
use App\Livewire\Chop\Chopsetting;
use App\Livewire\Chop\CostAnalysis;
use App\Livewire\Chop\DepartmentBudgetRequest;
use App\Livewire\Chop\DirectorReviewDashboard;
use App\Livewire\Chop\MonitoringEvaluation;
use App\Livewire\Contracts\ContractDetails;
use App\Livewire\Contracts\ContractForm;
use App\Livewire\Contracts\ManageContracts;
use App\Livewire\Engineering;
use App\Livewire\Hr\Attendance\Attendancereport;
use App\Livewire\Hr\Attendance\Checkindata;
use App\Livewire\Hr\Attendance\Fpdevices;
use App\Livewire\Hr\Attendance\Managefpattendance;
use App\Livewire\Hr\Attendance\Managefpusers;
use App\Livewire\Hr\Leave\ActingAssignmentManagement;
use App\Livewire\Hr\Leave\ActingAssignmentSettings;
use App\Livewire\Hr\Leave\Leaveapproval;
use App\Livewire\Hr\Leave\Leavebalance;
use App\Livewire\Hr\Leave\Leavemanagement;
use App\Livewire\Hr\Leave\Requestleave;
use App\Livewire\Hr\Loan\Loanapproval;
use App\Livewire\Hr\Loan\Loanbalance;
use App\Livewire\Hr\Loan\Loanitems;
use App\Livewire\Hr\Loan\Loanpayments;
use App\Livewire\Hr\Loan\Requestloan;
use App\Livewire\Hr\Roster\Editroster;
use App\Livewire\Hr\Roster\Generateroster;
use App\Livewire\Hr\Roster\Viewroster;
use App\Livewire\Hr\Staffs\Attendance;
use App\Livewire\Hr\Staffs\Contracts;
use App\Livewire\Hr\Staffs\Dependants;
use App\Livewire\Hr\Staffs\Digitalsignature;
use App\Livewire\Hr\Staffs\Disciplinary;
use App\Livewire\Hr\Staffs\Importstaffs;
use App\Livewire\Hr\Staffs\Leave;
use App\Livewire\Hr\Staffs\Otherdocuments;
use App\Livewire\Hr\Staffs\Promotions;
use App\Livewire\Hr\Staffs\Qualifications;
use App\Livewire\Hr\Staffs\Salary;
use App\Livewire\Performance\AssignedDuties\ManageAssignedDuties;
use App\Livewire\Performance\Dashboard\PerformanceDashboard;
use App\Livewire\Performance\DepartmentPlans\ManageDepartmentPlans;
use App\Livewire\Performance\DepartmentPlans\ManagePlanItems as ManageDepartmentPlanItems;
use App\Livewire\Performance\EmployeePlans\ManageEmployeePlans;
use App\Livewire\Performance\EmployeePlans\ManagePlanItems as ManageEmployeePlanItems;
use App\Livewire\Performance\OrganizationalPlans\ManagePlanItems;
use App\Livewire\Performance\OrganizationalPlans\ManagePlans;
use App\Livewire\Performance\Staffs\Myduties;
use App\Livewire\Performance\Staffs\Myevaluations;
use App\Livewire\Performance\Staffs\Myimplimentations;
use App\Livewire\Performance\Staffs\Myperformanceview;
use App\Livewire\Performance\Staffs\Myplanning;
use App\Livewire\Performance\Supervisor\ApproveEvaluations;
use App\Livewire\Performance\Supervisor\VerifyImplementations;
use App\Livewire\Performance\TitleKpis\ManageTitleKpis;
use App\Livewire\Procurement\ApproveOrders;
use App\Livewire\Procurement\Orders;
use App\Livewire\Procurement\PurchaseRequisitions;
use App\Livewire\Setup\Approvalconfigurations;
use App\Livewire\Setup\Location\Index;
use App\Livewire\Setup\TicketCategories;
use App\Livewire\StaffAward\ManageCampaigns as StaffAwardCampaigns;
use App\Livewire\StaffAward\Results as StaffAwardResults;
use App\Livewire\StaffAward\Vote as StaffAwardVote;
use App\Livewire\StorageAndSupply\IssueProducts;
use App\Livewire\StorageAndSupply\PhysicalCount;
use App\Livewire\StorageAndSupply\StockLedger;
use App\Livewire\Tickets\CreateTicket;
use App\Livewire\Tickets\TicketDashboard;
use App\Livewire\Tickets\TicketList;
use App\Livewire\Tickets\TicketView;
use Illuminate\Support\Facades\Route;

Route::get('/', App\Livewire\LandingPage::class)->name('dashboard')->middleware('auth');

Route::group(['prefix' => 'auth'], function () {
    Route::get('login', \App\Livewire\Auth\Login::class)->name('login')->middleware('guest');
    Route::get('forgot-password', \App\Livewire\Auth\ForgotPassword::class)->name('forgot-password')->middleware('guest');
    Route::get('reset-password', \App\Livewire\Auth\ResetPassword::class)->name('reset-password')->middleware('guest');
    Route::get('2fa', \App\Livewire\Auth\TwoFactorsAuthentication::class)->name('2fa')->middleware('guest');
    Route::get('logout', \App\Livewire\Auth\Logout::class)->name('logout')->middleware('auth');
});

// Content-Security-Policy violation reports (logged; see SecurityHeaders middleware)
Route::post('csp-report', \App\Http\Controllers\CspReportController::class)
    ->name('csp.report')->middleware('throttle:30,1');

// One-time new-account setup links (sent by SMS/e-mail instead of passwords)
Route::get('account/setup/{token}', \App\Http\Controllers\AccountSetupLinkController::class)
    ->name('account.setup.link')->middleware(['guest', 'throttle:20,1']);
Route::get('account/setup', \App\Livewire\Auth\SetupAccount::class)
    ->name('account.setup')->middleware('guest');

Route::group(['prefix' => 'users', 'middleware' => 'auth'], function () {
    Route::get('profile', App\Livewire\Users\Profile\ProfileIndex::class)->name('user.profile');
    Route::get('change-password', App\Livewire\Users\ChangePassword::class)->name('user.change-password');
    Route::get('management', App\Livewire\Users\UserManagement::class)->middleware('can:manage-users')->name('user.management');
});

Route::group([
    'prefix' => 'acl',
    'middleware' => ['auth'],
], function () {
    // Components re-check these on every request (boot()); the route gate is the first layer
    Route::get('/', \App\Livewire\Acl\RoleIndex::class)->middleware('can:manage-roles')->name('acl.index');
    Route::get('/create', \App\Livewire\Acl\RoleCreate::class)->middleware('can:manage-roles')->name('acl.create');
    Route::get('/show/{role}', \App\Livewire\Acl\RoleShow::class)->middleware('can:manage-roles')->name('acl.show');
    Route::get('/permissions', \App\Livewire\Acl\PermissionIndex::class)->middleware('can:manage-permissions')->name('acl.permissions');
});

Route::prefix('assets')->middleware('auth')->group(function () {
    Route::get('/assets.index', App\Livewire\Assets\DepartmentAssets::class)->name('assets.index');
    Route::get('/reports', App\Livewire\Assets\Assetreports::class)->name('assets.reports');
    Route::get('/transfers', App\Livewire\Assets\AssetTransfers::class)->name('assets.transfers');
});

Route::prefix('setup')->middleware('auth')->group(function () {
    Route::get('/settings', App\Livewire\Setup\Settings::class)->name('setup.index');
    Route::get('/setup/finance', App\Livewire\Setup\Finances::class)->name('setup.finances');
    Route::get('/', Index::class)->name('setup.location');
    Route::get('/setup/approvalconfigurations', Approvalconfigurations::class)->name('setup.approvalconfig');
    Route::get('/vendors', App\Livewire\Setup\VendorManagement::class)->name('setup.vendors');
    Route::get('/asset-configuration', App\Livewire\Setup\Asset\Assetconf::class)->name('setup.assetconfig');
    Route::get('/termination-reasons', App\Livewire\Setup\TerminationReasons::class)->name('setup.termination-reasons');
    Route::get('/backuprecovery', App\Livewire\Setup\Backuprecovery::class)
        ->middleware('can:'.App\Livewire\Setup\Backuprecovery::PERMISSION)
        ->name('setup.backuprecovery');
    Route::get('/backups/download/{filename}', App\Http\Controllers\BackupDownloadController::class)
        ->middleware(['signed', 'can:'.App\Livewire\Setup\Backuprecovery::PERMISSION])
        ->where('filename', 'backup_[0-9_]+(?:_[a-f0-9]{8})?\.zip')
        ->name('setup.backups.download');
    Route::get('/products/categories', App\Livewire\Setup\Products\Productcategory::class)->name('setup.product-categories');
    Route::get('/setup/smsapis', App\Livewire\Setup\Smsapis::class)->name('setup.smsapis');
    Route::get('/setup/smslogs', App\Livewire\Setup\Smslogs::class)->name('setup.smslogs');
});

Route::prefix('hr')->middleware('auth')->group(function () {
    Route::get('/overview', App\Livewire\Hr\Overview::class)->name('hr.index');
    Route::get('/staffs/stafflist', App\Livewire\Hr\Staffs\Stafflist::class)->name('hr.stafflist');
    Route::get('/staffs/addstaff', App\Livewire\Hr\Staffs\Addstaff::class)->name('hr.addstaff');
    Route::get('/staffs/addstaff/edit/{id}', App\Livewire\Hr\Staffs\Addstaff::class)->name('hr.editstaff');
    Route::get('/staffs/staffdetails/{id}', App\Livewire\Hr\Staffs\Staffdetails::class)->name('hr.staffdetails');
    Route::get('/staffs/contracts/{id}', Contracts::class)->name('hr.contracts');

    // Contract Requests
    Route::get('/my-contract-request', App\Livewire\Hr\Contract\MyContractRequest::class)->name('hr.my-contract-request');
    Route::get('/contract-requests', App\Livewire\Hr\Contract\ContractRequestManagement::class)->name('hr.contract-requests');
    Route::get('/certificates-of-service', App\Livewire\Hr\Contract\CertificateOfServiceManagement::class)->name('hr.certificates-of-service');
    Route::get('/staffs/salary/{id}', Salary::class)->name('hr.salary');
    Route::get('staffs/qualifications/{id}', Qualifications::class)->name('hr.qualifications');
    Route::get('/staffs/import', Importstaffs::class)->name('hr.importstaffs');

    // promotions
    Route::get('/staffs/promotions/{id}', Promotions::class)->name('hr.promotions');
    Route::get('/staffs/disciplinary/{id}', Disciplinary::class)->name('hr.disciplinary');
    Route::get('/staffs/attendance/{id}', Attendance::class)->name('hr.attendance');
    Route::get('/staffs/leave/{id}', Leave::class)->name('hr.leave');
    Route::get('/staffs/dependants/{id}', Dependants::class)->name('hr.dependants');
    Route::get('/staffs/otherdocuments/{id}', Otherdocuments::class)->name('hr.otherdocuments');
    Route::get('/staffs/digitalsignature/{id}', Digitalsignature::class)->name('hr.digitalsignature');

    // Sensitive HR files: authorized, decrypted streaming (see HrDocumentAccess)
    Route::get('/documents/{type}/{id}', App\Http\Controllers\HrDocumentController::class)
        ->whereIn('type', array_column(App\Services\HrDocuments\HrDocumentType::cases(), 'value'))
        ->name('hr.documents.show');

    // attendance routes
    Route::get('/attendance/managefpattendance', Managefpattendance::class)->name('fp.attendance');
    Route::get('/attendance/managefpusers', Managefpusers::class)->name('managefpusers');
    Route::get('/attendance/fpdevices', Fpdevices::class)->name('fp.devices');
    Route::get('/attendance/report', Attendancereport::class)->name('hr.attendance.report');
    // upload checkin excel
    Route::get('/attendance/uploadcheckin', Checkindata::class)->name('attendance.uploadcheckin');

    // leave routes
    Route::get('leave/leaverequest', Requestleave::class)->name('leave.requestleave');
    Route::get('leave/leavebalance', Leavebalance::class)->name('leave.leavebalance');
    Route::get('leave/leaveapproval', Leaveapproval::class)->name('leave.leaveapproval');
    Route::get('/leave/leavemanagement', Leavemanagement::class)->name('leave.leavemanagement');
    Route::get('/leave/acting-assignments', ActingAssignmentManagement::class)->name('leave.acting-assignments');
    Route::get('/leave/acting-settings', ActingAssignmentSettings::class)->name('leave.acting-settings');

    // payroll routes
    Route::get('/payroll/payrollgeneration', Payrollgeneration::class)->name('payrollgeneration');
    Route::get('/payroll/allowancepayment', Allowancepayment::class)->name('allowancepayment');
    Route::get('/payroll/paymentreports', Paymentreports::class)->name('paymentreports');

    // employee roster routes
    Route::get('/roster/viewroster', Viewroster::class)->name('viewroster.index');
    Route::get('/roster/generateroster', Generateroster::class)->name('roster.create');
    Route::get('/roster/editroster', Editroster::class)->name('roster.edit');

    // employee loan requests
    Route::get('/loan/requestloan', Requestloan::class)->name('loan.requestloan');
    Route::get('/loan/items', Loanitems::class)->name('loan.items');
    Route::get('/loan/loanbalance', Loanbalance::class)->name('loan.loanbalance');
    Route::get('/loan/loanapproval', Loanapproval::class)->name('loan.loanapproval');
    Route::get('/loan/loanpayments', Loanpayments::class)->name('loan.loanpayments');

    // employee performance
    Route::get('/performance/overview', Myperformanceview::class)->name('performance.overview');
    // myplanning
    Route::get('/performance/myplanning', Myplanning::class)->name('performance.myplanning');
    // my implementation
    Route::get('/performance/myimplementation', Myimplimentations::class)->name('performance.myimplementation');
    // my evaluation
    Route::get('/performance/myevaluation', Myevaluations::class)->name('performance.myevaluation');
    // verify recorded work, and its evidence files
    Route::get('/performance/verify-implementations', VerifyImplementations::class)->name('performance.verify.implementations');
    Route::get('/performance/evidence/{implementation}', PerformanceEvidenceController::class)->name('performance.evidence');
    // supervisor evaluation approval
    Route::get('/performance/approve-evaluations', ApproveEvaluations::class)->name('performance.approve.evaluations');
    // my duties
    Route::get('/performance/myduties', Myduties::class)->name('performance.myduties');
});

Route::prefix('contracts')->middleware('auth')->group(function () {
    // Institutional Contract Management
    Route::get('/', ManageContracts::class)->name('contracts.list');
    Route::get('/view/{contractId}', ContractDetails::class)->name('contracts.view');
    Route::get('/create', ContractForm::class)->name('contracts.create');
    Route::get('/edit/{contractId}', ContractForm::class)->name('contracts.edit');
});

Route::prefix('chop')->middleware('auth')->group(function () {
    // Chop Management
    Route::get('chopsettings', Chopsetting::class)->name('chop.settings');
    Route::get('fund-sources/pdf', \App\Http\Controllers\Chop\FundSourcesPdfController::class)->name('chop.fund-sources.pdf');
    Route::get('reports/{report}/pdf', \App\Http\Controllers\Chop\ChopReportPdfController::class)
        ->whereIn('report', ['cost-analysis', 'monitoring'])->name('chop.reports.pdf');
    Route::get('activitiesmanagement', ActivitiesManagement::class)->name('chop.activities');

    // Budget Requests
    Route::get('budget-requests', DepartmentBudgetRequest::class)->name('chop.budget.requests');
    Route::get('director-review', DirectorReviewDashboard::class)->name('chop.director.review');
    Route::get('budget-request-items', BudgetRequestItems::class)->name('chop.budget.items');

    // Cost Analysis
    Route::get('cost-analysis', CostAnalysis::class)->name('chop.cost.analysis');

    // Monitoring & Evaluation
    Route::get('monitoring-evaluation', MonitoringEvaluation::class)->name('chop.monitoring');

    // Activity Reporting
    Route::get('activity-reporting', ActivityReporting::class)->name('chop.reporting');
});

Route::prefix('procurement')->middleware('auth')->group(function () {
    // Store Orders
    Route::get('orders', Orders::class)->name('procurement.orders');
    Route::get('orders/approve', ApproveOrders::class)->name('procurement.orders.approve');
    Route::get('requisitions', PurchaseRequisitions::class)->name('procurement.requisitions');
});

Route::prefix('chat')->middleware('auth')->group(function () {
    // Workspace chat
    Route::get('/analytics', ChatAnalytics::class)->name('chat.analytics');
    Route::get('/attachments/{attachment}', [ChatController::class, 'attachment'])->name('chat.attachment');
    Route::get('/ticket-card/{number}', [ChatController::class, 'ticketCard'])->where('number', 'HRP-\d{4}-\d{5}')->name('chat.ticket.card');
    Route::get('/ticket/{number}', [ChatController::class, 'openTicket'])->where('number', 'HRP-\d{4}-\d{5}')->name('chat.ticket.open');
    Route::get('/{conversation?}', Workspace::class)->whereUuid('conversation')->name('chat.index');
});

Route::prefix('tickets')->middleware('auth')->group(function () {
    // Ticket & task management
    Route::get('/', TicketList::class)->defaults('scope', 'mine')->name('tickets.mine');
    Route::get('/assigned', TicketList::class)->defaults('scope', 'assigned')->name('tickets.assigned');
    Route::get('/department', TicketList::class)->defaults('scope', 'department')->name('tickets.department');
    Route::get('/all', TicketList::class)->defaults('scope', 'all')->name('tickets.all');
    Route::get('/create', CreateTicket::class)->name('tickets.create');
    Route::get('/analytics', TicketDashboard::class)->name('tickets.analytics');
    Route::get('/categories', TicketCategories::class)->name('tickets.categories');
    Route::get('/attachments/{attachment}', TicketAttachmentController::class)->name('tickets.attachment');
    Route::get('/{ticket}', TicketView::class)->name('tickets.view');
});

Route::prefix('engineering')->middleware('auth')->name('engineering.')->group(function () {
    // Requesting users
    Route::get('/request', Engineering\RequestService::class)->name('request');
    Route::get('/requisitions', Engineering\MyRequisitions::class)->name('requisitions');
    Route::get('/processed', Engineering\ProcessedRequisitions::class)->name('processed');
    Route::get('/oxygen', Engineering\OxygenOrders::class)->name('oxygen');

    // Helpdesk
    Route::get('/helpdesk/queue', Engineering\Helpdesk\JobQueue::class)->name('helpdesk.queue');
    Route::get('/helpdesk/workload', Engineering\Helpdesk\SectionWorkload::class)->name('helpdesk.workload');
    Route::get('/helpdesk/reassignment', Engineering\Helpdesk\Reassignment::class)->name('helpdesk.reassignment');

    // Engineers
    Route::get('/jobs', Engineering\Jobs\MyJobs::class)->name('jobs.mine');
    Route::get('/jobs/{job}', Engineering\Jobs\Workspace::class)->whereUuid('job')->name('jobs.show');
    Route::get('/jobs/{job}/job-card', Engineering\Jobs\JobCardForm::class)->whereUuid('job')->name('jobs.card');
    Route::get('/jobs/{job}/root-cause', Engineering\Jobs\RootCause::class)->whereUuid('job')->name('jobs.rca');
    Route::get('/jobs/{job}/summary', Engineering\Jobs\Summary::class)->whereUuid('job')->name('jobs.summary');

    // Inventory, PPM and store
    Route::get('/inventory', Engineering\Inventory::class)->name('inventory');
    Route::get('/inventory/rooms', Engineering\InventoryRooms::class)->name('inventory.rooms');
    Route::get('/ppm', Engineering\Ppm::class)->name('ppm');
    Route::get('/store', Engineering\Store::class)->name('store');

    // Reports
    Route::get('/reports/mrv-dashboard', Engineering\Reports\MrvDashboard::class)->name('reports.dashboard');
    Route::get('/reports/procurement-tracker', Engineering\Reports\ProcurementTracker::class)->name('reports.procurement');
    Route::get('/reports/technical', Engineering\Reports\TechnicalReports::class)->name('reports.technical');
    Route::get('/reports/executive-summary', Engineering\Reports\ExecutiveSummary::class)->name('reports.executive');
    Route::get('/reports/weekly-summary', Engineering\Reports\WeeklySummary::class)->name('reports.weekly');
    Route::get('/reports/individual-kpi', Engineering\Reports\IndividualKpi::class)->name('reports.kpi');

    Route::get('/setup', Engineering\Setup::class)->name('setup');
});

// Employee of the Year (Mtumishi Bora wa Mwaka); each component checks its own permission
Route::prefix('staff-award')->middleware('auth')->name('staff-award.')->group(function () {
    Route::get('/', StaffAwardVote::class)->name('vote');
    Route::get('campaigns', StaffAwardCampaigns::class)->name('campaigns');
    Route::get('results', StaffAwardResults::class)->name('results');
});

Route::prefix('performance')->middleware('auth')->group(function () {
    // Organisation -> department -> employee progress for HR and management
    Route::get('dashboard', PerformanceDashboard::class)->name('performance.dashboard');

    // Organizational Plans
    Route::get('organizational-plans', ManagePlans::class)->name('performance.org.plans');
    Route::get('organizational-plans/{planId}/items', ManagePlanItems::class)->name('performance.org.plans.items');

    // Department Plans
    Route::get('department-plans', ManageDepartmentPlans::class)->name('performance.dept.plans');
    Route::get('department-plans/{planId}/items', ManageDepartmentPlanItems::class)->name('performance.dept.plans.items');

    // Employee Plans
    Route::get('employee-plans', ManageEmployeePlans::class)->name('performance.employee.plans');
    Route::get('employee-plans/{planId}/items', ManageEmployeePlanItems::class)->name('performance.employee.plans.items');

    // Assigned Duties (Direct KPI Assignment)
    Route::get('assigned-duties', ManageAssignedDuties::class)->name('performance.assigned.duties');

    // Job Title KPIs
    Route::get('title-kpis', ManageTitleKpis::class)->name('performance.title.kpis');

    // audit logs
    Route::get('audit-logs', Auditlog::class)->name('audit-logs');
});

// storage and supply and procurement routes
Route::prefix('supply')->middleware('auth')->group(function () {
    // Route::get('purchase-orders', App\Livewire\Supply\PurchaseOrders::class)->name('supply.purchase.orders');
    Route::get('physical-count', PhysicalCount::class)->name('supply.physical.count');
    Route::get('issue-products', IssueProducts::class)->middleware('can:view-procurement')->name('supply.issue.products');
    Route::get('stock-ledger', StockLedger::class)->middleware('can:view-procurement')->name('supply.stock.ledger');
    // Route::get('inventory-reports', App\Livewire\Supply\InventoryReports::class)->name('supply.inventory.reports');
});
