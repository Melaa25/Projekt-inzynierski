<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        $users = User::query()
            ->select(['id', 'name', 'login', 'email', 'role', 'created_at'])
            ->orderBy('name')
            ->get();

        return response()->json($users);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::in(User::ALLOWED_ROLES)],
        ]);

        $data['login'] = User::buildLoginFromName($data['name']);
        $data['must_change_password'] = true;

        $user = User::create($data);

        return response()->json($user->only(['id', 'name', 'login', 'email', 'role']), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:6'],
            'role' => ['sometimes', 'required', Rule::in(User::ALLOWED_ROLES)],
        ]);

        if (array_key_exists('name', $data)) {
            $data['login'] = User::buildLoginFromName($data['name'], $user->id);
        }

        if (array_key_exists('password', $data) && $data['password'] === null) {
            unset($data['password']);
        }

        $user->update($data);

        return response()->json($user->only(['id', 'name', 'login', 'email', 'role']));
    }

    public function destroy(User $user): JsonResponse
    {
        if (request()->user()?->id === $user->id) {
            return response()->json([
                'message' => 'Nie możesz usunąć własnego konta.'
            ], 422);
        }

        // Konto jest wycofywane, a nie kasowane - w historii ruchow zostaje
        // informacja, kto wykonal operacje. Tokeny usuwamy, zeby od razu
        // przestaly dzialac.
        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'message' => 'Konto zostało wycofane. Historia ruchów tego użytkownika została zachowana.',
        ]);
    }
}
