<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GrantMembershipRequest;
use App\Http\Requests\Admin\StoreAdminUserRequest;
use App\Http\Requests\Admin\UpdateAdminUserRequest;
use App\Models\AdminAuditLog;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class AdminUserApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $search = trim((string) $request->input('search', ''));
        $role = trim((string) $request->input('role', ''));

        $query = User::query()->with('membership')->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($role !== '' && in_array($role, User::ROLES, true)) {
            $query->where('role', $role);
        }

        $users = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $users->getCollection()->map(fn (User $u) => $this->serializeUser($u))->values(),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    public function store(StoreAdminUserRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        $user = DB::transaction(function () use ($validated, $actor, $request) {
            $user = new User;
            $user->name = $validated['name'];
            $user->email = strtolower(trim($validated['email']));
            $user->password = Hash::make($validated['password']);
            $user->role = $validated['role'];
            $user->phone = $validated['phone'] ?? null;
            $user->save();

            AdminAuditLog::create([
                'action' => 'user.created',
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'target_type' => User::class,
                'target_id' => $user->id,
                'before_state' => null,
                'after_state' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'phone' => $user->phone,
                ],
                'reason' => 'Created by super_admin via API',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            return $user;
        });

        return response()->json([
            'success' => true,
            'message' => 'Pengguna berhasil ditambahkan.',
            'data' => $this->serializeUser($user->load('membership')),
        ], 201);
    }

    public function update(UpdateAdminUserRequest $request, int $id): JsonResponse
    {
        $actor = $request->user();
        $user = User::findOrFail($id);
        $validated = $request->validated();

        if ($user->id === $actor->id && isset($validated['role']) && $validated['role'] !== 'super_admin') {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'CANNOT_MODIFY_OWN_ROLE'],
                'message' => 'Super Admin tidak dapat menurunkan role akunnya sendiri.',
            ], 422);
        }

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'phone' => $user->phone,
        ];
        $roleChanged = isset($validated['role']) && $validated['role'] !== $user->role;

        DB::transaction(function () use ($user, $validated, $before, $roleChanged, $actor, $request) {
            if (array_key_exists('name', $validated)) {
                $user->name = $validated['name'];
            }
            if (array_key_exists('email', $validated)) {
                $user->email = strtolower(trim($validated['email']));
            }
            if (array_key_exists('phone', $validated)) {
                $user->phone = $validated['phone'];
            }
            if (array_key_exists('role', $validated)) {
                $user->role = $validated['role'];
            }
            if (! empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
            }
            $user->save();

            if (! empty($validated['password'])) {
                $user->signOutEverywhere();
            }
            if ($roleChanged || ! empty($validated['password'])) {
                $this->revokeUserSessions($user);
            }

            AdminAuditLog::create([
                'action' => 'user.updated',
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'target_type' => User::class,
                'target_id' => $user->id,
                'before_state' => $before,
                'after_state' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'phone' => $user->phone,
                ],
                'reason' => 'Updated by super_admin via API',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Data pengguna berhasil diperbarui.',
            'data' => $this->serializeUser($user->fresh('membership')),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        $user = User::findOrFail($id);

        if ($user->id === $actor->id) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'CANNOT_DELETE_SELF'],
                'message' => 'Super Admin tidak dapat menghapus akunnya sendiri.',
            ], 422);
        }

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ];

        DB::transaction(function () use ($user, $before, $actor, $request) {
            $this->revokeUserSessions($user);

            AdminAuditLog::create([
                'action' => 'user.deleted',
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'target_type' => User::class,
                'target_id' => $user->id,
                'before_state' => $before,
                'after_state' => null,
                'reason' => 'Deleted by super_admin via API',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            $user->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Pengguna berhasil dihapus.',
        ]);
    }

    public function grantMembership(GrantMembershipRequest $request, int $id): JsonResponse
    {
        $actor = $request->user();
        $user = User::findOrFail($id);
        $validated = $request->validated();

        $membership = DB::transaction(function () use ($user, $validated, $actor, $request) {
            $existing = Membership::where('user_id', $user->id)->first();
            $before = $existing?->only(['membership_number', 'status', 'purchase_type', 'expires_at']);

            $months = $validated['duration_months'] ?? null;
            $expiresAt = $months ? now()->addMonths((int) $months) : null;

            $membership = Membership::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'membership_number' => $existing?->membership_number ?? Membership::generateMembershipNumber(),
                    'status' => 'active',
                    'purchase_type' => $validated['purchase_type'],
                    'issued_at' => $existing?->issued_at ?? now(),
                    'expires_at' => $expiresAt,
                    'notes' => $validated['reason'],
                ]
            );

            AdminAuditLog::create([
                'action' => 'membership.granted_manual',
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'target_type' => Membership::class,
                'target_id' => $membership->id,
                'before_state' => $before,
                'after_state' => $membership->only(['membership_number', 'status', 'purchase_type', 'expires_at']),
                'reason' => $validated['reason'],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            return $membership;
        });

        return response()->json([
            'success' => true,
            'message' => 'Membership berhasil diaktifkan.',
            'data' => [
                'user_id' => $user->id,
                'membership_number' => $membership->membership_number,
                'status' => $membership->status,
                'purchase_type' => $membership->purchase_type,
                'expires_at' => $membership->expires_at?->toISOString(),
            ],
        ]);
    }

    private function revokeUserSessions(User $user): void
    {
        $user->tokens()->delete();

        if (Schema::hasTable('lms_offline_licenses')) {
            DB::table('lms_offline_licenses')
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->update(['status' => 'revoked', 'revoked_at' => now(), 'revoke_reason' => 'admin_revoked']);
        }
    }

    private function serializeUser(User $user): array
    {
        $membership = $user->membership;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'phone' => $user->phone,
            'membership_number' => $membership?->membership_number,
            'membership_status' => $membership?->isActive() ? 'active' : ($membership?->status ?? 'none'),
            'created_at' => $user->created_at?->toISOString(),
        ];
    }
}
