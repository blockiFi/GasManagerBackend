<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditLog;
use Illuminate\Http\Request;

class AuditLogController extends AdminBaseController
{
    public function index(Request $request)
    {
        $q = AdminAuditLog::query()->with('adminUser');

        if ($action = $request->input('action')) {
            $q->where('action', 'like', "%{$action}%");
        }

        if ($adminId = $request->input('admin_user_id')) {
            $q->where('admin_user_id', $adminId);
        }

        $logs = $q->orderByDesc('created_at')->paginate(min(100, max(10, (int) $request->input('per_page', 30))));

        return response()->json(['code' => 200, 'data' => $logs]);
    }
}
