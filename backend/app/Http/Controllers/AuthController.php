<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Mail\ResetPasswordMail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AuthController extends Controller
{
    /**
     * ✅ FUNGSI BARU: Register (Daftar Akun + Simpan Interests)
     */
    public function register(Request $request)
    {
        // 1. Validasi data dari React
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'interests' => 'nullable|array', // Menerima array minat dari React
        ]);

        // 2. Simpan User ke database
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']), // Hash password biar aman
            'interests' => $validated['interests'] ?? [],     // Simpan minat, kalau kosong isi array []
        ]);

        // 3. Buat Token Login (Sanctum) agar user langsung login setelah daftar
        $token = $user->createToken('auth_token')->plainTextToken;

        // 4. Kirim balik ke React
        return response()->json([
            'message' => 'Registrasi berhasil!',
            'user' => $user,
            'token' => $token
        ], 201);
    }

    /**
     * ✅ FUNGSI BARU: Login (Masuk Akun)
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $request->email)->first();

        // Cek apakah user ada dan password yang dimasukkan cocok
        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Email atau password salah!'], 401);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil!',
            'user' => $user,
            'token' => $token
        ]);
    }

    /**
     * ✅ FUNGSI BARU: Logout (Keluar Akun)
     */
    public function logout(Request $request)
    {
        // Hapus token yang sedang dipakai
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logout berhasil!']);
    }

    // =========================================================================
    // KODE LAMA KAMU (SUDAH AMAN)
    // =========================================================================

    /**
     * Kirim OTP untuk Reset Password
     */
    public function sendResetOtp(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $user = User::where('email', $request->email)->first();
        if (!$user) {
            return response()->json(['message' => 'Email tidak terdaftar!'], 404);
        }

        // GANTI rand() JADI random_int() (Lebih aman dari tebakan pola)
        $otp = random_int(100000, 999999);
        
        // SIMPAN OTP YANG SUDAH DI-HASH, DAN SET WAKTU KADALUARSA (5 MENIT)
        DB::table('otps')->updateOrInsert(
            ['email' => $request->email],
            [
                'otp' => Hash::make($otp), // Wajib di-hash!
                'expires_at' => now()->addMinutes(5), // OTP hangus dalam 5 menit
                'created_at' => now(),
            ]
        );

        try {
            // YANG DIKIRIM KE EMAIL TETAP ANGKA ASLI (POLOSAN)
            Mail::to($request->email)->send(new ResetPasswordMail($otp));
            return response()->json(['message' => 'OTP berhasil dikirim ke email!']);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Gagal kirim: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Verifikasi OTP dan Reset Password
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required',
            'password' => 'required|min:8'
        ]);

        // AMBIL DATA OTP BERDASARKAN EMAIL SAJA
        $check = DB::table('otps')->where('email', $request->email)->first();

        // CEK APAKAH OTP ADA, DAN CEK APAKAH SUDAH KADALUARSA
        if (!$check || now()->greaterThan($check->expires_at)) {
            return response()->json(['message' => 'OTP salah atau sudah expired!'], 400);
        }

        // BANDINGKAN INPUT OTP DENGAN HASH YANG ADA DI DATABASE
        if (!Hash::check($request->otp, $check->otp)) {
            return response()->json(['message' => 'OTP salah atau sudah expired!'], 400);
        }

        // Kalau semua pengecekan lolos, baru update password
        $user = User::where('email', $request->email)->first();
        $user->update(['password' => Hash::make($request->password)]);

        // Hapus OTP setelah berhasil dipakai
        DB::table('otps')->where('email', $request->email)->delete();

        return response()->json(['message' => 'Sandi berhasil diubah!']);
    }
}