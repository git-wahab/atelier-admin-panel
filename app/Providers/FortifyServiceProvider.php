<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        $this->authenticateOnlyActiveStaff();
        $this->wordTheFirstOneAsAnInvitation();
        $this->registerViews();
        $this->registerRateLimiters();
    }

    /**
     * An invitation and a password reset are the same email, because they are
     * the same link: the staff screen creates the account with a password
     * nobody is told and sends this.
     *
     * Only the words differ, and only for somebody who has never signed in.
     * Laravel's default tells them a password reset was requested for their
     * account — something they did not do, on an account they have not heard
     * of, which is exactly what a phishing email looks like.
     */
    private function wordTheFirstOneAsAnInvitation(): void
    {
        ResetPassword::toMailUsing(function (User $user, string $token) {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], absolute: false));

            $brand = Setting::value('brand_name', config('app.name'));
            $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            if ($user->last_signed_in_at !== null) {
                return (new MailMessage)
                    ->subject('Reset your '.$brand.' admin password')
                    ->greeting('Hello '.$user->name.',')
                    ->line('Somebody asked to reset the password on your '.$brand.' admin account.')
                    ->action('Choose a new password', $url)
                    ->line('The link lasts '.$minutes.' minutes.')
                    ->line('If it was not you, nothing has changed and you can ignore this.');
            }

            return (new MailMessage)
                ->subject('Your '.$brand.' admin account')
                ->greeting('Hello '.$user->name.',')
                ->line('You have been given an account on the '.$brand.' admin panel. '
                    .'Choose a password and it is yours — nobody else has ever known one for it.')
                ->action('Set your password', $url)
                ->line('The link lasts '.$minutes.' minutes. If it has expired by the time you read this, '
                    .'“Forgotten your password?” on the sign-in page sends a new one.')
                ->line('If you were not expecting this, ignore it: the account cannot be signed in to '
                    .'until somebody follows that link.');
        });
    }

    /**
     * `is_active = false` blocks sign-in while keeping the account's history, so
     * a departing staff member is deactivated rather than deleted and their
     * name survives on the records they touched.
     *
     * Returning null for a deactivated account gives the same generic failure as
     * a wrong password. Saying "this account is disabled" would confirm the
     * address exists, which is the one thing an unauthenticated caller should
     * not learn.
     */
    private function authenticateOnlyActiveStaff(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()
                ->where('email', (string) $request->input(Fortify::username()))
                ->first();

            if ($user === null || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            return $user->isActive() ? $user : null;
        });
    }

    private function registerViews(): void
    {
        Fortify::loginView(fn () => view('auth.login'));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.reset-password', ['request' => $request]));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));
    }

    private function registerRateLimiters(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(
                Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip()
            );

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }
}
