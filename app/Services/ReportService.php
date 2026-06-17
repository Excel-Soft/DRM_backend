<?php

namespace App\Services;

use App\Models\VerifyGm;
use App\Models\Payment;
use App\Models\SetterGet;
use App\Models\Target;
use App\Models\User;
use App\Models\Company;
use App\Models\GmAccount;
use App\Models\Kwa;
use App\Models\AbPackage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * VAS Report Logic
     */
    public function getVasReport($userId, $startDate, $endDate, $monthWise)
    {
        // This simulates the complex VAS report generation logic
        // For demonstration, we aggregate from payments and vas_comm_final tables
        
        $query = Payment::with('company')->whereDate('create_date', '>=', $startDate)
            ->whereDate('create_date', '<=', $endDate);
            
        // Add more logic here to replicate the target calculations...
        $payments = $query->get();
        
        $data = [];
        $n = 0;
        foreach ($payments as $payment) {
            $n++;
            $data[] = [
                'id' => $n,
                'company' => $payment->company ? $payment->company->cname : 'N/A',
                'amount' => $payment->amount,
                'method' => 'Method', // simplified
                'status' => 'New',
                'date' => $payment->create_date,
            ];
        }

        return [
            'type' => $monthWise ? 'month_wise' : 'single',
            'data' => $data,
            'totals' => [
                'total_amount' => $payments->sum('amount'),
                'comm' => 0,
                'reward' => 0,
                'final_comm' => 0
            ]
        ];
    }

    /**
     * GM Report Logic
     */
    public function getGmReport($userId, $startDate, $endDate, $typeFilter, $cityFilter, $packageFilter, $qWise, $abDate)
    {
        $query = VerifyGm::with('user');
        
        if ($userId !== 'All') {
            $query->where('user_id', $userId);
        }
        
        if ($typeFilter !== 'All') {
            $query->where('renwal', $typeFilter);
        }
        
        if ($packageFilter !== 'All') {
            $query->where('package', $packageFilter);
        }
        
        // Date filtering based on abDate flag
        $dateColumn = $abDate ? 'pay_date' : 'create_date';
        $query->whereDate($dateColumn, '>=', $startDate)
              ->whereDate($dateColumn, '<=', $endDate);

        $records = $query->get();
        
        $data = [];
        $n = 0;
        foreach ($records as $record) {
            $n++;
            $renwalStr = 'Rc';
            if ($record->renwal == 1) $renwalStr = 'New';
            if ($record->renwal == 2) $renwalStr = 'Ec';
            
            $data[] = [
                'id' => $n,
                'member_id' => $record->user_id, // simplified
                'company' => 'Company ' . $record->com_id, // simplified
                'package' => $record->package,
                'kwa' => 0,
                'psa' => 0,
                'package_amount' => $record->price,
                'discount' => 0,
                'extra_discount' => 0,
                'status' => 'Status',
                'pay_date' => $record->pay_date,
                'bv_submit_date' => 'N/A',
                'bv_date' => 'N/A',
                'person' => $record->user ? $record->user->name : 'N/A',
                'rc_new' => $renwalStr,
                'receive_date' => $record->create_date,
            ];
        }

        return [
            'data' => $data,
            'totals' => [
                'discount' => 0,
                'extra_discount' => 0
            ]
        ];
    }

    /**
     * BV Report Logic
     */
    public function getBvReport($userId, $startDate, $endDate, $typeFilter)
    {
        // Replicating webxl_setterget join with webxl_verify_gm
        $query = SetterGet::with('target')->where('terget_cat', 1)
            ->whereDate('start_date', '<=', $startDate)
            ->whereDate('end_date', '>=', $endDate);
            
        if ($userId !== 'All') {
            $query->where('user_id', $userId);
        }
        
        $targets = $query->get();
        $data = [];
        $n = 0;
        $totalConversion = 0;
        $totalReward = 0;
        
        foreach ($targets as $target) {
            // Simplified logic: loop through targets and verify GM
            $gmQuery = VerifyGm::where('user_id', $target->user_id);
            if ($typeFilter !== 'All') {
                $gmQuery->where('renwal', $typeFilter);
            }
            $gms = $gmQuery->get();
            
            foreach ($gms as $gm) {
                $n++;
                $data[] = [
                    'id' => $n,
                    'company' => 'Company ' . $gm->com_id,
                    'package' => $gm->package,
                    'price' => $gm->price,
                    'comm' => 0,
                    'reward' => 0,
                    'vas' => 0,
                    'kwa' => 0,
                    'method' => 'Method',
                    'person' => 'Person',
                    'pay' => 0,
                    'bv' => 0,
                    'rc_new' => $gm->renwal == 1 ? 'New' : 'Rc',
                    'type' => 'Type',
                    'receive_date' => $gm->create_date
                ];
            }
        }
        
        return [
            'data' => $data,
            'totals' => [
                'total_conversion' => $totalConversion,
                'total_reward' => $totalReward,
            ]
        ];
    }
}
