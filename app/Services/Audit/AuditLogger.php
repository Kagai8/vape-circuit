<?php

namespace App\Services\Audit;

use App\Models\AdminActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(
        Request $request,
        string $action,
        string $summary,
        ?Model $subject = null,
        array $properties = [],
    ): AdminActivityLog {
        $request->attributes->set('audit_logged', true);

        return AdminActivityLog::query()->create([
            'user_id' => $request->user()?->id,
            'action' => $action,
            'summary' => mb_strimwidth($summary, 0, 255, '…'),
            'subject_type' => $subject !== null ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'properties' => $properties === [] ? null : $this->sanitize($properties),
            'ip_address' => $request->ip(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function sanitize(array $values, int $depth = 0): array
    {
        $clean = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match('/(password|secret|token|api_key|authorization|_token|_method)/i', $key) === 1) {
                continue;
            }

            if ($depth >= 6) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitize(array_slice($value, 0, 40, true), $depth + 1);
            } elseif (is_scalar($value) || $value === null) {
                $clean[$key] = is_string($value) ? mb_strimwidth($value, 0, 300, '…') : $value;
            }
        }

        return $clean;
    }
}
