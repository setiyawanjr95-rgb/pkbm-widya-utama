<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Login app pakai username/email/NISN. Warga belajar aktif masuk mode siswa,
     * akun tutor/admin masuk mode tutor. Field "role" di user menentukan tampilan app.
     */
    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $login = trim($data['username']);
        $user = User::where('username', $login)->orWhere('email', $login)->first()
            ?? Student::where('nisn', $login)->first()?->user;

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['username' => 'Username/NISN atau password salah.']);
        }

        if ($user->isStaff()) {
            $profile = TutorController::present($user);
        } elseif ($user->student?->active) {
            $profile = StudentController::present($user->student);
        } else {
            throw ValidationException::withMessages(['username' => 'Akun ini belum aktif. Hubungi admin PKBM.']);
        }

        return response()->json([
            'token' => $user->createToken($data['device_name'] ?? 'android')->plainTextToken,
            'user' => $profile,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['data' => ['message' => 'Berhasil keluar.']]);
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);
        $request->user()->update(['password' => $data['password']]);

        return response()->json(['data' => ['message' => 'Password berhasil diganti.']]);
    }
}
