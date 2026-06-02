<?php

namespace App\Repositories\All\Auth;

use App\Models\UserManagement;
use App\Repositories\Base\BaseRepository;
use App\Services\Auth\LoginActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthRepository extends BaseRepository implements AuthInterface
{
    public function __construct(UserManagement $model)
    {
        parent::__construct($model);
    }

    public function login(array $credentials, ?Request $request = null): ?array
    {
        $request = $request ?? request();
        $logger = app(LoginActivityService::class);
        $email = $credentials['email'] ?? '';
        $user = $this->model->where('email', $email)->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            $logger->record(
                $request,
                false,
                $user?->id,
                $email,
                $user ? trim("{$user->first_name} {$user->last_name}") : null,
                $user?->role
            );
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if ($user->status !== 'active') {
            $logger->record(
                $request,
                false,
                $user->id,
                $user->email,
                trim("{$user->first_name} {$user->last_name}"),
                $user->role
            );

            return [
                'error' => true,
                'message' => 'Your account is not active',
                'status' => 403
            ];
        }

        $logger->record(
            $request,
            true,
            $user->id,
            $user->email,
            trim("{$user->first_name} {$user->last_name}"),
            $user->role
        );

        $token = $user->createToken('auth-token')->plainTextToken;

        // fetch role row from security_roles by role name (the user_managements.role column)
        $roleRow = DB::table('security_roles')->where('role', $user->role)->first();

        $sections = [];
        $areas = [];

        if ($roleRow) {
            if (!empty($roleRow->sections)) {
                $sections = array_values(array_filter(explode(';', $roleRow->sections)));
            }
            if (!empty($roleRow->areas)) {
                $areas = array_values(array_filter(explode(';', $roleRow->areas)));
            }
        }

        return [
            'user' => [
                'id' => $user->id,
                'email' => $user->email,
                'telephone' => $user->telephone,
                'role' => $user->role,
                'role_id' => $roleRow->id ?? null,
                'sections' => $sections,
                'areas' => $areas,
                'status' => $user->status,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
            ],
            'token' => $token
        ];
    }

    public function logout(UserManagement $user): bool
    {
        $user->tokens()->delete();
        return true;
    }
}