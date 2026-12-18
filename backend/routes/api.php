<?php

use App\Http\Controllers\Admin\FacilityController;
use App\Http\Controllers\Admin\InstitutionRequestController;
use App\Http\Controllers\Admin\StaffAccountController;
use App\Http\Controllers\Admin\SystemLogController;
use App\Http\Controllers\Auth\DonorAuthController;
use App\Http\Controllers\Auth\StaffAuthController;
use App\Http\Controllers\Donor\AppointmentController;
use App\Http\Controllers\Donor\HealthController;
use App\Http\Controllers\Donor\HospitalRecommendationController;
use App\Http\Controllers\Donor\InstitutionController;
use App\Http\Controllers\Donor\RewardController;
use App\Http\Controllers\Institution\PortalController;
use App\Http\Controllers\Institution\RegistrationController;
use App\Http\Controllers\Inventory\InventoryController;
use App\Http\Controllers\Inventory\TransferController;
use App\Http\Controllers\Lab\LabController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\Manager\BankController;
use App\Http\Controllers\Ministry\DashboardController;
use App\Http\Controllers\Nurse\NurseController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------- public reference data
Route::get('locations', [LocationController::class, 'cities']);
Route::post('institutions/register', [RegistrationController::class, 'store'])->middleware('throttle:5,1');

// ---------------------------------------------------------------- authentication
Route::prefix('auth')->group(function () {
    Route::post('staff/login', [StaffAuthController::class, 'login'])->middleware('throttle:20,1,staff-login');
    Route::post('donor/register', [DonorAuthController::class, 'register'])->middleware('throttle:10,1,donor-register');
    Route::post('donor/login', [DonorAuthController::class, 'login'])->middleware('throttle:20,1,donor-login');
    Route::post('donor/password/reset', [DonorAuthController::class, 'resetPassword'])->middleware('throttle:10,1,pw-reset');
    Route::post('staff/password/forgot', [StaffAuthController::class, 'forgotPassword'])->middleware('throttle:5,1,pw-forgot');
    Route::post('staff/password/reset', [StaffAuthController::class, 'resetPassword'])->middleware('throttle:10,1,pw-reset');

    // first staff login: change the temporary password and enable 2FA (the setup token is enough here)
    Route::middleware(['auth:sanctum', 'role:nurse,lab,inventory,manager,ministry,institution,admin'])->prefix('staff')->group(function () {
        Route::post('password', [StaffAuthController::class, 'changePassword']);
        Route::post('2fa/setup', [StaffAuthController::class, 'twoFactorSetup']);
        Route::post('2fa/confirm', [StaffAuthController::class, 'twoFactorConfirm']);
        Route::post('logout', [StaffAuthController::class, 'logout']);
    });
});

// ---------------------------------------------------------------- donor area
Route::middleware(['auth:sanctum', 'role:donor'])->prefix('donor')->group(function () {
    Route::get('me', [DonorAuthController::class, 'me']);
    Route::post('logout', [DonorAuthController::class, 'logout']);

    // Book Appointment (Table 3-3) with the hospital recommendation (service 1)
    Route::get('recommend-hospitals', [HospitalRecommendationController::class, 'index']);
    Route::get('slots', [AppointmentController::class, 'slots']);
    Route::get('appointments', [AppointmentController::class, 'index']);
    Route::post('appointments', [AppointmentController::class, 'store'])->middleware('throttle:10,1');
    Route::patch('appointments/{id}', [AppointmentController::class, 'update'])->whereNumber('id');
    Route::post('appointments/{id}/cancel', [AppointmentController::class, 'cancel'])->whereNumber('id');

    // health tracking: vital signs per donation, lab outcome, deferrals
    Route::get('health', [HealthController::class, 'show']);
    // points, level and badges
    Route::get('rewards', [RewardController::class, 'show']);
    // account settings: the institution whose leaderboard gets the donor's future points
    Route::get('institution', [InstitutionController::class, 'show']);
    Route::put('institution', [InstitutionController::class, 'update'])->middleware('throttle:10,1');
});

// inventory supervisor: stock, dispensing to patients (FEFO), shortages, service 2 and custody transfer
Route::middleware(['auth:sanctum', 'abilities:*', 'role:inventory'])->prefix('inventory')->group(function () {
    Route::get('summary', [InventoryController::class, 'summary']);
    Route::get('fefo', [InventoryController::class, 'fefo']);
    Route::post('reservations', [InventoryController::class, 'reserve'])->middleware('throttle:30,1');
    Route::get('reservations', [InventoryController::class, 'reservations']);
    Route::post('reservations/{id}/transfuse', [InventoryController::class, 'transfuse'])->whereNumber('id');
    Route::post('reservations/{id}/release', [InventoryController::class, 'release'])->whereNumber('id');

    Route::get('shortages', [TransferController::class, 'shortages']);
    Route::post('rescue/plan', [TransferController::class, 'plan'])->middleware('throttle:20,1');
    Route::post('rescue/approve', [TransferController::class, 'approve']);
    Route::get('transfers', [TransferController::class, 'index']);
    Route::post('transfers/send', [TransferController::class, 'send']);
    Route::post('transfers/receive', [TransferController::class, 'receive']);
    Route::post('transfers/damaged', [TransferController::class, 'damaged']);
    Route::post('transfers/{id}/cancel', [TransferController::class, 'cancel'])->whereNumber('id');
});

// ---------------------------------------------------------------- staff area (full token only, never the setup token)
Route::middleware(['auth:sanctum', 'abilities:*', 'role:nurse,lab,inventory,manager,ministry,institution,admin'])->prefix('staff')->group(function () {
    Route::get('me', [StaffAuthController::class, 'me']);
});

// blood bank manager dashboard: figures, safety thresholds, shift capacity, staff accounts, audit trail
Route::middleware(['auth:sanctum', 'abilities:*', 'role:manager'])->prefix('manager')->group(function () {
    Route::get('overview', [BankController::class, 'overview']);
    Route::get('overview/{key}', [BankController::class, 'overviewDetails'])->whereAlphaNumeric('key');
    Route::get('thresholds', [BankController::class, 'thresholds']);
    Route::put('thresholds', [BankController::class, 'saveThresholds']);
    Route::get('shifts', [BankController::class, 'shifts']);
    Route::put('shifts/{id}', [BankController::class, 'saveShift'])->whereNumber('id');
    Route::get('staff', [BankController::class, 'staff']);
    Route::post('staff/{id}/active', [BankController::class, 'setActive'])->whereNumber('id');
    Route::get('audit', [BankController::class, 'audit']);
});

// Ministry of Health: national dashboard and bag lifecycle audit
Route::middleware(['auth:sanctum', 'abilities:*', 'role:ministry'])->prefix('ministry')->group(function () {
    Route::get('overview', [DashboardController::class, 'overview']);
    Route::get('facilities', [DashboardController::class, 'facilities']);
    Route::get('waste-trend', [DashboardController::class, 'wasteTrend']);
    Route::get('rare-stock', [DashboardController::class, 'rareStock']);
    Route::get('units/{barcode}', [DashboardController::class, 'unit']);
});

// system admin: facilities (add, freeze), institution registrations and the central audit trail
Route::middleware(['auth:sanctum', 'abilities:*', 'role:admin'])->prefix('admin')->group(function () {
    Route::get('facilities', [FacilityController::class, 'index']);
    Route::post('facilities', [FacilityController::class, 'store']);
    Route::post('facilities/{id}/status', [FacilityController::class, 'setStatus'])->whereNumber('id');
    Route::get('logs', [SystemLogController::class, 'index']);
    Route::get('institution-requests', [InstitutionRequestController::class, 'index']);
    Route::post('institution-requests/{id}/approve', [InstitutionRequestController::class, 'approve'])->whereNumber('id');
    Route::post('institution-requests/{id}/reject', [InstitutionRequestController::class, 'reject'])->whereNumber('id');
});

// institution portal: join code, members' contribution (aggregated), leaderboards
Route::middleware(['auth:sanctum', 'abilities:*', 'role:institution'])->prefix('institution')->group(function () {
    Route::get('overview', [PortalController::class, 'overview']);
    Route::post('join-code', [PortalController::class, 'newJoinCode'])->middleware('throttle:5,1');
});

// staff accounts (creation, recovery of a lost phone): the manager for their facility's staff, the system admin for everyone
Route::middleware(['auth:sanctum', 'abilities:*', 'role:manager,admin'])->prefix('accounts')->group(function () {
    Route::get('staff', [StaffAccountController::class, 'index']);
    Route::post('staff', [StaffAccountController::class, 'store'])->middleware('throttle:20,1');
    Route::post('staff/{id}/reset-2fa', [StaffAccountController::class, 'resetTwoFactor'])->whereNumber('id')->middleware('throttle:10,1');
});

// nurse: check-in, vitals, deferral, blood draw (Figure 3-3)
Route::middleware(['auth:sanctum', 'abilities:*', 'role:nurse'])->prefix('nurse')->group(function () {
    Route::get('today', [NurseController::class, 'today']);
    Route::get('beds', [NurseController::class, 'beds']);
    Route::get('donors', [NurseController::class, 'findDonor'])->middleware('throttle:30,1');
    Route::post('check-in', [NurseController::class, 'checkIn']);
    Route::get('appointments/{id}', [NurseController::class, 'show'])->whereNumber('id');
    Route::post('appointments/{id}/vitals', [NurseController::class, 'vitals'])->whereNumber('id');
    Route::post('appointments/{id}/defer', [NurseController::class, 'defer'])->whereNumber('id');
    Route::post('appointments/{id}/start', [NurseController::class, 'start'])->whereNumber('id');
    Route::post('appointments/{id}/complete', [NurseController::class, 'complete'])->whereNumber('id');
});

// laboratory: blind test queue and results (Table 3-4)
Route::middleware(['auth:sanctum', 'abilities:*', 'role:lab'])->prefix('lab')->group(function () {
    Route::get('queue', [LabController::class, 'queue']);
    Route::get('units/{barcode}', [LabController::class, 'show']);
    Route::post('units/{barcode}/results', [LabController::class, 'results']);
    Route::post('units/{barcode}/dispose', [LabController::class, 'dispose']);
});
