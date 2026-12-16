<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(LoginRequest $request)
    {
        if (! Auth::attempt($request->validated())) {
            return response()->json(['message' => 'Email atau password salah.'], 422);
        }

        $user = Auth::user();
        if ($user && ! $user->isSuperadmin() && $user->instansi_id) {
            $user->instansis()->syncWithoutDetaching([$user->instansi_id]);
        }
        $token = $user->createToken('spa')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user->load(['instansi', 'instansis'])),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logout berhasil.']);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        if ($user && ! $user->isSuperadmin() && $user->instansi_id) {
            $user->instansis()->syncWithoutDetaching([$user->instansi_id]);
        }

        return new UserResource($user->load(['instansi', 'instansis']));
    }

    public function switchInstansi(Request $request)
    {
        $data = $request->validate([
            'instansi_id' => ['nullable', 'integer', 'exists:instansis,id'],
        ]);

        $user = $request->user();
        $instansiId = isset($data['instansi_id']) ? (int) $data['instansi_id'] : null;

        if ($instansiId === null) {
            // Kembali ke mode semua instansi — hanya superadmin.
            if (! $user->isSuperadmin()) {
                return response()->json(['message' => 'Anda tidak dapat mengosongkan instansi aktif.'], 403);
            }

            $user->update(['instansi_id' => null]);

            return new UserResource($user->fresh()->load(['instansi', 'instansis']));
        }

        if (! $user->isSuperadmin() && ! $user->belongsToInstansi($instansiId)) {
            return response()->json(['message' => 'Anda tidak terdaftar di instansi tersebut.'], 403);
        }

        $user->update(['instansi_id' => $instansiId]);

        return new UserResource($user->fresh()->load(['instansi', 'instansis']));
    }

    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,' . $request->user()->id],
        ]);

        $request->user()->update($data);

        return new UserResource($request->user()->fresh()->load(['instansi', 'instansis']));
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! \Illuminate\Support\Facades\Hash::check($data['current_password'], $request->user()->password)) {
            return response()->json(['message' => 'Password lama tidak sesuai.'], 422);
        }

        $request->user()->update(['password' => $data['password']]);

        return response()->json(['message' => 'Password berhasil diubah.']);
    }
}
