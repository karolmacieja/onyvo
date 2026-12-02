<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Mail\BrandedMail;
use App\Models\PanelUser;
use App\Services\Notifications\Messenger;
use App\Support\Hosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function form()
    {
        return view('panel.auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::guard('panel')->attempt(['email' => strtolower($data['email']), 'password' => $data['password'], 'blocked_at' => null], $request->boolean('remember'))) {
            return back()->withInput(['email' => $data['email']])->with('error', 'Nieprawidłowy e-mail lub hasło.');
        }
        $request->session()->regenerate();
        $user = Auth::guard('panel')->user();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended($user->isSuperAdmin() ? '/operator' : '/');
    }

    public function logout(Request $request)
    {
        Auth::guard('panel')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/logowanie');
    }

    public function forgotForm()
    {
        return view('panel.auth.forgot');
    }

    public function forgot(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::broker('panel_users')->sendResetLink(['email' => strtolower($request->input('email'))], function (PanelUser $user, string $token) {
            app(Messenger::class)->email($user->company, $user->email, new BrandedMail(
                $user->company, 'Reset hasła OVYLY', 'Ustaw nowe hasło', ['Link jest ważny 60 minut. Jeśli to nie Ty, zignoruj wiadomość.'],
                Hosts::url(Hosts::panel(), 'reset-hasla/'.$token.'?email='.urlencode($user->email)), 'Ustaw hasło'), 'password_reset');
        });

        return back()->with('ok', 'Jeśli konto istnieje, wysłaliśmy link do zmiany hasła.');
    }

    public function resetForm(string $token, Request $request)
    {
        return view('panel.auth.reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', 'min:10']]);
        $status = Password::broker('panel_users')->reset($data, function (PanelUser $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        });

        return $status === Password::PASSWORD_RESET
            ? redirect('/logowanie')->with('ok', 'Hasło zmienione. Zaloguj się.')
            : back()->with('error', 'Link wygasł lub jest nieprawidłowy.');
    }
}
