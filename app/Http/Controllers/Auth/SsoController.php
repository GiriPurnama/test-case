<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SsoController extends Controller
{
    public static function configured(): bool
    {
        return (string) config('services.oidc.client_id') !== ''
            && ((string) config('services.oidc.issuer') !== ''
                || (string) config('services.oidc.authorize_url') !== '');
    }

    public function redirect(Request $request): RedirectResponse
    {
        if (! self::configured()) {
            return redirect()->route('login')->withErrors(['email' => 'SSO belum dikonfigurasi oleh administrator.']);
        }

        $endpoints = $this->endpoints();
        $state = Str::random(40);
        $request->session()->put('sso.state', $state);

        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.oidc.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'scope' => config('services.oidc.scopes', 'openid profile email'),
            'state' => $state,
        ]);

        $authorizeUrl = $endpoints['authorize'];
        $authorizeUrl .= (str_contains($authorizeUrl, '?') ? '&' : '?').$query;

        return redirect()->away($authorizeUrl);
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! self::configured()) {
            return redirect()->route('login')->withErrors(['email' => 'SSO belum dikonfigurasi oleh administrator.']);
        }

        if ($request->filled('error')) {
            return redirect()->route('login')->withErrors(['email' => 'Login SSO dibatalkan atau ditolak.']);
        }

        $state = (string) $request->session()->pull('sso.state', '');

        if ($state === '' || ! hash_equals($state, (string) $request->query('state', ''))) {
            return redirect()->route('login')->withErrors(['email' => 'Sesi SSO tidak valid. Silakan coba lagi.']);
        }

        $code = (string) $request->query('code', '');

        if ($code === '') {
            return redirect()->route('login')->withErrors(['email' => 'Kode otorisasi SSO tidak ditemukan.']);
        }

        try {
            $endpoints = $this->endpoints();
            $redirectUri = $this->redirectUri();

            $tokenResponse = Http::asForm()->timeout(15)->post($endpoints['token'], [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
                'client_id' => config('services.oidc.client_id'),
                'client_secret' => config('services.oidc.client_secret'),
            ]);

            if ($tokenResponse->failed()) {
                throw new \RuntimeException('Token endpoint menolak kode otorisasi.');
            }

            $accessToken = (string) $tokenResponse->json('access_token', '');

            if ($accessToken === '') {
                throw new \RuntimeException('Access token SSO tidak ditemukan.');
            }

            $profile = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(15)
                ->get($endpoints['userinfo'])
                ->throw()
                ->json();

            $email = strtolower(trim((string) ($profile['email'] ?? '')));
            $sub = trim((string) ($profile['sub'] ?? ''));
            $verified = $profile['email_verified'] ?? $profile['email_verified_at'] ?? false;
            $isVerified = $verified === true || $verified === 1 || in_array(strtolower((string) $verified), ['true', '1', 'yes'], true);

            if ($email === '') {
                throw new \RuntimeException('Profil SSO tidak memuat email.');
            }

            if ($sub === '') {
                throw new \RuntimeException('Profil SSO tidak memuat identitas sub.');
            }

            if (! $isVerified) {
                throw new \RuntimeException('Email SSO belum terverifikasi.');
            }

            $name = trim((string) ($profile['name'] ?? $profile['preferred_username'] ?? strtok($email, '@')));

            // Utamakan pengikatan berdasarkan sub agar email yang sama tidak
            // bisa membajak akun milik identitas lain di penyedia SSO.
            $user = User::query()->where('sso_sub', $sub)->first();

            if (! $user) {
                $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

                if ($user) {
                    if ($user->sso_sub !== null && $user->sso_sub !== $sub) {
                        throw new \RuntimeException('Akun sudah terikat ke identitas SSO lain.');
                    }
                    $user->forceFill(['sso_sub' => $sub])->save();
                }
            }

            if (! $user) {
                $user = User::create([
                    'name' => $name ?: $email,
                    'email' => $email,
                    'sso_sub' => $sub,
                    'password' => Str::random(48),
                    'role' => User::ROLE_TESTER,
                    'is_active' => true,
                    'must_change_password' => false,
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();
            } elseif ($user->sso_sub !== $sub) {
                throw new \RuntimeException('Identitas SSO tidak cocok dengan akun.');
            }

            if (! $user->is_active) {
                LoginHistory::create([
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'ip_address' => $request->ip(),
                    'user_agent' => (string) $request->userAgent(),
                    'successful' => false,
                    'reason' => 'sso_inactive',
                ]);

                return redirect()->route('login')->withErrors(['email' => 'Akun Anda tidak aktif. Hubungi administrator.']);
            }

            if ($user->hasTwoFactorEnabled()) {
                Auth::logout();
                $request->session()->put('login.2fa.user_id', $user->id);
                $request->session()->put('login.2fa.remember', false);

                return redirect()->route('two-factor.challenge');
            }

            Auth::login($user);
            $request->session()->regenerate();

            LoginHistory::create([
                'user_id' => $user->id,
                'email' => $user->email,
                'ip_address' => $request->ip(),
                'user_agent' => (string) $request->userAgent(),
                'successful' => true,
                'reason' => 'sso',
            ]);

            return redirect()->intended(route('dashboard'));
        } catch (\Throwable $exception) {
            Log::warning('SSO callback gagal: '.$exception->getMessage());

            return redirect()->route('login')->withErrors(['email' => 'Login SSO gagal. Silakan coba lagi atau hubungi administrator.']);
        }
    }

    private function redirectUri(): string
    {
        return (string) (config('services.oidc.redirect') ?: route('auth.sso.callback'));
    }

    /**
     * @return array{authorize: string, token: string, userinfo: string}
     */
    private function endpoints(): array
    {
        $issuer = rtrim((string) config('services.oidc.issuer'), '/');
        $manual = [
            'authorize' => (string) config('services.oidc.authorize_url'),
            'token' => (string) config('services.oidc.token_url'),
            'userinfo' => (string) config('services.oidc.userinfo_url'),
        ];

        if ($manual['authorize'] !== '' && $manual['token'] !== '' && $manual['userinfo'] !== '') {
            return $manual;
        }

        $discovery = $issuer !== ''
            ? Cache::remember('oidc.discovery:'.sha1($issuer), now()->addHour(), function () use ($issuer) {
                $response = Http::acceptJson()->timeout(10)->get($issuer.'/.well-known/openid-configuration');

                return $response->successful() ? $response->json() : [];
            })
            : [];

        return [
            'authorize' => $manual['authorize'] ?: (string) ($discovery['authorization_endpoint'] ?? ''),
            'token' => $manual['token'] ?: (string) ($discovery['token_endpoint'] ?? ''),
            'userinfo' => $manual['userinfo'] ?: (string) ($discovery['userinfo_endpoint'] ?? ''),
        ];
    }
}
