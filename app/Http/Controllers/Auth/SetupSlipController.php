<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Mfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Paper slips with each person's MFA setup code, for the administrator to print
 * and hand out. The codes are kept only in the administrator's own sign-in,
 * until they say the slips are printed.
 */
class SetupSlipController extends Controller
{
    private const KEY = 'mfa_slips';

    /** @param array<int, string> $codes setup codes by user id */
    public static function keep(array $codes): void
    {
        session()->put(self::KEY, Crypt::encrypt($codes + self::kept()));
    }

    private static function kept(): array
    {
        $kept = session()->get(self::KEY);

        return $kept ? Crypt::decrypt($kept) : [];
    }

    public function show(Request $request)
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        $codes = self::kept();
        // Not for anyone who has finished, has a newer code, or is blocked.
        $users = User::whereKey(array_keys($codes))->whereNull('blocked_at')->orderBy('name')->get()
            ->filter(fn (User $user) => Mfa::isSetupCode($user, $codes[$user->id]));

        return response()->view('auth.mfa.slips', compact('users', 'codes'))->header('Cache-Control', 'no-store');
    }

    public function done(Request $request)
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        $request->session()->forget(self::KEY);

        return redirect()->route('filament.admin.resources.users.index');
    }
}
