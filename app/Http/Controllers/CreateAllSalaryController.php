<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Services\LegacySalaryCalculatorService;

class CreateAllSalaryController extends Controller
{
    protected $salaryService;

    public function __construct(LegacySalaryCalculatorService $salaryService)
    {
        $this->salaryService = $salaryService;
    }

    public function getSalaries(Request $request)
    {
        $lastMonth = Carbon::now()->subMonth();
        $month = $lastMonth->month;
        $year = $lastMonth->year;
        $currentMonth = Carbon::now()->month;
        $currentYear = Carbon::now()->year;

        $start = $lastMonth->copy()->startOfMonth()->format('Y-m-d');
        $end = $lastMonth->copy()->endOfMonth()->format('Y-m-d');

        // Users who already have salary processed this month
        $excludedUserIds = DB::table('webxl_tem_salary_ship')
            ->whereMonth('create_date', $currentMonth)
            ->whereYear('create_date', $currentYear)
            ->pluck('user_id')
            ->toArray();

        $users = DB::table('webxl_user')
            ->where('roleId', '!=', '54')
            ->whereNotIn('user_id', $excludedUserIds)
            ->orderBy('att_id', 'ASC')
            ->get();

        $maleRecords = [];
        $femaleRecords = [];

        foreach ($users as $user) {
            $attendance = DB::table('webxl_attendance_month')
                ->where('user_id', $user->user_id)
                ->where('month', $month)
                ->where('year', $year)
                ->orderBy('id', 'DESC')
                ->first();

            if ($attendance) {
                // To optimize load times, the service calculates logic on the fly directly inside Laravel
                $record = $this->salaryService->calculateUserSalary($user, $attendance, $month, $year, $start, $end);

                if ($user->gender === 'Male') {
                    $maleRecords[] = $record;
                } elseif ($user->gender === 'Female') {
                    $femaleRecords[] = $record;
                }
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'male' => $maleRecords,
                'female' => $femaleRecords
            ]
        ]);
    }

    public function bulkSave(Request $request)
    {
        $records = $request->input('records', []);
        
        if (empty($records)) {
            return response()->json(['success' => false, 'message' => 'No records provided']);
        }

        $datetime = Carbon::now()->format('Y-m-d H:i:s');

        DB::beginTransaction();
        try {
            foreach ($records as $record) {
                $u_id = $record['user_id'];
                $leave = $record['unpaidleave'] + $record['paidleave']; // Total leave
                $pendingLeave = $record['pendingLeave'];

                // Pending leave rule
                if ($leave > 1 && $pendingLeave >= 12) {
                    $finalPendingLeave = $pendingLeave - ($leave - 1);
                } else {
                    $finalPendingLeave = $pendingLeave;
                }

                // Insert into webxl_tem_salary_ship
                DB::table('webxl_tem_salary_ship')->insert([
                    'user_id' => $u_id,
                    'grossSalary' => $record['netSalary'],
                    'present' => $record['earnDays'],
                    'leave' => $leave,
                    'cuttingMin' => $record['cuttingMin'],
                    'pendingLeave' => $finalPendingLeave,
                    'pendingleavesrupes' => $record['pendingLeavesSalary'],
                    'vas' => $record['vas'],
                    'commission3' => $record['commission3'],
                    'alibaba' => $record['alibaba'],
                    'projectCommission' => $record['projectCommission'],
                    'pppcommission' => $record['pppcommission'],
                    'postingCommission' => $record['postingCommission'],
                    'overtimemin' => $record['overtimemin'],
                    'overtimers' => $record['overtimers'],
                    'reward' => $record['reward'] ?? 0,
                    'basicCutting' => $record['basicCutting'],
                    'tcutting' => $record['totalCuting'],
                    'penalty' => $record['penalty'],
                    'totalSalary' => $record['totalSalary'],
                    'create_date' => $datetime,
                    'cus_paid_leave' => $record['cus_paid_leave'],
                    'cus_unpaid_leave' => $record['cus_unpaid_leave']
                ]);

                // Update Advance Salary
                $advances = DB::table('webxl_addvance_salary')
                    ->where('status', 'Pending')
                    ->where('manager', 'Approved')
                    ->where('hod', 'Approved')
                    ->where('user_id', $u_id)
                    ->get();

                foreach ($advances as $adv) {
                    if (!empty($adv->instalment)) {
                        $instalment = (float) $adv->instalment;
                        $remaning = (float) $adv->remaning;

                        if ($remaning >= $instalment) {
                            $totalRemainig = $remaning - $instalment;
                            DB::table('webxl_addvance_salary')
                                ->where('id', $adv->id)
                                ->update(['remaning' => $totalRemainig]);
                        }
                    }
                }

                // Insert Pay loan if advance Instalment was > 0
                $advanceInstal = $record['advSalaryTotalInstal'] ?? 0;
                if ((float) $advanceInstal > 0) {
                    DB::table('webxl_pay_loan')->insert([
                        'user_id' => $u_id,
                        'pay' => $advanceInstal,
                        'pay_date' => $datetime
                    ]);
                }
            }
            
            DB::commit();
            return response()->json(['success' => true, 'message' => 'Salaries saved successfully!']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Error saving salaries: ' . $e->getMessage()]);
        }
    }

    public function getSalaryOnly(Request $request)
    {
        $lastMonth = Carbon::now()->subMonth();
        $month = $lastMonth->month;
        $year = $lastMonth->year;
        $currentMonth = Carbon::now()->month;
        $currentYear = Carbon::now()->year;

        $start = $lastMonth->copy()->startOfMonth()->format('Y-m-d');
        $end = $lastMonth->copy()->endOfMonth()->format('Y-m-d');

        // Users who already have salary processed this month
        $excludedUserIds = DB::table('webxl_tem_salary_ship')
            ->whereMonth('create_date', $currentMonth)
            ->whereYear('create_date', $currentYear)
            ->pluck('user_id')
            ->toArray();

        $users = DB::table('webxl_user')
            ->where('roleId', '!=', '54')
            ->whereNotIn('user_id', $excludedUserIds)
            ->orderBy('att_id', 'ASC')
            ->get();

        $maleRecords = [];
        $femaleRecords = [];
        $fullSalaryRecords = [];

        foreach ($users as $user) {
            $attendance = DB::table('webxl_attendance_month')
                ->where('user_id', $user->user_id)
                ->where('month', $month)
                ->where('year', $year)
                ->orderBy('id', 'DESC')
                ->first();

            if ($attendance) {
                $roleIds = explode(",", $user->roleId);
                $isRole65 = in_array("65", $roleIds);

                if ($user->netSalary != 0 && $isRole65) {
                    // Full Salary
                    $record = $this->salaryService->calculateUserSalary($user, $attendance, $month, $year, $start, $end, false, true);
                    $fullSalaryRecords[] = $record;
                } elseif ($user->netSalary != 0 && !$isRole65) {
                    // Normal Salary Only
                    $record = $this->salaryService->calculateUserSalary($user, $attendance, $month, $year, $start, $end, true, false);
                    
                    if ($user->gender === 'Male') {
                        $maleRecords[] = $record;
                    } elseif ($user->gender === 'Female') {
                        $femaleRecords[] = $record;
                    }
                }
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'male' => $maleRecords,
                'female' => $femaleRecords,
                'full' => $fullSalaryRecords
            ]
        ]);
    }

    public function bulkSaveSalaryOnly(Request $request)
    {
        $records = $request->input('records', []);
        
        if (empty($records)) {
            return response()->json(['success' => false, 'message' => 'No records provided']);
        }

        $datetime = Carbon::now()->format('Y-m-d H:i:s');

        DB::beginTransaction();
        try {
            foreach ($records as $record) {
                $u_id = $record['user_id'];
                $leave = $record['unpaidleave'] + $record['paidleave']; // Total leave
                $pendingLeave = $record['pendingLeave'];

                // Pending leave rule
                if ($leave > 1 && $pendingLeave >= 12) {
                    $finalPendingLeave = $pendingLeave - ($leave - 1);
                } else {
                    $finalPendingLeave = $pendingLeave;
                }

                // Insert into webxl_tem_salary_ship
                // SalaryOnly does not post VAS, bonuses, alibaba, etc.
                DB::table('webxl_tem_salary_ship')->insert([
                    'user_id' => $u_id,
                    'grossSalary' => $record['netSalary'],
                    'present' => $record['earnDays'],
                    'leave' => $leave,
                    'cuttingMin' => $record['cuttingMin'],
                    'pendingLeave' => $finalPendingLeave,
                    'pendingleavesrupes' => $record['pendingLeavesSalary'],
                    'overtimemin' => $record['overtimemin'],
                    'overtimers' => $record['overtimers'],
                    'basicCutting' => $record['basicCutting'],
                    'tcutting' => $record['totalCuting'],
                    'penalty' => $record['penalty'],
                    'totalSalary' => $record['totalSalary'],
                    'create_date' => $datetime,
                    'cus_paid_leave' => $record['cus_paid_leave'],
                    'cus_unpaid_leave' => $record['cus_unpaid_leave']
                ]);

                // Update Advance Salary (same as create-all-salary)
                $advances = DB::table('webxl_addvance_salary')
                    ->where('status', 'Pending')
                    ->where('manager', 'Approved')
                    ->where('hod', 'Approved')
                    ->where('user_id', $u_id)
                    ->get();

                foreach ($advances as $adv) {
                    if (!empty($adv->instalment)) {
                        $instalment = (float) $adv->instalment;
                        $remaning = (float) $adv->remaning;

                        if ($remaning >= $instalment) {
                            $totalRemainig = $remaning - $instalment;
                            DB::table('webxl_addvance_salary')
                                ->where('id', $adv->id)
                                ->update(['remaning' => $totalRemainig]);
                        }
                    }
                }

                // Insert Pay loan if advance Instalment was > 0
                $advanceInstal = $record['advSalaryTotalInstal'] ?? 0;
                if ((float) $advanceInstal > 0) {
                    DB::table('webxl_pay_loan')->insert([
                        'user_id' => $u_id,
                        'pay' => $advanceInstal,
                        'pay_date' => $datetime
                    ]);
                }
            }
            
            DB::commit();
            return response()->json(['success' => true, 'message' => 'Salaries saved successfully!']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Error saving salaries: ' . $e->getMessage()]);
        }
    }
}
