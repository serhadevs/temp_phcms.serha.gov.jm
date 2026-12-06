<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequestApi;
use App\Http\Requests\UserLoginRequest;
use App\Mail\SendOnboardingEmail;
use App\Models\OnlineUser;
use App\Models\PasswordResetOtp;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;


class Auth extends Controller
{
    // public function login(LoginRequestApi $request){

    //     //Validate the user information
    //    $credentials = $request->validated();

    //     $user = OnlineUser::where('email',$credentials['email'])->first();

    //     //dd($user);
    //     if(!$user || !Hash::check($credentials['password'],$user->password)){
    //         return response([
    //             'status' => 'failed',
    //             'message' => 'Invalid Username or Password',

    //         ],422);
    //     }

    //     $user->tokens()->delete();
    //     //Create Token 

    //     $token = $user->createToken('PHCMS')->plainTextToken;
    //     // $access_token = $user->createToken('ACCESS_TOKEN')->plainTextToken;

    //     // Return the response
    //     return response()->json([
    //         'status' => 'success',
    //         'message' => 'Login successful',
    //         'user' => $user,
    //         'token' => $token,
    //         // 'access_token' => $access_token,
    //         'token_type'    => 'Bearer'

    //     ], 200);

    // // return response()->json([
    // //         "message" => "API reached successfully"
    // //     ]);

    // }

    public function login(LoginRequestApi $request)
    {
        $credentials = $request->validated();

        $user = OnlineUser::where('email', $credentials['email'])->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            return response([
                'status' => 'failed',
                'message' => 'Invalid Username or Password',
            ], 422);
        }

        $user->tokens()->delete();

        // Create Token with client info
        $token = $user->createToken('PHCMS', ['mobile_app'])->plainTextToken;

        Log::info('Mobile app login', [
            'user_id' => $user->id,
            'client_id' => request()->header('X-Client-ID'),
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent()
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Login successful',
            'user' => $user,
            'token' => $token,
            'token_type' => 'Bearer'
        ], 200);
    }

    public function verifyCode(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'code' => 'required|digits:6'
        ]);

        $user = OnlineUser::where('email', $request->email)->first();

        if (
            !$user
            || $user->activated_at !== null
            || empty($user->activation_code)
            || !hash_equals((string) $user->activation_code, (string) $request->code)
        ) {
            return response()->json([
                'message' => 'Invalid code'
            ], 400);
        }

        if (!$user->activation_expires_at || now()->greaterThan($user->activation_expires_at)) {
            return response()->json([
                'message' => 'Code expired'
            ], 400);
        }

        $activationToken = bin2hex(random_bytes(32));

        $user->update([
            'activation_token' => hash('sha256', $activationToken),
            'activation_expires_at' => now()->addMinutes(15),
        ]);

        return response()->json([
            'message' => 'Code verified',
            'email' => $user->email,
            'activation_token' => $activationToken,
        ]);
    }

    public function setPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
            'activation_token' => 'nullable|string|required_without:code',
            'code' => 'nullable|digits:6|required_without:activation_token',
        ]);

        $user = OnlineUser::where('email', $request->email)->first();

        if (!$user) {
            return response()->json([
                'message' => 'Invalid activation request'
            ], 400);
        }

        if ($user->activated_at !== null) {
            return response()->json([
                'message' => 'Account is already activated'
            ], 403);
        }

        if (!$user->activation_expires_at || now()->greaterThan($user->activation_expires_at)) {
            return response()->json([
                'message' => 'Activation token or code has expired'
            ], 400);
        }

        $verified = false;
        if ($request->filled('activation_token') && !empty($user->activation_token)) {
            $verified = hash_equals(
                (string) $user->activation_token,
                hash('sha256', (string) $request->activation_token)
            );
        } elseif ($request->filled('code') && !empty($user->activation_code)) {
            $verified = hash_equals(
                (string) $user->activation_code,
                (string) $request->code
            );
        }

        if (!$verified) {
            return response()->json([
                'message' => 'Invalid activation token or code'
            ], 400);
        }

        $user->update([
            'password' => Hash::make($request->password),
            'activated_at' => now(),
            'email_verified_at' => now(),
            'activation_code' => null,
            'activation_token' => null,
            'activation_expires_at' => null,
        ]);

        // Revoke any pre-existing tokens and create fresh mobile auth token
        $user->tokens()->delete();
        $token = $user->createToken('mobile')->plainTextToken;
        $email = $user->email;

        // send onboarding complete email
        $this->sendOnboardingCompleteEmail($user, $email);

        return response()->json([
            'message' => 'Account activated successfully',
            'token' => $token
        ]);
    }

    public function logout(Request $request)
    {
        Log::channel('systemOperations')->info('API logout');
        //Find the current logged in user
        $user = $request->user();

        if ($user) {
            // Revoke the token that was used to authenticate the current request
            $request->user()->currentAccessToken()->delete();

            // Optionally, you can revoke all tokens by calling $user->tokens()->delete();
            // $user->tokens()->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'Logout successful'
            ], 200);
        }

        return response()->json([
            'status' => 'failed',
            'message' => 'No authenticated user found'
        ], 401);
    }

    public function loginuser(UserLoginRequest $request)
    {
        Log::channel('systemOperations')->info('API login');

        //Validate the user information
        $credentials = $request->validated();

        $user = User::where('email', $credentials['email'])->first();

        //dd($user);
        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            return response([
                'status' => 'failed',
                'message' => 'Invalid Username or Password',

            ], 422);
        }

        //Create Token 

        $token = $user->createToken('PHCMS')->plainTextToken;



        // Return the response
        return response()->json([
            'status' => 'success',
            'message' => 'Login successful',
            //'user' => $user,
            'access_token' => $token,
            'token_type'    => 'Bearer'

        ], 201);
    }

    private function sendOnboardingCompleteEmail($user, $email)
    {
        try {
            Mail::to($email)->queue(new SendOnboardingEmail($user, $email));
            Log::channel('systemOperations')->info('Onboarding Email Email Sent to', ['applicant' => $email]);
        } catch (Exception $e) {
            Log::channel('systemOperations')->error('Activation Email Sent to', ['message' => $e->getMessage()]);
        }
    }

    public function sendOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email'
        ]);

        $user = OnlineUser::where('email', $request->email)->first();

        // Only send a code to real accounts, but answer the same way either
        // way so this endpoint can't be used to find out who has an account.
        if ($user) {
            PasswordResetOtp::where('email', $user->email)->delete();

            $otp = random_int(100000, 999999);

            PasswordResetOtp::create([
                'email' => $user->email,
                'otp' => bcrypt($otp),
                'expires_at' => now()->addMinutes(10)
            ]);

            try {
                Mail::raw(
                    "Your IDPro password reset code is: {$otp}",
                    function ($message) use ($user) {
                        $message
                            ->to($user->email)
                            ->subject('IDPro Password Reset Code');
                    }
                );
            } catch (Exception $e) {
                Log::channel('systemOperations')->error('Password reset OTP email failed', ['message' => $e->getMessage()]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'If an account exists for this email, a reset code has been sent.'
        ]);
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required'
        ]);

        $record = PasswordResetOtp::where(
            'email',
            $request->email
        )->latest()->first();

        if (!$record) {
            return response()->json([
                'success' => false,
                'message' => 'OTP not found'
            ], 400);
        }

        if ($record->expires_at < now()) {
            return response()->json([
                'success' => false,
                'message' => 'OTP expired'
            ], 400);
        }

        if (!Hash::check($request->otp, $record->otp)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid OTP'
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'OTP verified'
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|digits:6',
            'password' => 'required|string|min:8|confirmed'
        ]);

        $record = PasswordResetOtp::where(
            'email',
            $request->email
        )->latest()->first();

        $user = OnlineUser::where('email', $request->email)->first();

        if (
            !$record
            || !$user
            || \Carbon\Carbon::parse($record->expires_at)->isPast()
            || !Hash::check((string) $request->otp, $record->otp)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired code'
            ], 400);
        }

        $user->password = Hash::make($request->password);
        $user->save();

        // The code is single use, and every existing session is signed out
        PasswordResetOtp::where('email', $request->email)->delete();
        $user->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Password updated'
        ]);
    }
}
