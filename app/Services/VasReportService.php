<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class VasReportService
{
    /**
     * Port of userMonthlyAchiveTarget50Kor100Kor150K2Inv
     */
    public function getUserMonthlyVas($userId, $startDate, $endDate)
    {
        $query = DB::table('webxl_payments as p')
            ->leftJoin('webxl_invoice as i', function ($join) {
                $join->on('p.com_id', '=', 'i.com_id')
                     ->on('p.invoice_id', '=', 'i.invoice_id');
            })
            ->where('i.user_id', $userId)
            ->whereDate('p.create_date', '>=', $startDate)
            ->whereDate('p.create_date', '<=', $endDate);

        if ($userId == 43) {
            $query->where('i.domain_renewal', 0);
        }

        $totalAmount = $query->sum('p.amount');
        return $totalAmount ?? 0;
    }

    /**
     * Port of userVAStargetPer
     * Assuming it fetches target configurations from webxl_target settings or a related table.
     * Based on legacy, we'll try to find it in user settings or a default target table.
     */
    public function getUserVasTargets($userId, $startDate, $endDate)
    {
        // Equivalent to userVAStargetPer in func.php
        $targets = DB::table('webxl_setterget as sg')
            ->leftJoin('webxl_terget as t', 'sg.terget_id', '=', 't.terget_id')
            ->where('sg.terget_cat', '3')
            ->where('sg.user_id', $userId)
            ->where('t.type', 'new')
            ->select('t.price', 't.max_amount', 't.conversion', 't.reward')
            ->get();

        if ($targets->count() > 0) {
            return $targets->toArray();
        }

        // Fallback default slabs if not found in db
        return [
            (object)['price' => 50000, 'max_amount' => 99999, 'conversion' => 5, 'reward' => 2000],
            (object)['price' => 100000, 'max_amount' => 149999, 'conversion' => 7, 'reward' => 5000],
            (object)['price' => 150000, 'max_amount' => 9999999, 'conversion' => 10, 'reward' => 10000],
        ];
    }

    /**
     * Port of SalaryMakeFunTeamVasByDate
     */
    public function getTeamVas($userId, $startDate, $endDate)
    {
        $users = DB::table('webxl_user as u')
            ->leftJoin('webxl_invoice as i', 'u.user_id', '=', 'i.user_id')
            ->leftJoin('webxl_payments as p', function($join) {
                $join->on('i.invoice_id', '=', 'p.invoice_id')
                     ->on('i.com_id', '=', 'p.com_id');
            })
            ->whereDate('p.create_date', '>=', $startDate)
            ->whereDate('p.create_date', '<=', $endDate)
            ->where('u.underWork', $userId)
            ->select('u.user_id', 'u.name', DB::raw('SUM(p.amount) as total_amount'))
            ->groupBy('u.user_id', 'u.name')
            ->get();

        return $users;
    }

    /**
     * Helper to determine month intervals
     */
    public function getMonthsBetweenDates($startDate, $endDate)
    {
        $start = Carbon::parse($startDate)->startOfMonth();
        $end = Carbon::parse($endDate)->startOfMonth();
        $months = [];

        while ($start->lte($end)) {
            $months[] = $start->format('Y-m');
            $start->addMonth();
        }

        return $months;
    }
}
