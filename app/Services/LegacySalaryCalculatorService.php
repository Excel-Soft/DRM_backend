<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class LegacySalaryCalculatorService
{
    public function calculateUserSalary($user, $attendance, $month, $year, $start, $end, $isSalaryOnly = false, $isFullSalary = false)
    {
        $userId = $user->user_id;
        $netSalary = $user->netSalary ?? 0;
        
        $perDaySalary = $netSalary / 30;
        $perHourSalary = $perDaySalary / 8;
        $perMinSalary = $perHourSalary / 60;

        // --- FULL SALARY SHORTCIRCUIT ---
        if ($isFullSalary) {
            return [
                'id' => $attendance->id ?? 0,
                'user_id' => $userId,
                'name' => $user->name,
                'netSalary' => round($netSalary, 0),
                'paidleave' => 0,
                'earnDays' => 26,
                'unpaidleave' => 0,
                'leaveCut' => 0,
                'totalMin' => 0,
                'cuttingMinFormula' => "0",
                'cuttingMin' => 0,
                'cutMinSalary' => 0,
                'perDaySalary' => 0,
                'penalty' => 0,
                'loan' => "0",
                'advSalaryTotalInstal' => 0,
                'pendingLeavesSalary' => 0,
                'vas' => 0,
                'commission3' => 0,
                'alibaba' => 0,
                'projectCommission' => 0,
                'pppcommission' => 0,
                'postingCommission' => 0,
                'overtimemin' => 0,
                'overtimers' => 0,
                'totalCuting' => 0,
                'totalSalary' => round($netSalary, 2),
                'month' => $month,
                'year' => $year,
                'pendingLeave' => 0,
                'basicCutting' => 0,
                'cus_paid_leave' => 0,
                'cus_unpaid_leave' => 0,
                'half_leave' => 0,
                'reward' => 0
            ];
        }

        // --- NORMAL / SALARY ONLY CALCULATIONS ---

        // 1. Basic Late Minutes and Leaves
        $lateComingMint = $this->LateComingWitoutInform($userId, $month, $year);
        $totalMin = (($attendance->lateHour ?? 0) * 60) + ($attendance->lateMin ?? 0);
        $relaxation = $user->relaxationMin ?? 0;
        $cuttingMin = $lateComingMint + ($totalMin - $relaxation);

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
            $paidleave = 2;
            $unpaidleave = $leave - 2;
            $leaveCut = $perDaySalary * $unpaidleave;
        } else {
            $paidleave = $leave;
            $unpaidleave = 0;
            $leaveCut = 0;
        }

        $cutSalary = $cutMinSalary + $leaveCut;

        // 2. Penalty & Loans
        $penalty = $this->AttMonthlyPenalty($userId, $month, $year);
        $advanceInstal = $this->advSalaryTotalInstal($userId);
        $advanceLoan = $this->advSalaryTotalLoan($userId);
        
        $totalCuting = $cutSalary + $penalty + $advanceInstal;

        // 3. Leaves & Short Leaves
        $shortLeave = $this->shortLeave($userId, $month, $year);
        $pendingLeaveData = $this->salarySlip($userId);
        $last_M_pendLeave = $pendingLeaveData ? (int) $pendingLeaveData->pendingLeave : 0;
        $last_M_salary = $pendingLeaveData ? (float) $pendingLeaveData->grossSalary : 0;
        
        $lastM_paid_leavs = $pendingLeaveData ? (int) $pendingLeaveData->cus_unpaid_leave : 0;
        $lastM_unpaid_leavs = $pendingLeaveData ? (int) $pendingLeaveData->cus_paid_leave : 0;

        $pendingLeavesSalary = 0;
        
        if ($isSalaryOnly) {
            $incrementDate = $user->increment ? date('Y-m', strtotime($user->increment)) : '';
            if ($incrementDate == date('Y-m')) {
                $perDaySalaryPL = $last_M_salary / 30;
                $pendingLeavesSalary = round(($last_M_pendLeave * $perDaySalaryPL), 0);
            }
        }

        // 4. Overtime
        $overTimeMin = $this->overTime($userId, $month, $year);
        $overTimeRs = round($overTimeMin * $perMinSalary, 0);

        // 5. Bonuses (Skipped if isSalaryOnly)
        $personalVasComm = 0;
        $teamVasComm = 0;
        $alibabaComm = 0;
        $ddProjectComm = 0;
        $ppProjectComm = 0;
        $postingComm = 0;

        if (!$isSalaryOnly) {
            $personalVasAmount = $this->AttMonthlyPersonalVas($userId, $month, $year);
            $personalVasComm = $this->SalaryMakeFunPersonalVasComm($personalVasAmount, $userId);
            
            $teamVasAmount = $this->AttMonthlyTeamVas($userId, $month, $year);
            $teamVasComm = $this->SalaryMakeFunTeamVasComm($teamVasAmount, $userId);

            $alibabaComm = $this->calculateAlibabaComm($userId, $start, $end);

            if (in_array("39", explode(",", $user->roleId))) {
                $totalPayments = $this->calculateDDProjectPayments($month, $year);
                $ddProjectComm = $this->SalaryMakeFunDDProjectComm($totalPayments, $userId);
            }

            if (in_array("35", explode(",", $user->roleId))) {
                $ppProjectComm = 0; 
            }

            $postingLinks = $this->AttMonthlyPPppLinks($userId, $month, $year);
            $postingComm = $this->SalaryMakeFunPPppComm($postingLinks, $userId);
        }

        // 6. Total Salary
        if ($isSalaryOnly) {
            // Salary only total calculation
            $totalSalary = ($netSalary - $totalCuting) + ($overTimeRs + $pendingLeavesSalary);
        } else {
            // Create All Salary total calculation (including bonuses as per old legacy line 326)
            $totalSalary = ($netSalary - $totalCuting) + ($overTimeRs + $pendingLeavesSalary + $personalVasComm + $teamVasComm + $alibabaComm + $ddProjectComm + $ppProjectComm + $postingComm);
        }

        return [
            'id' => $attendance->id ?? 0,
            'user_id' => $userId,
            'name' => $user->name,
            'netSalary' => round($netSalary, 0),
            'paidleave' => $paidleave,
            'earnDays' => 26 - $leave,
            'unpaidleave' => $unpaidleave,
            'leaveCut' => round($leaveCut, 2),
            'totalMin' => $totalMin,
            'cuttingMinFormula' => "{$totalMin} - {$relaxation} = {$cuttingMin}",
            'cuttingMin' => $displayCuttingMin,
            'cutMinSalary' => round($cutMinSalary, 0),
            'perDaySalary' => round($perDaySalary, 0),
            'penalty' => round($penalty, 0),
            'loan' => "{$advanceLoan}-{$advanceInstal}",
            'advSalaryTotalInstal' => $advanceInstal,
            'pendingLeavesSalary' => $pendingLeavesSalary,
            'vas' => round($personalVasComm, 0),
            'commission3' => round($teamVasComm, 0),
            'alibaba' => round($alibabaComm, 0),
            'projectCommission' => round($ddProjectComm, 0),
            'pppcommission' => round($ppProjectComm, 0),
            'postingCommission' => round($postingComm, 0),
            'overtimemin' => $overTimeMin,
            'overtimers' => round($overTimeRs, 0),
            'totalCuting' => round($totalCuting, 2),
            'totalSalary' => round($totalSalary, 2),
            'month' => $month,
            'year' => $year,
            // Hidden fields needed for submit
            'pendingLeave' => $last_M_pendLeave,
            'basicCutting' => round($cutMinSalary, 2) + round($leaveCut, 2) + $advanceInstal,
            'cus_paid_leave' => $lastM_unpaid_leavs,
            'cus_unpaid_leave' => $lastM_paid_leavs,
            'half_leave' => $shortLeave,
            'reward' => 0
        ];
    }

    protected function LateComingWitoutInform($userId, $month, $year) {
        return (float) DB::table('webxl_overtime')
            ->where('dep', 'Pending')
            ->where('type', 'late coming')
            ->where('user_id', $userId)
            ->whereMonth('create_date', $month)
            ->whereYear('create_date', $year)
            ->sum('time');
    }

    protected function AttMonthlyPenalty($userId, $month, $year) {
        return (float) DB::table('webxl_overtime')
            ->where('dep', 'Penalty')
            ->where('user_id', $userId)
            ->whereMonth('create_date', $month)
            ->whereYear('create_date', $year)
            ->sum('time');
    }

    protected function advSalaryTotalInstal($userId) {
        return (float) DB::table('webxl_addvance_salary')
            ->where('status', 'Pending')
            ->where('manager', 'Approved')
            ->where('hod', 'Approved')
            ->where('user_id', $userId)
            ->sum('instalment');
    }

    protected function advSalaryTotalLoan($userId) {
        return (float) DB::table('webxl_addvance_salary')
            ->where('status', 'Pending')
            ->where('manager', 'Approved')
            ->where('hod', 'Approved')
            ->where('user_id', $userId)
            ->sum('remaning');
    }

    protected function shortLeave($userId, $month, $year) {
        return DB::table('webxl_overtime')
            ->where('dep', 'Pending')
            ->where('type', 'short leave')
            ->where('user_id', $userId)
            ->whereMonth('create_date', $month)
            ->whereYear('create_date', $year)
            ->count();
    }

    protected function salarySlip($userId) {
        return DB::table('webxl_tem_salary_ship')
            ->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->first();
    }

    protected function overTime($userId, $month, $year) {
        return (float) DB::table('webxl_overtime')
            ->where('dep', 'Pending')
            ->where('type', 'over time')
            ->where('user_id', $userId)
            ->whereMonth('create_date', $month)
            ->whereYear('create_date', $year)
            ->sum('time');
    }

    protected function AttMonthlyPersonalVas($userId, $month, $year) {
        return (float) DB::table('webxl_invoice as i')
            ->leftJoin('webxl_payments as p', function($join) {
                $join->on('i.invoice_id', '=', 'p.invoice_id')
                     ->on('i.com_id', '=', 'p.com_id');
            })
            ->whereMonth('p.create_date', $month)
            ->whereYear('p.create_date', $year)
            ->where('i.user_id', $userId)
            ->where('i.domain_renewal', 0)
            ->sum('p.amount');
    }

    protected function SalaryMakeFunPersonalVasComm($amount, $userId) {
        $row = DB::table('webxl_setterget as s')
            ->leftJoin('webxl_terget as t', 's.terget_id', '=', 't.terget_id')
            ->where('t.type', 'new')
            ->where('s.user_id', $userId)
            ->where('s.terget_cat', 3)
            ->where('t.price', '<=', $amount)
            ->where('t.max_amount', '>=', $amount)
            ->first();

        if ($row) {
            return round(($amount * $row->conversion) / 100, 0) + $row->reward;
        }
        return 0;
    }

    protected function AttMonthlyTeamVas($userId, $month, $year) {
        return 0;
    }

    protected function SalaryMakeFunTeamVasComm($amount, $userId) {
        $row = DB::table('webxl_setterget as s')
            ->leftJoin('webxl_terget as t', 's.terget_id', '=', 't.terget_id')
            ->where('t.type', 'new')
            ->where('s.user_id', $userId)
            ->where('s.terget_cat', 5)
            ->where('t.price', '<=', $amount)
            ->where('t.max_amount', '>=', $amount)
            ->first();

        if ($row) {
            return round(($amount * $row->conversion) / 100, 0);
        }
        return 0;
    }

    protected function calculateDDProjectPayments($month, $year) {
        return 0; 
    }

    protected function SalaryMakeFunDDProjectComm($amount, $userId) {
        $row = DB::table('webxl_setterget as s')
            ->leftJoin('webxl_terget as t', 's.terget_id', '=', 't.terget_id')
            ->where('t.type', 'new')
            ->where('s.user_id', $userId)
            ->where('s.terget_cat', 6)
            ->where('t.price', '<=', $amount)
            ->where('t.max_amount', '>=', $amount)
            ->first();

        if ($row) {
            return round(($amount * $row->conversion) / 100, 0) + $row->reward;
        }
        return 0;
    }

    protected function AttMonthlyPPppLinks($userId, $month, $year) {
        return DB::table('webxl_task_assign as ta')
            ->leftJoin('webxl_task_links as tl', function($join) {
                $join->on('ta.pro_id', '=', 'tl.pro_id')
                     ->on('ta.id', '=', 'tl.task_id');
            })
            ->where('ta.user_id', $userId)
            ->whereMonth('ta.assign_date', $month)
            ->whereYear('ta.assign_date', $year)
            ->count('tl.link');
    }

    protected function SalaryMakeFunPPppComm($links, $userId) {
        $row = DB::table('webxl_setterget as s')
            ->leftJoin('webxl_terget as t', 's.terget_id', '=', 't.terget_id')
            ->where('t.type', 'new')
            ->where('s.user_id', $userId)
            ->where('s.terget_cat', 7)
            ->where('t.price', '<=', $links)
            ->where('t.max_amount', '>=', $links)
            ->orderBy('s.id', 'DESC')
            ->first();

        if ($row) {
            return $row->reward;
        }
        return 0;
    }

    protected function calculateAlibabaComm($userId, $start, $end) {
        return 0;
    }
}
