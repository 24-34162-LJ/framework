<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/Admin/UserManagementController.php
 * Feature: Admin - User management
 * Purpose: Admin page to list, add, edit and deactivate user accounts (never removes the last active
 *          admin).
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveUserRequest;
use App\Models\Client;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 100),
            'role' => in_array($request->query('role'), ['admin', 'staff', 'client', 'driver'], true) ? $request->query('role') : '',
            'status' => in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : '',
        ];
        $query = User::query()->with('client')->whereNull('archived_at')
            ->when($filters['role'] !== '', fn ($query) => $query->where('role', $filters['role']))
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            // Links from other pages (search, ID verification) open one account.
            ->when($request->integer('user_id') ?: $request->integer('user'), fn ($query, $userId) => $query->where('user_id', $userId));
        if ($filters['q'] !== '') {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $userId = preg_match('/^(?:USR-)?0*(\d{1,9})$/i', $filters['q'], $match) ? (int) $match[1] : null;
            $query->where(fn ($query) => $query->where('full_name', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhereHas('client', fn ($client) => $client->where('client_name', 'like', $like))
                ->when($userId, fn ($query) => $query->orWhere('user_id', $userId)));
        }
        $users = $query->orderBy('user_id')->paginate(20)->withQueryString();
        $counts = User::query()->whereNull('archived_at')
            ->selectRaw("COUNT(*) AS total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active, SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS admins, SUM(CASE WHEN role = 'staff' THEN 1 ELSE 0 END) AS staff, SUM(CASE WHEN role = 'client' THEN 1 ELSE 0 END) AS clients")
            ->first();
        $total = (int) $counts->total;
        $oldInput = session()->getOldInput();
        $formState = in_array($oldInput['action'] ?? null, ['add', 'edit'], true)
            ? [
                'mode' => $oldInput['action'],
                'id' => $oldInput['user_id'] ?? null,
                'origName' => $oldInput['full_name'] ?? '',
                'values' => [
                    'full_name' => $oldInput['full_name'] ?? '',
                    'email' => $oldInput['email'] ?? '',
                    'role' => $oldInput['role'] ?? '',
                    'status' => $oldInput['status'] ?? 'active',
                    'client_id' => $oldInput['client_id'] ?? '',
                    'phone' => $oldInput['phone'] ?? '',
                ],
                'errors' => collect(session('errors')?->getBag('default')->messages() ?? [])
                    ->map(fn (array $messages): string => $messages[0] ?? '')
                    ->all(),
            ]
            : null;

        // Latest ID check per client user, for the "ID Check" column (links to the ID record).
        $clientUserIds = $users->getCollection()->where('role', 'client')->pluck('user_id')->all();
        $idChecks = $clientUserIds === [] ? collect() : rescue(fn () => IdentityVerification::query()
            ->whereIn('user_id', $clientUserIds)->orderByDesc('verification_id')
            ->get(['verification_id', 'user_id', 'status', 'created_at'])->unique('user_id')->keyBy('user_id'), collect(), false);

        return view('admin.users.index', [
            'users' => $users,
            'idChecks' => $idChecks,
            'clients' => Client::query()->orderBy('client_name')->get(['client_id', 'client_name']),
            'total' => $total,
            'filters' => $filters,
            'activeCount' => (int) $counts->active,
            'inactiveCount' => $total - (int) $counts->active,
            'adminCount' => (int) $counts->admins,
            'staffCount' => (int) $counts->staff,
            'clientCount' => (int) $counts->clients,
            'formState' => $formState,
        ]);
    }

    public function save(SaveUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $action = $data['action'];
        $actor = $request->user();
        $target = isset($data['user_id']) ? User::query()->findOrFail($data['user_id']) : null;

        if ($action === 'toggle') {
            abort_if($target->is($actor), 422, 'You cannot change the status of your own account.');

            DB::transaction(function () use ($target, $actor): void {
                $target = User::query()->whereKey($target->user_id)->lockForUpdate()->firstOrFail();
                $this->ensureNotLastActiveAdmin($target);
                if ($target->status === 'active') {
                    $this->ensureNoOpenDeliveries($target);
                }
                $previous = $target->status;
                $target->status = $previous === 'active' ? 'inactive' : 'active';
                $target->save();
                $this->recordActivity($actor, 'Account '.($previous === 'active' ? 'deactivated' : 'activated')." for {$target->full_name} ({$this->userCode($target)})");
            });

            return back()->with('success', __('Account status updated.'));
        }

        if ($action === 'delete') {
            abort_if($target->is($actor), 422, 'You cannot archive your own account.');

            // Archive, never delete: the account is deactivated and hidden, and can be restored.
            DB::transaction(function () use ($target, $actor): void {
                $target = User::query()->whereKey($target->user_id)->lockForUpdate()->firstOrFail();
                $this->ensureNotLastActiveAdmin($target);
                $this->ensureNoOpenDeliveries($target);
                $target->forceFill(['status' => 'inactive', 'archived_at' => now(), 'archived_by' => $actor->user_id, 'remember_token' => null])->save();
                // Sign the archived user out everywhere (the sessions table exists with the database driver).
                rescue(fn () => DB::table('sessions')->where('user_id', $target->user_id)->delete(), null, false);
                $this->recordActivity($actor, "Account archived: {$target->full_name} ({$this->userCode($target)}, ".ucfirst($target->role).')');
            });

            return back()->with('success', __('Account moved to the archive.'));
        }

        $isEdit = $action === 'edit';
        $newRole = $data['role'];
        $newStatus = $data['status'];

        if ($isEdit && $target->is($actor) && ($newRole !== 'admin' || $newStatus !== 'active')) {
            throw ValidationException::withMessages(['role' => __('You cannot remove your own Admin access.')]);
        }

        try {
            DB::transaction(function () use ($data, $target, $actor, $isEdit, $newRole, $newStatus): void {
                if ($isEdit) {
                    $target = User::query()->whereKey($target->user_id)->lockForUpdate()->firstOrFail();
                    if ($target->role === 'admin' && $target->status === 'active' && ($newRole !== 'admin' || $newStatus !== 'active')) {
                        $this->ensureNotLastActiveAdmin($target);
                    }
                    if ($newRole !== 'driver' || $newStatus !== 'active') {
                        $this->ensureNoOpenDeliveries($target);
                    }
                } else {
                    $target = new User;
                }

                $beforeRole = $isEdit ? $target->role : null;
                $beforeStatus = $isEdit ? $target->status : null;
                $target->full_name = trim($data['full_name']);
                $target->email = mb_strtolower(trim($data['email']));
                $target->role = $newRole;
                $target->status = $newStatus;
                $target->client_id = $newRole === 'client' ? $data['client_id'] : null;
                if (array_key_exists('phone', $data)) {
                    $target->phone = PhoneNumber::normalizeInternational($data['phone']);
                }
                if (! empty($data['password'])) {
                    $target->password_hash = Hash::make($data['password']);
                }
                $target->save();

                if ($isEdit) {
                    $note = '';
                    if ($beforeRole !== $newRole) {
                        $note .= ", role {$beforeRole} to {$newRole}";
                    }
                    if ($beforeStatus !== $newStatus) {
                        $note .= ", status {$beforeStatus} to {$newStatus}";
                    }
                    if (! empty($data['password'])) {
                        $note .= ', password changed';
                    }
                    $description = "Account details updated for {$target->full_name} ({$this->userCode($target)}){$note}";
                } else {
                    $description = "New {$newRole} account created for {$target->full_name} ({$this->userCode($target)})";
                }

                $this->recordActivity($actor, $description);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23000') {
                throw ValidationException::withMessages(['email' => __('That email address is already in use.')]);
            }

            throw $exception;
        }

        return back()->with('success', $isEdit ? __('User account updated.') : __('Account created.'));
    }

    private function ensureNotLastActiveAdmin(User $target): void
    {
        if ($target->role !== 'admin' || $target->status !== 'active') {
            return;
        }

        $activeAdmins = User::query()
            ->where('role', 'admin')
            ->where('status', 'active')
            ->lockForUpdate()
            ->get(['user_id']);

        if ($activeAdmins->count() <= 1) {
            throw ValidationException::withMessages(['role' => __('At least one active Admin account is required.')]);
        }
    }

    /**
     * A driver with deliveries still to do (Scheduled or In transit) cannot be deactivated, archived
     * or given another role: nobody else could record those trips. Reassign them first.
     */
    private function ensureNoOpenDeliveries(User $target): void
    {
        if ($target->role !== 'driver') {
            return;
        }
        $open = \App\Models\Delivery::query()->where('driver_user_id', $target->user_id)
            ->whereIn('status', ['scheduled', 'in_transit'])
            ->whereHas('shipment', fn ($query) => $query->whereNull('archived_at'))
            ->with('shipment:shipment_id,reference_no')->get();
        if ($open->isNotEmpty()) {
            $refs = $open->pluck('shipment.reference_no')->filter()->unique()->take(5)->implode(', ');
            throw ValidationException::withMessages(['role' => __('This driver still has :count open deliveries (:refs). Assign them to another driver first.',
                ['count' => $open->count(), 'refs' => $refs])]);
        }
    }

    private function recordActivity(User $actor, string $description): void
    {
        app(\App\Services\ActivityLogger::class)->record($actor, 'User Account', $description);
    }

    private function userCode(User $user): string
    {
        return 'USR-'.str_pad((string) $user->user_id, 4, '0', STR_PAD_LEFT);
    }
}
