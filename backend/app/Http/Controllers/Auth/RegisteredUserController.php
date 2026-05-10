<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Otp;
use App\Mail\RegisterOtpMail;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class RegisteredUserController extends Controller
{
    /**
     * TAHAP 1: Menerima Pendaftaran & Kirim OTP Awal
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed'],
        ]);

        $otpCode = random_int(100000, 999999); // Diubah ke random_int lebih aman

        try {
            Otp::updateOrCreate(
                ['email' => $request->email],
                [
                    'otp'        => $otpCode,
                    'expires_at' => Carbon::now()->addMinutes(15)
                ]
            );

            Mail::to($request->email)->send(new RegisterOtpMail($request->name, $otpCode));

            return response()->json([
                'status'  => 'success',
                'message' => 'OTP berhasil dikirim ke email'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal kirim email: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * FITUR: Kirim Ulang OTP
     */
    public function resendOtp(Request $request): JsonResponse
    {
        $request->validate(['email' => 'required|email']);
        
        $otpCode = random_int(100000, 999999); // Diubah ke random_int lebih aman

        try {
            Otp::updateOrCreate(
                ['email' => $request->email],
                [
                    'otp'        => $otpCode, 
                    'expires_at' => Carbon::now()->addMinutes(15)
                ]
            );

            Mail::to($request->email)->send(new RegisterOtpMail('User SukaMuda', $otpCode));

            return response()->json([
                'status'  => 'success',
                'message' => 'Kode baru berhasil dikirim!'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal kirim ulang: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * TAHAP 2: Verifikasi OTP & Buat Akun
     * ✅ DITAMBAHKAN: Generate Token Sanctum
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => 'required|email',
            'otp'      => 'required|string|size:6',
            'name'     => 'required|string',
            'password' => 'required',
            'interests' => 'nullable|array', // Opsional: kalau React langsung kirim saat OTP
        ]);

        $otpData = Otp::where('email', $request->email)
                      ->where('otp', $request->otp)
                      ->first();

        if (!$otpData) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Kode OTP salah atau tidak ditemukan!'
            ], 422);
        }

        if (Carbon::parse($otpData->expires_at)->isPast()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Kode OTP sudah kadaluwarsa, silakan kirim ulang!'
            ], 422);
        }

        if (User::where('email', $request->email)->exists()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Email ini sudah terdaftar.'
            ], 422);
        }

        try {
            $user = User::create([
                'name'              => $request->name,
                'email'             => $request->email,
                'password'          => Hash::make($request->password),
                'email_verified_at' => Carbon::now(),
                'interests'         => $request->interests ?? [], // Inisialisasi kosong atau isi
            ]);

            $otpData->delete();

            Auth::login($user);

            // ✅✅✅ TAMBAHAN PENTING: Buat Token untuk React ✅✅✅
            $token = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'status'  => 'success',
                'message' => 'Verifikasi berhasil, akun telah aktif!',
                'user'    => $user,
                'token'   => $token 
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Proses pembuatan akun gagal: ' . $e->getMessage()
            ], 500);
        }
    }
}