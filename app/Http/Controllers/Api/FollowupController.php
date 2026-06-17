<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\User;

class FollowupController extends Controller
{
    /**
     * Get accessible user IDs based on role
     */
    private function getAccessibleUserIds($user, $roleId)
    {
        $userId = (int) $user->user_id;
        $roleId = (int) $roleId;

        $allUsersRoles = [48, 14, 12];
        $specialAllAccess = ($userId === 54427 && $roleId === 2);
        
        if ($specialAllAccess) {
            $allUsersRoles[] = 2;
        }

        if (in_array($roleId, $allUsersRoles, true)) {
            return [
                'has_all_access' => true,
                'user_ids' => []
            ];
        }

        $userIds = [$userId];

        $managerRoles = [2, 27, 28, 29];
        if (in_array($roleId, $managerRoles, true)) {
            $teamIds = DB::table('webxl_user')
                ->where('underWork', $userId)
                ->pluck('user_id')
                ->map(fn($id) => (int)$id)
                ->toArray();
            
            $userIds = array_merge($userIds, $teamIds);
        }

        return [
            'has_all_access' => false,
            'user_ids' => array_unique($userIds)
        ];
    }

    /**
     * Get follow-up report data
     */
    public function getReport(Request $request)
    {
        $user = $request->user();
        $raw_role = $user->role_id;
        $roles = explode(',', $raw_role);
        
        $activeRoleHeader = $request->header('X-Active-Role');
        if ($activeRoleHeader && in_array($activeRoleHeader, $roles)) {
            $roleId = $activeRoleHeader;
        } else {
            $roleId = in_array('26', $roles) ? '26' : (in_array('25', $roles) ? '25' : $roles[0]);
        }

        $fromDate = $request->query('from_date', date('Y-m-d'));
        $toDate = $request->query('to_date', date('Y-m-d'));
        $serviceId = (int) $request->query('service_id', 0);
        $serviceType = $request->query('service_type', '');
        $grade = $request->query('grade', '');
        $search = $request->query('search', '');
        $personId = (int) $request->query('person_id', 0);
        
        // Pagination
        $start = (int) $request->query('start', 0);
        $length = (int) $request->query('length', 50);

        $fromDT = $fromDate . " 00:00:00";
        $toDT = $toDate . " 23:59:59";

        $access = $this->getAccessibleUserIds($user, $roleId);
        $hasAllAccess = $access['has_all_access'];
        $userIds = $access['user_ids'];

        if (!$hasAllAccess) {
            if ($personId > 0) {
                $userIds = [$personId];
            }
            if (empty($userIds)) {
                return response()->json([
                    'status' => 'success',
                    'recordsTotal' => 0,
                    'recordsFiltered' => 0,
                    'data' => []
                ]);
            }
        }

        $query = DB::table('webxl_follow_up_services as wfus')
            ->leftJoin('webxl_followup as wf', 'wfus.follow_up_id', '=', 'wf.id')
            ->leftJoin('webxl_company as wc', 'wf.com_id', '=', 'wc.id')
            ->leftJoin('webxl_attribute as wa', 'wfus.service_id', '=', 'wa.id')
            ->leftJoin('webxl_user as u', 'u.user_id', '=', 'wfus.manager_id')
            ->leftJoin('webxl_user as u2', 'u2.user_id', '=', 'wfus.hod_id')
            ->leftJoin('webxl_user as u3', 'u3.user_id', '=', 'wfus.sm_id')
            ->whereBetween('wfus.created_at', [$fromDT, $toDT])
            ->whereNotNull('wfus.follow_up_id');

        if (!$hasAllAccess) {
            $query->whereIn('wfus.added_by', $userIds);
        }

        if ($serviceId > 0) {
            $query->where('wfus.service_id', $serviceId);
        }

        if ($serviceType !== '') {
            $query->where('wfus.service_type', $serviceType);
        }

        if ($grade !== '') {
            $query->where('wfus.service_grade', $grade);
        }

        if ($search !== '') {
            $query->where(function($q) use ($search) {
                $like = "%{$search}%";
                $q->where('wf.username', 'LIKE', $like)
                  ->orWhere('wc.cname', 'LIKE', $like)
                  ->orWhere('wa.name', 'LIKE', $like)
                  ->orWhere('wfus.service_type', 'LIKE', $like)
                  ->orWhere('wfus.service_grade', 'LIKE', $like)
                  ->orWhere('wfus.purpose', 'LIKE', $like)
                  ->orWhere('wfus.method', 'LIKE', $like)
                  ->orWhere('wfus.service_comment', 'LIKE', $like)
                  ->orWhere('wf.note', 'LIKE', $like)
                  ->orWhere('wfus.hod_comment', 'LIKE', $like)
                  ->orWhere('wfus.sm_comment', 'LIKE', $like)
                  ->orWhere('wfus.manager_comment', 'LIKE', $like);
            });
        }

        $totalRecords = $query->count();

        $data = $query->select(
                'wfus.id',
                'wfus.service_id',
                'wfus.follow_up_id',
                'wc.cname as company_name',
                'wfus.service_type',
                'wa.name as service_type_name',
                'wfus.service_grade as grade',
                'wfus.service_comment as comment',
                'wfus.purpose',
                'wfus.method',
                'wfus.next_date',
                'wfus.note',
                'wfus.added_by as user_id',
                'wfus.created_at as created_date',
                'wfus.manager_comment',
                'wfus.manager_id',
                'u.name as manager_name',
                'wfus.sm_comment',
                'wfus.sm_id',
                'u3.name as sm_name',
                'wfus.hod_comment',
                'wfus.hod_id',
                'u2.name as hod_name',
                'wf.username',
                'wf.note as followup_note',
                'wf.com_id'
            )
            ->orderBy('wfus.created_at', 'desc')
            ->skip($start)
            ->take($length)
            ->get();

        return response()->json([
            'status' => 'success',
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $totalRecords,
            'data' => $data
        ]);
    }

    /**
     * Add a comment to a follow-up
     */
    public function addComment(Request $request, $id)
    {
        $user = $request->user();
        $raw_role = $user->role_id;
        $roles = explode(',', $raw_role);
        
        $activeRoleHeader = $request->header('X-Active-Role');
        if ($activeRoleHeader && in_array($activeRoleHeader, $roles)) {
            $roleId = $activeRoleHeader;
        } else {
            $roleId = in_array('26', $roles) ? '26' : (in_array('25', $roles) ? '25' : $roles[0]);
        }

        $request->validate([
            'comment' => 'required|string',
            'type' => 'required|in:manager,sm,hod'
        ]);

        $comment = $request->input('comment');
        $type = $request->input('type');

        $updateData = [];
        
        if ($type === 'manager') {
            $updateData = [
                'manager_comment' => $comment,
                'manager_id' => $user->user_id
            ];
        } else if ($type === 'sm') {
            $updateData = [
                'sm_comment' => $comment,
                'sm_id' => $user->user_id
            ];
        } else if ($type === 'hod') {
            $updateData = [
                'hod_comment' => $comment,
                'hod_id' => $user->user_id
            ];
        }

        $updated = DB::table('webxl_follow_up_services')
            ->where('id', $id)
            ->update($updateData);

        if ($updated) {
            return response()->json(['status' => 'success', 'message' => 'Comment added successfully']);
        }

        return response()->json(['status' => 'error', 'message' => 'Follow up not found'], 404);
    }
}
