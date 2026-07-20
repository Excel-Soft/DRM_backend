<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\User;

class BvPendingReportController extends Controller
{
    public function getRecords(Request $request)
    {
        try {
            $user = $request->user();
            
            // Filters
            $startDate = $request->input('start_date');
            $endDate = $request->input('end_date');
            $searchText = $request->input('search_text');
            $selectedUserId = $request->input('user_id');

            // Determine if the current user has access to view all or specific users
            // Roles: 14, 32, 48 are allowed to see others
            $allowedRoleIds = [14, 32, 48];
            $userRoleIds = explode(',', $user->role_id ?? '');
            
            $canViewAll = false;
            foreach ($allowedRoleIds as $roleId) {
                if (in_array($roleId, $userRoleIds)) {
                    $canViewAll = true;
                    break;
                }
            }

            // If not allowed to view all and no specific user selected (or tried to select someone else)
            // Force the query to only show their own records
            if (!$canViewAll) {
                $selectedUserId = $user->user_id;
            }

            $query = DB::table('webxl_verify_gm as vg')
                ->join('webxl_gmaccount as ga', 'vg.com_id', '=', 'ga.com_id')
                ->leftJoin('webxl_company as c', 'vg.com_id', '=', 'c.id')
                ->leftJoin('webxl_user as u', 'vg.user_id', '=', 'u.user_id')
                ->where('vg.acc_disc_status', 'Approved')
                ->where('vg.ceo_disc_status', 'Approved')
                ->where('vg.webxl_pay_status', 'Yes')
                ->where('vg.renwal', 0)
                ->whereNotNull('vg.webxl_pay_date')
                ->where('ga.renwal', 0)
                ->select(
                    'vg.com_id',
                    'vg.member_id',
                    'vg.user_id as assigned_user_id',
                    'ga.user_bv_date',
                    'ga.bvDate',
                    'ga.startData',
                    'ga.endData',
                    'c.cname as company_name',
                    'u.name as user_name',
                    'vg.webxl_pay_date as ab_pay_date'
                );

            if (!empty($selectedUserId) && $selectedUserId !== 'All') {
                $query->where('vg.user_id', $selectedUserId);
            }

            if (!empty($startDate)) {
                $query->where(function($q) use ($startDate) {
                    $q->where('ga.user_bv_date', '>=', $startDate)
                      ->orWhere('ga.bvDate', '>=', $startDate)
                      ->orWhere('ga.startData', '>=', $startDate)
                      ->orWhere('ga.endData', '>=', $startDate);
                });
            }

            if (!empty($endDate)) {
                $query->where(function($q) use ($endDate) {
                    $q->where('ga.user_bv_date', '<=', $endDate)
                      ->orWhere('ga.bvDate', '<=', $endDate)
                      ->orWhere('ga.startData', '<=', $endDate)
                      ->orWhere('ga.endData', '<=', $endDate);
                });
            }

            if (!empty($searchText)) {
                $query->where(function($q) use ($searchText) {
                    $q->where('vg.com_id', 'LIKE', "%{$searchText}%")
                      ->orWhere('vg.member_id', 'LIKE', "%{$searchText}%")
                      ->orWhere('c.cname', 'LIKE', "%{$searchText}%")
                      ->orWhere('u.name', 'LIKE', "%{$searchText}%");
                });
            }

            $records = $query->orderBy('vg.com_id', 'asc')->get();

            $formattedRecords = $records->map(function($record) {
                return [
                    'com_id' => $record->com_id,
                    'member_id' => $record->member_id ?? 'N/A',
                    'company_name' => $record->company_name ?? 'N/A',
                    'assigned_user_id' => $record->assigned_user_id,
                    'user_name' => $record->user_name ?? 'N/A',
                    'renewal_type' => '0', // RC
                    'user_bv_date' => $record->user_bv_date,
                    'bvDate' => $record->bvDate,
                    'startData' => $record->startData,
                    'endData' => $record->endData,
                    'ab_pay_date' => $record->ab_pay_date
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedRecords,
                'can_view_all' => $canViewAll,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function updateRecord(Request $request, $comId)
    {
        try {
            $userBvDate = $request->input('user_bv_date');
            $bvDate = $request->input('bvDate');
            $startData = $request->input('startData');
            $endData = $request->input('endData');
            $abPayDate = $request->input('ab_pay_date');

            // Update webxl_gmaccount
            $affected = DB::table('webxl_gmaccount')
                ->where('com_id', $comId)
                ->where('renwal', 0)
                ->update([
                    'user_bv_date' => $userBvDate ?: null,
                    'bvDate' => $bvDate ?: null,
                    'startData' => $startData ?: null,
                    'endData' => $endData ?: null,
                ]);

            // Update webxl_verify_gm for the ab_pay_date bug fix
            $affectedVg = 0;
            if ($request->has('ab_pay_date')) {
                $affectedVg = DB::table('webxl_verify_gm')
                    ->where('com_id', $comId)
                    ->where('renwal', 0)
                    ->update([
                        'webxl_pay_date' => $abPayDate ?: null,
                    ]);
            }

            if ($affected === 0 && $affectedVg === 0) {
                // Check if the record even exists
                $exists = DB::table('webxl_gmaccount')->where('com_id', $comId)->where('renwal', 0)->exists();
                if (!$exists) {
                    return response()->json(['success' => false, 'message' => 'Record not found for this Company ID'], 404);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Record updated successfully!'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update record: ' . $e->getMessage()
            ], 500);
        }
    }

    public function getUsers()
    {
        try {
            // Group users by their roles
            $roles = DB::table('webxl_role')->get();
            $users = DB::table('webxl_user')->get();

            $groupedUsers = [];

            foreach ($roles as $role) {
                $roleUsers = [];
                foreach ($users as $user) {
                    $userRoles = explode(',', $user->roleId ?? '');
                    if (in_array($role->id, $userRoles)) {
                        $roleUsers[] = [
                            'user_id' => $user->user_id,
                            'name' => $user->name,
                        ];
                    }
                }

                if (!empty($roleUsers)) {
                    $groupedUsers[] = [
                        'label' => $role->name,
                        'users' => $roleUsers
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'data' => $groupedUsers
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch users: ' . $e->getMessage()
            ], 500);
        }
    }
}
