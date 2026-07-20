<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use Carbon\Carbon;

class SalaryCreateController extends Controller
{
    public function getPendingSalaries(Request $request)
    {
        $lastMonth = Carbon::now()->subMonth();
        $month = $lastMonth->month;
        $year = $lastMonth->year;
        $currentMonth = Carbon::now()->month;
        $currentYear = Carbon::now()->year;

        // Subquery to exclude users who already have a salary created this month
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
            // Get the latest attendance record for the previous month
            $attendance = DB::table('webxl_attendance_month')
                ->where('user_id', $user->user_id)
                ->where('month', $month)
                ->where('year', $year)
                ->orderBy('id', 'DESC')
                ->first();

            if ($attendance) {
                // Get late coming without info from webxl_overtime
                $lateComingMint = DB::table('webxl_overtime')
                    ->where('dep', 'Pending')
                    ->where('type', 'late coming')
                    ->where('user_id', $user->user_id)
                    ->whereMonth('create_date', $month)
                    ->whereYear('create_date', $year)
                    ->sum('time');
                
                $lateComingMint = (int) $lateComingMint;

                $hourToMin = $attendance->lateHour * 60;
                $totalMin = $hourToMin + $attendance->lateMin;
                $relaxation = $user->relaxationMin ?? 0;
                $cuttingMin = $lateComingMint + ($totalMin - $relaxation);

                $netSalary = $user->netSalary ?? 0;
                $perDaySalary = $netSalary / 30;
                $perHourSalary = $perDaySalary / 8;
                $perMinSalary = $perHourSalary / 60;

                if ($cuttingMin < 0) {
                    $cutMinSalary = 0;
                    $displayCuttingMin = 0; 
                } else {
                    $cutMinSalary = $cuttingMin * $perMinSalary;
                    $displayCuttingMin = $cuttingMin;
                }

                $leave = $attendance->leaves ?? 0;
                $paidleave = 0;
                $unpaidleave = 0;
                $leaveCut = 0;

                if ($leave > 1) {
                    $paidleave = 2; // Old logic treated 2 as max paid if leave > 1
                    $unpaidleave = $leave - 2;
                    $leaveCut = $perDaySalary * $unpaidleave;
                } else {
                    $paidleave = $leave;
                }

                // Apply deduction for both late minutes and leaves correctly
                $cutSalary = $cutMinSalary + $leaveCut;
                $totalCuting = $cutSalary;
                $totalSalary = $netSalary - $totalCuting;

                if ($netSalary != 0) {
                    $record = [
                        'id' => $attendance->id,
                        'user_id' => $user->user_id,
                        'name' => $user->name,
                        'netSalary' => $netSalary,
                        'paidleave' => $paidleave,
                        'earnDays' => 26 - $leave,
                        'unpaidleave' => $unpaidleave,
                        'leaveCut' => round($leaveCut, 2),
                        'totalMin' => $totalMin,
                        'cuttingMinFormula' => "{$totalMin} - {$relaxation} = {$cuttingMin}",
                        'cuttingMin' => $displayCuttingMin,
                        'cutMinSalary' => round($cutMinSalary, 0),
                        'perDaySalary' => round($perDaySalary, 0),
                        'totalCuting' => round($totalCuting, 0),
                        'totalSalary' => round($totalSalary, 0),
                        'month' => $month,
                        'year' => $year
                    ];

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
                'female' => $femaleRecords
            ]
        ]);
    }
}
