<?php

use Illuminate\Support\Facades\Route;
use Modules\EmergencyNotification\Http\Controllers\DeviceTokenController;
use Modules\EmergencyNotification\Http\Controllers\DonorEmergencyController;
use Modules\EmergencyNotification\Http\Controllers\EmergencyCallController;
use Modules\EmergencyNotification\Http\Controllers\NationalCallController;

// Loaded by EmergencyNotificationServiceProvider under the "api" middleware group and the /api prefix.
Route::middleware('auth:sanctum')->group(function () {
    Route::post('devices', [DeviceTokenController::class, 'store']);
    Route::delete('devices', [DeviceTokenController::class, 'destroy']);
    Route::post('notifications/test', [DeviceTokenController::class, 'test'])->middleware('throttle:5,1');
});

// Launch Emergency Call: the blood bank manager of the facility (full staff token only)
Route::middleware(['auth:sanctum', 'abilities:*', 'role:manager'])->prefix('emergency')->group(function () {
    Route::get('calls', [EmergencyCallController::class, 'index']);
    Route::post('calls', [EmergencyCallController::class, 'store'])->middleware('throttle:10,1');
    Route::post('calls/{id}/close', [EmergencyCallController::class, 'close'])->whereNumber('id');
});

// Ministry of Health: regional or national calls for a facility in need
Route::middleware(['auth:sanctum', 'abilities:*', 'role:ministry'])->prefix('emergency/national')->group(function () {
    Route::get('calls', [NationalCallController::class, 'index']);
    Route::post('calls', [NationalCallController::class, 'store'])->middleware('throttle:10,1');
    Route::post('calls/{id}/close', [NationalCallController::class, 'close'])->whereNumber('id');
});

// nurse: a donor who comes to the facility without an appointment during an open call
Route::middleware(['auth:sanctum', 'abilities:*', 'role:nurse'])->prefix('emergency')->group(function () {
    Route::get('open', [EmergencyCallController::class, 'open']);
    Route::post('walk-in', [EmergencyCallController::class, 'walkIn'])->middleware('throttle:30,1');
});

// donors: answer the calls addressed to them, choose whether and when they receive calls
Route::middleware(['auth:sanctum', 'role:donor'])->prefix('donor')->group(function () {
    Route::get('emergencies', [DonorEmergencyController::class, 'index']);
    Route::post('emergencies/{id}', [DonorEmergencyController::class, 'respond'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('notification-preferences', [DonorEmergencyController::class, 'preferences']);
    Route::put('notification-preferences', [DonorEmergencyController::class, 'updatePreferences']);
});
