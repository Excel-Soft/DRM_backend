<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Department;
use App\Models\UserProfile;
use Illuminate\Support\Facades\DB;

class PmsProjectAssignController extends Controller
{
    public function index()
    {
        $departments = Department::select('id', 'name', 'pms_managers', 'pms_ratio')->get();
        $users = UserProfile::select('user_id', 'name')->where('roleId', '!=', '')->get();

        // Prepare department managers formatted for frontend
        $departments->map(function ($department) use ($users) {
            $managerIds = explode(',', $department->pms_managers);
            $department->manager_details = $users->whereIn('user_id', $managerIds)->values();
            return $department;
        });

        return response()->json([
            'departments' => $departments,
            'users' => $users
        ]);
    }

    public function assignProject(Request $request)
    {
        $request->validate([
            'department_id' => 'required|integer',
            'user_list' => 'required|array',
            'ratio' => 'required|string|regex:/^(\d+(:\d+)+)?$/'
        ]);

        $department = Department::find($request->department_id);
        if (!$department) {
            return response()->json(['message' => 'Department not found'], 404);
        }

        $pmsManagers = implode(',', $request->user_list);

        $department->update([
            'pms_managers' => $pmsManagers,
            'pms_ratio' => $request->ratio
        ]);

        return response()->json(['message' => 'Project distribution successfully added!']);
    }
}
