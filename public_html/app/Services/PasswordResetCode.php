<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Six-digit password reset codes. The limits are per account and kept in the database: the address of
 * the visitor can be faked, and the cache is emptied whenever a product or a setting is saved.
 */
class PasswordResetCode
{
    private const TABLE = 'password_reset_codes';
    private const MINUTES = 15;
    private const TRIES = 5;
    private const CODES_PER_HOUR = 5;

    /** A new code, also put in users.verification_code where the mail and SMS texts read it. Null when too many were sent. */
    public static function issue(User $user): ?string
    {
        return DB::transaction(function () use ($user) {
            DB::table(self::TABLE)->insertOrIgnore(['user_id' => $user->id, 'counted_from' => now()]);
            $row = DB::table(self::TABLE)->where('user_id', $user->id)->lockForUpdate()->first();

            $newHour = now()->subHour()->gte($row->counted_from);
            if (!$newHour && $row->sent >= self::CODES_PER_HOUR) {
                return null;
            }

            $code = (string) random_int(100000, 999999);
            DB::table(self::TABLE)->where('user_id', $user->id)->update([
                'code_hash' => self::hash($user, $code),
                'expires_at' => now()->addMinutes(self::MINUTES),
                'tries' => 0,
                'sent' => $newHour ? 1 : $row->sent + 1,
                'counted_from' => $newHour ? now() : $row->counted_from,
            ]);
            $user->verification_code = $code;
            $user->save();

            return $code;
        });
    }

    /** True once for the right code. Every call counts as a try, so check the rest of the form first. */
    public static function accept(User $user, string $code): bool
    {
        // one statement each, so that simultaneous requests cannot share a try or a code
        $counted = DB::table(self::TABLE)->where('user_id', $user->id)->where('expires_at', '>', now())
            ->where('tries', '<', self::TRIES)->increment('tries');

        return $counted === 1 && DB::table(self::TABLE)->where('user_id', $user->id)
            ->where('code_hash', self::hash($user, $code))->update(['code_hash' => null, 'expires_at' => null]) === 1;
    }

    private static function hash(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id . '|' . $code, (string) config('app.key'));
    }
}
