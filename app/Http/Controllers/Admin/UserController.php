<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /** Gate the whole controller to admins. */
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);

        $users = User::query()
            ->withCount('targets')
            ->orderBy('created_at')
            ->paginate(30);

        return view('admin.users.index', compact('users'));
    }

    public function updateRole(Request $request, User $user)
    {
        $this->authorizeAdmin($request);

        // Never let an admin lock themselves out of admin.
        if ($user->id === $request->user()->id) {
            return back()->with('status', 'You cannot change your own role.');
        }

        $data = $request->validate(['role' => ['required', 'in:admin,operator']]);
        $user->update($data);

        return back()->with('status', "{$user->name} is now {$user->role}.");
    }

    public function destroy(Request $request, User $user)
    {
        $this->authorizeAdmin($request);

        if ($user->id === $request->user()->id) {
            return back()->with('status', 'You cannot delete your own account.');
        }

        $name = $user->name;
        $user->delete(); // their targets are detached (user_id nulled) and drop out of view

        return back()->with('status', "Account “{$name}” removed.");
    }
}
