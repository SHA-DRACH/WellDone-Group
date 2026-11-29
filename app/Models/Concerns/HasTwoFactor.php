<?php

namespace App\Models\Concerns;

use App\Support\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Two-step sign-in: a password, then a code from an authenticator app.
 *
 * The secret is encrypted at rest. Recovery codes are stored as hashes, each
 * one works once, and they are shown to the person only when created.
 */
trait HasTwoFactor
{
    public const TWO_FACTOR_SESSION = 'two_factor.passed_by';

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    /** Everyone with a job to do here, as opposed to a registered visitor. */
    public function mustUseTwoFactor(): bool
    {
        return (bool) config('security.staff_two_factor') && ! $this->isClient();
    }

    public function beginTwoFactor(): string
    {
        $secret = Totp::secret();

        $this->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
        ])->saveQuietly();

        return $secret;
    }

    /** @return array<int, string>|null the recovery codes, or null when the code was wrong */
    public function confirmTwoFactor(string $code): ?array
    {
        $step = filled($this->two_factor_secret) ? Totp::verify($this->two_factor_secret, $code) : null;

        if ($step === null) {
            return null;
        }

        $this->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step])->saveQuietly();

        return $this->replaceRecoveryCodes();
    }

    /** @return array<int, string> */
    public function replaceRecoveryCodes(): array
    {
        $codes = collect(range(1, 8))
            ->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))
            ->all();

        $this->forceFill([
            'two_factor_recovery_codes' => array_map(fn (string $c) => Hash::make($c), $codes),
        ])->saveQuietly();

        return $codes;
    }

    /**
     * Check a code from the app, or use up a recovery code. The row is locked
     * so two requests sent together cannot both spend the same code.
     */
    public function passesTwoFactor(string $input): bool
    {
        $input = Str::lower(trim($input));
        $digits = preg_replace('/\s+/', '', $input);

        return DB::transaction(function () use ($input, $digits): bool {
            $user = static::query()->lockForUpdate()->findOrFail($this->getKey());

            if (preg_match('/^\d{6}$/', $digits)) {
                $step = Totp::verify($user->two_factor_secret, $digits, $user->two_factor_last_step);

                if ($step === null) {
                    return false;
                }

                $user->forceFill(['two_factor_last_step' => $step])->saveQuietly();

                return true;
            }

            $codes = $user->two_factor_recovery_codes ?? [];

            foreach ($codes as $i => $hash) {
                if (Hash::check($input, $hash)) {
                    unset($codes[$i]);
                    $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->saveQuietly();

                    return true;
                }
            }

            return false;
        });
    }

    public function clearTwoFactor(): void
    {
        $this->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->saveQuietly();
    }
}
