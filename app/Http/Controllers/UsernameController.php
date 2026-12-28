<?php

namespace App\Http\Controllers;

use App\Support\Usernames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Checks a username while the person types it, and suggests free ones
 * from their name.
 */
class UsernameController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['nullable', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $username = strtolower(trim($data['username'] ?? ''));
        $valid = Usernames::isValid($username);

        return response()->json([
            'username' => $username,
            'valid' => $valid,
            'available' => $valid && ! Usernames::isTaken($username),
            'suggestions' => filled($data['name'] ?? null) ? Usernames::suggest($data['name']) : [],
        ]);
    }
}
