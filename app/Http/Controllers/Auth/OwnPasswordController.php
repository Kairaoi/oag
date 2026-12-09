<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Rules\OwnPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class OwnPasswordController extends Controller
{
    public function edit(Request $request)
    {
        return view('auth.own-password', ['forced' => $request->user()->needsNewPassword(), 'expired' => session()->has('password_expired')]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $request->validate([
            // Not asked again straight after signing in.
            'current_password' => $user->needsNewPassword() ? 'nullable' : 'required|current_password',
            'password' => ['required', 'string', 'min:10', 'max:72', 'confirmed', new OwnPassword($user)],
        ], [
            'current_password.*' => 'This is not the password you have now.',
            'password.min' => 'Use at least 10 characters.',
            'password.confirmed' => 'The two passwords are not the same.',
        ]);

        $user->setOwnPassword($request->input('password'));
        $request->session()->regenerate();
        Log::info('Own password chosen', ['user_id' => $user->id]);

        return redirect()->intended(RouteServiceProvider::HOME)->with('success', 'Your new password is saved. Do not share it with anyone.');
    }
}
