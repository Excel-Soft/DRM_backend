<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SetTarget;
use App\Models\Target;
use App\Models\UserProfile;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class TargetSetController extends Controller
{
    /**
     * Get data required for the Assignment Forms
     * (Roles, Users, and Available Targets)
     */
    public function getFormData()
    {
        $roles = Role::all();
        $users = UserProfile::all();
        
        // Group users by role
        $usersByRole = [];
        foreach ($roles as $role) {
            $usersByRole[$role->id] = [
                'role_id' => $role->id,
                'role_name' => $role->name,
                'users' => []
            ];
        }

        foreach ($users as $user) {
            $roleIds = array_filter(explode(',', $user->roleId)); // webxl_user has 'roleId' instead of 'role_id'
            foreach ($roleIds as $rId) {
                if (isset($usersByRole[$rId])) {
                    $usersByRole[$rId]['users'][] = [
                        'user_id' => $user->user_id,
                        'name' => $user->name,
                    ];
                }
            }
        }

        $availableTargets = Target::where('type', 'new')
            ->orderBy('terget_id', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'roles' => array_values($usersByRole), // for User tab (grouped by role)
                'roles_list' => $roles, // for Role tab
                'targets' => $availableTargets,
            ]
        ]);
    }

    /**
     * Get list of currently assigned targets for the table
     */
    public function index(Request $request)
    {
        // Old logic: SELECT * FROM webxl_setterget WHERE start_date <= '$start_Q' AND end_date >='$end_Q'
        // Let's just return recent assignments or match the old logic
        $date = Carbon::now();
        $startQ = $date->copy()->startOfMonth()->format('Y-m-d');
        $endQ = $date->copy()->endOfMonth()->format('Y-m-d');

        $assigned = SetTarget::with(['user', 'target'])
            ->orderBy('id', 'desc')
            ->get();

        $formatted = $assigned->map(function ($item) {
            $tName = 'Other';
            if ($item->terget_cat == 1) $tName = 'AB New Terget';
            if ($item->terget_cat == 2) $tName = 'Renewer Terget';
            if ($item->terget_cat == 3) $tName = 'VAS';
            if ($item->terget_cat == 5) $tName = 'Team';
            if ($item->terget_cat == 6) $tName = 'Project Target';
            if ($item->terget_cat == 7) $tName = 'Product Posting';

            $t = $item->target;
            
            $conversion = $t ? floatval($t->conversion) : 0;
            $vas = $t ? floatval($t->vas) : 0;
            $kwa = $t ? floatval($t->kwa) : 0;
            $reward = $t ? floatval($t->reward) : 0;
            $total = $conversion + $vas + $kwa + $reward;

            return [
                'id' => $item->id,
                'user_name' => $item->user ? ucfirst($item->user->name) : 'Unknown',
                'target_name' => $t ? ucfirst($t->terget_name) : 'Unknown',
                'category' => $tName,
                'target_num' => $item->target_num,
                'price' => $t ? $t->price : 0,
                'bonus' => $t ? $t->conversion . ($t->bonus == 1 ? '%' : '') : 0,
                'vas' => $vas,
                'kwa' => $kwa,
                'reward' => $reward,
                'total' => $total,
                'start_date' => $item->start_date,
                'end_date' => $item->end_date,
                'sign_date' => $item->singDate,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $formatted
        ]);
    }

    /**
     * Assign targets to a User
     */
    public function assignUser(Request $request)
    {
        $userId = $request->input('user_id');
        $targets = $request->input('targets', []);
        $now = Carbon::now()->toDateTimeString();

        foreach ($targets as $t) {
            SetTarget::create([
                'user_id' => $userId,
                'terget_id' => $t['target_id'],
                'terget_cat' => $t['category'],
                'target_num' => $t['number'],
                'start_date' => $t['start_date'],
                'end_date' => $t['end_date'],
                'singDate' => $now,
            ]);
        }

        return response()->json(['status' => 'success', 'message' => 'Target Set Successfully !']);
    }

    /**
     * Assign targets to all users in a Role
     */
    public function assignRole(Request $request)
    {
        $roleId = $request->input('role_id');
        $targets = $request->input('targets', []);
        $now = Carbon::now()->toDateTimeString();

        $users = UserProfile::all();
        $assignedCount = 0;

        foreach ($users as $user) {
            $roleIds = array_filter(explode(',', $user->roleId));
            if (in_array($roleId, $roleIds)) {
                foreach ($targets as $t) {
                    SetTarget::create([
                        'user_id' => $user->user_id,
                        'terget_id' => $t['target_id'],
                        'terget_cat' => $t['category'],
                        'target_num' => $t['number'],
                        'start_date' => $t['start_date'],
                        'end_date' => $t['end_date'],
                        'singDate' => $now,
                    ]);
                }
                $assignedCount++;
            }
        }

        return response()->json(['status' => 'success', 'message' => "Target Set Successfully for $assignedCount users!"]);
    }

    /**
     * Assign Same Target (Clone last month's targets to new date range)
     */
    public function assignSame(Request $request)
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $now = Carbon::now()->toDateTimeString();

        // Get the latest target assignment for each user based on the most recent end_date prior to new start_date
        // Or simply: copy all targets that ended in the past 30 days?
        // Let's copy all distinct recent targets for all users.
        
        // Find maximum end_date currently in the DB
        $maxEndDate = SetTarget::max('end_date');
        
        if (!$maxEndDate) {
             return response()->json(['status' => 'error', 'message' => 'No existing targets to clone.']);
        }

        // Fetch targets that were active in the last period (e.g. sharing the maxEndDate)
        $recentTargets = SetTarget::where('end_date', $maxEndDate)->get();
        
        if ($recentTargets->isEmpty()) {
             return response()->json(['status' => 'error', 'message' => 'No recent targets found to clone.']);
        }

        foreach ($recentTargets as $oldTarget) {
            SetTarget::create([
                'user_id' => $oldTarget->user_id,
                'terget_id' => $oldTarget->terget_id,
                'terget_cat' => $oldTarget->terget_cat,
                'target_num' => $oldTarget->target_num,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'singDate' => $now,
            ]);
        }

        return response()->json(['status' => 'success', 'message' => "Same Targets Copied Successfully!"]);
    }

    /**
     * Delete an assigned target
     */
    public function destroy($id)
    {
        SetTarget::where('id', $id)->delete();
        return response()->json(['status' => 'success', 'message' => 'Target Deleted']);
    }
}
