<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\StaffAccountCreated;
use App\Notifications\SystemAdministratorCreated;
use App\Support\Roles;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Super Administrator accounts — full control of the system.
 *
 * Kept apart from ordinary user management. The ICT division's head and ICT
 * managers may create one here (they cannot edit or remove one); doing so asks
 * for their password again and tells the CEO, the Managing Director and every
 * existing super administrator.
 */
class SystemAdministratorController extends Controller
{
    public function index(): View
    {
        Gate::authorize('create-system-administrators');

        return view('admin.system-administrators', [
            'administrators' => User::query()->role(Roles::SUPER_ADMIN)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create-system-administrators');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            'position' => ['nullable', 'string', 'max:120'],
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.current_password' => 'That is not your current password.',
        ]);

        $creator = $request->user();

        $user = DB::transaction(function () use ($data) {
            $user = new User;
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'position' => $data['position'] ?? 'System Administrator',
                'department' => 'ICT',
                'is_active' => true,
            ]);
            // No usable password: the welcome email carries a link to set one.
            $user->password = Str::random(48);
            $user->save();
            $user->assignRole(Roles::SUPER_ADMIN);

            return $user;
        });

        activity('security')->performedOn($user)->causedBy($creator)->event('super-admin-created')
            ->log('Created a Super Administrator account for '.$user->name.' <'.$user->email.'>');

        $user->sendEmailVerificationNotification();
        $user->notify(new StaffAccountCreated($user));

        Notification::send(
            User::query()->where('is_active', true)->whereKeyNot($user->id)
                ->whereHas('roles', fn ($q) => $q->whereIn('name', [Roles::SUPER_ADMIN, Roles::CEO, Roles::MANAGING_DIRECTOR]))
                ->get(),
            new SystemAdministratorCreated($user->name, $user->email, $creator->name),
        );

        return redirect()->route('admin.system-administrators.index')
            ->with('success', "Super Administrator account created for {$user->name}. They have been emailed a link to choose a password; the CEO and Managing Director have been told.");
    }
}
