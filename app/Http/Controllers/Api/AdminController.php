<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', User::class);

        $users = User::query()
            ->whereIn('role', [User::ROLE_SUPERADMIN, User::ROLE_ADMIN])
            ->with(['instansi', 'instansis'])
            ->orderBy('role')
            ->orderBy('name')
            ->get();

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request)
    {
        $this->authorize('create', User::class);

        $data = $request->validated();
        $instansiIds = collect($data['instansi_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();
        unset($data['instansi_ids']);

        if ($data['role'] === User::ROLE_SUPERADMIN) {
            $data['instansi_id'] = null;
            $instansiIds = collect();
        } else {
            if ($instansiIds->isNotEmpty() && empty($data['instansi_id'])) {
                $data['instansi_id'] = $instansiIds->first();
            } elseif (! empty($data['instansi_id']) && ! $instansiIds->contains((int) $data['instansi_id'])) {
                $instansiIds->prepend((int) $data['instansi_id']);
            }
        }

        if (isset($data['password'])) {
            $data['password'] = \Illuminate\Support\Facades\Hash::make($data['password']);
        }

        $admin = User::create($data);
        if ($instansiIds->isNotEmpty()) {
            $admin->instansis()->sync($instansiIds->all());
        }

        return new UserResource($admin->load(['instansi', 'instansis']));
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        $this->authorize('update', $user);

        $data = $request->validated();
        $instansiIds = array_key_exists('instansi_ids', $data)
            ? collect($data['instansi_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->values()
            : null;
        unset($data['instansi_ids']);

        if (isset($data['role']) && $data['role'] === User::ROLE_SUPERADMIN) {
            $data['instansi_id'] = null;
            $instansiIds = collect();
        } elseif ($instansiIds !== null) {
            if ($instansiIds->isNotEmpty() && ! $instansiIds->contains((int) ($data['instansi_id'] ?? $user->instansi_id))) {
                $data['instansi_id'] = $instansiIds->first();
            }
        }

        if (isset($data['password'])) {
            $data['password'] = \Illuminate\Support\Facades\Hash::make($data['password']);
        }

        $user->update($data);
        if ($instansiIds !== null) {
            $user->instansis()->sync($instansiIds->all());
        } elseif ($user->instansi_id && ! $user->isSuperadmin()) {
            $user->instansis()->syncWithoutDetaching([$user->instansi_id]);
        }

        return new UserResource($user->fresh()->load(['instansi', 'instansis']));
    }

    public function destroy(Request $request, User $user)
    {
        $this->authorize('delete', $user);

        $user->delete();

        return response()->json(['message' => 'Admin dihapus.']);
    }
}
