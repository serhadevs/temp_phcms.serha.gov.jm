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
    Route::post('loginapi', [Auth::class, 'login'])->middleware('throttle:10,1');
    Route::post('/login/user', [Auth::class, 'loginuser'])->middleware('throttle:10,1');
    Route::post('/forgot-password', [Auth::class, 'sendOtp'])->middleware('throttle:5,1');
    Route::post('/forget_password', [Auth::class, 'sendOtp'])->middleware('throttle:5,1');
    Route::post('/verify-otp', [Auth::class, 'verifyOtp'])->middleware('throttle:5,1');
    Route::post('/reset-password', [Auth::class, 'resetPassword'])->middleware('throttle:5,1');
    Route::post('/auth/verify-activation-code', [Auth::class, 'verifyCode'])->middleware('throttle:5,1');
    Route::post('/auth/set-password', [Auth::class, 'setPassword'])->middleware('throttle:5,1');
});

Route::get('/verify-permit/{permit_no}', [PermitApplicationApi::class, 'verifyPermit'])
    ->middleware('throttle:10,1')
    ->name('permit.verify');


// Routes that require authentication
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/applicant/{permit_no}', [PermitApplicationApi::class, 'fetchApplications']);
    Route::get('/verify-permit/download/{id}', [PermitApplicationApi::class, 'downloadCertificate'])
        ->middleware('throttle:10,1')
        ->name('api.download');
    Route::post('/generate-verification-link/{permitNo}', [PermitApplicationApi::class, 'generateLink'])
        ->middleware('throttle:10,1');
    Route::post('/logout', [Auth::class, 'logout']);

    //Notifications

});
