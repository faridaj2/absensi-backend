<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', User::class);

        $query = User::query()
            ->whereIn('role', [User::ROLE_GURU, User::ROLE_PEGAWAI])
            ->with(['instansi', 'instansis']);

        $aktor = $request->user();
        $instansiId = $aktor->instansi_id;
        if ($instansiId && ($aktor->isAdmin() || $aktor->isSuperadmin())) {
            $query->where(function ($q) use ($instansiId) {
                $q->where('instansi_id', $instansiId)
                  ->orWhereHas('instansis', fn ($sq) => $sq->where('instansis.id', $instansiId));
            });
        }

        return UserResource::collection($query->orderBy('name')->get());
    }

    public function store(StoreUserRequest $request)
    {
        $this->authorize('create', User::class);

        $data = $request->validated();
        $data['role'] = in_array($data['role'], [User::ROLE_GURU, User::ROLE_PEGAWAI], true)
            ? $data['role']
            : User::ROLE_GURU;

        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }

        $user = User::create($data);
        if ($user->instansi_id) {
            $user->instansis()->syncWithoutDetaching([$user->instansi_id]);
        }

        return new UserResource($user->load(['instansi', 'instansis']));
    }

    public function attachExisting(Request $request)
    {
        $this->authorize('create', User::class);

        $data = $request->validate([
            'email' => ['required', 'email'],
            'instansi_id' => ['nullable', 'exists:instansis,id'],
        ]);

        $actor = $request->user();
        $instansiId = $actor->isAdmin()
            ? $actor->instansi_id
            : (($data['instansi_id'] ?? null) ?: $actor->instansi_id);

        if (! $instansiId) {
            return response()->json(['message' => 'Instansi tujuan wajib dipilih.'], 422);
        }

        $target = User::where('email', $data['email'])->first();
        if (! $target) {
            return response()->json(['message' => 'Akun dengan email tersebut tidak ditemukan.'], 404);
        }

        if (! in_array($target->role, [User::ROLE_GURU, User::ROLE_PEGAWAI], true)) {
            return response()->json(['message' => 'Hanya akun guru atau pegawai yang dapat ditautkan.'], 422);
        }

        if ($target->belongsToInstansi((int) $instansiId)) {
            return response()->json(['message' => 'Akun tersebut sudah terdaftar di instansi ini.'], 422);
        }

        $target->instansis()->syncWithoutDetaching([$instansiId]);
        if (! $target->instansi_id) {
            $target->update(['instansi_id' => $instansiId]);
        }

        return new UserResource($target->fresh()->load(['instansi', 'instansis']));
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        $this->authorize('update', $user);

        $data = $request->validated();
        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }

        // Jika admin instansi mengedit user yang instansi aktifnya sedang di instansi lain,
        // jangan timpa instansi_id aktifnya secara tidak sengaja.
        if ($request->user()->isAdmin()) {
            unset($data['instansi_id']);
        }

        $user->update($data);
        if ($user->instansi_id) {
            $user->instansis()->syncWithoutDetaching([$user->instansi_id]);
        }

        return new UserResource($user->load(['instansi', 'instansis']));
    }

    public function destroy(Request $request, User $user)
    {
        $this->authorize('delete', $user);

        $actor = $request->user();
        $instansiId = $actor->instansi_id ? (int) $actor->instansi_id : null;

        $keanggotaan = collect($user->instansis()->pluck('instansis.id')->all())
            ->push($user->instansi_id)
            ->filter()
            ->unique(fn ($v) => (int) $v)
            ->values()
            ->all();

        if (count($keanggotaan) > 1) {
            // Akun multi-instansi: cukup lepas dari instansi aktif, jangan hapus akun.
            if ($instansiId === null || ! in_array($instansiId, array_map('intval', $keanggotaan), true)) {
                return response()->json([
                    'message' => 'Akun ini terdaftar di beberapa instansi. Pilih instansi aktif yang ingin dilepas terlebih dahulu.',
                ], 422);
            }

            $user->instansis()->detach($instansiId);

            $sisa = collect($user->instansis()->pluck('instansis.id')->all())
                ->push((int) $user->instansi_id === $instansiId ? null : $user->instansi_id)
                ->filter()
                ->unique(fn ($v) => (int) $v)
                ->values()
                ->all();

            if (! empty($sisa)) {
                if ((int) $user->instansi_id === $instansiId) {
                    $user->update(['instansi_id' => $sisa[0]]);
                }

                return response()->json(['message' => 'Akun dilepas dari instansi ini (masih terdaftar di instansi lain).']);
            }
        }

        $user->delete();

        return response()->json(['message' => 'User dihapus.']);
    }
}
