<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::query()
            ->realUsers()
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = $request->input('search');
                $query->where(fn ($q) => $q
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%"));
            })
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->where('status', $request->input('status'));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function show(User $user)
    {
        abort_if($user->isGuest(), 404);

        $user->load(['orders.product', 'orders.plan', 'orders.tool', 'subscriptions.product', 'subscriptions.plan', 'payments']);

        return view('admin.users.show', compact('user'));
    }

    /** Send a direct one-off email to this customer from the admin panel. */
    public function sendEmail(Request $request, User $user)
    {
        abort_if($user->isGuest(), 404);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        try {
            Mail::raw($data['message'], function ($mail) use ($user, $data) {
                $mail->to($user->email)->subject($data['subject']);
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Email was not sent: '.$e->getMessage());
        }

        \App\Models\ActivityLog::log('user_email_sent', 'User', $user->id, [
            'email' => $user->email,
            'subject' => $data['subject'],
        ]);

        return back()->with('success', 'Email sent to '.$user->email.'.');
    }

    /** Correct a user's name or email (e.g. a typo, or they lost the old address). */
    public function update(Request $request, User $user)
    {
        abort_if($user->isGuest(), 404);
        $this->authorize('update', $user);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $oldEmail = $user->email;
        $user->update($data);

        if ($oldEmail !== $user->email) {
            \App\Models\ActivityLog::log(
                'user_email_changed',
                'User',
                $user->id,
                ['from' => $oldEmail, 'to' => $user->email]
            );
        }

        return back()->with('success', 'User details updated.');
    }

    public function suspend(User $user)
    {
        $this->authorize('suspend', $user);

        $user->update(['status' => 'suspended']);

        \App\Models\ActivityLog::log(
            'user_suspended',
            'User',
            $user->id,
            ['email' => $user->email]
        );

        return back()->with('success', 'User suspended.');
    }

    public function activate(User $user)
    {
        $this->authorize('activate', $user);

        $user->update(['status' => 'active']);

        \App\Models\ActivityLog::log(
            'user_activated',
            'User',
            $user->id,
            ['email' => $user->email]
        );

        return back()->with('success', 'User activated.');
    }

    public function destroy(Request $request, User $user, DeletionService $deletionService)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        if ($user->is_admin) {
            return back()->with('error', 'Admin accounts cannot be deleted.');
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $deletionService->delete($user, $validated['reason']);

        return redirect()->route('admin.users.index')->with('success', 'User deleted.');
    }
}
