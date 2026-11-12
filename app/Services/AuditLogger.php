<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Append-only audit trail for security-relevant and administrative actions.
 *
 * Usage: app(AuditLogger::class)->log('user.role_changed', $user, ['role' => 'requester'], ['role' => 'mis_staff']);
 */
class AuditLogger
{
    /** Attributes that must never be written to the audit trail. */
    private const REDACTED = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    public function __construct(private readonly Request $request) {}

    public function log(
        string $event,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        ?User $actor = null,
        string $source = 'web',
    ): AuditLog {
        $actor ??= $this->request->user();

        $log = new AuditLog;
        $log->forceFill([
            'user_id' => $actor?->getKey(),
            'event' => $event,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $old === null ? null : Arr::except($old, self::REDACTED),
            'new_values' => $new === null ? null : Arr::except($new, self::REDACTED),
            'ip_address' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 490, ''),
            'source' => $source,
            'created_at' => now(),
        ])->save();

        return $log;
    }

    /**
     * Log only the attributes that actually changed on a model that was just saved.
     */
    public function logChanges(string $event, Model $subject, ?User $actor = null): ?AuditLog
    {
        $changes = Arr::except($subject->getChanges(), ['updated_at', ...self::REDACTED]);

        if ($changes === []) {
            return null;
        }

        // After save(), getOriginal() is already synced; getPrevious() holds pre-save values.
        $old = Arr::only($subject->getPrevious(), array_keys($changes));

        return $this->log($event, $subject, $this->normalize($old), $this->normalize($changes), $actor);
    }

    /** Convert enums / dates to scalars so they serialize cleanly. */
    private function normalize(array $values): array
    {
        return array_map(fn ($v) => match (true) {
            $v instanceof \BackedEnum => $v->value,
            $v instanceof \DateTimeInterface => $v->format('Y-m-d H:i:s'),
            default => $v,
        }, $values);
    }
}
