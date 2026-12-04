<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-factor sign-in with authenticator-app codes (ADR-37). The only place that sets up, checks, resets or turns
 * off a user's second factor. Callers check who may do it first (the controllers, and the reset-two-factor gate).
 */
class TwoFactor
{
    public const RECOVERY_CODE_COUNT = 8;

    /**
     * Codes from one 30-second step either side of now are accepted, for phones whose clocks drift.
     */
    public const WINDOW = 1;

    public function __construct(private readonly Google2FA $google2fa) {}

    /**
     * Start setting up: a new secret, not in use until the user confirms it with a code from their app.
     */
    public function begin(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => $this->google2fa->generateSecretKey(32),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_step' => null,
        ])->save();
    }

    /**
     * Confirm setup with a code from the app. Returns the plain recovery codes to show once, or null when the code
     * is wrong or setup wasn't started.
     *
     * @return list<string>|null
     */
    public function confirm(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || $user->hasTwoFactorEnabled() || ! $this->verifyCode($user, $code)) {
            return null;
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->replaceRecoveryCodes($user);
    }

    /**
     * Whether the code from the app is right. Each time step is accepted once, so a code seen over someone's
     * shoulder can't be used again.
     */
    public function verifyCode(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);

        if ($user->two_factor_secret === null || preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        // Locked, so two requests with the same code can't both pass.
        return DB::transaction(function () use ($user, $code): bool {
            $lastUsedStep = User::query()->whereKey($user->getKey())->lockForUpdate()->value('two_factor_last_used_step');

            $step = $this->google2fa->verifyKeyNewer($user->two_factor_secret, $code, $lastUsedStep ?? 0, self::WINDOW);

            if ($step === false || $step === true) {
                return false;
            }

            $user->forceFill(['two_factor_last_used_step' => $step])->save();

            return true;
        });
    }

    /**
     * Whether the recovery code is one of the user's unused ones. A code that matches is used up.
     */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $hash = $this->hashRecoveryCode($code);

        return DB::transaction(function () use ($user, $hash): bool {
            $user->refresh();
            $hashes = $user->two_factor_recovery_codes ?? [];
            $remaining = array_values(array_filter($hashes, fn (string $stored): bool => ! hash_equals($stored, $hash)));

            if (! $user->hasTwoFactorEnabled() || count($remaining) === count($hashes)) {
                return false;
            }

            $user->forceFill(['two_factor_recovery_codes' => $remaining])->save();

            return true;
        });
    }

    /**
     * New recovery codes in place of the old ones. Returns the plain codes to show once; only hashes are kept.
     *
     * @return list<string>
     */
    public function replaceRecoveryCodes(User $user): array
    {
        $codes = collect(range(1, self::RECOVERY_CODE_COUNT))
            ->map(fn (): string => Str::lower(Str::random(5).'-'.Str::random(5)))
            ->all();

        $user->forceFill([
            'two_factor_recovery_codes' => array_map($this->hashRecoveryCode(...), $codes),
        ])->save();

        return $codes;
    }

    /**
     * Turn off the user's second factor and end their sessions everywhere except, when given, the current one.
     * Used when a user turns it off themselves and when an administrator resets it.
     */
    public function remove(User $user, ?string $keepSessionId = null): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_step' => null,
        ])->setRememberToken(Str::random(60));
        $user->save();

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->when($keepSessionId !== null, fn ($query) => $query->where('id', '!=', $keepSessionId))
            ->delete();
    }

    /**
     * An administrator resets someone else's second factor: removed, signed out everywhere, and logged.
     */
    public function reset(User $user, User $resetBy): void
    {
        $this->remove($user);

        Log::info('Two-factor authentication reset.', ['user_id' => $user->getKey(), 'reset_by' => $resetBy->getKey()]);
    }

    /**
     * The QR code an authenticator app scans to add the account, as SVG (the PHP container has no GD, KN-23).
     */
    public function qrCodeSvg(User $user): string
    {
        $url = $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, (string) $user->two_factor_secret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd));

        return $writer->writeString($url);
    }

    private function hashRecoveryCode(string $code): string
    {
        return hash('sha256', Str::lower(trim($code)));
    }
}
