<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\Admin\AdminAuditService;
use Illuminate\Http\Request;

abstract class AdminBaseController extends Controller
{
    protected function admin(Request $request): AdminUser
    {
        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        return $admin;
    }

    protected function audit(Request $request, string $action, ?string $targetType = null, int|string|null $targetId = null, array $meta = []): void
    {
        app(AdminAuditService::class)->record(
            $this->admin($request),
            $action,
            $targetType,
            $targetId,
            $meta,
            $request,
        );
    }
}
