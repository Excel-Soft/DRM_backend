<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\SalesDashboardController;
use App\Http\Controllers\Api\FollowupController;
use App\Http\Controllers\Api\HodDashboardController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\PMSController;
use App\Http\Controllers\ZktAttendanceController;
use App\Http\Controllers\BvCheckSystemController;
use App\Http\Controllers\BvPendingReportController;
use App\Http\Controllers\SalaryCreateController;
use App\Http\Controllers\CreateAllSalaryController;
use App\Http\Controllers\SalaryReportController;

use App\Http\Controllers\Api\AttributeController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\DelayProjectController;
use App\Http\Controllers\Api\DrmPermissionController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\RelatedCustomerController;
use App\Http\Controllers\AttendanceReportController;
use App\Http\Controllers\VasReportController;

Route::post('/login', [AuthController::class, 'login']);


Route::get('/salaries/report/test', [App\Http\Controllers\SalaryReportController::class, 'getReport']);
Route::get('/salaries/print-slip', [App\Http\Controllers\SalaryReportController::class, 'printSlip']);

// Attendance Report routes
Route::get('/attendance-report/users', [App\Http\Controllers\AttendanceReportController::class, 'getUsers']);
Route::post('/attendance-report/salary-distribution', [App\Http\Controllers\AttendanceReportController::class, 'getSalaryDistribution']);
Route::post('/attendance-report/view', [App\Http\Controllers\AttendanceReportController::class, 'getReport']);
Route::put('/attendance-report/{id}', [App\Http\Controllers\AttendanceReportController::class, 'update']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-all', [AuthController::class, 'logoutAll']);

    Route::get('/user', [AuthController::class, 'user']);

    Route::get('/sales/executive', [SalesDashboardController::class, 'executive']);
    Route::get('/sales/manager', [SalesDashboardController::class, 'manager']);
    Route::get('/service/executive', [\App\Http\Controllers\Api\ServiceDashboardController::class, 'executive']);
    Route::get('/service/manager', [\App\Http\Controllers\Api\ServiceDashboardController::class, 'manager']);
    Route::post('/meetings/{id}/end', [SalesDashboardController::class, 'endMeeting']);
    Route::get('/sidebar-menus', [SalesDashboardController::class, 'sidebarMenus']);

    // HOD Dashboard Routes
    Route::prefix('hod/dashboard')->group(function () {
        Route::get('/stats', [HodDashboardController::class, 'stats']);
        Route::get('/pending-invoices', [HodDashboardController::class, 'pendingInvoices']);
        Route::get('/pending-leaves', [HodDashboardController::class, 'pendingLeaves']);
        Route::get('/gm-approvals', [HodDashboardController::class, 'gmApprovals']);
        Route::get('/update-requests', [HodDashboardController::class, 'updateRequests']);
        Route::post('/verify-invoice/{id}', [HodDashboardController::class, 'verifyInvoice']);
        Route::post('/approve-leave/{id}', [HodDashboardController::class, 'approveLeave']);
        Route::post('/approve-gm-approval/{id}', [HodDashboardController::class, 'approveGmApproval']);
        Route::post('/process-update-request/{id}', [HodDashboardController::class, 'processUpdateRequest']);
        Route::get('/activities', [HodDashboardController::class, 'activities']);
        Route::get('/meetings', [HodDashboardController::class, 'todayMeetings']);
        Route::post('/meetings', [HodDashboardController::class, 'storeMeeting']);
        Route::get('/users-for-meeting', [HodDashboardController::class, 'usersForMeeting']);
        Route::get('/daily-report', [HodDashboardController::class, 'dailyReport']);
        Route::get('/deadlines', [HodDashboardController::class, 'projectDeadlines']);
        Route::get('/invoice/{id}', [HodDashboardController::class, 'invoiceDetail']);
        Route::get('/invoice/{id}/pdf', [HodDashboardController::class, 'downloadInvoicePdf']);
    }); // Attributes and Categories Routes

    Route::get('/attributes/{refId}', [AttributeController::class, 'index']);
    Route::post('/attributes', [AttributeController::class, 'store']);
    Route::put('/attributes/{id}', [AttributeController::class, 'update']);
    Route::delete('/attributes/{id}', [AttributeController::class, 'destroy']);

    Route::get('/categories', [CategoryController::class, 'index']);
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::put('/categories/{id}', [CategoryController::class, 'update']);
    Route::delete('/categories/{id}', [CategoryController::class, 'destroy']);

    // AB Packages Routes (e.g. for Alibaba Packages)
    Route::get('/ab-packages', [\App\Http\Controllers\Api\AbPackageController::class, 'index']);
    Route::post('/ab-packages', [\App\Http\Controllers\Api\AbPackageController::class, 'store']);
    Route::put('/ab-packages/{id}', [\App\Http\Controllers\Api\AbPackageController::class, 'update']);
    Route::delete('/ab-packages/{id}', [\App\Http\Controllers\Api\AbPackageController::class, 'destroy']);

    // Attendance & Team routes
    Route::get('/attendance/report', [SalesDashboardController::class, 'attendanceReport']);
    Route::get('/team/members', [SalesDashboardController::class, 'teamMembers']);

    // Leaves routes
    Route::get('/leaves', [SalesDashboardController::class, 'getLeaves']);
    Route::post('/leaves', [SalesDashboardController::class, 'requestLeave']);
    Route::delete('/leaves/{id}', [SalesDashboardController::class, 'deleteLeave']);
    Route::post('/leaves/{id}/approve', [SalesDashboardController::class, 'approveLeave']);
    Route::get('/leaves/department-users', [SalesDashboardController::class, 'getDepartmentUsers']);

    // Overtime routes
    Route::get('/overtime', [SalesDashboardController::class, 'getOvertime']);
    Route::post('/overtime', [SalesDashboardController::class, 'requestOvertime']);
    Route::delete('/overtime/{id}', [SalesDashboardController::class, 'deleteOvertime']);
    Route::post('/overtime/{id}/approve', [SalesDashboardController::class, 'approveOvertime']);

    // To Do List routes
    Route::get('/todo', [SalesDashboardController::class, 'getTodo']);
    Route::post('/todo', [SalesDashboardController::class, 'createTodo']);
    Route::post('/todo/{id}/receive', [SalesDashboardController::class, 'receiveTodo']);
    Route::post('/todo/{id}/status', [SalesDashboardController::class, 'updateTodoStatus']);
    Route::post('/todo/{id}/toggle-complete', [SalesDashboardController::class, 'toggleTodoComplete']);

    // Loan / Advance Salary routes
    Route::get('/loans', [SalesDashboardController::class, 'getLoans']);
    Route::post('/loans', [SalesDashboardController::class, 'requestLoan']);
    Route::delete('/loans/{id}', [SalesDashboardController::class, 'deleteLoan']);

    // Customer routes
    Route::get('/customer/attributes', [SalesDashboardController::class, 'getCustomerAttributes']);
    Route::get('/customer/categories', [SalesDashboardController::class, 'getCustomerCategories']);
    Route::post('/customer/check-duplication', [SalesDashboardController::class, 'checkDuplication']);
    Route::post('/customer/distribute', [SalesDashboardController::class, 'distributeCompany']);
    Route::post('/customer/store', [SalesDashboardController::class, 'storeCustomer']);
    Route::post('/customer/store-temp', [SalesDashboardController::class, 'storeTempCustomer']);
    Route::get('/customer/private-pool', [SalesDashboardController::class, 'getPrivatePool']);
    Route::get('/customer/service-pool', [SalesDashboardController::class, 'getServicePool']);
    Route::get('/customer/gm-bv-pool', [SalesDashboardController::class, 'getGmBvPool']);
    Route::get('/customer/public-pool', [SalesDashboardController::class, 'getPublicPool']);
    Route::get('/customer/in-service-report', [SalesDashboardController::class, 'getInServiceReport']);
    Route::get('/customer/invoices', [SalesDashboardController::class, 'getInvoices']);
    Route::get('/customer/invoices/{id}', [SalesDashboardController::class, 'getInvoiceDetails']);
    Route::get('/customer/quotations/{id}', [SalesDashboardController::class, 'getQuotationDetails']);
    Route::delete('/customer/invoices/{id}', [SalesDashboardController::class, 'deleteInvoice']);
    Route::post('/customer/followup', [SalesDashboardController::class, 'saveFollowup']);
    Route::get('/customer/lookup-companies', [SalesDashboardController::class, 'lookupCompanies']);
    Route::get('/customer/packages', [SalesDashboardController::class, 'getPackages']);
    Route::get('/customer/fetch-existing-records', [SalesDashboardController::class, 'fetchExistingRecords']);
    Route::post('/customer/store-gm', [SalesDashboardController::class, 'storeGm']);
    Route::get('/customer/create-gm-pool', [SalesDashboardController::class, 'getCreateGmPool']);
    Route::post('/customer/update-verify-gm-status', [SalesDashboardController::class, 'updateVerifyGmStatus']);
    Route::post('/customer/update-gm', [SalesDashboardController::class, 'updateGm']);
    Route::post('/customer/request-gm-update', [SalesDashboardController::class, 'requestGmUpdate']);
    Route::post('/customer/delete-gm', [SalesDashboardController::class, 'deleteGm']);

    // Company Detail routes (using obfuscated/encrypted token)
    Route::get('/customer/company-detail/{token}', [SalesDashboardController::class, 'getCompanyDetail']);
    Route::get('/customer/company-detail/{token}/history/{tabType}', [SalesDashboardController::class, 'getCompanyHistoryTab']);
    Route::get('/customer/company-detail/{token}/duplicates', [SalesDashboardController::class, 'getCompanyDuplicates']);
    Route::post('/customer/company-followup', [SalesDashboardController::class, 'saveCompanyFollowup']);
    Route::post('/customer/company-detail/save-hod-bv', [SalesDashboardController::class, 'saveHodBv']);
    Route::post('/customer/company-detail/save-user-bv', [SalesDashboardController::class, 'saveUserBv']);
    Route::post('/customer/company-detail/save-gm-doc', [SalesDashboardController::class, 'saveGmDoc']);
    Route::post('/customer/company-detail/save-expiry', [SalesDashboardController::class, 'saveExpiry']);

    // Invoice & Quotation creation routes
    Route::get('/customer/quotation-services', [SalesDashboardController::class, 'getQuotationServices']);
    Route::post('/customer/store-invoice', [SalesDashboardController::class, 'storeInvoice']);
    Route::post('/customer/store-quotation', [SalesDashboardController::class, 'storeQuotation']);

    // Training Videos
    Route::get('/training-videos/categories', [\App\Http\Controllers\Api\TrainingVideoController::class, 'getCategories']);
    Route::get('/training-videos/sub-category/{id}/videos', [\App\Http\Controllers\Api\TrainingVideoController::class, 'getVideos']);

    // Reports
    Route::post('/attendance-report/view', [AttendanceReportController::class, 'getReport']);
    Route::put('/attendance-report/{id}', [AttendanceReportController::class, 'updateAttendance']);

    // VAS Report Routes
    Route::get('/vas-report/users', [VasReportController::class, 'getUsers']);
    Route::post('/vas-report/view', [VasReportController::class, 'getReport']);
    Route::post('/vas-report/verify', [VasReportController::class, 'verifyCommission']);

    Route::post('/reports/vas', [ReportController::class, 'getVasReport']);
    Route::post('/reports/gm', [ReportController::class, 'getGmReport']);
    Route::post('/reports/bv', [ReportController::class, 'getBvReport']);
    Route::post('/reports/bv/verify', [ReportController::class, 'verifyBvReport']);
    
    Route::get('/reports/bv-check-system', [BvCheckSystemController::class, 'getRecords']);
    
    Route::get('/reports/zk-att', [ZktAttendanceController::class, 'getIndex']);
    Route::post('/reports/zk-att/auto-setting', [ZktAttendanceController::class, 'toggleAutoSetting']);
    Route::post('/reports/zk-att/process', [ZktAttendanceController::class, 'processAttendance']);
    
    // BV Pending RC Only
    Route::get('/reports/bv-pending-rc', [BvPendingReportController::class, 'getRecords']);
    Route::get('/reports/bv-pending-rc/users', [BvPendingReportController::class, 'getUsers']);
    Route::put('/reports/bv-pending-rc/{com_id}', [BvPendingReportController::class, 'updateRecord']);

    Route::get('/salaries/create', [SalaryCreateController::class, 'getPendingSalaries']);

    Route::get('/salaries/create-all', [CreateAllSalaryController::class, 'getSalaries']);
    Route::post('/salaries/bulk-save', [CreateAllSalaryController::class, 'bulkSave']);

    Route::get('/salaries/salary-only', [CreateAllSalaryController::class, 'getSalaryOnly']);
    Route::post('/salaries/salary-only/bulk-save', [CreateAllSalaryController::class, 'bulkSaveSalaryOnly']);

    Route::get('/salaries/report', [SalaryReportController::class, 'getReport']);
Route::delete('/salaries/report/{id}', [SalaryReportController::class, 'deleteRecord']);

    // Followups
    Route::get('/followups/report', [FollowupController::class, 'getReport']);
    Route::post('/followups/{id}/comment', [FollowupController::class, 'addComment']);

    // Delay Project Routes
    Route::get('/delay-projects', [DelayProjectController::class, 'index']);
    Route::get('/delay-project-filters', [DelayProjectController::class, 'getFilters']);

    // Target System Routes
    Route::get('/targets', [\App\Http\Controllers\Api\TargetController::class, 'index']);
    Route::get('/targets/packages', [\App\Http\Controllers\Api\TargetController::class, 'getPackages']);
    Route::post('/targets', [\App\Http\Controllers\Api\TargetController::class, 'store']);

    // Target Set Routes
    Route::get('/target-sets/data', [\App\Http\Controllers\Api\TargetSetController::class, 'getFormData']);
    Route::get('/target-sets', [\App\Http\Controllers\Api\TargetSetController::class, 'index']);
    Route::post('/target-sets/user', [\App\Http\Controllers\Api\TargetSetController::class, 'assignUser']);
    Route::post('/target-sets/role', [\App\Http\Controllers\Api\TargetSetController::class, 'assignRole']);
    Route::post('/target-sets/same', [\App\Http\Controllers\Api\TargetSetController::class, 'assignSame']);
    Route::delete('/target-sets/{id}', [\App\Http\Controllers\Api\TargetSetController::class, 'destroy']);

    // Target View Routes
    Route::get('/target-view/data', [\App\Http\Controllers\Api\TargetViewController::class, 'getFormData']);
    Route::get('/target-view/{userId}', [\App\Http\Controllers\Api\TargetViewController::class, 'show']);

    // Day Target Routes
    Route::get('/day-targets/form-data', [\App\Http\Controllers\Api\DayTargetController::class, 'getFormData']);
    Route::get('/day-targets', [\App\Http\Controllers\Api\DayTargetController::class, 'index']);
    Route::post('/day-targets', [\App\Http\Controllers\Api\DayTargetController::class, 'store']);
    Route::delete('/day-targets/{id}', [\App\Http\Controllers\Api\DayTargetController::class, 'destroy']);

    // KWA Routes
    Route::get('/kwa/form-data', [\App\Http\Controllers\Api\KwaController::class, 'getFormData']);
    Route::get('/kwa/companies', [\App\Http\Controllers\Api\KwaController::class, 'searchCompanies']);
    Route::get('/kwa', [\App\Http\Controllers\Api\KwaController::class, 'index']);
    Route::post('/kwa', [\App\Http\Controllers\Api\KwaController::class, 'store']);
    Route::post('/kwa/pay', [\App\Http\Controllers\Api\KwaController::class, 'pay']);
    Route::get('/kwa-history', [\App\Http\Controllers\Api\KwaController::class, 'history']);

    // DRM Permission Routes
    Route::get('/drm-permission', [DrmPermissionController::class, 'index']);
    Route::post('/drm-permission/menu', [DrmPermissionController::class, 'storeMenu']);
    Route::post('/drm-permission/sub-url', [DrmPermissionController::class, 'storeSubUrl']);
    Route::post('/drm-permission/set-department', [DrmPermissionController::class, 'setPermission']);
    Route::put('/drm-permission/{id}/toggle-status', [DrmPermissionController::class, 'toggleStatus']);
    Route::put('/drm-permission/{id}', [DrmPermissionController::class, 'update']);
    Route::delete('/drm-permission/{id}', [DrmPermissionController::class, 'destroy']);

    // PMS Routes
    Route::get('/pms/projects', [PMSController::class, 'getProjectsList']);

    // Promotion Routes
    Route::get('/promotions', [PromotionController::class, 'index']);
    Route::get('/promotions/packages', [PromotionController::class, 'getPackages']);
    Route::post('/promotions/add', [PromotionController::class, 'store']);
    Route::post('/promotions/{id}', [PromotionController::class, 'update']);
    Route::delete('/promotions/{id}', [PromotionController::class, 'destroy']);
    Route::put('/promotions/{id}/toggle-status', [PromotionController::class, 'toggleStatus']);
    Route::put('/promotions/{id}/update-rank', [PromotionController::class, 'updateRank']);

    // Related Customer Routes
    Route::get('/related-customers', [RelatedCustomerController::class, 'index']);
    Route::get('/related-customers/search', [RelatedCustomerController::class, 'searchCompanyNames']);
    Route::post('/related-customers/add-gm', [RelatedCustomerController::class, 'addGm']);
    Route::post('/related-customers/{id}/disable', [RelatedCustomerController::class, 'disableCompany']);

    // PMS Project Assign Routes
    Route::get('/pms-project-assign', [\App\Http\Controllers\Api\PmsProjectAssignController::class, 'index']);
    Route::post('/pms-project-assign', [\App\Http\Controllers\Api\PmsProjectAssignController::class, 'assignProject']);

    // Bot Routes
    Route::post('/bot/legacy-message', [\App\Http\Controllers\Api\BotController::class, 'legacyMessage']);
    Route::post('/bot/ai-chat', [\App\Http\Controllers\Api\BotController::class, 'aiChat']);

    // Facebook Posts Route
    Route::get('/fb-posts', [\App\Http\Controllers\Api\FbPostController::class, 'index']);

    Route::get('/pms/running-projects', [PMSController::class, 'getRunningProjects']);
    Route::get('/pms/pending-projects', [PMSController::class, 'getPendingProjects']);
    Route::get('/pms/tasks/history', [PMSController::class, 'getProjectTasksHistory']);
    Route::get('/pms/workspaces', [PMSController::class, 'getWorkspaces']);
    Route::post('/pms/workspaces/create', [PMSController::class, 'createWorkspace']);
    Route::post('/pms/workspaces/channels/create', [PMSController::class, 'createChannel']);
    Route::post('/pms/project-data/{id}/upload', [PMSController::class, 'uploadProjectData']);

    // Today Posts Route
    Route::get('/today-posts', [\App\Http\Controllers\Api\TodayPostController::class, 'index']);
    Route::get('/today-posts/followups', [\App\Http\Controllers\Api\TodayPostController::class, 'followups']);
    Route::post('/today-posts', [\App\Http\Controllers\Api\TodayPostController::class, 'store']);

    // DRM Allowed IP Route
    Route::get('/drm-allowed-ips', [\App\Http\Controllers\Api\DrmAllowedIpController::class, 'index']);
    Route::post('/drm-allowed-ips', [\App\Http\Controllers\Api\DrmAllowedIpController::class, 'store']);
    Route::delete('/drm-allowed-ips/{id}', [\App\Http\Controllers\Api\DrmAllowedIpController::class, 'destroy']);
    // Events Routes
    Route::get('/events', [\App\Http\Controllers\EventController::class, 'index']);
    Route::post('/events', [\App\Http\Controllers\EventController::class, 'store']);
    
    // Event Speakers Routes
    Route::post('/event-speakers', [\App\Http\Controllers\EventSpeakerController::class, 'store']);
    
    // Event Menus Routes
    Route::get('/event-menus', [\App\Http\Controllers\EventMenuController::class, 'index']);
    Route::post('/event-menus', [\App\Http\Controllers\EventMenuController::class, 'store']);
    
    // Event Duties Routes
    Route::get('/event-duties', [\App\Http\Controllers\EventDutyController::class, 'index']);
    Route::post('/event-duties', [\App\Http\Controllers\EventDutyController::class, 'store']);

    // Domain Hosting Routes
    Route::prefix('domain-hosting')->group(function () {
        // Servers
        Route::get('/servers', [\App\Http\Controllers\Api\DomainHostingController::class, 'getServers']);
        Route::post('/servers', [\App\Http\Controllers\Api\DomainHostingController::class, 'storeServer']);
        Route::delete('/servers/{id}', [\App\Http\Controllers\Api\DomainHostingController::class, 'destroyServer']);
        
        // Registries
        Route::get('/registries', [\App\Http\Controllers\Api\DomainHostingController::class, 'getRegistries']);
        Route::post('/registries', [\App\Http\Controllers\Api\DomainHostingController::class, 'storeRegistry']);
        Route::delete('/registries/{id}', [\App\Http\Controllers\Api\DomainHostingController::class, 'destroyRegistry']);
        
        // Packages
        Route::get('/packages', [\App\Http\Controllers\Api\DomainHostingController::class, 'getPackages']);
        Route::post('/packages', [\App\Http\Controllers\Api\DomainHostingController::class, 'storePackage']);
        Route::delete('/packages/{id}', [\App\Http\Controllers\Api\DomainHostingController::class, 'destroyPackage']);
        
        // Domains
        Route::get('/domains', [\App\Http\Controllers\Api\DomainHostingController::class, 'getDomains']);
        Route::post('/domains', [\App\Http\Controllers\Api\DomainHostingController::class, 'storeDomain']);
        
        // Backups
        Route::get('/backups', [\App\Http\Controllers\Api\DomainHostingController::class, 'getBackups']);
        Route::post('/backups', [\App\Http\Controllers\Api\DomainHostingController::class, 'storeBackup']);
        Route::delete('/backups/{id}', [\App\Http\Controllers\Api\DomainHostingController::class, 'destroyBackup']);
    });
});