<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class AuthController extends Controller
{
    public function halLogin(){ return view('auth.login'); }
    public function login(Request $request){
        $credentials = $request->validate(['username'=>['required','string','max:50'],'password'=>['required','string','max:255']]);
        if (Auth::attempt([
            ...$credentials,
            'status' => 'aktif',
            fn ($query) => $query->whereIn(
                'role', ['admin', 'guru', 'mitra']
            ),
        ], $request->boolean('remember'))) {
            $request->session()->regenerate();

            return redirect()->route('dashboard');
        }
        
        return back()
        ->withErrors(['username' => 'Username atau password salah, atau akun tidak aktif.'])
        ->onlyInput('username');
    }
    public function logout(Request $request){
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
