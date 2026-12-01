<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lab;
use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $loginInput = $request->input('phone') 
            ?? $request->input('login') 
            ?? $request->input('email');

        if (!$loginInput) {
            throw ValidationException::withMessages([
                'login' => 'Mobile number or email is required.',
            ]);
        }

        $request->validate([
            'password' => 'required',
        ]);

        $normalizedLogin = strtolower(trim((string) $loginInput));
        if (!filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
            $d = preg_replace('/[^0-9]/', '', (string) $loginInput);
            if (strlen($d) >= 10) {
                $normalizedLogin = substr($d, -10);
            }
        }
        $key = 'api-login|' . $normalizedLogin . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages([
                'login' => 'Too many attempts. Try again in ' . ceil($seconds / 60) . ' min.',
            ]);
        }

        $fieldType = filter_var($loginInput, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user = null;

        if ($fieldType === 'phone') {
            $rawPhone = trim((string)$loginInput);
            $digits = preg_replace('/[^0-9]/', '', $rawPhone);
            $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

            $user = \App\Models\User::where(function ($q) use ($rawPhone, $digits, $last10) {
                $q->where('phone', $rawPhone)
                    ->orWhere('phone', $digits);
                if (strlen($last10) === 10) {
                    $q->orWhere('phone', '+91' . $last10)
                        ->orWhere('phone', '+91 ' . $last10)
                        ->orWhere('phone', '91' . $last10)
                        ->orWhere('phone', '0' . $last10)
                        ->orWhere('phone', $last10)
                        ->orWhere('phone', 'like', "%{$last10}");
                }
            })->first();

            if (!$user || !Hash::check($request->password, $user->password)) {
                RateLimiter::hit($key, 60);
                throw ValidationException::withMessages([
                    'login' => 'Invalid credentials.',
                ]);
            }

            Auth::login($user);
        } else {
            $email = trim((string)$loginInput);
            if (!Auth::attempt(['email' => $email, 'password' => $request->password])) {
                RateLimiter::hit($key, 60);
                throw ValidationException::withMessages([
                    'login' => 'Invalid credentials.',
                ]);
            }
            $user = Auth::user();
        }

        if (!$user->is_active) {
            Auth::logout();
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages([
                'login' => 'Your account has been deactivated.',
            ]);
        }

        RateLimiter::clear($key);
        $token = $user->createToken('flutter-app')->plainTextToken;

        $lab = Lab::find($user->lab_id);
        $zone = Location::find($user->zone_id);

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'is_active' => (bool) $user->is_active,
                'lab_id' => $user->lab_id,
                'zone_id' => $user->zone_id,
                'roles' => $user->getRoleNames(),
                'lab' => $lab ? ['id' => $lab->id, 'name' => $lab->name, 'code' => $lab->code] : null,
                'zone' => $zone ? ['id' => $zone->id, 'name' => $zone->name] : null,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logged out.']);
    }

    public function user(Request $request)
    {
        $user = $request->user();
        $lab = Lab::find($user->lab_id);
        $zone = Location::find($user->zone_id);

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'is_active' => (bool) $user->is_active,
                'lab_id' => $user->lab_id,
                'zone_id' => $user->zone_id,
                'roles' => $user->getRoleNames(),
                'lab' => $lab ? ['id' => $lab->id, 'name' => $lab->name, 'code' => $lab->code] : null,
                'zone' => $zone ? ['id' => $zone->id, 'name' => $zone->name] : null,
            ],
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'phone' => 'nullable|string|max:20',
        ]);

        $user->update($validated);

        $lab = Lab::find($user->lab_id);
        $zone = Location::find($user->zone_id);

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'is_active' => (bool) $user->is_active,
                'lab_id' => $user->lab_id,
                'zone_id' => $user->zone_id,
                'roles' => $user->getRoleNames(),
                'lab' => $lab ? ['id' => $lab->id, 'name' => $lab->name, 'code' => $lab->code] : null,
                'zone' => $zone ? ['id' => $zone->id, 'name' => $zone->name] : null,
            ],
        ]);
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Current password is incorrect.',
            ]);
        }

        $user->update(['password' => $request->password]);
        $currentTokenId = $user->currentAccessToken()?->id;
        if ($currentTokenId) {
            $user->tokens()->where('id', '!=', $currentTokenId)->delete();
        }

        return response()->json(['message' => 'Password updated.']);
    }

    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        $user = $request->user();

        $path = $request->file('avatar')->store('avatars', 'public');

        if ($user->avatar && \Storage::disk('public')->exists($user->avatar)) {
            \Storage::disk('public')->delete($user->avatar);
        }

        $user->update(['avatar' => $path]);

        $lab = Lab::find($user->lab_id);
        $zone = Location::find($user->zone_id);

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'is_active' => (bool) $user->is_active,
                'lab_id' => $user->lab_id,
                'zone_id' => $user->zone_id,
                'roles' => $user->getRoleNames(),
                'lab' => $lab ? ['id' => $lab->id, 'name' => $lab->name, 'code' => $lab->code] : null,
                'zone' => $zone ? ['id' => $zone->id, 'name' => $zone->name] : null,
            ],
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $loginInput = $request->input('login') 
            ?? $request->input('phone') 
            ?? $request->input('email');

        if (!$loginInput) {
            return response()->json([
                'status' => false,
                'message' => 'Please provide your registered mobile number or email address.',
            ], 422);
        }

        $fieldType = filter_var($loginInput, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user = null;

        if ($fieldType === 'phone') {
            $rawPhone = trim((string)$loginInput);
            $digits = preg_replace('/[^0-9]/', '', $rawPhone);
            $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

            $user = \App\Models\User::where(function ($q) use ($rawPhone, $digits, $last10) {
                $q->where('phone', $rawPhone)
                    ->orWhere('phone', $digits);
                if (strlen($last10) === 10) {
                    $q->orWhere('phone', '+91' . $last10)
                        ->orWhere('phone', '91' . $last10)
                        ->orWhere('phone', '0' . $last10)
                        ->orWhere('phone', $last10)
                        ->orWhere('phone', 'like', "%{$last10}");
                }
            })->first();
        } else {
            $user = \App\Models\User::where('email', strtolower(trim($loginInput)))->first();
        }

        if (!$user || empty($user->email)) {
            return response()->json([
                'status' => true,
                'message' => 'If an account with a registered email matches your details, a 6-digit verification code (OTP) has been sent.',
            ]);
        }

        // Generate a 6-digit cryptographic OTP
        $otp = sprintf('%06d', random_int(100000, 999999));

        // Store OTP in Cache for 15 minutes and reset attempt counter
        $cacheKey = "password_otp:{$user->id}";
        \Illuminate\Support\Facades\Cache::put($cacheKey, [
            'otp' => $otp,
            'user_id' => $user->id,
            'email' => $user->email,
            'created_at' => now()->timestamp,
        ], now()->addMinutes(15));
        \Illuminate\Support\Facades\Cache::forget("password_otp_attempts:{$user->id}");

        // Mask the email address: e.g. f***d@soillab.com
        $parts = explode('@', $user->email);
        $namePart = $parts[0];
        $domainPart = $parts[1] ?? '';
        if (strlen($namePart) <= 2) {
            $maskedName = substr($namePart, 0, 1) . '***';
        } else {
            $maskedName = substr($namePart, 0, 1) . str_repeat('*', max(3, strlen($namePart) - 2)) . substr($namePart, -1);
        }
        $maskedEmail = "{$maskedName}@{$domainPart}";

        // Configure dynamic SMTP from settings
        configure_dynamic_smtp();

        try {
            \Illuminate\Support\Facades\Mail::to($user->email)->send(
                new \App\Mail\PasswordResetOtpMail($user->name, $otp)
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Failed to dispatch OTP via SMTP for User #{$user->id}: {$e->getMessage()}");
        }

        return response()->json([
            'status' => true,
            'message' => "A 6-digit verification code (OTP) has been sent to {$maskedEmail}.",
            'email_masked' => $maskedEmail,
            'debug_otp' => app()->environment('local', 'testing') ? $otp : null,
        ]);
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'otp' => 'required|string|size:6',
        ]);

        $loginInput = trim((string) ($request->input('login')
            ?? $request->input('email')
            ?? $request->input('phone')
            ?? ''));

        if ($loginInput === '') {
            return response()->json([
                'status' => false,
                'message' => 'Login identifier (email or phone) is required.',
            ], 422);
        }

        $otpInput = trim($request->input('otp'));

        $user = null;
        if (filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
            $user = \App\Models\User::where('email', strtolower($loginInput))->first();
        } else {
            $digits = preg_replace('/[^0-9]/', '', $loginInput);
            if (strlen($digits) >= 10) {
                $last10 = substr($digits, -10);
                $user = \App\Models\User::where('phone', 'like', "%{$last10}")->first();
            }
        }

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid or expired OTP.',
            ], 422);
        }

        $attemptsKey = "password_otp_attempts:{$user->id}";
        $attempts = (int) \Illuminate\Support\Facades\Cache::get($attemptsKey, 0);
        if ($attempts >= 5) {
            \Illuminate\Support\Facades\Cache::forget("password_otp:{$user->id}");
            return response()->json([
                'status' => false,
                'message' => 'Too many invalid OTP attempts. Please request a new OTP.',
            ], 429);
        }

        $cached = \Illuminate\Support\Facades\Cache::get("password_otp:{$user->id}");

        if (!$cached || !isset($cached['otp']) || !hash_equals((string) $cached['otp'], $otpInput)) {
            \Illuminate\Support\Facades\Cache::put($attemptsKey, $attempts + 1, now()->addMinutes(15));
            return response()->json([
                'status' => false,
                'message' => 'Invalid or expired OTP. Please check the code or request a new one.',
            ], 422);
        }

        // One-time use: invalidate OTP immediately upon successful verification
        \Illuminate\Support\Facades\Cache::forget("password_otp:{$user->id}");
        \Illuminate\Support\Facades\Cache::forget($attemptsKey);

        // Generate temporary reset token valid for 15 minutes
        $resetToken = \Illuminate\Support\Str::random(40);
        \Illuminate\Support\Facades\Cache::put("password_reset_token:{$resetToken}", $user->id, now()->addMinutes(15));

        return response()->json([
            'status' => true,
            'message' => 'OTP verified successfully.',
            'reset_token' => $resetToken,
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = null;
        $resetToken = $request->input('reset_token');
        $otp = $request->input('otp');
        $loginInput = trim((string) ($request->input('login') ?? $request->input('email') ?? $request->input('phone') ?? ''));

        if ($resetToken) {
            $userId = \Illuminate\Support\Facades\Cache::get("password_reset_token:{$resetToken}");
            if ($userId) {
                $user = \App\Models\User::find($userId);
            }
        }

        if (!$user && $otp && $loginInput !== '') {
            if (filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
                $user = \App\Models\User::where('email', strtolower($loginInput))->first();
            } else {
                $digits = preg_replace('/[^0-9]/', '', $loginInput);
                if (strlen($digits) >= 10) {
                    $last10 = substr($digits, -10);
                    $user = \App\Models\User::where('phone', 'like', "%{$last10}")->first();
                }
            }

            if ($user) {
                $attemptsKey = "password_otp_attempts:{$user->id}";
                $attempts = (int) \Illuminate\Support\Facades\Cache::get($attemptsKey, 0);
                $cached = \Illuminate\Support\Facades\Cache::get("password_otp:{$user->id}");
                if ($attempts >= 5 || !$cached || !isset($cached['otp']) || !hash_equals((string) $cached['otp'], trim((string) $otp))) {
                    \Illuminate\Support\Facades\Cache::put($attemptsKey, $attempts + 1, now()->addMinutes(15));
                    $user = null;
                }
            }
        }

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid or expired session. Please request a new OTP.',
            ], 422);
        }

        // Update password and revoke all existing API tokens
        $user->password = \Illuminate\Support\Facades\Hash::make($request->input('password'));
        $user->save();
        $user->tokens()->delete();

        // Invalidate tokens and OTP
        if ($resetToken) {
            \Illuminate\Support\Facades\Cache::forget("password_reset_token:{$resetToken}");
        }
        \Illuminate\Support\Facades\Cache::forget("password_otp:{$user->id}");
        \Illuminate\Support\Facades\Cache::forget("password_otp_attempts:{$user->id}");

        return response()->json([
            'status' => true,
            'message' => 'Password reset successfully! You can now log in with your new password.',
        ]);
    }
}
