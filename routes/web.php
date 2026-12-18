<?php

use App\Http\Controllers\AuditTrailController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentReportController;
use App\Http\Controllers\FormBuilderController;
use App\Http\Controllers\HospitalSettingsController;
use App\Http\Controllers\LabInventoryCheckupController;
use App\Http\Controllers\LabQcController;
use App\Http\Controllers\LabSearchController;
use App\Http\Controllers\SopPortalController;
use App\Http\Controllers\SuperAdminAiController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

// Public / Guest Routes
Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
});

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Authenticated Routes
Route::middleware('auth')->group(function () {
    // Account switcher: authenticated super admin only (enforced again in the controller)
    Route::post('/quick-switch', [AuthController::class, 'quickSwitch'])
        ->middleware('throttle:10,1')
        ->name('auth.quick-switch');

    // Executive Analytics Center & Live Laboratory Market Chart
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/analytics/lab-tests-chart', [DashboardController::class, 'labTestChartData'])->name('analytics.lab-tests.chart');

    // Department Daily Reports & Data Entry
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [DepartmentReportController::class, 'index'])->name('index');
        Route::get('/create', [DepartmentReportController::class, 'create'])->name('create');
        Route::post('/', [DepartmentReportController::class, 'store'])->name('store');
        Route::post('/autosave', [DepartmentReportController::class, 'autosaveDraft'])->name('autosave');
        Route::post('/laboratory/parse-lms', [DepartmentReportController::class, 'parseLmsReport'])->name('lab.parse-lms');
        Route::get('/laboratory/reception-outside-sync', [DepartmentReportController::class, 'receptionOutsideLabSync'])->name('lab.reception-outside-sync');
        Route::get('/inpatient/cross-dept-sync', [DepartmentReportController::class, 'inpatientCrossDeptSync'])->name('ipd.cross-dept-sync');
        Route::post('/inpatient/dropdown-options', [DepartmentReportController::class, 'addInpatientDropdownOption'])->name('ipd.dropdown-options');
        Route::get('/daily-pack/download', [DepartmentReportController::class, 'downloadDailyPack'])->name('daily-pack');
        Route::post('/laboratory/dropdown-options', [DepartmentReportController::class, 'addLabDropdownOption'])->name('lab.dropdown-options');
        Route::post('/pharmacy/dropdown-options', [DepartmentReportController::class, 'addPharmacyDropdownOption'])->name('pharmacy.dropdown-options');
        Route::post('/reception/dropdown-options', [DepartmentReportController::class, 'addReceptionDropdownOption'])->name('reception.dropdown-options');
        Route::get('/{report}', [DepartmentReportController::class, 'show'])->name('show');
        Route::get('/{report}/edit', [DepartmentReportController::class, 'edit'])->name('edit');
        Route::put('/{report}', [DepartmentReportController::class, 'update'])->name('update');
        Route::post('/{report}/approve', [DepartmentReportController::class, 'approve'])->name('approve');
        Route::post('/{report}/approve-update', [DepartmentReportController::class, 'approveUpdate'])->name('approve-update');
        Route::post('/{report}/reject-update', [DepartmentReportController::class, 'rejectUpdate'])->name('reject-update');
        Route::post('/{report}/return', [DepartmentReportController::class, 'returnForRevision'])->name('return');
        Route::get('/{report}/print', [DepartmentReportController::class, 'print'])->name('print');
        Route::get('/{report}/download', [DepartmentReportController::class, 'download'])->name('download');
    });

    // Standalone Laboratory Quality Control (QC) Register & Master Report (Separated from Daily Analytics)
    Route::prefix('laboratory/qc')->name('lab.qc.')->group(function () {
        Route::get('/', [LabQcController::class, 'index'])->name('index');
        Route::post('/preview-analysis', [LabQcController::class, 'previewAnalysis'])->name('preview-analysis');
        Route::post('/', [LabQcController::class, 'store'])->name('store');
        Route::get('/master', [LabQcController::class, 'master'])->name('master');
        Route::get('/master/print', [LabQcController::class, 'masterPrint'])->name('master-print');
        Route::get('/master/download', [LabQcController::class, 'masterDownload'])->name('master-download');
        Route::get('/{qcReport}', [LabQcController::class, 'show'])->name('show');
        Route::get('/{qcReport}/print', [LabQcController::class, 'print'])->name('print');
        Route::get('/{qcReport}/download', [LabQcController::class, 'download'])->name('download');
    });

    // Laboratory Department Close-Match Search Console
    Route::prefix('laboratory/search')->name('lab.search.')->group(function () {
        Route::get('/', [LabSearchController::class, 'index'])->name('index');
        Route::get('/query', [LabSearchController::class, 'query'])->name('query');
    });

    // Weekly Laboratory Inventory Checkup & Stock/Expiry Control
    Route::prefix('laboratory/inventory-checkup')->name('lab.inventory-checkup.')->group(function () {
        Route::get('/', [LabInventoryCheckupController::class, 'index'])->name('index');
        Route::post('/items', [LabInventoryCheckupController::class, 'storeItem'])->name('items.store');
        Route::delete('/items/{item}', [LabInventoryCheckupController::class, 'destroyItem'])->name('items.destroy');
        Route::post('/supply-orders', [LabInventoryCheckupController::class, 'storeSupplyOrder'])->name('supply-orders.store');
        Route::post('/supply-orders/{order}/receive', [LabInventoryCheckupController::class, 'receiveSupplyOrder'])->name('supply-orders.receive');
        Route::post('/', [LabInventoryCheckupController::class, 'store'])->name('store');
        Route::get('/{checkup}', [LabInventoryCheckupController::class, 'show'])->name('show');
        Route::get('/{checkup}/print', [LabInventoryCheckupController::class, 'print'])->name('print');
        Route::get('/{checkup}/download', [LabInventoryCheckupController::class, 'download'])->name('download');
    });

    // Governance: Audit Trail Explorer
    Route::get('/audit-trail', [AuditTrailController::class, 'index'])->name('audit.index');

    // Settings & Configuration
    Route::prefix('settings')->name('settings.')->group(function () {
        // Hospital Branding Profile
        Route::get('/hospital', [HospitalSettingsController::class, 'edit'])->name('hospital.edit');
        Route::put('/hospital', [HospitalSettingsController::class, 'update'])->name('hospital.update');

        // Programmable Form Builder & Cadence
        Route::get('/forms', [FormBuilderController::class, 'index'])->name('forms.index');
        Route::get('/forms/{department}/edit', [FormBuilderController::class, 'edit'])->name('forms.edit');
        Route::put('/forms/{department}', [FormBuilderController::class, 'update'])->name('forms.update');

        // RBAC User Management
        Route::resource('users', UserManagementController::class)->except(['show']);
    });

    // Standard Operating Procedures (SOPs) Portal
    Route::prefix('sops')->name('sops.')->group(function () {
        Route::get('/', [SopPortalController::class, 'index'])->name('index');
        Route::get('/create', [SopPortalController::class, 'create'])->name('create');
        Route::post('/', [SopPortalController::class, 'store'])->name('store');
        Route::get('/{sop}', [SopPortalController::class, 'show'])->name('show');
        Route::get('/{sop}/download', [SopPortalController::class, 'download'])->name('download');
        Route::get('/{sop}/file', [SopPortalController::class, 'file'])->name('file');
        Route::post('/{sop}/leaflets', [SopPortalController::class, 'uploadLeaflet'])->name('leaflets.upload');
        Route::match(['POST', 'PATCH'], '/{sop}/toggle-download', [SopPortalController::class, 'toggleDownload'])->name('toggle-download');
        Route::delete('/{sop}', [SopPortalController::class, 'destroy'])->name('destroy');
    });

    // Super Admin Secret Toggle for SOP Portal & Aliases
    Route::match(['POST', 'PATCH'], '/superadmin/sops/toggle-portal', [SopPortalController::class, 'togglePortal'])->name('superadmin.sops.toggle');
    Route::match(['POST', 'PATCH'], '/superadmin/sops/toggle', [SopPortalController::class, 'togglePortal']);
    Route::match(['POST', 'PATCH'], '/superadmin/sops/{sop}/toggle-download', [SopPortalController::class, 'toggleDownload'])->name('superadmin.sops.download.toggle');
    Route::delete('/superadmin/sops/{sop}', [SopPortalController::class, 'destroy'])->name('superadmin.sops.destroy');

    // Secret Super Admin DeepSeek AI Agent (Strictly invisible to other roles)
    Route::prefix('superadmin/deepseek')->name('superadmin.deepseek.')->group(function () {
        Route::get('/', [SuperAdminAiController::class, 'index'])->name('index');
        Route::post('/analyze', [SuperAdminAiController::class, 'analyze'])->name('analyze');
        Route::post('/publish', [SuperAdminAiController::class, 'publish'])->name('publish');
        Route::post('/config', [SuperAdminAiController::class, 'updateConfig'])->name('config');
    });
});
