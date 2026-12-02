<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SimulationAccountController extends Controller
{
    use PasswordValidationRules, ProfileValidationRules;

    public function index(): Response
    {
        return Inertia::render('admin/SimulationAccounts', [
            'accounts' => User::query()
                ->where('is_simulation', true)
                ->select(['id', 'name', 'email', 'created_at'])
                ->latest()
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }

        $validated = $request->validate([
            'name' => $this->nameRules(),
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'regex:/^syncdesk\\.[a-z0-9]+(?:[._+-][a-z0-9]+)*@gmail\\.com$/i',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
        ]);

        User::forceCreate([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'email_verified_at' => now(),
            'password' => $validated['password'],
            'phone_number' => '0000000000',
            'country' => 'Simulation',
            'province' => 'Simulation',
            'city' => 'Simulation',
            'district' => 'Simulation',
            'address' => 'Simulation account',
            'terms' => true,
            'platform_role' => 'user',
            'is_simulation' => true,
        ]);

        return to_route('admin.simulation-accounts.index')
            ->with('success', 'Simulation account created.');
    }

    public function impersonate(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->is_simulation, 404);

        $admin = $request->user();

        $request->session()->put([
            'impersonator_id' => $admin->id,
            'impersonator_name' => $admin->name,
            'simulation_mode' => true,
        ]);
        $request->session()->forget(['active_workspace_id', 'ghost_workspace_id']);

        Auth::login($user);
        $request->session()->regenerate();

        return to_route('dashboard')->with('success', "Switched to simulation account {$user->name}.");
    }

    public function destroy(User $user): RedirectResponse
    {
        abort_unless($user->is_simulation, 404);

        $user->delete();

        return back()->with('success', 'Simulation account deleted.');
    }
}
