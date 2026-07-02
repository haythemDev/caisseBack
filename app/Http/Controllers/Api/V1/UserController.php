<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $query = User::where('company_id', $request->user()->company_id)
            ->with('roles');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->role($request->role);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $users = $query->orderBy('name')->paginate($request->input('per_page', 15));

        return $this->success(UserResource::collection($users)->response()->getData(true));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['company_id'] = $request->user()->company_id;
        $role = $data['role'];
        unset($data['role']);

        if (in_array($role, ['super_admin'])) {
            return $this->error('Vous ne pouvez pas assigner ce rôle.', 403);
        }

        $user = User::create($data);
        $user->assignRole($role);

        activity('users')
            ->performedOn($user)
            ->causedBy($request->user())
            ->log('Utilisateur créé');

        return $this->created(new UserResource($user->load('roles')));
    }

    public function show(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        return $this->success(new UserResource($user->load('roles', 'company')));
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();

        if (isset($data['role'])) {
            if (in_array($data['role'], ['super_admin'])) {
                return $this->error('Vous ne pouvez pas assigner ce rôle.', 403);
            }
            $user->syncRoles([$data['role']]);
            unset($data['role']);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);

        return $this->success(new UserResource($user->fresh()->load('roles')), 'Utilisateur mis à jour');
    }

    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $user->tokens()->delete();
        $user->delete();

        activity('users')
            ->performedOn($user)
            ->causedBy(auth()->user())
            ->log('Utilisateur supprimé');

        return $this->success(null, 'Utilisateur supprimé');
    }

    public function toggleActive(Request $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        if ($request->user()->id === $user->id) {
            return $this->error('Vous ne pouvez pas vous désactiver vous-même.', 403);
        }

        $user->update(['is_active' => !$user->is_active]);

        if (!$user->is_active) {
            $user->tokens()->delete();
        }

        $status = $user->is_active ? 'activé' : 'désactivé';

        return $this->success(new UserResource($user->fresh()->load('roles')), "Utilisateur {$status}");
    }
}
