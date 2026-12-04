<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use Illuminate\Http\Request;

class AdminAuditService
{
    public function record(
        AdminUser $admin,
        string $action,
        ?string $targetType = null,
        int|string|null $targetId = null,
        array $meta = [],
        ?Request $request = null,
    ): AdminAuditLog {
        return AdminAuditLog::query()->create([
            'admin_user_id' => $admin->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId !== null ? (string) $targetId : null,
            'meta' => $meta === [] ? null : $meta,
            'ip_address' => $request?->ip(),
            'created_at' => now(),
        ]);
    }
}
