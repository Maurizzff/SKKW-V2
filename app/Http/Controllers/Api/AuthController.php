<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Daftar & login akun masyarakat untuk aplikasi mobile (token Laravel Sanctum).
 */
class AuthController extends Controller
{
    /**
     * POST /api/v1/register  body: name, phone, email (opsional), region_id, password, password_confirmation
     * Akun langsung aktif dengan role masyarakat dan langsung login (mengembalikan token).
     */
    public function register(Request $request)
    {
        $request->merge([
            'phone' => $this->normalizePhone((string) $request->input('phone')),
            'email' => $request->filled('email') ? strtolower(trim($request->input('email'))) : null,
        ]);

        $data = $request->validate([
            'name' => 'required|string|min:3|max:100',
            'phone' => ['required', 'regex:/^08[0-9]{8,11}$/', 'unique:users,phone'],
            'email' => 'nullable|email|max:100|unique:users,email',
            'region_id' => 'required|exists:regions,id',
            'password' => 'required|string|min:8|max:100|confirmed',
            'device_name' => 'nullable|string|max:100',
        ], [
            'phone.regex' => 'Nomor HP tidak valid. Contoh: 081234567890.',
            'phone.unique' => 'Nomor HP sudah terdaftar. Silakan masuk.',
            'email.unique' => 'Email sudah terdaftar. Silakan masuk.',
            'region_id.required' => 'Pilih desa tempat tinggal.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
        ]);

        $user = User::create([
            'name' => trim($data['name']),
            'phone' => $data['phone'],
            'email' => $data['email'],
            'region_id' => $data['region_id'],
            'password' => $data['password'], // di-hash otomatis oleh cast 'hashed'
            'role' => 'masyarakat',
        ]);

        $token = $user->createToken($data['device_name'] ?? 'skkw-mobile')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $this->payload($user),
        ], 201);
    }

    /** POST /api/v1/login  body: login (email/no. HP), password, device_name (opsional) */
    public function login(Request $request)
    {
        $data = $request->validate([
            'login' => 'required|string|max:100',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $isEmail = filter_var($data['login'], FILTER_VALIDATE_EMAIL);
        $user = $isEmail
            ? User::where('email', strtolower(trim($data['login'])))->first()
            : User::where('phone', $this->normalizePhone($data['login']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Nomor HP/email atau kata sandi salah.'], 422);
        }

        if ($user->role !== 'masyarakat') {
            return response()->json(['message' => 'Akun ini bukan akun masyarakat. Gunakan panel admin di website.'], 403);
        }

        $token = $user->createToken($data['device_name'] ?? 'skkw-mobile')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $this->payload($user),
        ]);
    }

    /** GET /api/v1/me  header: Authorization: Bearer <token> */
    public function me(Request $request)
    {
        return response()->json(['user' => $this->payload($request->user())]);
    }

    /** POST /api/v1/logout  — hapus token perangkat ini saja */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil keluar.']);
    }

    /** "+62 812-3456-7890" / "6281234567890" → "081234567890" (format yang disimpan di users.phone) */
    protected function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);

        return str_starts_with($digits, '62') ? '0'.substr($digits, 2) : $digits;
    }

    protected function payload(User $user): array
    {
        $user->loadMissing('region:id,name,risk_score,risk_status');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'region' => $user->region ? [
                'id' => $user->region->id,
                'name' => $user->region->name,
                'risk_score' => (int) $user->region->risk_score,
                'risk_status' => strtolower($user->region->risk_status),
            ] : null,
        ];
    }
}
