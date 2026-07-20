<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AttendanceReportController extends Controller
{
    /**
     * Get users grouped by role and extra gender options for the dropdown.
     */
    public function getUsers()
    {
        try {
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
                            'att_id' => $user->att_id
                        ];
                    }
                }
                if (!empty($roleUsers)) {
                    $groupedUsers[] = [
                        'role_id' => $role->id,
                        'role_name' => $role->name,
                        'users' => $roleUsers
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'groups' => $groupedUsers
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Attendance getUsers error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Server error'], 500);
        }
    }

    /**
     * Get salary distribution users for a given user.
     */
    public function getSalaryDistribution(Request $request)
    {
        $userId = $request->input('user_id');
        if (!$userId) return response()->json(['success' => false, 'message' => 'Missing user_id'], 400);

        try {
            $user = DB::table('webxl_user')->where('user_id', $userId)->first();
            if ($user && !empty($user->salary_distribution)) {
                $salaryUserIds = array_map('trim', explode(',', $user->salary_distribution));
                $salaryUsers = DB::table('webxl_user')
                    ->whereIn('user_id', $salaryUserIds)
                    ->select('user_id', 'name')
                    ->get();
                
                return response()->json([
                    'status' => 'success',
                    'total_users' => $salaryUsers->count(),
                    'salary_users' => $salaryUsers
                ]);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'No salary distribution found for this user'
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Attendance getSalaryDistribution error: ' . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Server error'], 500);
        }
    }

    /**
     * Get attendance report logic ported from old func.php
     */
    public function getReport(Request $request)
    {
        $userId = $request->input('user_id'); // can be specific user_id, 'Female', or 'Male'
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        if (!$userId || !$startDate || !$endDate) {
            return response()->json(['success' => false, 'message' => 'Missing parameters'], 400);
        }

        try {
            $month = Carbon::parse($startDate)->format('m');
            $govtLeaves = $this->allGovtLeaves($month);
            $govtLeaveNames = array_column(json_decode($govtLeaves, true), 'name');

            $records = [];
            $totals = [
                'ramzanCutting' => 0,
                'ramzan' => 0
            ];

            if ($userId === 'Female' || $userId === 'Male') {
                $users = DB::table('webxl_user')
                    ->where('roleId', '!=', 54)
                    ->where('gender', $userId)
                    ->get();

                foreach ($users as $user) {
                    $attendance = DB::table('webxl_attendance')
                        ->where('user_id', $user->user_id)
                        ->whereBetween('date', [$startDate, $endDate])
                        ->orderByDesc('date')
                        ->orderByDesc('id')
                        ->get();
                    
                    if ($attendance->isNotEmpty()) {
                        $records = array_merge($records, $this->processAttendance($attendance, $user, $govtLeaveNames));
                        $totals['ramzanCutting'] += $this->ramzanCutting($user->user_id, $startDate, $endDate);
                        $totals['ramzan'] += $this->ramzan($user->user_id, $startDate, $endDate);
                    }
                }
            } else {
                $user = DB::table('webxl_user')->where('user_id', $userId)->first();
                if ($user) {
                    $attendance = DB::table('webxl_attendance')
                        ->where('user_id', $user->user_id)
                        ->whereBetween('date', [$startDate, $endDate])
                        ->orderByDesc('date')
                        ->orderByDesc('id')
                        ->get();

                    if ($attendance->isNotEmpty()) {
                        $records = array_merge($records, $this->processAttendance($attendance, $user, $govtLeaveNames));
                        $totals['ramzanCutting'] = $this->ramzanCutting($user->user_id, $startDate, $endDate);
                        $totals['ramzan'] = $this->ramzan($user->user_id, $startDate, $endDate);
                    }
                }
            }

            return response()->json([
                'success' => true,
                'records' => $records,
                'totals' => $totals
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Attendance getReport error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    private function processAttendance($attendance, $user, $govtLeaveNames)
    {
        $records = [];
        $netSalary = $user->netSalary ?? 0;
        $perDaySalary = $netSalary / 30;
        $perHourSalary = $perDaySalary / 8;
        $perMinSalary = $perHourSalary / 60;

        foreach ($attendance as $row) {
            $minutes = 0;
            $late = $row->late_absent ?? '';
            
            if (in_array($late, $govtLeaveNames)) {
                if ($late != 'True' && !in_array($late, $govtLeaveNames)) {
                    $parts = explode(':', $late);
                    if (count($parts) == 2) {
                        $minutes = ((int)$parts[0] * 60) + (int)$parts[1];
                    }
                }
            } else {
                if ($late != 'True' && $late != '0:0' && !empty($late)) {
                    $parts = explode(':', $late);
                    if (count($parts) == 2) {
                        $minutes = ((int)$parts[0] * 60) + (int)$parts[1];
                    }
                }
            }

            $cuttingRs = round($minutes * $perMinSalary, 2);

            $records[] = [
                'id' => $row->id,
                'user_name' => $user->name ?? '',
                'net_salary' => $netSalary,
                'drm_time' => $this->drmLoginTimeAccDate($user->user_id, $row->date),
                'time_in' => $row->timeIn,
                'time_out' => $row->timeOut,
                'late_absent' => $late,
                'minutes' => $minutes,
                'per_min_salary' => round($perMinSalary, 2),
                'cutting_rs' => $cuttingRs,
                'date' => $row->date
            ];
        }

        return $records;
    }

    public function update(Request $request, $id)
    {
        try {
            DB::table('webxl_attendance')->where('id', $id)->update([
                'timeIn' => $request->input('time_in'),
                'timeOut' => $request->input('time_out'),
                'late_absent' => $request->input('late_absent')
            ]);
            return response()->json(['success' => true, 'message' => 'Attendance updated successfully']);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Attendance update error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error updating record'], 500);
        }
    }

    private function allGovtLeaves($month)
    {
        $leaves = DB::table('webxl_govt_leave')->whereMonth('date', $month)->get();
        return json_encode($leaves);
    }

    private function ramzanCutting($userId, $startDate, $endDate)
    {
        $month = Carbon::parse($startDate)->format('m');
        $attendance = DB::table('webxl_attendance')
            ->where('user_id', $userId)
            ->whereBetween('date', [$startDate, $endDate])
            ->get();
            
        $govtLeaves = $this->allGovtLeaves($month);
        $govtLeaveNames = array_column(json_decode($govtLeaves, true), 'name');
        
        $minutes = 0;
        foreach ($attendance as $row) {
            $late = $row->late_absent ?? '';
            if (in_array($late, $govtLeaveNames)) {
                if ($late != 'True' && $late != '0:0' && !in_array($late, $govtLeaveNames)) {
                    $parts = explode(':', $late);
                    if (count($parts) == 2) {
                        $minutes += ((int)$parts[0] * 60) + (int)$parts[1];
                    }
                }
            } else {
                if ($late != 'True' && $late != '0:0' && !empty($late)) {
                    $parts = explode(':', $late);
                    if (count($parts) == 2) {
                        $minutes += ((int)$parts[0] * 60) + (int)$parts[1];
                    }
                }
            }
        }
        return $minutes;
    }

    private function ramzan($userId, $startDate, $endDate)
    {
        $minutes = $this->ramzanCutting($userId, $startDate, $endDate);
        if ($minutes > 0) {
            $user = DB::table('webxl_user')->where('user_id', $userId)->first();
            if ($user) {
                $netSalary = $user->netSalary ?? 0;
                $perDaySalary = $netSalary / 30;
                $perHourSalary = $perDaySalary / 8;
                $perMinSalary = $perHourSalary / 60;
                return round($minutes * $perMinSalary, 0);
            }
        }
        return 0;
    }

    private function drmLoginTimeAccDate($userId, $date)
    {
        $log = DB::table('webxl_log_history')
            ->where('user_id', $userId)
            ->whereDate('log_date', $date)
            ->first();
        if ($log) {
            return date('h:i A', strtotime($log->log_date));
        }
        return '';
    }
}
