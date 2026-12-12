<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\Workspaces\CreateWorkspaceAction;
use App\Services\Workspaces\WorkspaceMemberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Register a new user, give them a personal workspace and return a token.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        /** @var array{name: string, email: string, password: string} $data */
        $data = $request->validated();

        [$user, $token] = DB::transaction(function () use ($data): array {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'password' => Hash::make($data['password']),
            ]);

            app(CreateWorkspaceAction::class)->execute($user, [
                'name' => "{$user->name}'s Workspace",
            ]);

            $memberService = app(WorkspaceMemberService::class);
            $invitations = WorkspaceInvitation::query()
                ->with('workspace')
                ->where('email', $user->email)
                ->whereNull('accepted_at')
                ->get();

            foreach ($invitations as $invitation) {
                $memberService->add($invitation->workspace, $user, $invitation->role);
                $invitation->update(['accepted_at' => Carbon::now()]);
            }

            return [$user, $user->createToken('spa')->plainTextToken];
        });

        $user->load(['workspaces.memberships' => fn ($query) => $query->where('user_id', $user->id)]);
        $user->workspaces->each(function (Workspace $workspace) use ($user): void {
            $workspace->setAttribute('current_user_role', $workspace->roleFor($user)?->value);
        });

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ], 201);
    }

    /**
     * Authenticate with email and password and return a Sanctum token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        /** @var array{email: string, password: string, device_name?: string} $data */
        $data = $request->validated();

        if (! Auth::attempt([
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
        ], false)) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        /** @var User $user */
        $user = Auth::user();

        $token = $user->createToken($data['device_name'] ?? 'spa')->plainTextToken;

        $user->load(['workspaces.memberships' => fn ($query) => $query->where('user_id', $user->id)]);

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Return the authenticated user with their workspaces.
     */
    public function user(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        $user->load(['workspaces.memberships' => fn ($query) => $query->where('user_id', $user->id)]);

        return new UserResource($user);
    }

    /**
     * Revoke the token used by the current request.
     */
    public function logout(Request $request): JsonResponse
    {
        $plainTextToken = $request->bearerToken();

        if ($plainTextToken !== null) {
            PersonalAccessToken::findToken($plainTextToken)?->delete();
        }

        return response()->json([
            'message' => 'Logged out.',
        ]);
    }
}
