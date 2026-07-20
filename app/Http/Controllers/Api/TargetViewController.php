<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SetTarget;
use App\Models\UserProfile;
use App\Models\Role;

class TargetViewController extends Controller
{
    /**
     * Get data required for the Target View dropdown
     */
    public function getFormData()
    {
        $roles = Role::all();
        $users = UserProfile::all();
        
        $usersByRole = [];
        foreach ($roles as $role) {
            $usersByRole[$role->id] = [
                'role_id' => $role->id,
                'role_name' => $role->name,
                'users' => []
            ];
        }

        foreach ($users as $user) {
            $roleIds = array_filter(explode(',', $user->roleId));
            foreach ($roleIds as $rId) {
                if (isset($usersByRole[$rId])) {
                    $usersByRole[$rId]['users'][] = [
                        'user_id' => $user->user_id,
                        'name' => $user->name,
                    ];
                }
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'roles' => array_values($usersByRole)
            ]
        ]);
    }

    /**
     * Get personal and team targets for a specific user
     */
    public function show($userId)
    {
        // 1. Fetch Personal Targets
        $personalAssigned = SetTarget::with('target')
            ->where('user_id', $userId)
            ->orderBy('id', 'desc')
            ->get();

        $personalTargets = $this->formatTargets($personalAssigned);

        // 2. Fetch Team Targets
        // First find users who work under this user
        $subordinates = UserProfile::where('underWork', $userId)->get();
        $teamTargets = [];

        foreach ($subordinates as $sub) {
            $subAssigned = SetTarget::with('target')
                ->where('user_id', $sub->user_id)
                ->orderBy('id', 'desc')
                ->get();

            if ($subAssigned->count() > 0) {
                $teamTargets[] = [
                    'user_id' => $sub->user_id,
                    'user_name' => $sub->name,
                    'targets' => $this->formatTargets($subAssigned)
                ];
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'personal_targets' => $personalTargets,
                'team_targets' => $teamTargets
            ]
        ]);
    }

    /**
     * Helper to format targets uniformly
     */
    private function formatTargets($assignedTargets)
    {
        return $assignedTargets->map(function ($item) {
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
    }

    /**
     * Delete an assigned target (Shared functionality with Target Set, but included in old view)
     */
    public function destroyTarget($id)
    {
        SetTarget::where('id', $id)->delete();
        return response()->json(['status' => 'success', 'message' => 'Target Deleted']);
    }
}
