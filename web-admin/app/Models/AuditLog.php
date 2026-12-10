<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class AuditLog extends Model
{
    const UPDATED_AT = null;

    protected $table = 'audit_logs';

    private const SENSITIVE_KEYS = [
        'password',
        'new_password',
        'password_hash',
        'access_token',
        'refresh_token',
        'token',
        'secret',
    ];

    protected $fillable = [
        'user_id',
        'username',
        'user_role',
        'module',
        'action',
        'description',
        'subject_id',
        'subject_type',
        'properties',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'properties' => 'array',
    ];

    private static function sanitizeProperties(array $props): array
    {
        $clean = [];
        foreach ($props as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                $clean[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $clean[$key] = self::sanitizeProperties($value);
            } else {
                $clean[$key] = $value;
            }
        }
        return $clean;
    }

    public static function record(
        string $module,
        string $action,
        string $description,
        array $properties = [],
        ?int $subjectId = null,
        ?string $subjectType = null
    ): void {
        try {
            $sessionUser = session('mybank_user');

            $userId   = is_array($sessionUser) ? ($sessionUser['id'] ?? null) : null;
            $username = is_array($sessionUser) ? ($sessionUser['username'] ?? 'sistema') : 'sistema';
            $userRole = is_array($sessionUser) ? ($sessionUser['role'] ?? 'USER') : 'USER';

            $sanitized = !empty($properties) ? self::sanitizeProperties($properties) : null;

            static::create([
                'user_id'      => $userId,
                'username'     => $username,
                'user_role'    => $userRole,
                'module'       => $module,
                'action'       => $action,
                'description'  => $description,
                'subject_id'   => $subjectId,
                'subject_type' => $subjectType,
                'properties'   => $sanitized,
                'ip_address'   => request()->ip(),
                'user_agent'   => request()->userAgent(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('AuditLog::record falló: ' . $e->getMessage());
        }
    }

    public function scopeForModule($query, string $module)
    {
        return $query->where('module', $module);
    }

    public function scopeByUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }
}
