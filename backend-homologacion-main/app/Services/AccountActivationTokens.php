<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AccountActivationTokens
{
    public function create(User $user): string
    {
        $token = Str::random(64);
        DB::table('account_activation_tokens')->updateOrInsert(['user_id' => $user->id], ['token' => Hash::make($token), 'created_at' => now()]);

        return $token;
    }

    public function exists(User $user, string $token): bool
    {
        $hash = DB::table('account_activation_tokens')->where('user_id', $user->id)->value('token');

        return $hash !== null && Hash::check($token, $hash);
    }

    public function delete(User $user): void
    {
        DB::table('account_activation_tokens')->where('user_id', $user->id)->delete();
    }
}
