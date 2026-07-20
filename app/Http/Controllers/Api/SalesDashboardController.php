<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\SalesDashboardService;

class SalesDashboardController extends Controller
{
    protected $salesService;

    /**
     * Inject the SalesDashboardService.
     */
    public function __construct(SalesDashboardService $salesService)
    {
        $this->salesService = $salesService;
    }

    /**
     * Sales Executive Dashboard API Endpoint.
     */
    public function executive(Request $request)
    {
        $user = $request->user();
        $interval = $request->query('interval', '');
        $activityInterval = $request->query('activity_interval', '1 DAY');
        $fromDate = $request->query('from_date', '');
        $toDate = $request->query('to_date', '');

        $data = $this->salesService->getExecutiveData($user, $interval, $activityInterval, $fromDate, $toDate);

        return response()->json(array_merge([
            'status' => 'success'
        ], $data));
    }

    /**
     * Sales Manager Dashboard API Endpoint.
     */
    public function manager(Request $request)
    {
        $user = $request->user();
        $interval = $request->query('interval', '1 WEEK');
        $activityUser = $request->query('activity_user', 'all');
        $activityInterval = $request->query('activity_interval', '1 DAY');

        $data = $this->salesService->getManagerData($user, $interval, $activityUser, $activityInterval);

        return response()->json(array_merge([
            'status' => 'success'
        ], $data));
    }

    /**
     * End a team meeting.
     */
    public function endMeeting(Request $request, $id)
    {
        $user = $request->user();
        
        $request->validate([
            'detail' => 'required|string',
        ]);

        $meeting = $this->salesService->endMeeting($id, $user->user_id, $request->input('detail'));

        if (!$meeting) {
            return response()->json([
                'status' => 'error',
                'message' => 'Meeting not found or unauthorized.'
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Meeting ended successfully.',
            'meeting' => $meeting
        ]);
    }

    /**
     * Get role-based and general sidebar menus.
     */
    public function sidebarMenus(Request $request)
    {
        $user = $request->user();
        $raw_role = $user->role_id;
        $roles = explode(',', $raw_role);
        
        $activeRoleHeader = $request->header('X-Active-Role');
        if ($activeRoleHeader && in_array($activeRoleHeader, $roles)) {
            $role_id = $activeRoleHeader;
        } else {
            $role_id = in_array('26', $roles) ? '26' : (in_array('25', $roles) ? '25' : $roles[0]);
        }

        $menuItems = \DB::table('webxl_drm_setting')
            ->where('status', 'active')
            ->orderBy('id', 'asc')
            ->get();

        $mandatoryMenus = ['Attendance', 'Customer', 'PMS', 'User Report', 'Training'];
        
        if (in_array($role_id, ['14', '32', '48'])) {
            $mandatoryMenus = array_diff($mandatoryMenus, ['User Report']);
        }
        $filteredMenu = [];

        foreach ($menuItems as $item) {
            // Explicitly hide 'User Report' for HOD, Admin, and Account Manager
            if ($item->menu_title === 'User Report' && in_array($role_id, ['14', '32', '48'])) {
                continue;
            }
            
            $isMandatory = in_array($item->menu_title, $mandatoryMenus);
            $isAllowed = false;
            
            if (!empty($item->allowed_role)) {
                $allowedRolesArray = explode(',', $item->allowed_role);
                if (in_array($role_id, $allowedRolesArray)) {
                    $isAllowed = true;
                }
            }

            if ($isMandatory || $isAllowed) {
                $submenus = [];
                if (!empty($item->url_title) && !empty($item->url)) {
                    $titles = explode(',', $item->url_title);
                    $urls = explode(',', $item->url);
                    $count = min(count($titles), count($urls));
                    for ($i = 0; $i < $count; $i++) {
                        $submenus[] = [
                            'title' => trim($titles[$i]),
                            'url' => trim($urls[$i]),
                        ];
                    }
                }

                $filteredMenu[] = [
                    'id' => $item->id,
                    'menu_title' => $item->menu_title,
                    'icon' => $item->icon ?: 'bx bx-chevron-right',
                    'submenus' => $submenus,
                ];
            }
        }

        return response()->json([
            'status' => 'success',
            'menus' => $filteredMenu
        ]);
    }

    /**
     * Get team members in the manager's department.
     */
    public function teamMembers(Request $request)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $userRoles = explode(',', $user->role_id);
        if (!$activeRole || !in_array($activeRole, $userRoles)) {
            $activeRole = in_array('2', $userRoles) ? '2' : $userRoles[0];
        }

        $myDep = \DB::table('webxl_role')->where('id', $activeRole)->value('department');

        $users = \DB::table('webxl_user')->get(['user_id', 'name', 'roleId']);
        $team = [];
        $rolesMap = \DB::table('webxl_role')->pluck('department', 'id')->toArray();

        foreach ($users as $u) {
            $uRoles = explode(',', $u->roleId);
            foreach ($uRoles as $ur) {
                $ur = trim($ur);
                if (isset($rolesMap[$ur]) && $rolesMap[$ur] === $myDep) {
                    $team[] = [
                        'user_id' => $u->user_id,
                        'name' => $u->name,
                    ];
                    break;
                }
            }
        }

        return response()->json([
            'status' => 'success',
            'team' => $team
        ]);
    }

    /**
     * Fetch attendance report for a user and date range.
     */
    public function attendanceReport(Request $request)
    {
        $user = $request->user();
        $targetUserId = $request->query('user_id', $user->user_id);
        $startDate = $request->query('start_date', date('Y-m-01'));
        $endDate = $request->query('end_date', date('Y-m-d'));

        // Check permission if querying another user
        if ($targetUserId != $user->user_id) {
            $userRoles = explode(',', $user->role_id);
            if (!in_array('2', $userRoles)) {
                return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
            }
            
            // Verify if target user is in same department
            $myRole = in_array('2', $userRoles) ? '2' : $userRoles[0];
            $myDep = \DB::table('webxl_role')->where('id', $myRole)->value('department');

            $targetUserRole = \DB::table('webxl_login')->where('user_id', $targetUserId)->value('role_id');
            $targetRoles = explode(',', $targetUserRole);
            
            $allowed = false;
            $rolesMap = \DB::table('webxl_role')->pluck('department', 'id')->toArray();
            foreach ($targetRoles as $tr) {
                $tr = trim($tr);
                if (isset($rolesMap[$tr]) && $rolesMap[$tr] === $myDep) {
                    $allowed = true;
                    break;
                }
            }

            if (!$allowed) {
                return response()->json(['status' => 'error', 'message' => 'Unauthorized to view this user.'], 403);
            }
        }

        // Fetch user data
        $userData = \DB::table('webxl_user')->where('user_id', $targetUserId)->first();
        if (!$userData) {
            return response()->json(['status' => 'error', 'message' => 'User not found.'], 404);
        }

        $netSalary = (float)$userData->netSalary;
        $perDaySalary = $netSalary / 30;
        $perHourSalary = $perDaySalary / 8;
        $perMinSalary = $perHourSalary / 60;

        // Fetch attendance logs
        $logs = \DB::table('webxl_attendance')
            ->where('user_id', $targetUserId)
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        // Fetch DRM login history for these dates
        $dates = $logs->pluck('date')->toArray();
        $drmLogins = \DB::table('webxl_log_history')
            ->where('user_id', $targetUserId)
            ->whereIn(\DB::raw('DATE(log_date)'), $dates)
            ->get()
            ->keyBy(function($item) {
                return date('Y-m-d', strtotime($item->log_date));
            });

        // Fetch government holidays for this month
        $month = date('m', strtotime($startDate));
        $holidays = \DB::table('webxl_attribute')
            ->where('refId', 11)
            ->whereMonth('time', $month)
            ->get()
            ->pluck('name')
            ->toArray();

        $processedLogs = [];
        $totalLateMinutes = 0;
        $totalCuttingAmount = 0;
        $holidayMinutes = 0;

        foreach ($logs as $log) {
            $late = $log->late_absent;
            $minutes = 0;

            if ($late && $late !== 'True' && $late !== '0:0') {
                $parts = explode(':', $late);
                if (count($parts) === 2) {
                    $minutes = (int)$parts[0] * 60 + (int)$parts[1];
                }
            }

            $cutting = round($minutes * $perMinSalary, 2);

            // Check if it was a holiday late
            $isHoliday = in_array($late, $holidays);
            if ($isHoliday) {
                $holidayMinutes += $minutes;
            } else {
                $totalLateMinutes += $minutes;
                $totalCuttingAmount += $cutting;
            }

            $dateOnly = date('Y-m-d', strtotime($log->date));
            $drmTime = isset($drmLogins[$dateOnly]) ? date('h:i A', strtotime($drmLogins[$dateOnly]->log_date)) : '-';

            $processedLogs[] = [
                'id' => $log->id,
                'user_id' => $log->user_id,
                'name' => $userData->name,
                'net_salary' => $netSalary,
                'drm_time' => $drmTime,
                'time_in' => $log->timeIn,
                'time_out' => $log->timeOut,
                'late_absent' => $log->late_absent,
                'minutes' => $minutes,
                'per_min_salary' => round($perMinSalary, 2),
                'cutting_amount' => $cutting,
                'date' => $log->date,
            ];
        }

        $holidayCutting = round($holidayMinutes * $perMinSalary, 0);

        return response()->json([
            'status' => 'success',
            'logs' => $processedLogs,
            'summary' => [
                'total_late_minutes' => $totalLateMinutes,
                'total_cutting_amount' => round($totalCuttingAmount, 2),
                'holiday_minutes' => $holidayMinutes,
                'holiday_cutting' => $holidayCutting,
            ]
        ]);
    }

    /**
     * Fetch leave history.
     */
    public function getLeaves(Request $request)
    {
        $user = $request->user();
        $type = $request->query('type', 'mine');

        if ($type === 'team') {
            $userRoles = explode(',', $user->role_id);
            if (!in_array('2', $userRoles)) {
                return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
            }

            $myRole = in_array('2', $userRoles) ? '2' : $userRoles[0];
            $myDep = \DB::table('webxl_role')->where('id', $myRole)->value('department');

            $users = \DB::table('webxl_user')->get(['user_id', 'name', 'roleId']);
            $teamUserIds = [];
            $userNames = [];
            $rolesMap = \DB::table('webxl_role')->pluck('department', 'id')->toArray();

            foreach ($users as $u) {
                $uRoles = explode(',', $u->roleId);
                foreach ($uRoles as $ur) {
                    $ur = trim($ur);
                    if (isset($rolesMap[$ur]) && $rolesMap[$ur] === $myDep) {
                        $teamUserIds[] = $u->user_id;
                        $userNames[$u->user_id] = $u->name;
                        break;
                    }
                }
            }

            $leaves = \DB::table('webxl_leave')
                ->whereIn('user_id', $teamUserIds)
                ->where('dep', 'Pending')
                ->orderBy('id', 'desc')
                ->get();

            foreach ($leaves as $leave) {
                $leave->username = $userNames[$leave->user_id] ?? $leave->user_id;
                $leave->alternative_name = $userNames[$leave->alternative] ?? \DB::table('webxl_user')->where('user_id', $leave->alternative)->value('name') ?? $leave->alternative;

                $m = date('m', strtotime($leave->create_date));
                $y = date('Y', strtotime($leave->create_date));

                $leave->monthly_approved_leaves = \DB::table('webxl_leave')
                    ->where('user_id', $leave->user_id)
                    ->where('dep', 'Approved')
                    ->where('hod', 'Approved')
                    ->whereMonth('create_date', $m)
                    ->whereYear('create_date', $y)
                    ->count();

                $leave->monthly_attendance_leaves = \DB::table('webxl_attendance_month')
                    ->where('user_id', $leave->user_id)
                    ->where('month', $m)
                    ->where('year', $y)
                    ->value('leaves') ?? 0;
            }
        } else {
            $leaves = \DB::table('webxl_leave')
                ->where('user_id', $user->user_id)
                ->orderBy('id', 'desc')
                ->get();

            $userNames = \DB::table('webxl_user')->pluck('name', 'user_id')->toArray();
            foreach ($leaves as $leave) {
                $leave->username = $userNames[$leave->user_id] ?? $leave->user_id;
                $leave->alternative_name = $userNames[$leave->alternative] ?? $leave->alternative;
            }
        }

        return response()->json([
            'status' => 'success',
            'leaves' => $leaves
        ]);
    }

    /**
     * Submit a leave request.
     */
    public function requestLeave(Request $request)
    {
        $user = $request->user();
        
        $request->validate([
            'purpose' => 'required|string',
            'leave_type' => 'required|string',
            'alternative' => 'required|integer',
            'day' => 'required|string',
            'time' => 'nullable|string',
            'st_date' => 'required|date',
            'end_date' => 'required|date',
            'detail' => 'nullable|string',
        ]);

        \DB::table('webxl_leave')->insert([
            'user_id' => $user->user_id,
            'purpose' => $request->input('purpose'),
            'leave_type' => $request->input('leave_type'),
            'alternative' => $request->input('alternative'),
            'day' => $request->input('day'),
            'time' => $request->input('time') ?? '0',
            'st_date' => $request->input('st_date'),
            'end_date' => $request->input('end_date'),
            'detail' => $request->input('detail') ?? '',
            'dep' => 'Pending',
            'hod' => 'Pending',
            'create_date' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Leave requested successfully.'
        ]);
    }

    /**
     * Cancel a pending leave request.
     */
    public function deleteLeave(Request $request, $id)
    {
        $user = $request->user();
        $leave = \DB::table('webxl_leave')->where('id', $id)->first();

        if (!$leave) {
            return response()->json(['status' => 'error', 'message' => 'Leave request not found.'], 404);
        }

        if ($leave->user_id != $user->user_id) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
        }

        if ($leave->dep !== 'Pending' || $leave->hod !== 'Pending') {
            return response()->json(['status' => 'error', 'message' => 'Cannot delete non-pending leave request.'], 400);
        }

        \DB::table('webxl_leave')->where('id', $id)->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Leave request cancelled successfully.'
        ]);
    }

    /**
     * Approve or reject a leave request.
     */
    public function approveLeave(Request $request, $id)
    {
        $user = $request->user();
        $userRoles = explode(',', $user->role_id);
        if (!in_array('2', $userRoles)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
        }

        $request->validate([
            'status' => 'required|in:Approved,Cancel'
        ]);

        $leave = \DB::table('webxl_leave')->where('id', $id)->first();
        if (!$leave) {
            return response()->json(['status' => 'error', 'message' => 'Leave request not found.'], 404);
        }

        \DB::table('webxl_leave')->where('id', $id)->update([
            'dep' => $request->input('status')
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Leave request status updated successfully.'
        ]);
    }

    /**
     * Get department users for the alternative selector.
     */
    public function getDepartmentUsers(Request $request)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $userRoles = explode(',', $user->role_id);
        if (!$activeRole || !in_array($activeRole, $userRoles)) {
            $activeRole = in_array('2', $userRoles) ? '2' : $userRoles[0];
        }

        $myDep = \DB::table('webxl_role')->where('id', $activeRole)->value('department');

        $users = \DB::table('webxl_user')->get(['user_id', 'name', 'roleId']);
        $depUsers = [];
        $rolesMap = \DB::table('webxl_role')->pluck('department', 'id')->toArray();

        foreach ($users as $u) {
            if ($u->user_id == $user->user_id) continue;

            $uRoles = explode(',', $u->roleId);
            foreach ($uRoles as $ur) {
                $ur = trim($ur);
                if (isset($rolesMap[$ur]) && $rolesMap[$ur] === $myDep) {
                    $depUsers[] = [
                        'user_id' => $u->user_id,
                        'name' => $u->name,
                    ];
                    break;
                }
            }
        }

        return response()->json([
            'status' => 'success',
            'users' => $depUsers
        ]);
    }

    /**
     * Fetch overtime requests.
     */
    public function getOvertime(Request $request)
    {
        $user = $request->user();
        $type = $request->query('type', 'mine');

        if ($type === 'team') {
            $userRoles = explode(',', $user->role_id);
            if (!in_array('2', $userRoles)) {
                return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
            }

            $myRole = in_array('2', $userRoles) ? '2' : $userRoles[0];
            $myDep = \DB::table('webxl_role')->where('id', $myRole)->value('department');

            $overtimes = \DB::table('webxl_overtime')
                ->where('dep', 'Pending')
                ->where('dep_title', $myDep)
                ->whereNull('type')
                ->orderBy('id', 'desc')
                ->get();
        } else {
            $overtimes = \DB::table('webxl_overtime')
                ->where('user_id', $user->user_id)
                ->whereNull('type')
                ->orderBy('id', 'desc')
                ->get();
        }

        $userNames = \DB::table('webxl_user')->pluck('name', 'user_id')->toArray();
        foreach ($overtimes as $ot) {
            $ot->username = $userNames[$ot->user_id] ?? $ot->user_id;
        }

        return response()->json([
            'status' => 'success',
            'overtimes' => $overtimes
        ]);
    }

    /**
     * Request overtime.
     */
    public function requestOvertime(Request $request)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $userRoles = explode(',', $user->role_id);
        if (!$activeRole || !in_array($activeRole, $userRoles)) {
            $activeRole = in_array('2', $userRoles) ? '2' : $userRoles[0];
        }

        $myDep = \DB::table('webxl_role')->where('id', $activeRole)->value('department');

        $request->validate([
            'purpose' => 'required|string',
            'time' => 'required|string',
            'detail' => 'nullable|string',
        ]);

        \DB::table('webxl_overtime')->insert([
            'user_id' => $user->user_id,
            'purpose' => $request->input('purpose'),
            'time' => $request->input('time'),
            'detail' => $request->input('detail') ?? '',
            'dep' => 'Pending',
            'dep_title' => $myDep,
            'create_date' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Overtime requested successfully.'
        ]);
    }

    /**
     * Cancel pending overtime.
     */
    public function deleteOvertime(Request $request, $id)
    {
        $user = $request->user();
        $ot = \DB::table('webxl_overtime')->where('id', $id)->first();

        if (!$ot) {
            return response()->json(['status' => 'error', 'message' => 'Overtime request not found.'], 404);
        }

        if ($ot->user_id != $user->user_id) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
        }

        if ($ot->dep !== 'Pending') {
            return response()->json(['status' => 'error', 'message' => 'Cannot delete non-pending overtime request.'], 400);
        }

        \DB::table('webxl_overtime')->where('id', $id)->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Overtime request cancelled successfully.'
        ]);
    }

    /**
     * Approve or reject overtime request.
     */
    public function approveOvertime(Request $request, $id)
    {
        $user = $request->user();
        $userRoles = explode(',', $user->role_id);
        if (!in_array('2', $userRoles)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
        }

        $request->validate([
            'status' => 'required|in:Complete,Cancel'
        ]);

        $ot = \DB::table('webxl_overtime')->where('id', $id)->first();
        if (!$ot) {
            return response()->json(['status' => 'error', 'message' => 'Overtime request not found.'], 404);
        }

        \DB::table('webxl_overtime')->where('id', $id)->update([
            'dep' => $request->input('status')
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Overtime request status updated successfully.'
        ]);
    }

    /**
     * Fetch To-Do tasks, summary counts, and all users.
     */
    public function getTodo(Request $request)
    {
        $user = $request->user();
        $uid = (string)$user->user_id;

        $allTasks = \DB::table('webxl_todo_list')
            ->where('user_id', $user->user_id)
            ->orWhereRaw("FIND_IN_SET(?, partici) > 0", [$uid])
            ->get();

        $userNames = \DB::table('webxl_user')->pluck('name', 'user_id')->toArray();
        $userPictures = \DB::table('webxl_user')->pluck('picture', 'user_id')->toArray();

        $processedTasks = [];
        $assignCount = 0;
        $unreceivedCount = 0;
        $receivedCount = 0;
        $pendingCount = 0;
        $completeCount = 0;

        foreach ($allTasks as $task) {
            $taskVal = (array)$task;

            $receivedArr = json_decode($task->received, true) ?: [];
            $particiIds = explode(',', $task->partici);
            $particiDetails = [];

            foreach ($particiIds as $pid) {
                $pid = trim($pid);
                if ($pid) {
                    $particiDetails[] = [
                        'user_id' => $pid,
                        'name' => $userNames[$pid] ?? $pid,
                        'picture' => $userPictures[$pid] ?? null,
                    ];
                }
            }

            $taskVal['participants_details'] = $particiDetails;
            $taskVal['creator_name'] = $userNames[$task->user_id] ?? $task->user_id;
            $taskVal['creator_picture'] = $userPictures[$task->user_id] ?? null;

            $isCreator = ((string)$task->user_id === $uid);
            $isParticipant = in_array($uid, $particiIds);

            if ($isParticipant) {
                $assignCount++;
                $userRec = collect($receivedArr)->firstWhere('parti_id', $uid);
                if ($userRec && $userRec['status'] === 'yes') {
                    $receivedCount++;
                } else {
                    $unreceivedCount++;
                }
            }

            if ($isCreator) {
                if ($task->status === 'complete') {
                    $completeCount++;
                } else {
                    $pendingCount++;
                }
            }

            $processedTasks[] = $taskVal;
        }

        usort($processedTasks, function($a, $b) {
            $priorityOrder = ['High' => 1, 'Medium' => 2, 'Low' => 3];
            $pa = $priorityOrder[$a['priority']] ?? 4;
            $pb = $priorityOrder[$b['priority']] ?? 4;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            return $b['id'] <=> $a['id'];
        });

        $allUsers = \DB::table('webxl_user')
            ->where('roleId', '!=', '54')
            ->get(['user_id', 'name', 'roleId']);

        $rolesMap = \DB::table('webxl_role')->pluck('name', 'id')->toArray();
        $formattedUsers = $allUsers->map(function($u) use ($rolesMap) {
            $roleNames = [];
            foreach (explode(',', $u->roleId) as $rid) {
                $rid = trim($rid);
                if (isset($rolesMap[$rid])) {
                    $roleNames[] = $rolesMap[$rid];
                }
            }
            return [
                'user_id' => $u->user_id,
                'name' => $u->name,
                'role_name' => implode(', ', $roleNames) ?: 'Staff',
            ];
        });

        return response()->json([
            'status' => 'success',
            'tasks' => $processedTasks,
            'users' => $formattedUsers,
            'summary' => [
                'assign_count' => $assignCount,
                'unreceived_count' => $unreceivedCount,
                'received_count' => $receivedCount,
                'pending_count' => $pendingCount,
                'complete_count' => $completeCount,
            ]
        ]);
    }

    /**
     * Create a new To-Do list task.
     */
    public function createTodo(Request $request)
    {
        $user = $request->user();
        
        $request->validate([
            'to_do_list_title' => 'required|string',
            'category' => 'required|string',
            'time' => 'required|string',
            'startDate' => 'required|date',
            'priority' => 'required|string',
            'repeeat_task' => 'nullable|string',
            'reminder' => 'nullable|string',
            'detail' => 'nullable|string',
            'parti_id' => 'required|array',
            'to_do_list_image' => 'nullable|file|image|max:5120',
        ]);

        $picName = '';
        if ($request->hasFile('to_do_list_image')) {
            $file = $request->file('to_do_list_image');
            $ex = $file->getClientOriginalExtension();
            $picName = $request->input('to_do_list_title') . "_" . time() . "." . $ex;
            
            // Ensure folder exists
            $destPath = public_path('uploads/todo_files');
            if (!file_exists($destPath)) {
                mkdir($destPath, 0755, true);
            }
            $file->move($destPath, $picName);
        }

        $parti_ids = $request->input('parti_id');
        $parti_id_str = implode(',', $parti_ids);
        
        $receivedArr = [];
        $particiStatusArr = [];

        $userNames = \DB::table('webxl_user')->pluck('name', 'user_id')->toArray();

        foreach ($parti_ids as $pid) {
            $receivedArr[] = [
                'parti_id' => (string)$pid,
                'status' => 'no'
            ];
            $particiStatusArr[] = [
                'parti_id' => (string)$pid,
                'status' => 'pending',
                'username' => $userNames[$pid] ?? (string)$pid
            ];
        }

        \DB::table('webxl_todo_list')->insert([
            'user_id' => $user->user_id,
            'category' => $request->input('category'),
            'priority' => $request->input('priority'),
            'time' => $request->input('time'),
            'end_date' => $request->input('startDate'),
            'task_tile' => $request->input('to_do_list_title'),
            'task_des' => $request->input('detail') ?? '',
            'reminder' => $request->input('reminder') ?? '',
            'repeat_alert' => $request->input('repeeat_task') ?? '',
            'received' => json_encode($receivedArr),
            'status' => 'pending',
            'to_do_file' => $picName,
            'partici' => $parti_id_str,
            'partici_status' => json_encode($particiStatusArr),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Task created successfully.'
        ]);
    }

    /**
     * Mark a task as received by a participant.
     */
    public function receiveTodo(Request $request, $id)
    {
        $user = $request->user();
        $uid = (string)$user->user_id;

        $task = \DB::table('webxl_todo_list')->where('id', $id)->first();
        if (!$task) {
            return response()->json(['status' => 'error', 'message' => 'Task not found.'], 404);
        }

        $receivedArr = json_decode($task->received, true) ?: [];
        $updated = false;

        foreach ($receivedArr as &$parti) {
            if ($parti['parti_id'] === $uid && $parti['status'] === 'no') {
                $parti['status'] = 'yes';
                $updated = true;
            }
        }

        if ($updated) {
            \DB::table('webxl_todo_list')->where('id', $id)->update([
                'received' => json_encode($receivedArr)
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Task marked as received.'
        ]);
    }

    /**
     * Update participant's progress status on a task.
     */
    public function updateTodoStatus(Request $request, $id)
    {
        $user = $request->user();
        $uid = (string)$user->user_id;

        $request->validate([
            'status' => 'required|in:received,proceeded,later,excuse,finished'
        ]);

        $task = \DB::table('webxl_todo_list')->where('id', $id)->first();
        if (!$task) {
            return response()->json(['status' => 'error', 'message' => 'Task not found.'], 404);
        }

        $particiStatusArr = json_decode($task->partici_status, true) ?: [];
        $updated = false;

        foreach ($particiStatusArr as &$parti) {
            if ($parti['parti_id'] === $uid) {
                $parti['status'] = $request->input('status');
                $updated = true;
            }
        }

        if ($updated) {
            \DB::table('webxl_todo_list')->where('id', $id)->update([
                'partici_status' => json_encode($particiStatusArr)
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Task status updated.'
        ]);
    }

    /**
     * Creator toggles the task overall completion.
     */
    public function toggleTodoComplete(Request $request, $id)
    {
        $user = $request->user();
        $task = \DB::table('webxl_todo_list')->where('id', $id)->first();

        if (!$task) {
            return response()->json(['status' => 'error', 'message' => 'Task not found.'], 404);
        }

        if ($task->user_id != $user->user_id) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
        }

        $newStatus = ($task->status === 'complete') ? 'pending' : 'complete';

        \DB::table('webxl_todo_list')->where('id', $id)->update([
            'status' => $newStatus
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Task overall status updated to ' . $newStatus . '.'
        ]);
    }

    /**
     * Fetch user's advance salary/loans list.
     */
    public function getLoans(Request $request)
    {
        $user = $request->user();

        $loans = \DB::table('webxl_addvance_salary')
            ->where('user_id', $user->user_id)
            ->orderBy('create_date', 'desc')
            ->get();

        $totalLoanSum = $loans->sum('salary');
        $totalRemainingSum = $loans->sum('remaning');

        $userNames = \DB::table('webxl_user')->pluck('name', 'user_id')->toArray();
        foreach ($loans as $loan) {
            $loan->username = $userNames[$loan->user_id] ?? $loan->user_id;
        }

        return response()->json([
            'status' => 'success',
            'loans' => $loans,
            'summary' => [
                'total_requested' => $totalLoanSum,
                'total_remaining' => $totalRemainingSum,
            ]
        ]);
    }

    /**
     * Submit an advance salary loan request.
     */
    public function requestLoan(Request $request)
    {
        $user = $request->user();
        
        $request->validate([
            'salary' => 'required|numeric|min:1',
            'instalment' => 'required|numeric|min:1',
            'detail' => 'nullable|string',
        ]);

        \DB::table('webxl_addvance_salary')->insert([
            'user_id' => $user->user_id,
            'salary' => $request->input('salary'),
            'instalment' => $request->input('instalment'),
            'remaning' => $request->input('salary'),
            'detail' => $request->input('detail') ?? '',
            'manager' => 'Pending',
            'hod' => 'Pending',
            'status' => 'Pending',
            'create_date' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Loan request submitted successfully.'
        ]);
    }

    /**
     * Delete a cancelled/rejected loan request.
     */
    public function deleteLoan(Request $request, $id)
    {
        $user = $request->user();
        
        $loan = \DB::table('webxl_addvance_salary')->where('id', $id)->first();
        if (!$loan) {
            return response()->json(['status' => 'error', 'message' => 'Loan request not found.'], 404);
        }

        if ($loan->user_id != $user->user_id) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
        }

        if ($loan->manager !== 'Cancel' && $loan->hod !== 'Cancel') {
            return response()->json(['status' => 'error', 'message' => 'Only cancelled or HOD-cancelled loans can be deleted.'], 400);
        }

        \DB::table('webxl_addvance_salary')->where('id', $id)->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Loan request deleted successfully.'
        ]);
    }

    /**
     * Get team user IDs based on active role.
     */
    private function getCustomerTeamUserIds($user, $activeRole)
    {
        $roles = explode(',', $user->role_id);
        if (!$activeRole || !in_array($activeRole, $roles)) {
            $activeRole = in_array('2', $roles) ? '2' : $roles[0];
        }

        if ($activeRole == '2') {
            $myDep = \DB::table('webxl_role')->where('id', '2')->value('department');
            if ($myDep) {
                $users = \DB::table('webxl_user')->get(['user_id', 'roleId']);
                $teamIds = [];
                $rolesMap = \DB::table('webxl_role')->pluck('department', 'id')->toArray();
                foreach ($users as $u) {
                    $uRoles = explode(',', $u->roleId);
                    foreach ($uRoles as $ur) {
                        $ur = trim($ur);
                        if (isset($rolesMap[$ur]) && $rolesMap[$ur] === $myDep) {
                            $teamIds[] = $u->user_id;
                            break;
                        }
                    }
                }
                if (!in_array($user->user_id, $teamIds)) {
                    $teamIds[] = $user->user_id;
                }
                return $teamIds;
            }
        }
        return [$user->user_id];
    }

    /**
     * Get customer module attribute options.
     */
    public function getCustomerAttributes(Request $request)
    {
        $countries = \DB::table('webxl_attribute')->where('refId', 14)->get(['id', 'name']);
        $companyTypes = \DB::table('webxl_attribute')->where('refId', 1)->get(['id', 'name']);
        $designations = \DB::table('webxl_attribute')->where('refId', 6)->get(['id', 'name']);
        $rcLinks = \DB::table('webxl_attribute')->where('refId', 4)->orderBy('id', 'desc')->get(['id', 'name']);
        $sources = \DB::table('webxl_attribute')->where('refId', 5)->get(['id', 'name']);
        $services = \DB::table('webxl_attribute')->where('refId', 3)->get(['id', 'name']);
        $followupMethods = \DB::table('webxl_attribute')
            ->where('refId', 8)
            ->whereIn('id', [137, 138, 139, 146])
            ->orderBy('id', 'desc')
            ->get(['id', 'name']);

        return response()->json([
            'status' => 'success',
            'countries' => $countries,
            'company_types' => $companyTypes,
            'designations' => $designations,
            'rc_links' => $rcLinks,
            'sources' => $sources,
            'services' => $services,
            'followup_methods' => $followupMethods,
        ]);
    }

    /**
     * Get dynamic categories tree for Business Line.
     */
    public function getCustomerCategories(Request $request)
    {
        $roots = \DB::table('webxl_category')->where('root_id', 0)->get(['id', 'name']);
        $categoriesTree = [];

        foreach ($roots as $root) {
            $children = \DB::table('webxl_category')->where('root_id', $root->id)->get(['id', 'name']);
            $childNode = [];
            foreach ($children as $child) {
                $subChildren = \DB::table('webxl_category')->where('root_id', $child->id)->get(['id', 'name']);
                $childNode[] = [
                    'id' => $child->id,
                    'name' => $child->name,
                    'sub_categories' => $subChildren
                ];
            }
            $categoriesTree[] = [
                'id' => $root->id,
                'name' => $root->name,
                'children' => $childNode
            ];
        }

        return response()->json([
            'status' => 'success',
            'categories' => $categoriesTree
        ]);
    }

    /**
     * Check duplication.
     */
    public function checkDuplication(Request $request)
    {
        $companyName = $request->input('company_name');
        $emailOrMobile = $request->input('email_or_mobile');

        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $teamUserIds = $this->getCustomerTeamUserIds($user, $activeRole);

        $results = [];

        if ($companyName) {
            $companies = \DB::table('webxl_company')
                ->where(function($q) use ($companyName) {
                    $q->where('cname', 'LIKE', '%' . $companyName . '%')
                      ->orWhere('com_id', 'LIKE', '%' . $companyName . '%');
                })
                ->limit(10)
                ->get();

            foreach ($companies as $com) {
                $detail = \DB::table('webxl_com_detail')->where('com_id', $com->id)->first(['name', 'email']);
                $lastFollow = \DB::table('webxl_last_followup')->where('com_id', $com->id)->orderBy('id', 'desc')->first();
                $assigneeName = \DB::table('webxl_user')->where('user_id', $com->assignId)->value('name');

                // Mask email
                $maskedEmail = '';
                if ($detail && $detail->email) {
                    $parts = explode('@', $detail->email);
                    if (count($parts) == 2) {
                        $maskedEmail = substr($parts[0], 0, 4) . '******@' . $parts[1];
                    } else {
                        $maskedEmail = substr($detail->email, 0, 4) . '******' . substr($detail->email, -4);
                    }
                }

                $results[] = [
                    'id' => $com->id,
                    'com_id' => $com->com_id,
                    'cname' => $com->cname,
                    'holder_name' => $detail ? $detail->name : '',
                    'assignee_name' => $assigneeName ?: $com->assignId,
                    'email' => $maskedEmail,
                    'create_date' => $com->create_date,
                    'last_followup' => $lastFollow ? [
                        'username' => $lastFollow->username,
                        'note' => $lastFollow->note,
                        'create_date' => $lastFollow->create_date,
                    ] : null,
                ];
            }
        } elseif ($emailOrMobile) {
            $details = \DB::table('webxl_com_detail')
                ->where('email', 'LIKE', $emailOrMobile . '%')
                ->orWhere('phone', 'LIKE', $emailOrMobile . '%')
                ->limit(15)
                ->get();

            foreach ($details as $detail) {
                $coms = \DB::table('webxl_company')->where('id', $detail->com_id)->get();
                foreach ($coms as $com) {
                    $lastFollow = \DB::table('webxl_last_followup')->where('com_id', $com->id)->orderBy('id', 'desc')->first();
                    $assigneeName = \DB::table('webxl_user')->where('user_id', $com->assignId)->value('name');

                    // Mask email
                    $maskedEmail = '';
                    if ($detail->email) {
                        $parts = explode('@', $detail->email);
                        if (count($parts) == 2) {
                            $maskedEmail = substr($parts[0], 0, 4) . '******@' . $parts[1];
                        } else {
                            $maskedEmail = substr($detail->email, 0, 4) . '******' . substr($detail->email, -4);
                        }
                    }

                    $results[] = [
                        'id' => $com->id,
                        'com_id' => $com->com_id,
                        'cname' => $com->cname,
                        'holder_name' => $detail->name,
                        'assignee_name' => $assigneeName ?: $com->assignId,
                        'email' => $maskedEmail,
                        'create_date' => $com->create_date,
                        'last_followup' => $lastFollow ? [
                            'username' => $lastFollow->username,
                            'note' => $lastFollow->note,
                            'create_date' => $lastFollow->create_date,
                        ] : null,
                    ];
                }
            }
        }

        return response()->json([
            'status' => 'success',
            'results' => $results
        ]);
    }

    /**
     * Distribute/Move duplicate company to team user.
     */
    public function distributeCompany(Request $request)
    {
        $request->validate([
            'com_id' => 'required|integer',
            'disuserid' => 'required|integer',
        ]);

        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');

        $roles = explode(',', $user->role_id);
        if (!$activeRole || !in_array($activeRole, $roles)) {
            $activeRole = in_array('2', $roles) ? '2' : $roles[0];
        }

        $allowedRoles = ['2', '14', '48', '55', '69'];
        if (!in_array($activeRole, $allowedRoles)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
        }

        $comId = $request->input('com_id');
        $disUserId = $request->input('disuserid');

        $company = \DB::table('webxl_company')->where('id', $comId)->first();
        if (!$company) {
            return response()->json(['status' => 'error', 'message' => 'Company not found.'], 404);
        }

        $moveFrom = \DB::table('webxl_user')->where('user_id', $company->assignId)->value('name') ?: $company->assignId;
        $moveTo = \DB::table('webxl_user')->where('user_id', $disUserId)->value('name') ?: $disUserId;
        $comName = $company->cname;

        $detail = "$comName, Move From $moveFrom To $moveTo";

        \DB::transaction(function() use ($comId, $disUserId, $user, $detail) {
            \DB::table('webxl_company')->where('id', $comId)->update([
                'assignId' => $disUserId
            ]);

            $userName = \DB::table('webxl_user')->where('user_id', $user->user_id)->value('name') ?: $user->username;

            \DB::table('webxl_com_history')->insert([
                'com_id' => $comId,
                'tilte' => 'Move From Duplication',
                'detail' => $detail,
                'addBy' => $userName,
                'create_date' => now()
            ]);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Company reassigned successfully.'
        ]);
    }

    /**
     * Store new customer client.
     */
    public function storeCustomer(Request $request)
    {
        $request->validate([
            'coname' => 'required|string',
            'abtype' => 'required|string',
            'country' => 'required|string',
            'connum' => 'required|string',
            'city' => 'required|string',
            'address' => 'required|string',
            'cotype' => 'required|string',
            'crm_id' => 'required|integer',
            'crm_date' => 'required|date',
            'title' => 'required|string',
            'pname' => 'required|string',
            'cinc' => 'required|string',
            'ntn' => 'required|string',
            'website' => 'required|string',
            'email' => 'required|string|email',
            'num' => 'required|string',
            'designation' => 'required|string',
            'comment' => 'required|string',
            'rc' => 'required|string',
            'source' => 'required|string',
            'statu' => 'required|string',
            'grade' => 'required|string',
            'services' => 'nullable|array',
            'category' => 'nullable|array',
        ]);

        $coname = strtoupper($request->input('coname'));
        $connum = $request->input('connum');
        $num = $request->input('num');
        $email = $request->input('email');
        $website = $request->input('website');
        $ntn = $request->input('ntn');
        $cinc = $request->input('cinc');

        // Check Duplications
        $dup = \DB::table('webxl_company')->where('contact', $num)->orWhere('contact', $connum)->orWhere('website', $website)->orWhere('ntn', $ntn)->exists() ||
               \DB::table('webxl_com_detail')->where('phone', $num)->orWhere('phone', $connum)->orWhere('email', $email)->orWhere('cinc', $cinc)->exists();

        if ($dup) {
            return response()->json([
                'status' => 'error',
                'message' => 'Duplicate entry detected (Email, Website, Phone, CNIC or NTN already exists).'
            ], 422);
        }

        $user = $request->user();

        \DB::transaction(function() use ($request, $user, $coname) {
            $companyId = \DB::table('webxl_company')->insertGetId([
                'com_id' => 'i',
                'cname' => $coname,
                'contact' => $request->input('connum'),
                'abAccount' => $request->input('abtype'),
                'country' => $request->input('country'),
                'city' => $request->input('city'),
                'address' => $request->input('address'),
                'comType' => $request->input('cotype'),
                'website' => $request->input('website'),
                'ntn' => $request->input('ntn'),
                'rcLink' => $request->input('rc'),
                'source' => $request->input('source'),
                'status' => $request->input('statu'),
                'grade' => $request->input('grade'),
                'comment' => $request->input('comment'),
                'assignId' => $user->user_id,
                'create_date' => now()
            ]);

            // Update custom company ID identifier (e.g. PKTest12)
            $label = $request->input('country') . substr($coname, 0, 4) . $companyId;
            \DB::table('webxl_company')->where('id', $companyId)->update([
                'com_id' => $label
            ]);

            // Save details
            \DB::table('webxl_com_detail')->insert([
                'title' => $request->input('title'),
                'com_id' => $companyId,
                'name' => $request->input('pname'),
                'cinc' => $request->input('cinc'),
                'email' => $request->input('email'),
                'phone' => $request->input('num'),
                'designation' => $request->input('designation')
            ]);

            // Insert Services
            if ($request->has('services')) {
                foreach ($request->input('services') as $serv) {
                    \DB::table('webxl_com_service')->insert([
                        'com_id' => $companyId,
                        'neme' => $serv
                    ]);
                }
            }

            // Insert Categories (Business Line)
            if ($request->has('category')) {
                foreach ($request->input('category') as $cat) {
                    \DB::table('webxl_com_category')->insert([
                        'com_id' => $companyId,
                        'catName' => $cat
                    ]);
                }
            }

            // History Log
            $userName = \DB::table('webxl_user')->where('user_id', $user->user_id)->value('name') ?: $user->username;
            \DB::table('webxl_com_history')->insert([
                'com_id' => $companyId,
                'tilte' => 'Create',
                'detail' => $coname . ' is Created',
                'addBy' => $userName,
                'create_date' => now()
            ]);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Customer added successfully.'
        ]);
    }

    /**
     * Store temporary client contact.
     */
    public function storeTempCustomer(Request $request)
    {
        $request->validate([
            'title' => 'required|string',
            'pname' => 'required|string',
            'email' => 'required|string|email',
            'tem_num' => 'required|string',
            'comment' => 'nullable|string',
            'source' => 'required|string',
            'grade' => 'required|string',
            'services' => 'required|array',
        ]);

        $num = $request->input('tem_num');
        $email = $request->input('email');

        $dup = \DB::table('webxl_company')->where('contact', $num)->exists() ||
               \DB::table('webxl_com_detail')->where('phone', $num)->orWhere('email', $email)->exists();

        if ($dup) {
            return response()->json([
                'status' => 'error',
                'message' => 'Duplicate entry detected (Email or Mobile already exists).'
            ], 422);
        }

        $user = $request->user();

        \DB::transaction(function() use ($request, $user, $num) {
            $companyId = \DB::table('webxl_company')->insertGetId([
                'com_id' => 'cid',
                'cname' => null,
                'contact' => null,
                'abAccount' => null,
                'country' => null,
                'city' => null,
                'address' => null,
                'comType' => null,
                'website' => null,
                'ntn' => null,
                'rcLink' => null,
                'source' => $request->input('source'),
                'status' => null,
                'grade' => $request->input('grade'),
                'comment' => $request->input('comment') ?? '',
                'assignId' => $user->user_id,
                'create_date' => now()
            ]);

            $label = 'Tem' . substr($num, 0, 4) . $companyId;
            \DB::table('webxl_company')->where('id', $companyId)->update([
                'com_id' => $label
            ]);

            // Save details
            \DB::table('webxl_com_detail')->insert([
                'title' => $request->input('title'),
                'com_id' => $companyId,
                'name' => $request->input('pname'),
                'email' => $request->input('email'),
                'phone' => $num
            ]);

            // Insert Services
            foreach ($request->input('services') as $serv) {
                \DB::table('webxl_com_service')->insert([
                    'com_id' => $companyId,
                    'neme' => $serv
                ]);
            }

            // History Log
            $userName = \DB::table('webxl_user')->where('user_id', $user->user_id)->value('name') ?: $user->username;
            \DB::table('webxl_com_history')->insert([
                'com_id' => $companyId,
                'tilte' => 'Temporary Account',
                'detail' => $num . ' is Created as temporary Account',
                'addBy' => $userName,
                'create_date' => now()
            ]);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Temporary contact registered successfully.'
        ]);
    }

    /**
     * Get private pool listings.
     */
    public function getPrivatePool(Request $request)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $teamUserIds = $this->getCustomerTeamUserIds($user, $activeRole);

        $limit = $request->query('limit', 20);
        $search = $request->query('search', '');
        $grade = $request->query('grade', '');

        $query = \DB::table('webxl_company')
            ->leftJoin('webxl_com_detail', 'webxl_company.id', '=', 'webxl_com_detail.com_id')
            ->select([
                'webxl_company.id',
                'webxl_company.com_id',
                'webxl_company.cname',
                'webxl_company.ntn',
                'webxl_company.assignId',
                'webxl_company.create_date',
                'webxl_company.grade',
                'webxl_com_detail.name AS holder_name',
                'webxl_com_detail.email',
                'webxl_com_detail.phone'
            ]);

        if (count($teamUserIds) > 1) {
            $query->whereIn('webxl_company.assignId', $teamUserIds);
        } else {
            $query->where('webxl_company.assignId', $user->user_id);
        }

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('webxl_company.cname', 'LIKE', '%' . $search . '%')
                  ->orWhere('webxl_company.com_id', 'LIKE', '%' . $search . '%')
                  ->orWhere('webxl_com_detail.phone', 'LIKE', '%' . $search . '%')
                  ->orWhere('webxl_com_detail.email', 'LIKE', '%' . $search . '%');
            });
        }

        if ($grade) {
            $query->where('webxl_company.grade', $grade);
        }

        $paginated = $query->orderBy('webxl_company.id', 'desc')->paginate($limit);

        $records = collect($paginated->items())->map(function($record) {
            $lastFollow = \DB::table('webxl_last_followup')
                ->where('com_id', $record->id)
                ->first(['username', 'cm', 'nc', 'ncm', 'note', 'create_date']);
            $record->last_followup = $lastFollow;

            if ($record->email) {
                $parts = explode('@', $record->email);
                if (count($parts) == 2) {
                    $record->email = substr($parts[0], 0, 4) . '******@' . $parts[1];
                }
            }
            if ($record->phone) {
                $record->phone = substr($record->phone, 0, 4) . '******' . substr($record->phone, -2);
            }
            $record->secure_com_id = $this->encryptCompanyId($record->id);
            return $record;
        });

        // Compute Stats
        $gradesList = ['A+', 'A-', 'B+', 'B-', 'B', 'C+', 'C', 'D'];
        $stats = [];
        foreach ($gradesList as $g) {
            $statQuery = \DB::table('webxl_company');
            if (count($teamUserIds) > 1) {
                $statQuery->whereIn('assignId', $teamUserIds);
            } else {
                $statQuery->where('assignId', $user->user_id);
            }
            $stats[$g] = $statQuery->where('grade', $g)->count();
        }

        $stats['membership'] = \DB::table('webxl_follow_up_services')
            ->where('service_id', '316')
            ->whereIn('added_by', $teamUserIds)
            ->count();
        $stats['alibaba'] = \DB::table('webxl_follow_up_services')
            ->where('service_id', '317')
            ->whereIn('added_by', $teamUserIds)
            ->count();
        $stats['design'] = \DB::table('webxl_follow_up_services')
            ->where('service_id', '318')
            ->whereIn('added_by', $teamUserIds)
            ->count();
        $stats['domain'] = \DB::table('webxl_follow_up_services')
            ->where('service_id', '319')
            ->whereIn('added_by', $teamUserIds)
            ->count();

        return response()->json([
            'status' => 'success',
            'records' => $records,
            'stats' => $stats,
            'pagination' => [
                'total' => $paginated->total(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
            ]
        ]);
    }

    /**
     * Get active services tracking pool.
     */
    public function getServicePool(Request $request)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $teamUserIds = $this->getCustomerTeamUserIds($user, $activeRole);

        $limit = $request->query('limit', 20);
        $search = $request->query('search', '');
        $filter = $request->query('filter', 'AllInService'); // DropoutIn1-Year, DropoutMoreThan1-Year, CurrentQ, GMAccountNotInServicePool, etc.

        $query = \DB::table('webxl_servicepool')
            ->join('webxl_company', 'webxl_servicepool.com_id', '=', 'webxl_company.id')
            ->leftJoin('webxl_com_detail', 'webxl_company.id', '=', 'webxl_com_detail.com_id')
            ->leftJoin('webxl_gmaccount', 'webxl_servicepool.com_id', '=', 'webxl_gmaccount.com_id')
            ->select([
                'webxl_servicepool.id',
                'webxl_servicepool.com_id',
                'webxl_servicepool.user_id AS service_user_id',
                'webxl_servicepool.ta_user',
                'webxl_servicepool.create_date AS service_create_date',
                'webxl_company.com_id AS company_identifier',
                'webxl_company.cname',
                'webxl_company.assignId',
                'webxl_company.grade',
                'webxl_com_detail.name AS holder_name',
                'webxl_com_detail.phone',
                'webxl_gmaccount.endData'
            ]);

        // Access check
        if (count($teamUserIds) > 1) {
            $query->whereIn('webxl_company.assignId', $teamUserIds);
        } else {
            $query->where(function($q) use ($user) {
                $q->where('webxl_company.assignId', $user->user_id)
                  ->orWhere('webxl_servicepool.user_id', $user->user_id)
                  ->orWhere('webxl_servicepool.ta_user', $user->user_id);
            });
        }

        if ($search) {
            $query->where('webxl_company.cname', 'LIKE', '%' . $search . '%');
        }

        if ($filter == 'DrpoutIn1-Year') {
            $query->whereRaw("DATE_ADD(webxl_servicepool.create_date, INTERVAL 365 DAY) >= CURDATE() AND webxl_servicepool.create_date < CURDATE()");
        } elseif ($filter == 'DropoutMoreThan1-Year') {
            $query->whereRaw("DATE_ADD(webxl_servicepool.create_date, INTERVAL 365 DAY) < CURDATE()");
        } elseif ($filter == 'CurrentQ') {
            $query->whereRaw("QUARTER(webxl_servicepool.create_date) = QUARTER(CURDATE()) AND YEAR(webxl_servicepool.create_date) = YEAR(CURDATE())");
        }

        $paginated = $query->orderBy('webxl_servicepool.id', 'desc')->paginate($limit);

        $records = collect($paginated->items())->map(function($record) {
            $record->sales_person = \DB::table('webxl_user')->where('user_id', $record->assignId)->value('name') ?: $record->assignId;
            $record->service_person = \DB::table('webxl_user')->where('user_id', $record->service_user_id)->value('name') ?: $record->service_user_id;
            $record->ta_person = \DB::table('webxl_user')->where('user_id', $record->ta_user)->value('name') ?: $record->ta_user;
            
            if ($record->phone) {
                $record->phone = substr($record->phone, 0, 4) . '******' . substr($record->phone, -2);
            }
            $record->secure_com_id = $this->encryptCompanyId($record->com_id);
            return $record;
        });

        return response()->json([
            'status' => 'success',
            'records' => $records,
            'pagination' => [
                'total' => $paginated->total(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
            ]
        ]);
    }

    /**
     * Get verified GM business verification profiles tracking list.
     */
    public function getGmBvPool(Request $request)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $teamUserIds = $this->getCustomerTeamUserIds($user, $activeRole);

        $limit = $request->query('limit', 20);

        $query = \DB::table('webxl_verify_gm')
            ->join('webxl_company', 'webxl_verify_gm.com_id', '=', 'webxl_company.id')
            ->leftJoin('webxl_com_detail', 'webxl_company.id', '=', 'webxl_com_detail.com_id')
            ->select([
                'webxl_verify_gm.id',
                'webxl_verify_gm.com_id',
                'webxl_verify_gm.user_id',
                'webxl_verify_gm.package',
                'webxl_verify_gm.price',
                'webxl_verify_gm.amount',
                'webxl_verify_gm.customer_dollars',
                'webxl_verify_gm.dollar_rate',
                'webxl_verify_gm.discount',
                'webxl_verify_gm.extra_discount',
                'webxl_verify_gm.extra_pkr_discount',
                'webxl_verify_gm.member_id',
                'webxl_verify_gm.order_id',
                'webxl_verify_gm.status',
                'webxl_verify_gm.coments',
                'webxl_verify_gm.create_request',
                'webxl_verify_gm.create_date',
                'webxl_verify_gm.acc_disc_status',
                'webxl_verify_gm.acc_pay_status',
                'webxl_verify_gm.ceo_disc_status',
                'webxl_verify_gm.webxl_pay_status',
                'webxl_verify_gm.webxl_pay_date',
                'webxl_verify_gm.alibaba',
                'webxl_verify_gm.renwal',
                'webxl_verify_gm.expire_date',
                'webxl_verify_gm.extension',
                'webxl_verify_gm.droupout',
                'webxl_verify_gm.webxl_behalf',
                'webxl_verify_gm.pay_date',
                'webxl_verify_gm.gm_update_status',
                'webxl_company.com_id AS company_identifier',
                'webxl_company.cname',
                'webxl_company.assignId',
                'webxl_com_detail.name AS holder_name',
                'webxl_com_detail.phone'
            ]);

        if (count($teamUserIds) > 1) {
            $query->whereIn('webxl_company.assignId', $teamUserIds);
        } else {
            $query->where('webxl_company.assignId', $user->user_id);
        }

        $paginated = $query->orderBy('webxl_verify_gm.id', 'desc')->paginate($limit);

        $records = collect($paginated->items())->map(function($record) {
            $record->gm_person = \DB::table('webxl_user')->where('user_id', $record->user_id)->value('name') ?: $record->user_id;
            if ($record->phone) {
                $record->phone = substr($record->phone, 0, 4) . '******' . substr($record->phone, -2);
            }
            $record->secure_com_id = $this->encryptCompanyId($record->com_id);
            return $record;
        });

        return response()->json([
            'status' => 'success',
            'records' => $records,
            'pagination' => [
                'total' => $paginated->total(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
            ]
        ]);
    }

    /**
     * Get claimable public pool listings.
     */
    public function getPublicPool(Request $request)
    {
        $limit = $request->query('limit', 20);

        $paginated = \DB::table('webxl_company')
            ->leftJoin('webxl_com_detail', 'webxl_company.id', '=', 'webxl_com_detail.com_id')
            ->leftJoin('webxl_user', 'webxl_company.assignId', '=', 'webxl_user.user_id')
            ->leftJoin('webxl_last_followup', 'webxl_company.id', '=', 'webxl_last_followup.com_id')
            ->leftJoin('webxl_gmaccount', 'webxl_company.id', '=', 'webxl_gmaccount.com_id')
            ->select([
                'webxl_company.id',
                'webxl_company.com_id',
                'webxl_company.cname',
                'webxl_company.contact',
                'webxl_company.city',
                'webxl_company.ntn',
                'webxl_company.grade',
                'webxl_company.comment',
                'webxl_company.assignId',
                'webxl_company.create_date',
                'webxl_user.name AS userAssignName',
                'webxl_com_detail.name AS holder_name',
                'webxl_com_detail.email',
                'webxl_com_detail.phone'
            ])
            ->where(function($q) {
                $q->whereNull('webxl_last_followup.com_id')
                  ->orWhereRaw("DATE_ADD(webxl_last_followup.create_date, INTERVAL 90 DAY) < CURDATE()");
            })
            ->whereNull('webxl_gmaccount.com_id')
            ->orderBy('webxl_company.id', 'desc')
            ->paginate($limit);

        $records = collect($paginated->items())->map(function($record) {
            $lastFollow = \DB::table('webxl_last_followup')
                ->where('com_id', $record->id)
                ->first(['username', 'cm', 'nc', 'ncm', 'note', 'create_date']);
            $record->last_followup = $lastFollow;

            if ($record->email) {
                $parts = explode('@', $record->email);
                if (count($parts) == 2) {
                    $record->email = substr($parts[0], 0, 4) . '******@' . $parts[1];
                }
            }
            if ($record->phone) {
                $record->phone = substr($record->phone, 0, 4) . '******' . substr($record->phone, -2);
            }
            $record->secure_com_id = $this->encryptCompanyId($record->id);
            return $record;
        });

        return response()->json([
            'status' => 'success',
            'records' => $records,
            'pagination' => [
                'total' => $paginated->total(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
            ]
        ]);
    }

    /**
     * Interactive monthly and quarterly reports.
     */
    public function getInServiceReport(Request $request)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $teamUserIds = $this->getCustomerTeamUserIds($user, $activeRole);

        $currentYear = date('Y');
        $nextYear = $currentYear + 1;

        $months = [
            '04' => 'April', '05' => 'May', '06' => 'June',
            '07' => 'July', '08' => 'August', '09' => 'September',
            '10' => 'October', '11' => 'November', '12' => 'December',
            '01' => 'January', '02' => 'February', '03' => 'March'
        ];

        $reportData = [];

        foreach ($months as $num => $name) {
            $year = in_array($num, ['01', '02', '03']) ? $nextYear : $currentYear;
            $start = "$year-$num-01";
            $end = date("Y-m-t", strtotime($start));

            // Total active in-service count
            $totalCount = \DB::table('webxl_servicepool')
                ->join('webxl_company', 'webxl_servicepool.com_id', '=', 'webxl_company.id')
                ->whereIn('webxl_company.assignId', $teamUserIds)
                ->whereBetween('webxl_servicepool.create_date', [$start, $end])
                ->count();

            // Renewed accounts
            $renewedCount = \DB::table('webxl_gmaccount')
                ->join('webxl_company', 'webxl_gmaccount.com_id', '=', 'webxl_company.id')
                ->whereIn('webxl_company.assignId', $teamUserIds)
                ->whereBetween('webxl_gmaccount.startData', [$start, $end])
                ->whereNotNull('webxl_gmaccount.LastStartDate')
                ->count();

            // Pending/Expired accounts
            $pendingCount = \DB::table('webxl_gmaccount')
                ->join('webxl_company', 'webxl_gmaccount.com_id', '=', 'webxl_company.id')
                ->whereIn('webxl_company.assignId', $teamUserIds)
                ->whereBetween('webxl_gmaccount.endData', [$start, $end])
                ->count();

            $reportData[] = [
                'month_num' => $num,
                'month_name' => $name,
                'year' => $year,
                'total' => $totalCount,
                'pending' => $pendingCount,
                'renewed' => $renewedCount,
            ];
        }

        return response()->json([
            'status' => 'success',
            'report' => $reportData
        ]);
    }

    /**
     * Get tabbed list of invoices.
     */
    public function getInvoices(Request $request)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $teamUserIds = $this->getCustomerTeamUserIds($user, $activeRole);

        $invoices = \DB::table('webxl_invoice')
            ->whereIn('user_id', $teamUserIds)
            ->orderBy('invoice_id', 'desc')
            ->get();

        $approved = [];
        $pending = [];
        $rejected = [];

        foreach ($invoices as $row) {
            $rowVal = (array)$row;
            if ($row->hod == 'Pending' || $row->account == 'Not Pay') {
                $pending[] = $rowVal;
            } elseif ($row->hod == 'Rejected' || $row->account == 'Rejected' || $row->hod == 'Cancel') {
                $rejected[] = $rowVal;
            } elseif ($row->hod == 'Approved' && $row->account != 'Not Pay') {
                $approved[] = $rowVal;
            }
        }

        return response()->json([
            'status' => 'success',
            'approved' => $approved,
            'pending' => $pending,
            'rejected' => $rejected
        ]);
    }

    /**
     * Get detailed invoice data.
     */
    public function getInvoiceDetails(Request $request, $id)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $teamUserIds = $this->getCustomerTeamUserIds($user, $activeRole);

        $invoice = \DB::table('webxl_invoice')
            ->where('invoice_id', $id)
            ->whereIn('user_id', $teamUserIds)
            ->first();

        if (!$invoice) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invoice not found.'
            ], 404);
        }

        $items = \DB::table('webxl_invoice_item')
            ->where('invoice_id', $id)
            ->orderBy('id', 'asc')
            ->get();

        $payments = \DB::table('webxl_invoice_item_pay')
            ->where('invoice_id', $id)
            ->orderBy('id', 'asc')
            ->get();

        $createdBy = \DB::table('webxl_user')->where('user_id', $invoice->user_id)->value('name') ?: 'Unknown';

        return response()->json([
            'status' => 'success',
            'invoice' => $invoice,
            'items' => $items,
            'payments' => $payments,
            'created_by_name' => $createdBy
        ]);
    }

    /**
     * Delete rejected invoice record.
     */
    public function deleteInvoice(Request $request, $id)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $teamUserIds = $this->getCustomerTeamUserIds($user, $activeRole);

        $invoice = \DB::table('webxl_invoice')
            ->where('invoice_id', $id)
            ->whereIn('user_id', $teamUserIds)
            ->first();

        if (!$invoice) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invoice not found or unauthorized.'
            ], 404);
        }

        // Only allow deleting cancel/rejected invoices
        if ($invoice->hod != 'Rejected' && $invoice->hod != 'Cancel' && $invoice->account != 'Rejected') {
            return response()->json([
                'status' => 'error',
                'message' => 'Only rejected or cancelled invoices can be deleted.'
            ], 400);
        }

        \DB::transaction(function() use ($id) {
            \DB::table('webxl_invoice')->where('invoice_id', $id)->delete();
            \DB::table('webxl_invoice_item')->where('invoice_id', $id)->delete();
            \DB::table('webxl_invoice_item_pay')->where('invoice_id', $id)->delete();
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Invoice deleted successfully.'
        ]);
    }

    /**
     * Get detailed quotation data.
     */
    public function getQuotationDetails(Request $request, $id)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $teamUserIds = $this->getCustomerTeamUserIds($user, $activeRole);

        $quotation = \DB::table('webxl_quotations')
            ->where('quo_id', $id)
            ->whereIn('user_id', $teamUserIds)
            ->first();

        if (!$quotation) {
            return response()->json([
                'status' => 'error',
                'message' => 'Quotation not found.'
            ], 404);
        }

        $items = \DB::table('webxl_quotation_items')
            ->where('quo_id', $id)
            ->orderBy('id', 'asc')
            ->get();

        $createdBy = \DB::table('webxl_user')->where('user_id', $quotation->user_id)->value('name') ?: 'Unknown';

        return response()->json([
            'status' => 'success',
            'quotation' => $quotation,
            'items' => $items,
            'created_by_name' => $createdBy
        ]);
    }

    /**
     * Save customer follow-up.
     */
    public function saveFollowup(Request $request)
    {
        $request->validate([
            'com_id' => 'required|integer',
            'purpose_call' => 'required|string',
            'service_for' => 'required|string',
            'method' => 'required|string',
            'next_date' => 'nullable|date',
            'reservation' => 'required|string',
            'note' => 'required|string',
            'talk_mint' => 'nullable|integer',
            'grade' => 'required|string',
            // Optional service details
            'report' => 'nullable|string',
            'start_rating_old' => 'nullable|string',
            'start_rating_new' => 'nullable|string',
            'up_salling_com' => 'nullable|string',
            'up_salling_yes' => 'nullable|string',
            'rfq_old' => 'nullable|string',
            'rfq_new' => 'nullable|string',
            'products_basic' => 'nullable|string',
            'products_potential' => 'nullable|string',
            'products_top' => 'nullable|string',
            'products_super' => 'nullable|string',
            'follow_rate' => 'nullable|string',
            'sample_num' => 'nullable|string',
            'sample_yes' => 'nullable|string',
            'order_num' => 'nullable|string',
            'order_yes' => 'nullable|string',
            'revenue_amo' => 'nullable|string',
            'revenue_yes' => 'nullable|string',
            'happy_alibaba' => 'nullable|string',
            'happy_webxl' => 'nullable|string',
        ]);

        $user = $request->user();
        $comId = $request->input('com_id');
        $grade = $request->input('grade');
        $purposeCall = $request->input('purpose_call');
        $serviceFor = $request->input('service_for');
        $method = $request->input('method');
        $nextDate = $request->input('next_date');
        $reservation = $request->input('reservation');
        $note = $request->input('note');
        $talkMint = $request->input('talk_mint') ?? 0;

        $startRatingOld = $request->input('start_rating_old') ?? '';
        $startRatingNew = $request->input('start_rating_new') ?? '';
        $upSallingCom = $request->input('up_salling_com') ?? '';
        $upSallingYes = $request->input('up_salling_yes') ?? '';
        $rfqOld = $request->input('rfq_old') ?? '';
        $rfqNew = $request->input('rfq_new') ?? '';
        $productsBasic = $request->input('products_basic') ?? '';
        $productsPotential = $request->input('products_potential') ?? '';
        $productsTop = $request->input('products_top') ?? '';
        $productsSuper = $request->input('products_super') ?? '';
        $sampleNum = $request->input('sample_num') ?? '';
        $sampleYes = $request->input('sample_yes') ?? '';
        $orderNum = $request->input('order_num') ?? '';
        $orderYes = $request->input('order_yes') ?? '';
        $revenueAmo = $request->input('revenue_amo') ?? '';
        $revenueYes = $request->input('revenue_yes') ?? '';

        $startRating = 'Old-' . $startRatingOld . '/ New-' . $startRatingNew;
        $upSalling = $upSallingYes . '/' . $upSallingCom;
        $rfq = 'Old-' . $rfqOld . '/  New-' . $rfqNew;
        $sample = $sampleYes . '/ Num-' . $sampleNum;
        $order = $orderYes . '/ Num-' . $orderNum;
        $revenue = $revenueYes . '/ $' . $revenueAmo;
        $products = 'B-' . $productsBasic . '/ P-' . $productsPotential . '/ T-' . $productsTop . '/ S-' . $productsSuper;

        $uname = \DB::table('webxl_user')->where('user_id', $user->user_id)->value('name') ?: $user->username;

        \DB::transaction(function() use (
            $comId, $user, $uname, $purposeCall, $serviceFor, $method, $nextDate, $reservation, $note, $talkMint,
            $request, $startRating, $upSalling, $rfq, $products, $sample, $order, $revenue, $grade
        ) {
            // Insert followup
            \DB::table('webxl_followup')->insert([
                'com_id' => $comId,
                'uid' => $user->user_id,
                'username' => $uname,
                'purpose_call' => $purposeCall,
                'service_for' => $serviceFor,
                'cm' => $method,
                'nc' => $nextDate,
                'ncm' => $reservation,
                'answer' => '',
                'note' => $note,
                'tk_mint' => $talkMint,
                'create_date' => now()
            ]);

            // Insert followup service
            \DB::table('webxl_followup_service')->insert([
                'com_id' => $comId,
                'uid' => $user->user_id,
                'username' => $uname,
                'report' => $request->input('report') ?? '',
                'start_rating' => $startRating,
                'up_salling' => $upSalling,
                'rfq' => $rfq,
                'products' => $products,
                'follow_rate' => $request->input('follow_rate') ?? '',
                'sample' => $sample,
                'order' => $order,
                'revenue' => $revenue,
                'happy_alibaba' => $request->input('happy_alibaba') ?? '',
                'happy_webxl' => $request->input('happy_webxl') ?? '',
            ]);

            // Add history
            \DB::table('webxl_com_history')->insert([
                'com_id' => $comId,
                'tilte' => 'Follow Up',
                'detail' => "Follow the customer by $method and user response $note",
                'addBy' => $uname,
                'create_date' => now()
            ]);

            // Update grade if changed
            $company = \DB::table('webxl_company')->where('id', $comId)->first();
            if ($company && $company->grade != $grade) {
                \DB::table('webxl_company')->where('id', $comId)->update([
                    'grade' => $grade
                ]);
                \DB::table('webxl_com_history')->insert([
                    'com_id' => $comId,
                    'tilte' => 'Grade Changed',
                    'detail' => "Company Grade Change form {$company->grade} To $grade",
                    'addBy' => $uname,
                    'create_date' => now()
                ]);
            }

            // Update or insert last followup cache
            $exists = \DB::table('webxl_last_followup')->where('com_id', $comId)->exists();
            if ($exists) {
                \DB::table('webxl_last_followup')->where('com_id', $comId)->update([
                    'uid' => $user->user_id,
                    'username' => $uname,
                    'cm' => $method,
                    'nc' => $nextDate,
                    'ncm' => $reservation,
                    'note' => $note,
                    'create_date' => now()
                ]);
            } else {
                \DB::table('webxl_last_followup')->insert([
                    'com_id' => $comId,
                    'uid' => $user->user_id,
                    'username' => $uname,
                    'cm' => $method,
                    'nc' => $nextDate,
                    'ncm' => $reservation,
                    'note' => $note,
                    'create_date' => now()
                ]);
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Follow-up registered successfully.'
        ]);
    }

    /**
     * Lookup companies for dropdown suggestions.
     */
    public function lookupCompanies(Request $request)
    {
        $user = $request->user();
        $activeRole = $request->header('X-Active-Role');
        $teamUserIds = $this->getCustomerTeamUserIds($user, $activeRole);

        $search = $request->query('query', '');

        $query = \DB::table('webxl_company')
            ->select(['id', 'cname', 'com_id']);

        if (count($teamUserIds) > 1) {
            $query->whereIn('assignId', $teamUserIds);
        } else {
            $query->where('assignId', $user->user_id);
        }

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('cname', 'LIKE', '%' . $search . '%')
                  ->orWhere('com_id', 'LIKE', '%' . $search . '%');
            });
        }

        $companies = $query->limit(30)->get();

        return response()->json([
            'status' => 'success',
            'companies' => $companies
        ]);
    }

    /**
     * Get all services packages from webxl_ab_packages.
     */
    public function getPackages()
    {
        try {
            $packages = \DB::table('webxl_ab_packages')
                ->where('ref_id', '0')
                ->orderBy('id', 'asc')
                ->get();
            return response()->json([
                'status' => 'success',
                'packages' => $packages
            ]);
        } catch (\Exception $e) {
            $fallback = [
                ['id' => 1, 'name' => 'Basic', 'price' => 1399, 'ref_id' => 0],
                ['id' => 2, 'name' => 'Basic Plus', 'price' => 1999, 'ref_id' => 0],
                ['id' => 3, 'name' => 'GGS Digital', 'price' => 899, 'ref_id' => 0],
                ['id' => 4, 'name' => 'Standard', 'price' => 2999, 'ref_id' => 0],
                ['id' => 5, 'name' => 'Premium', 'price' => 4999, 'ref_id' => 0],
                ['id' => 6, 'name' => 'Verified Supplier', 'price' => 9999, 'ref_id' => 0],
                ['id' => 7, 'name' => 'Kwa', 'price' => 0, 'ref_id' => 0],
                ['id' => 13, 'name' => 'Cat', 'price' => 0, 'ref_id' => 0],
                ['id' => 14, 'name' => 'Ai', 'price' => 0, 'ref_id' => 0],
                ['id' => 15, 'name' => 'Psa', 'price' => 567, 'ref_id' => 0],
                ['id' => 17, 'name' => 'Rc-Up', 'price' => 0, 'ref_id' => 0],
                ['id' => 18, 'name' => 'KAP-Package', 'price' => 10999, 'ref_id' => 0],
                ['id' => 19, 'name' => 'GGS Pro', 'price' => 2799, 'ref_id' => 0],
                ['id' => 20, 'name' => 'KWA-KAP', 'price' => 3000, 'ref_id' => 0],
            ];
            return response()->json([
                'status' => 'success',
                'packages' => $fallback
            ]);
        }
    }

    /**
     * Fetch existing records for duplicate GM warning.
     */
    public function fetchExistingRecords(Request $request)
    {
        $comid = intval($request->query('com_id'));
        if (!$comid) {
            return response()->json(['success' => false, 'message' => 'Invalid company ID'], 400);
        }

        $fullyActive = \DB::table('webxl_verify_gm')
            ->where('com_id', $comid)
            ->orderBy('create_request', 'desc')
            ->get();

        $installmentRecords = \DB::table('webxl_verify_gm_delay_amount')
            ->where('com_id', $comid)
            ->orderBy('create_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'fully_active' => $fullyActive,
            'installment_records' => $installmentRecords,
        ]);
    }

    /**
     * Store new GM account verification request.
     */
    public function storeGm(Request $request)
    {
        $request->validate([
            'comid' => 'required|integer',
            'package_type' => 'required|string',
            'acc_status' => 'required|string',
            'newGm' => 'required|string',
            'payment' => 'required|numeric',
            'pkr_amount' => 'required|numeric',
            'dollar_rate' => 'required|numeric',
            'package_price' => 'required|numeric',
            'customer_dollars' => 'required|numeric',
            'member_id' => 'nullable|string',
            'order_id' => 'nullable|string',
            'dollar_discount' => 'nullable|numeric',
            'extra_dollar_discount' => 'nullable|numeric',
            'extra_pkr_discount' => 'nullable|numeric',
            'expire_date' => 'nullable|date',
            'droupout' => 'nullable|string',
            'extension' => 'nullable|string',
            'delay_amount' => 'nullable|string',
            'note' => 'nullable|string',
            'online_payment_screen_short' => 'nullable|file|image|max:10240',
            'installment_rows' => 'nullable|string',
        ]);

        $comid = $request->input('comid');
        $package_type = $request->input('package_type');
        $acc_status = $request->input('acc_status');
        $newGm = $request->input('newGm');
        $payment = $request->input('payment');
        $pkr_amount = $request->input('pkr_amount');
        $dollar_rate = $request->input('dollar_rate');
        $package_price = $request->input('package_price');
        $customer_dollars = $request->input('customer_dollars');
        $member_id = $request->input('member_id') ?? '';
        $order_id = $request->input('order_id') ?? '';
        $dollar_discount = $request->input('dollar_discount') ?? 0;
        $extra_dollar_discount = $request->input('extra_dollar_discount') ?? 0;
        $extra_pkr_discount = $request->input('extra_pkr_discount') ?? 0;
        $expire_date = $request->input('expire_date');
        $droupout = $request->input('droupout') ?? '';
        $extension = $request->input('extension') ?? '';
        $delay_amount = $request->input('delay_amount') ?? '';
        $note = $request->input('note') ?? '';

        $company = \DB::table('webxl_company')->where('id', $comid)->first();
        if (!$company) {
            return response()->json([
                'status' => 'error',
                'message' => 'Company not found.'
            ], 404);
        }

        // Check if temporary GM with non-deleted status exists
        $temGmExists = \DB::table('webxl_tem_gm')
            ->where('com_id', $comid)
            ->whereNotIn('status', ['deleted', 'clear'])
            ->exists();

        if ($temGmExists) {
            return response()->json([
                'status' => 'error',
                'message' => 'This company GM verification request is blocked by a temporary GM account.'
            ], 400);
        }

        $user = $company->assignId;
        $authUserId = $request->user()->user_id;
        $datetime = now();

        $picName = null;
        if ($request->hasFile('online_payment_screen_short')) {
            $file = $request->file('online_payment_screen_short');
            $ex = $file->getClientOriginalExtension();
            $picName = 'pay_' . $comid . '_' . time() . '.' . $ex;
            $destPath = public_path('uploads/gm_payment_screen_short');
            if (!file_exists($destPath)) {
                mkdir($destPath, 0755, true);
            }
            $file->move($destPath, $picName);
        }

        $ceo_disc_status = ($extra_dollar_discount > 0) ? 'Pending' : 'Approved';

        \DB::transaction(function() use (
            $comid, $package_type, $payment, $pkr_amount, $dollar_rate, $user, $authUserId, 
            $acc_status, $note, $newGm, $datetime, $member_id, $order_id, $dollar_discount, 
            $extra_dollar_discount, $customer_dollars, $package_price, $extra_pkr_discount, 
            $picName, $expire_date, $droupout, $extension, $delay_amount, $request, $ceo_disc_status
        ) {
            // Insert into webxl_verify_gm
            $last_id = \DB::table('webxl_verify_gm')->insertGetId([
                'package' => $package_type,
                'price' => $payment,
                'amount' => $pkr_amount,
                'dollar_rate' => $dollar_rate,
                'discount' => $dollar_discount,
                'extra_discount' => $extra_dollar_discount,
                'com_id' => $comid,
                'user_id' => $user,
                'add_by' => $authUserId,
                'member_id' => $member_id,
                'order_id' => $order_id,
                'status' => $acc_status,
                'coments' => $note,
                'create_request' => $datetime,
                'renwal' => $newGm,
                'extension' => $extension,
                'droupout' => $droupout,
                'acc_disc_status' => 'Pending',
                'ceo_disc_status' => $ceo_disc_status,
                'alibaba' => 'Pending',
                'webxl_pay_status' => 'Pending',
                'webxl_behalf' => $delay_amount,
                'customer_dollars' => $customer_dollars,
                'package_price' => $package_price,
                'extra_pkr_discount' => $extra_pkr_discount,
                'screen_shot' => $picName,
                'expire_date' => $expire_date,
                'create_date' => $datetime,
            ]);

            // Update or insert into webxl_gmaccount
            $gmAccountExists = \DB::table('webxl_gmaccount')->where('com_id', $comid)->exists();
            if ($gmAccountExists) {
                \DB::table('webxl_gmaccount')
                    ->where('com_id', $comid)
                    ->update([
                        'user_id' => $user,
                        'renwal' => $newGm,
                        'date_btn' => 'enable'
                    ]);
            } else {
                \DB::table('webxl_gmaccount')->insert([
                    'com_id' => $comid,
                    'user_id' => $user,
                    'startData' => null,
                    'renwal' => 0,
                    'date_btn' => 'enable',
                    'create_data' => $datetime
                ]);
            }

            // Project overview update via token
            $token = \DB::table('webxl_dep_project_comm')
                ->where('com_id', $comid)
                ->orderBy('id', 'desc')
                ->value('token');

            if ($token) {
                \DB::table('webxl_dep_project_comm')
                    ->where('token', $token)
                    ->update([
                        'ab_type' => $newGm,
                        'ab_package' => $package_type,
                        'ab_dollars' => $payment,
                        'ab_cash_status' => $acc_status
                    ]);
            }

            // GM Account History
            $name = \DB::table('webxl_user')->where('user_id', $authUserId)->value('name') ?: '';
            \DB::table('webxl_gmaccount_history')->insert([
                'com_id' => $comid,
                'addBy' => $name,
                'user_id' => $authUserId,
                'title' => 'Gm Created',
            ]);

            // Customer Support API entry
            \DB::table('webxl_customer_support_api')->insert([
                'com_id' => $comid,
                'user_id' => $authUserId,
                'data_send' => 0,
            ]);

            // Save delayed/installment rows
            if (($delay_amount === 'Delay' || $delay_amount === 'Installment') && $request->filled('installment_rows')) {
                $rows = json_decode($request->input('installment_rows'), true) ?? [];
                foreach ($rows as $row) {
                    $delay_dollars = floatval($row['delay_dollars'] ?? 0);
                    $delay_pkr = floatval($row['delay_pkr_amount'] ?? 0);
                    $cheque_no = $row['cheque_no'] ?? '';
                    $pay_date = $row['delay_pay_Data_show'] ?? null;
                    \DB::table('webxl_verify_gm_delay_amount')->insert([
                        'com_id' => $comid,
                        'gmid' => $last_id,
                        'delay_dollars' => $delay_dollars,
                        'delay_pkr' => $delay_pkr,
                        'delay_dollar_status' => $delay_amount,
                        'user_id' => $user,
                        'cheque_no' => $cheque_no,
                        'pay_date' => $pay_date,
                        'acc_status' => 'Pending',
                        'alibaba' => 'Pending',
                        'create_at' => now(),
                    ]);
                }
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => 'GM verification request registered successfully.'
        ]);
    }

    /**
     * Update GM request fields before approval.
     */
    public function updateGm(Request $request)
    {
        $request->validate([
            'update_gm_id' => 'required|integer',
            'update_com_id' => 'required|integer',
            'update_order_id' => 'required|string',
            'update_order_dollar' => 'required|numeric',
            'update_ab_disc' => 'required|numeric',
            'update_ab__extra_disc' => 'required|numeric',
        ]);

        $gmId = $request->input('update_gm_id');
        $comId = $request->input('update_com_id');
        $orderId = $request->input('update_order_id');
        $orderDollar = $request->input('update_order_dollar');
        $abDisc = $request->input('update_ab_disc');
        $extraDisc = $request->input('update_ab__extra_disc');
        $authUserId = $request->user()->user_id;

        $gm = \DB::table('webxl_verify_gm')
            ->where('id', $gmId)
            ->where('com_id', $comId)
            ->where('user_id', $authUserId)
            ->first();

        if (!$gm) {
            return response()->json([
                'status' => 'error',
                'message' => 'Record not found or not authorized.'
            ], 404);
        }

        if ($gm->acc_disc_status === 'Approved' || $gm->ceo_disc_status === 'Approved' || $gm->acc_disc_status === 'Refund') {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot update an approved or refunded GM request.'
            ], 400);
        }

        $updated = \DB::table('webxl_verify_gm')
            ->where('id', $gmId)
            ->update([
                'price' => $orderDollar,
                'discount' => $abDisc,
                'extra_discount' => $extraDisc,
                'order_id' => $orderId,
                'acc_disc_status' => 'Pending',
                'ceo_disc_status' => 'Pending',
                'updated_at' => now(),
            ]);

        if ($updated) {
            return response()->json([
                'status' => 'success',
                'message' => 'GM verification request updated successfully.'
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Failed to update GM request.'
        ], 400);
    }

    /**
     * Submit GM change/update request.
     */
    public function requestGmUpdate(Request $request)
    {
        $request->validate([
            'update_gm_id_for_req' => 'required|integer',
            'update_com_id_for_req' => 'required|integer',
            'detail' => 'required|string',
        ]);

        $gmId = $request->input('update_gm_id_for_req');
        $comId = $request->input('update_com_id_for_req');
        $detail = $request->input('detail');
        $authUserId = $request->user()->user_id;

        $updated = \DB::table('webxl_verify_gm')
            ->where('id', $gmId)
            ->where('com_id', $comId)
            ->where('user_id', $authUserId)
            ->update([
                'updateBy' => $authUserId,
                'gm_update_request' => now(),
                'gm_update_status' => 'Pending',
                'gm_update_comment' => $detail,
                'updated_at' => now(),
            ]);

        if ($updated) {
            return response()->json([
                'status' => 'success',
                'message' => 'GM update request submitted successfully.'
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Failed to request GM update. Verify ID or permissions.'
        ], 400);
    }

    /**
     * Delete a GM verification request before approval.
     */
    public function deleteGm(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
        ]);

        $id = $request->input('id');
        $authUserId = $request->user()->user_id;

        $gm = \DB::table('webxl_verify_gm')
            ->where('id', $id)
            ->where('user_id', $authUserId)
            ->first();

        if (!$gm) {
            return response()->json([
                'status' => 'error',
                'message' => 'Record not found or not authorized.'
            ], 404);
        }

        $isApproved = ($gm->acc_disc_status === 'Approved') || ($gm->ceo_disc_status === 'Approved') || ($gm->acc_disc_status === 'Refund');

        if ($isApproved) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot delete an approved or refunded GM request.'
            ], 400);
        }

        \DB::transaction(function() use ($id) {
            \DB::table('webxl_verify_gm')->where('id', $id)->delete();
            \DB::table('webxl_verify_gm_delay_amount')
                ->where('gmid', $id)
                ->where('acc_status', 'Pending')
                ->delete();
        });

        return response()->json([
            'status' => 'success',
            'message' => 'GM verification request deleted successfully.'
        ]);
    }

    /**
     * Get all GM verification requests globally with category and status filters.
     */
    public function getCreateGmPool(Request $request)
    {
        $limit = $request->query('limit', 20);
        $category = $request->query('category', 'all');
        $status = $request->query('status', 'all');

        $query = \DB::table('webxl_verify_gm')
            ->join('webxl_company', 'webxl_verify_gm.com_id', '=', 'webxl_company.id')
            ->leftJoin('webxl_com_detail', 'webxl_company.id', '=', 'webxl_com_detail.com_id')
            ->select([
                'webxl_verify_gm.id',
                'webxl_verify_gm.com_id',
                'webxl_verify_gm.user_id',
                'webxl_verify_gm.package',
                'webxl_verify_gm.price',
                'webxl_verify_gm.amount',
                'webxl_verify_gm.customer_dollars',
                'webxl_verify_gm.dollar_rate',
                'webxl_verify_gm.discount',
                'webxl_verify_gm.extra_discount',
                'webxl_verify_gm.extra_pkr_discount',
                'webxl_verify_gm.member_id',
                'webxl_verify_gm.order_id',
                'webxl_verify_gm.status',
                'webxl_verify_gm.coments',
                'webxl_verify_gm.create_request',
                'webxl_verify_gm.create_date',
                'webxl_verify_gm.acc_disc_status',
                'webxl_verify_gm.acc_pay_status',
                'webxl_verify_gm.ceo_disc_status',
                'webxl_verify_gm.webxl_pay_status',
                'webxl_verify_gm.webxl_pay_date',
                'webxl_verify_gm.alibaba',
                'webxl_verify_gm.renwal',
                'webxl_verify_gm.expire_date',
                'webxl_verify_gm.extension',
                'webxl_verify_gm.droupout',
                'webxl_verify_gm.webxl_behalf',
                'webxl_verify_gm.pay_date',
                'webxl_company.com_id AS company_identifier',
                'webxl_company.cname',
                'webxl_company.assignId',
                'webxl_com_detail.name AS holder_name',
                'webxl_com_detail.phone'
            ]);

        // Category Filter
        if ($category === 'standard') {
            $query->where(function($q) {
                $q->whereNull('webxl_verify_gm.webxl_behalf')
                  ->orWhere('webxl_verify_gm.webxl_behalf', '');
            })->where('webxl_verify_gm.alibaba', 'Pending')
              ->where(function($q) {
                  $q->whereNull('webxl_verify_gm.child_ids')
                    ->orWhere('webxl_verify_gm.child_ids', '');
              });
        } elseif ($category === 'delay') {
            $query->where('webxl_verify_gm.webxl_behalf', 'Delay');
        } elseif ($category === 'installment') {
            $query->where('webxl_verify_gm.alibaba', 'Pending')
                  ->where('webxl_verify_gm.webxl_behalf', 'Installment')
                  ->where('webxl_verify_gm.acc_disc_status', '!=', 'Refund');
        }

        // Status Filter
        if ($status === 'approved') {
            $query->where('webxl_verify_gm.ceo_disc_status', 'Approved')
                  ->where('webxl_verify_gm.acc_disc_status', '!=', 'Rejected');
        } elseif ($status === 'ceo_rejected') {
            $query->where('webxl_verify_gm.ceo_disc_status', 'Rejected');
        } elseif ($status === 'acc_rejected') {
            $query->where('webxl_verify_gm.acc_disc_status', 'Rejected');
        }

        $paginated = $query->orderBy('webxl_verify_gm.id', 'desc')->paginate($limit);

        $records = collect($paginated->items())->map(function($record) {
            $record->gm_person = \DB::table('webxl_user')->where('user_id', $record->user_id)->value('name') ?: $record->user_id;
            $record->salesperson = \DB::table('webxl_user')->where('user_id', $record->assignId)->value('name') ?: $record->assignId;
            return $record;
        });

        return response()->json([
            'status' => 'success',
            'records' => $records,
            'pagination' => [
                'total' => $paginated->total(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
            ]
        ]);
    }

    /**
     * Update the accountant discount status for a GM verification request.
     */
    public function updateVerifyGmStatus(Request $request)
    {
        $request->validate([
            'gmid' => 'required|integer',
            'acc_disc_status' => 'required|string|in:Pending,Approved,Rejected',
        ]);

        $gmid = $request->input('gmid');
        $accStatus = $request->input('acc_disc_status');

        $updated = \DB::table('webxl_verify_gm')
            ->where('id', $gmid)
            ->update([
                'acc_disc_status' => $accStatus,
                'updated_at' => now(),
            ]);

        if ($updated) {
            return response()->json([
                'status' => 'success',
                'message' => 'Account status updated successfully.'
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Failed to update status. Record not found or no changes made.'
        ], 400);
    }

    /**
     * Encrypt a company ID.
     */
    private function encryptCompanyId($id)
    {
        $encrypted = \Crypt::encryptString((string)$id);
        return rtrim(strtr(base64_encode($encrypted), '+/', '-_'), '=');
    }

    /**
     * Decrypt a company ID.
     */
    private function decryptCompanyId($token)
    {
        try {
            $decoded = base64_decode(strtr($token, '-_', '+/'));
            return (int)\Crypt::decryptString($decoded);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Get details of a single company by encrypted token.
     */
    public function getCompanyDetail(Request $request, $token)
    {
        $comId = $this->decryptCompanyId($token);
        if (!$comId) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid company token.'
            ], 400);
        }

        $user = $request->user();

        // 1. Fetch webxl_company
        $company = \DB::table('webxl_company')->where('id', $comId)->first();
        if (!$company) {
            return response()->json([
                'status' => 'error',
                'message' => 'Company not found.'
            ], 404);
        }

        // 2. Fetch webxl_com_detail
        $detail = \DB::table('webxl_com_detail')->where('com_id', $comId)->first();

        // 3. Fetch CompanyDetailPage stats
        $stats = \DB::table('webxl_followup')
            ->selectRaw('COUNT(id) AS totalContact, MAX(create_date) AS last_contact_date')
            ->where('com_id', $comId)
            ->where('uid', $user->user_id)
            ->first();

        // 4. Fetch CompanyDomainDetailPage products (domain, ssl, hosting)
        $domainProducts = \DB::table('webxl_sell')
            ->leftJoin('webxl_sell_products', 'webxl_sell.id', '=', 'webxl_sell_products.sell_id')
            ->where('webxl_sell.com_id', $comId)
            ->select([
                'webxl_sell.domain_name',
                'webxl_sell.reg_date',
                'webxl_sell_products.pro_type',
                'webxl_sell_products.start_date',
                'webxl_sell_products.end_date'
            ])
            ->get();

        // 5. Fetch GM Verification package & status (verifyGm)
        $verifyGm = \DB::table('webxl_verify_gm')
            ->where('com_id', $comId)
            ->whereNotIn('package', ['Kwa', 'Ai', 'CAT'])
            ->orderBy('id', 'desc')
            ->first();

        // 6. Fetch GM Account details (gmCom)
        $gmAccount = \DB::table('webxl_gmaccount')
            ->where('com_id', $comId)
            ->orderBy('id', 'desc')
            ->first();

        return response()->json([
            'status' => 'success',
            'data' => [
                'com_id' => $comId,
                'company' => $company,
                'detail' => $detail,
                'stats' => $stats,
                'domainProducts' => $domainProducts,
                'verifyGm' => $verifyGm,
                'gmAccount' => $gmAccount
            ]
        ]);
    }

    /**
     * Get tab history lists for a company by tabType.
     */
    public function getCompanyHistoryTab(Request $request, $token, $tabType)
    {
        $comId = $this->decryptCompanyId($token);
        if (!$comId) {
            return response()->json(['status' => 'error', 'message' => 'Invalid token.'], 400);
        }

        $user = $request->user();
        $data = [];

        switch ($tabType) {
            case 'contact_history':
                $data = \DB::table('webxl_followup')
                    ->where('com_id', $comId)
                    ->where('uid', $user->user_id)
                    ->orderBy('id', 'desc')
                    ->get();
                break;

            case 'company_history':
                $data = \DB::table('webxl_com_history')
                    ->where('com_id', $comId)
                    ->orderBy('id', 'desc')
                    ->get();
                break;

            case 'quotation_history':
                $data = \DB::table('webxl_quotations')
                    ->where('com_id', $comId)
                    ->orderBy('quo_id', 'desc')
                    ->get();
                break;

            case 'quotation_templates':
                $data = \DB::table('webxl_quotations')
                    ->where('com_id', $comId)
                    ->where('quo_save', 1)
                    ->orderBy('quo_id', 'desc')
                    ->get();
                break;

            case 'invoice_history':
                $data = \DB::table('webxl_invoice')
                    ->where('com_id', $comId)
                    ->orderBy('invoice_id', 'desc')
                    ->get();
                break;

            default:
                return response()->json(['status' => 'error', 'message' => 'Invalid tab type.'], 400);
        }

        // Add helper usernames
        if (in_array($tabType, ['quotation_history', 'quotation_templates', 'invoice_history'])) {
            $data = collect($data)->map(function($row) {
                $row->username = \DB::table('webxl_user')->where('user_id', $row->user_id)->value('name') ?: $row->user_id;
                return $row;
            });
        }

        return response()->json([
            'status' => 'success',
            'tab' => $tabType,
            'records' => $data
        ]);
    }

    /**
     * Get duplicate companies for the target company.
     */
    public function getCompanyDuplicates(Request $request, $token)
    {
        $comId = $this->decryptCompanyId($token);
        if (!$comId) {
            return response()->json(['status' => 'error', 'message' => 'Invalid token.'], 400);
        }

        $cname = $request->query('cname');
        if (empty($cname)) {
            return response()->json(['status' => 'error', 'message' => 'Company name is required.'], 400);
        }

        // Fetch similar companies
        $companies = \DB::table('webxl_company')
            ->where('cname', 'LIKE', '%' . $cname . '%')
            ->where('id', '!=', $comId)
            ->get();

        $similar = collect($companies)->map(function($company) {
            $companyData = (array)$company;
            $companyData['assignedUserName'] = null;
            $companyData['gmaccounts'] = [];
            $companyData['invoices'] = [];

            if (!empty($company->assignId)) {
                $companyData['assignedUserName'] = \DB::table('webxl_user')->where('user_id', $company->assignId)->value('name');
            }

            // GM Accounts
            $companyData['gmaccounts'] = \DB::table('webxl_gmaccount')
                ->where('com_id', $company->id)
                ->get();

            // Invoices
            $companyData['invoices'] = \DB::table('webxl_invoice')
                ->where('com_id', $company->id)
                ->get();

            $companyData['secure_com_id'] = $this->encryptCompanyId($company->id);
            return $companyData;
        });

        return response()->json([
            'success' => true,
            'companies' => $similar
        ]);
    }

    /**
     * Save dynamic company follow-up (supporting multi-services, grades, and attachments).
     */
    public function saveCompanyFollowup(Request $request)
    {
        $request->validate([
            'secure_com_id' => 'required|string',
            'reservation' => 'required|string',
            'talk_mint_res' => 'nullable|integer',
            'main_services' => 'required|array',
            'sub_services' => 'required|array', // key-value maps of service details
        ]);

        $token = $request->input('secure_com_id');
        $comId = $this->decryptCompanyId($token);
        if (!$comId) {
            return response()->json(['status' => 'error', 'message' => 'Invalid company token.'], 400);
        }

        $user = $request->user();
        $uname = \DB::table('webxl_user')->where('user_id', $user->user_id)->value('name') ?: $user->username;
        $reservation = $request->input('reservation');
        $talkMintRes = $request->input('talk_mint_res') ?? 0;
        $mainServices = $request->input('main_services');
        $subServicesInput = $request->input('sub_services');

        $mainServiceIdMap = [
            '1' => '316',
            '2' => '317',
            '3' => '318',
            '4' => '319'
        ];

        $serviceMap = [
            '316' => 'Alibaba Membership',
            '317' => 'Alibaba Services',
            '318' => 'Design Development',
            '319' => 'Domain Hosting'
        ];

        $selectedServices = [];
        $allNotes = [];
        $allGrades = [];

        foreach ($mainServices as $serviceKey) {
            $serviceKey = (string)$serviceKey;
            $dbServiceId = $mainServiceIdMap[$serviceKey] ?? $serviceKey;
            $subServicesForMain = $subServicesInput[$serviceKey] ?? [];

            foreach ($subServicesForMain as $idx => $fields) {
                if (empty($fields['purpose']) || empty($fields['grade']) || empty($fields['method']) || empty($fields['comment']) || empty($fields['next_date']) || empty($fields['note'])) {
                    continue; // Skip incomplete subservices
                }

                $selectedServices[] = [
                    'main_service_id' => $dbServiceId,
                    'service_key' => $serviceKey,
                    'sub_service_name' => $fields['sub_service_name'] ?? '',
                    'service_index' => $idx,
                    'purpose' => $fields['purpose'],
                    'grade' => $fields['grade'],
                    'method' => $fields['method'],
                    'comment' => $fields['comment'],
                    'next_date' => $fields['next_date'],
                    'note' => $fields['note'],
                    'talk_time' => $fields['talk_time'] ?? 0
                ];

                $allNotes[] = $fields['note'];
                $allGrades[] = $fields['grade'];
            }
        }

        if (empty($selectedServices)) {
            return response()->json(['status' => 'error', 'message' => 'Please fill in all details for at least one checked subservice.'], 400);
        }

        $firstService = $selectedServices[0];
        $primaryPurpose = $firstService['purpose'];
        $primaryGrade = $firstService['grade'];
        $primaryMethod = $firstService['method'];
        $primaryNote = implode(' | ', array_unique(array_filter(array_map('trim', $allNotes))));
        $primaryTalkTime = $firstService['talk_time'];
        $primaryNextDate = $firstService['next_date'];

        $serviceNames = [];
        foreach ($mainServices as $sid) {
            $mapped = $mainServiceIdMap[(string)$sid] ?? $sid;
            if (isset($serviceMap[$mapped])) {
                $serviceNames[] = $serviceMap[$mapped];
            }
        }
        $serviceFor = implode(', ', $serviceNames);

        \DB::beginTransaction();
        try {
            // 1. Insert into webxl_followup
            $followupId = \DB::table('webxl_followup')->insertGetId([
                'com_id' => $comId,
                'uid' => $user->user_id,
                'username' => $uname,
                'purpose_call' => $primaryPurpose,
                'service_for' => $serviceFor,
                'cm' => $primaryMethod,
                'nc' => $primaryNextDate,
                'ncm' => $reservation,
                'answer' => '',
                'note' => $primaryNote,
                'tk_mint' => $primaryTalkTime,
                'create_date' => now()
            ]);

            // 2. Insert sub-services and handle uploaded files
            foreach ($selectedServices as $serviceData) {
                $serviceDetailId = \DB::table('webxl_follow_up_services')->insertGetId([
                    'service_id' => $serviceData['main_service_id'],
                    'follow_up_id' => $followupId,
                    'service_type' => $serviceData['sub_service_name'],
                    'service_grade' => $serviceData['grade'],
                    'service_comment' => $serviceData['comment'],
                    'purpose' => $serviceData['purpose'],
                    'method' => $serviceData['method'],
                    'next_date' => $serviceData['next_date'],
                    'note' => $serviceData['note'],
                    'talk_time' => $serviceData['talk_time'],
                    'added_by' => $user->user_id,
                    'created_at' => now(),
                    'updated_at' => now()
                ]);

                // Handle files if uploaded
                $fileKey = "meeting_proof_" . $serviceData['service_key'] . "_" . $serviceData['service_index'];
                if ($request->hasFile($fileKey)) {
                    $files = $request->file($fileKey);
                    if (!is_array($files)) {
                        $files = [$files];
                    }

                    foreach ($files as $file) {
                        if ($file->isValid()) {
                            $ext = $file->getClientOriginalExtension();
                            if (in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'gif'])) {
                                $uniqueName = uniqid() . '_' . time() . '.' . $ext;
                                $file->move(public_path('uploads/meeting_proofs'), $uniqueName);

                                \DB::table('webxl_follow_up_images')->insert([
                                    'user_id' => $user->user_id,
                                    'company_id' => $comId,
                                    'follow_up_id' => $followupId,
                                    'service_detail_id' => $serviceDetailId,
                                    'image' => $uniqueName,
                                    'created_at' => now()
                                ]);
                            }
                        }
                    }
                }
            }

            // 3. Log history and update grade if changed
            $this->comHistory($comId, "Follow Up", "Follow up with multiple services: {$serviceFor}. Notes: {$primaryNote}", $user->user_id);

            $currentGrade = \DB::table('webxl_company')->where('id', $comId)->value('grade');
            if ($currentGrade !== $primaryGrade) {
                \DB::table('webxl_company')->where('id', $comId)->update(['grade' => $primaryGrade]);
                $this->comHistory($comId, "Grade Changed", "Company Grade Change from {$currentGrade} To {$primaryGrade}", $user->user_id);
            }

            // 4. Update last followup log
            $checkLast = \DB::table('webxl_last_followup')->where('com_id', $comId)->first();
            if ($checkLast) {
                \DB::table('webxl_last_followup')->where('com_id', $comId)->update([
                    'uid' => $user->user_id,
                    'username' => $uname,
                    'cm' => $primaryMethod,
                    'nc' => $primaryNextDate,
                    'ncm' => $reservation,
                    'note' => $primaryNote,
                    'create_date' => now()
                ]);
            } else {
                \DB::table('webxl_last_followup')->insert([
                    'com_id' => $comId,
                    'uid' => $user->user_id,
                    'username' => $uname,
                    'cm' => $primaryMethod,
                    'nc' => $primaryNextDate,
                    'ncm' => $reservation,
                    'note' => $primaryNote,
                    'create_date' => now()
                ]);
            }

            // 5. Update day book count
            $this->daybook($primaryMethod, $user->user_id);

            \DB::commit();
            return response()->json([
                'status' => 'success',
                'message' => 'Follow-up registered successfully.'
            ]);

        } catch (\Exception $e) {
            \DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to save follow-up: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update/Save HOD GM BV Date.
     */
    public function saveHodBv(Request $request)
    {
        $request->validate([
            'comname' => 'required|integer',
            'dat' => 'required|date',
            'note' => 'nullable|string',
        ]);

        $comId = $request->input('comname');
        $dat = $request->input('dat');
        $note = $request->input('note') ?? '';
        $user = $request->user();

        $bvDate = date("Y-m-d", strtotime($dat));
        $newEndingDate = date("Y-m-d", strtotime($dat . " + 1 year"));
        $CurStartData = $bvDate;
        $CurendData = $newEndingDate;

        // Service pool setup
        $qcheck = \DB::table('webxl_servicepool')->where('com_id', $comId)->first();
        if ($qcheck) {
            \DB::table('webxl_servicepool')->where('com_id', $comId)->update([
                'note' => $note,
                'create_date' => now()
            ]);
        } else {
            \DB::table('webxl_servicepool')->insert([
                'user_id' => 0,
                'com_id' => $comId,
                'note' => $note,
                'create_date' => now()
            ]);
        }

        \DB::table('webxl_service_project')->insert([
            'com_id' => $comId,
            'user_id' => $user->user_id,
            'status' => 'not verified',
            'qa_status' => 'not verified',
            'user_status' => 'not verified'
        ]);

        // GM account dates logic
        $rowu = \DB::table('webxl_gmaccount')->where('com_id', $comId)->orderBy('id', 'desc')->first();
        if ($rowu && ($rowu->startData > $dat) && ($rowu->startData != '' || $rowu->startData != '0000-00-00') && ($rowu->endData != '' || $rowu->endData != '0000-00-00')) {
            $CurStartData = $rowu->startData;
            $CurendData = $rowu->endData;
            $dat = date("Y-m-d", strtotime($CurStartData . " + 1 year"));
            $newEndingDate = date("Y-m-d", strtotime($CurendData . " + 1 year"));
        }

        \DB::table('webxl_gmaccount')->where('com_id', $comId)->update([
            'bvDate' => $bvDate,
            'startData' => $dat,
            'endData' => $newEndingDate,
            'LastStartDate' => $CurStartData,
            'LastExpireDate' => $CurendData,
            'date_btn' => 'disable',
            'renwal' => '1'
        ]);

        \DB::table('webxl_gmaccount_history')->where('com_id', $comId)->update([
            'bvDate' => $dat,
            'bvExpire' => $newEndingDate
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'HOD GM BV Date updated successfully.'
        ]);
    }

    /**
     * Update/Save User GM BV Submit Date.
     */
    public function saveUserBv(Request $request)
    {
        $request->validate([
            'comname' => 'required|integer',
            'dat' => 'required|date',
        ]);

        $comId = $request->input('comname');
        $dat = $request->input('dat');
        $bvDate = date("Y-m-d", strtotime($dat));

        \DB::table('webxl_gmaccount')->where('com_id', $comId)->update([
            'user_bv_date' => $bvDate
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'User GM BV Submit Date updated successfully.'
        ]);
    }

    /**
     * Submit GM Relevant Documents Checklist.
     */
    public function saveGmDoc(Request $request)
    {
        $request->validate([
            'gm_doc_com' => 'required|integer',
            'dat' => 'required|date',
            'note' => 'nullable|string',
            'uploaded_doc' => 'nullable|array',
        ]);

        $comId = $request->input('gm_doc_com');
        $useruplod = $request->user()->user_id;
        $dat = $request->input('dat');
        $note = $request->input('note') ?? '';
        $uploadedDocs = $request->input('uploaded_doc') ?? [];

        $uploadedDocJson = json_encode($uploadedDocs);

        \DB::table('webxl_gm_doc')->insert([
            'user_id' => $useruplod,
            'com_id' => $comId,
            'comm' => $note,
            'upload' => $dat,
            'uploaded_doc' => $uploadedDocJson
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'GM Doc uploaded checklist saved successfully.'
        ]);
    }

    /**
     * Save GM BV Expiry Date Updates.
     */
    public function saveExpiry(Request $request)
    {
        $request->validate([
            'comname' => 'required|integer',
            'gm_expire_bv_date' => 'required|date',
            'current_expire' => 'required|date',
            'last_expire' => 'required|date',
        ]);

        $comId = $request->input('comname');
        $gmExpireBvDate = $request->input('gm_expire_bv_date');
        $currentExpire = $request->input('current_expire');
        $lastExpire = $request->input('last_expire');

        $bvDate = date("Y-m-d", strtotime($gmExpireBvDate));
        $current_expire = date("Y-m-d", strtotime($currentExpire));
        $last_expire = date("Y-m-d", strtotime($lastExpire));

        $current_expire_start = date("Y-m-d", strtotime($current_expire . " - 1 year"));
        $last_expire_start = date("Y-m-d", strtotime($last_expire . " - 1 year"));

        \DB::table('webxl_gmaccount')->where('com_id', $comId)->update([
            'bvDate' => $bvDate,
            'startData' => $current_expire_start,
            'endData' => $current_expire,
            'LastStartDate' => $last_expire_start,
            'LastExpireDate' => $last_expire,
            'date_btn' => 'disable',
            'renwal' => '1'
        ]);

        \DB::table('webxl_gmaccount_history')->where('com_id', $comId)->update([
            'bvDate' => $bvDate,
            'bvExpire' => $current_expire
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'GM BV Expiry dates updated successfully.'
        ]);
    }

    /**
     * Activity log day book helper.
     */
    private function daybook($cm, $userId)
    {
        $toDate = date('Y-m-d');
        $existing = \DB::table('webxl_day_book')
            ->where('user_id', $userId)
            ->where('method', $cm)
            ->where('date', $toDate)
            ->first();

        if ($existing) {
            \DB::table('webxl_day_book')
                ->where('id', $existing->id)
                ->update([
                    'followup' => $existing->followup + 1,
                    'last_update' => now()
                ]);
        } else {
            \DB::table('webxl_day_book')->insert([
                'user_id' => $userId,
                'method' => $cm,
                'followup' => 1,
                'date' => $toDate,
                'last_update' => now()
            ]);
        }
    }

    /**
     * Company History logger helper.
     */
    private function comHistory($coid, $title, $des, $userId)
    {
        $name = \DB::table('webxl_user')->where('user_id', $userId)->value('name') ?: 'System';
        \DB::table('webxl_com_history')->insert([
            'com_id' => $coid,
            'tilte' => $title,
            'detail' => $des,
            'addBy' => $name,
            'create_date' => now()
        ]);
    }

    /**
     * Get quotation services list and current dollar rate.
     */
    public function getQuotationServices(Request $request)
    {
        $services = \DB::table('webxl_quotation_services')->get();
        $dollar = \DB::table('webxl_currency')->where('id', 1)->value('doller') ?: 280;

        return response()->json([
            'status' => 'success',
            'services' => $services,
            'dollar_rate' => round($dollar, 0)
        ]);
    }

    /**
     * Store new created invoice.
     */
    public function storeInvoice(Request $request)
    {
        $request->validate([
            'secure_com_id' => 'required|string',
            'holdername' => 'required|string',
            'invoicecotName' => 'required|string',
            'clientemail' => 'required|email',
            'coContact' => 'required|string',
            'subTotalValue' => 'required|numeric',
            'discount' => 'required|numeric',
            'gstn' => 'required|numeric',
            'grandTotalValue' => 'required|numeric',
            'pkr' => 'required|numeric',
            'productName' => 'required|array',
            'productName.*' => 'required|integer',
            'detail' => 'required|array',
            'rate' => 'required|array',
            'quantity' => 'required|array',
            'discounts' => 'required|array',
            'totalValue' => 'required|array',
        ]);

        $token = $request->input('secure_com_id');
        $comId = $this->decryptCompanyId($token);
        if (!$comId) {
            return response()->json(['status' => 'error', 'message' => 'Invalid company token.'], 400);
        }

        $user = $request->user();
        $coname = $request->input('invoicecotName');
        $coContact = $request->input('coContact');
        $clientemail = $request->input('clientemail');
        $subTotal = $request->input('subTotalValue');
        $discount = $request->input('discount');
        $gstn = $request->input('gstn');
        $pkr = $request->input('pkr'); // PKR grand total amount
        $rew_newal_domain = $request->input('rew_newal_domain', 0);

        $dollar = \DB::table('webxl_currency')->where('id', 1)->value('doller') ?: 280;
        $clienaddres = \DB::table('webxl_company')->where('id', $comId)->value('address') ?: '';

        // Status logic
        $hod = 'Pending';

        \DB::beginTransaction();
        try {
            // Update company invoice sent date
            \DB::table('webxl_company')->where('id', $comId)->update(['invoice_send' => now()]);

            // Insert into webxl_invoice
            $invoiceId = \DB::table('webxl_invoice')->insertGetId([
                'is_auto' => 0,
                'com_id' => $comId,
                'cname' => $coname,
                'phone' => $coContact,
                'email' => $clientemail,
                'address' => $clienaddres,
                'user_id' => $user->user_id,
                'sub_total' => $subTotal,
                'discount' => $discount,
                'grand_total' => $pkr,
                'gst' => $gstn,
                'create_date' => now(),
                'doller_rate' => $dollar,
                'domain_renewal' => $rew_newal_domain,
                'hod' => $hod,
                'account' => 'Not Pay'
            ]);

            // Insert items
            $productNames = $request->input('productName');
            $details = $request->input('detail');
            $rates = $request->input('rate');
            $quantities = $request->input('quantity');
            $itemDiscounts = $request->input('discounts');
            $totals = $request->input('totalValue');

            $count = count($rates);
            for ($i = 0; $i < $count; $i++) {
                if (!isset($productNames[$i])) {
                    continue;
                }

                $serviceName = \DB::table('webxl_quotation_services')
                    ->where('id', $productNames[$i])
                    ->value('name') ?: '';

                $itemDetail = $details[$i] ?? '';
                $itemRate = $rates[$i] ?? 0;
                $itemQty = $quantities[$i] ?? 0;
                $itemTotal = $totals[$i] ?? 0;
                $itemDisc = $itemDiscounts[$i] ?? 0;

                $itemPkr = $itemTotal - $itemDisc;

                \DB::table('webxl_invoice_item')->insert([
                    'invoice_id' => $invoiceId,
                    'item' => $serviceName,
                    'detail' => $itemDetail,
                    'unit_price' => $itemRate,
                    'qty' => $itemQty,
                    'totalPkr' => $itemTotal,
                    'pkr' => $itemPkr
                ]);
            }

            \DB::commit();

            return response()->json([
                'status' => 'success',
                'invoice_id' => $invoiceId
            ]);

        } catch (\Exception $e) {
            \DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to save invoice: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store new created quotation.
     */
    public function storeQuotation(Request $request)
    {
        $request->validate([
            'secure_com_id' => 'required|string',
            'cotName' => 'required|string',
            'clientemail' => 'required|email',
            'coContact' => 'required|string',
            'subTotalValue' => 'required|numeric',
            'discount' => 'required|numeric',
            'grandTotalValue' => 'required|numeric', // USD grand total
            'gstn' => 'required|numeric',
            'fpay_p' => 'required|numeric',
            'paynote' => 'nullable|string',
            'quo_save' => 'required|integer',
            'min_tim' => 'required|string',
            'max_tim' => 'required|string',
            'productName' => 'required|array',
            'productName.*' => 'required|integer',
            'detail' => 'required|array',
            'rate' => 'required|array',
            'quantity' => 'required|array',
            'from_year' => 'required|array',
            'to_year' => 'required|array',
            'domain' => 'required|array',
        ]);

        $token = $request->input('secure_com_id');
        $comId = $this->decryptCompanyId($token);
        if (!$comId) {
            return response()->json(['status' => 'error', 'message' => 'Invalid company token.'], 400);
        }

        $user = $request->user();
        $coname = $request->input('cotName');
        $coContact = $request->input('coContact');
        $clientemail = $request->input('clientemail');
        $subTotal = $request->input('subTotalValue');
        $discount = $request->input('discount');
        $totalAmount = $request->input('grandTotalValue'); // Grand total (USD)
        $gstn = $request->input('gstn');
        $fpay_p = $request->input('fpay_p');
        $paynote = $request->input('paynote') ?? '';
        $quo_save = $request->input('quo_save');
        $min_tim = $request->input('min_tim');
        $max_tim = $request->input('max_tim');
        $total_time = $min_tim . "-" . $max_tim;

        $clienaddres = \DB::table('webxl_company')->where('id', $comId)->value('address') ?: '';

        \DB::beginTransaction();
        try {
            // Concatenate title
            $productNamesInput = $request->input('productName');
            $serviceNames = [];
            foreach ($productNamesInput as $pId) {
                $sName = \DB::table('webxl_quotation_services')->where('id', $pId)->value('name');
                if ($sName) {
                    $serviceNames[] = $sName;
                }
            }
            $quo_title = implode(" & ", $serviceNames);

            // Insert into webxl_quotations
            $quoId = \DB::table('webxl_quotations')->insertGetId([
                'com_id' => $comId,
                'cname' => $coname,
                'phone' => $coContact,
                'email' => $clientemail,
                'address' => $clienaddres,
                'user_id' => $user->user_id,
                'sub_total' => $subTotal,
                'discount' => $discount,
                'grand_total' => $totalAmount,
                'gst' => $gstn,
                'first_pay' => $fpay_p,
                'quo_title' => $quo_title,
                'quo_note' => $paynote,
                'quo_save' => $quo_save,
                'dliver_time' => $total_time,
                'create_date' => now()
            ]);

            // Insert items
            $details = $request->input('detail');
            $rates = $request->input('rate');
            $quantities = $request->input('quantity');
            $fromYears = $request->input('from_year');
            $toYears = $request->input('to_year');
            $domains = $request->input('domain');

            $count = count($productNamesInput);
            for ($i = 0; $i < $count; $i++) {
                if (!isset($productNamesInput[$i])) {
                    continue;
                }

                $sName = \DB::table('webxl_quotation_services')
                    ->where('id', $productNamesInput[$i])
                    ->value('name') ?: '';

                $itemDetail = $details[$i] ?? '';
                $itemRate = $rates[$i] ?? 0;
                $itemQty = $quantities[$i] ?? 0;

                $fromYearStr = $fromYears[$i] ?? null;
                $toYearStr = $toYears[$i] ?? null;

                $itemFrom = $fromYearStr ? date("Y-01-01 00:00:00", strtotime($fromYearStr . "-01-01")) : null;
                $itemTo = $toYearStr ? date("Y-01-01 00:00:00", strtotime($toYearStr . "-01-01")) : null;
                $itemDomain = $domains[$i] ?? '';

                \DB::table('webxl_quotation_items')->insert([
                    'quo_id' => $quoId,
                    'item' => $sName,
                    'detail' => $itemDetail,
                    'unit_price' => $itemRate,
                    'qty' => $itemQty,
                    'from_year' => $itemFrom,
                    'to_year' => $itemTo,
                    'domain' => $itemDomain
                ]);
            }

            \DB::commit();

            return response()->json([
                'status' => 'success',
                'quo_id' => $quoId
            ]);

        } catch (\Exception $e) {
            \DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to save quotation: ' . $e->getMessage()
            ], 500);
        }
    }
}
