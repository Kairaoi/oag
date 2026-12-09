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
        return $request->user()->must_change_password ? view('auth.own-password') : redirect(RouteServiceProvider::HOME);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        if (! $user->must_change_password) {
            return redirect(RouteServiceProvider::HOME);
        }
        $request->validate(['password' => ['required', 'string', 'min:10', 'max:72', 'confirmed', new OwnPassword($user)]], [
            'password.min' => 'Use at least 10 characters.',
            'password.confirmed' => 'The two passwords are not the same.',
        ]);

        $user->setOwnPassword($request->input('password'));
        $request->session()->regenerate();
        Log::info('Own password chosen', ['user_id' => $user->id]);

        return redirect()->intended(RouteServiceProvider::HOME)->with('success', 'Your new password is saved. Do not share it with anyone.');
    }
}
