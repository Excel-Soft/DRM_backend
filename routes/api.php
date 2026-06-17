<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\SalesDashboardController;
use App\Http\Controllers\Api\FollowupController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\PMSController;

Route::post('/login', [AuthController::class, 'login']);


Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-all', [AuthController::class, 'logoutAll']);

    Route::get('/user', [AuthController::class, 'user']);

    Route::get('/sales/executive', [SalesDashboardController::class, 'executive']);
    Route::get('/sales/manager', [SalesDashboardController::class, 'manager']);
    Route::post('/meetings/{id}/end', [SalesDashboardController::class, 'endMeeting']);
    Route::get('/sidebar-menus', [SalesDashboardController::class, 'sidebarMenus']);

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
    Route::post('/reports/vas', [ReportController::class, 'getVasReport']);
    Route::post('/reports/gm', [ReportController::class, 'getGmReport']);
    Route::post('/reports/bv', [ReportController::class, 'getBvReport']);

    // Followups
    Route::get('/followups/report', [FollowupController::class, 'getReport']);
    Route::post('/followups/{id}/comment', [FollowupController::class, 'addComment']);

    // PMS Routes
    Route::get('/pms/projects', [PMSController::class, 'getProjectsList']);
    Route::get('/pms/running-projects', [PMSController::class, 'getRunningProjects']);
    Route::get('/pms/pending-projects', [PMSController::class, 'getPendingProjects']);
    Route::get('/pms/tasks/history', [PMSController::class, 'getProjectTasksHistory']);
    Route::get('/pms/workspaces', [PMSController::class, 'getWorkspaces']);
    Route::post('/pms/workspaces/create', [PMSController::class, 'createWorkspace']);
    Route::post('/pms/workspaces/channels/create', [PMSController::class, 'createChannel']);
    Route::post('/pms/project-data/{id}/upload', [PMSController::class, 'uploadProjectData']);
});