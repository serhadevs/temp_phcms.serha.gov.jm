<?php

use App\Http\Controllers\Api\Auth;
use App\Http\Controllers\Api\PermitApplicationApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Controllers\CsrfCookieController;


// Route to get authenticated user details
Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});


// Route for user login & account activation
Route::middleware(['api.client'])->group(function () {
    Route::post('loginapi', [Auth::class, 'login'])->middleware('throttle:api-login');
    Route::post('/login/user', [Auth::class, 'loginuser'])->middleware('throttle:api-login');
    Route::post('/forgot-password', [Auth::class, 'sendOtp'])->middleware('throttle:api-otp-send');
    Route::post('/forget_password', [Auth::class, 'sendOtp'])->middleware('throttle:api-otp-send');
    Route::post('/verify-otp', [Auth::class, 'verifyOtp'])->middleware('throttle:api-otp-verify');
    Route::post('/reset-password', [Auth::class, 'resetPassword'])->middleware('throttle:api-password-reset');
    Route::post('/auth/verify-activation-code', [Auth::class, 'verifyCode'])->middleware('throttle:api-activation-verify');
    Route::post('/auth/set-password', [Auth::class, 'setPassword'])->middleware('throttle:api-set-password');
});

Route::get('/verify-permit/{permit_no}', [PermitApplicationApi::class, 'verifyPermit'])
    ->middleware('throttle:api-permit-verify')
    ->name('permit.verify');


// Routes that require authentication
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/applicant/{permit_no}', [PermitApplicationApi::class, 'fetchApplications']);
    Route::get('/verify-permit/download/{id}', [PermitApplicationApi::class, 'downloadCertificate'])
        ->middleware('throttle:api-permit-download')
        ->name('api.download');
    Route::post('/generate-verification-link/{permitNo}', [PermitApplicationApi::class, 'generateLink'])
        ->middleware('throttle:api-generate-link');
    Route::post('/logout', [Auth::class, 'logout']);

    //Notifications

});
