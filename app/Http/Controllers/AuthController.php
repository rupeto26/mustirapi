<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $r)
    {
        $data = $r->validate(['username' => 'required|string|max:100', 'password' => 'required|string']);
        $data['username'] = strtolower(trim($data['username']));
        $key = 'login:'.hash('sha256', $data['username'].'|'.$r->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.'], 429);
        }
        if (! Auth::attempt([...$data, 'active' => true])) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['username' => 'Username atau kata sandi tidak sesuai, atau akun tidak aktif.']);
        }
        RateLimiter::clear($key);
        $r->session()->regenerate();
        $r->session()->put('password_hash_web', $r->user()->getAuthPassword());
        AuditLog::record('login', $r->user(), 'Masuk ke aplikasi');

        return $this->me($r);
    }

    public function me(Request $r)
    {
        return response()->json(['user' => $r->user(), 'permissions' => $r->user()->permissions(), 'csrf_token' => csrf_token()]);
    }

    public function logout(Request $r)
    {
        AuditLog::record('logout', $r->user(), 'Keluar dari aplikasi');
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return response()->json(['message' => 'Anda telah keluar.', 'csrf_token' => csrf_token()]);
    }

    public function profile(Request $r)
    {
        $data = $r->validate(['name' => 'sometimes|required|string|max:255', 'unit' => 'sometimes|nullable|string|max:255', 'current_password' => ['nullable', 'required_with:password', 'current_password'], 'password' => ['nullable', 'confirmed', Password::min(12)->letters()->numbers()]], ['current_password.current_password' => 'Kata sandi saat ini tidak sesuai.', 'current_password.required_with' => 'Masukkan kata sandi saat ini untuk mengganti kata sandi.', 'password.confirmed' => 'Konfirmasi kata sandi baru tidak sama.']);
        unset($data['current_password']);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $changedPassword = isset($data['password']);
        DB::transaction(function () use ($r, $data, $changedPassword) {
            $r->user()->update($data);
            AuditLog::record($changedPassword ? 'profile.password' : 'profile.update', $r->user(), $changedPassword ? 'Mengubah kata sandi' : 'Mengubah profil pribadi');
        });
        $r->session()->regenerate();

        return $this->me($r);
    }

    public function avatar(Request $r)
    {
        $r->validate(['avatar' => ['required', 'file', 'max:'.config('mustirapi.max_avatar_kb'), 'extensions:jpg,jpeg,png,webp', 'mimes:jpg,jpeg,png,webp', 'dimensions:min_width=64,min_height=64,max_width=4096,max_height=4096']]);
        $file = $r->file('avatar');
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$file->getMimeType()] ?? null;
        if (! $ext) {
            throw ValidationException::withMessages(['avatar' => 'Isi berkas bukan gambar JPG, PNG, atau WEBP yang sah.']);
        }
        $user = $r->user();
        $previous = $user->avatar_path;
        $path = 'avatars/'.Str::uuid().'.'.$ext;
        if (! Storage::disk('archives')->putFileAs('avatars', $file, basename($path))) {
            throw new \RuntimeException('Penyimpanan foto profil gagal.');
        }
        try {
            DB::transaction(function () use ($user, $path) {
                $user->forceFill(['avatar_path' => $path])->save();
                AuditLog::record('profile.avatar', $user, 'Mengubah foto profil');
            });
        } catch (\Throwable $e) {
            Storage::disk('archives')->delete($path);
            throw $e;
        }
        if ($previous) {
            Storage::disk('archives')->delete($previous);
        }

        return $this->me($r);
    }

    public function destroyAvatar(Request $r)
    {
        $user = $r->user();
        if ($previous = $user->avatar_path) {
            DB::transaction(function () use ($user) {
                $user->forceFill(['avatar_path' => null])->save();
                AuditLog::record('profile.avatar', $user, 'Menghapus foto profil');
            });
            Storage::disk('archives')->delete($previous);
        }

        return $this->me($r);
    }

    public function showAvatar(Request $r, int $id)
    {
        $user = User::findOrFail($id);
        abort_unless($user->avatar_path, 404, 'Foto profil tidak ditemukan.');
        $disk = Storage::disk('archives');
        abort_unless($disk->exists($user->avatar_path), 404, 'Foto profil tidak ditemukan.');

        return $disk->response($user->avatar_path, 'avatar-'.$user->id.'.'.pathinfo($user->avatar_path, PATHINFO_EXTENSION), ['Content-Type' => $disk->mimeType($user->avatar_path), 'Cache-Control' => 'private, max-age=604800', 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }
}
