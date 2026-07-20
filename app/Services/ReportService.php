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
        $query = VerifyGm::query();
        
        // Joins for company and user
        $query->leftJoin('webxl_company', 'webxl_verify_gm.com_id', '=', 'webxl_company.id');
        $query->leftJoin('webxl_user', 'webxl_verify_gm.user_id', '=', 'webxl_user.user_id');
        
        $query->select(
            'webxl_verify_gm.*',
            'webxl_company.cname as company_name',
            'webxl_company.assignId as assign_id',
            'webxl_user.name as user_name',
            'webxl_user.branch'
        );

        if ($userId !== 'All') {
            $query->where('webxl_verify_gm.user_id', $userId);
        } else {
            if ($cityFilter !== 'All') {
                $query->where('webxl_user.branch', $cityFilter);
            }
            if ($packageFilter !== 'All') {
                $query->where('webxl_verify_gm.package', $packageFilter);
            }
        }
        
        if ($typeFilter !== 'All') {
            $query->where('webxl_verify_gm.renwal', $typeFilter);
        }
        
        $query->orderBy('webxl_verify_gm.id', 'desc');
        $records = $query->get();
        
        $data = [];
        $n = 0;
        
        $extraTotalDiscount = 0;
        $extraTotalDiscountab = 0;
        $totalAmount = 0;

        foreach ($records as $row) {
            $renwal = 'Rc';
            if ($row->renwal == 1) $renwal = 'New';
            if ($row->renwal == 2) $renwal = 'Ec';
            
            $pay_date = 'N/A';
            if ($row->pay_date && $row->pay_date !== '0000-00-00 00:00:00') {
                $pay_date = date('d-m-Y', strtotime($row->pay_date));
            }
            
            $da = $abDate ? $row->pay_date : $row->create_date;
            $mouth = date("Y-m-d", strtotime($da));
            
            // Only include if date falls in range
            if ($mouth >= $startDate && $mouth <= $endDate) {
                
                // Get BV Data from webxl_gmaccount
                $gmAccount = DB::table('webxl_gmaccount')->where('com_id', $row->com_id)->first();
                
                $bvSubmit = 'N/A';
                if ($gmAccount && !empty($gmAccount->startData) && $gmAccount->startData !== '0000-00-00') {
                    $bvSubmit = date('d-m-Y', strtotime($gmAccount->startData));
                }
                
                $bvDate = 'N/A';
                if ($gmAccount && !empty($gmAccount->user_bv_date) && $gmAccount->user_bv_date !== '0000-00-00') {
                    $bvDate = date('d/m/Y', strtotime($gmAccount->user_bv_date));
                }
                
                // Get KWA / PSA
                $kwa_value = 0;
                $psa_value = 0;
                $kwaData = DB::table('webxl_kwa')->where('com_id', $row->com_id)->first();
                if ($kwaData) {
                    if ($kwaData->type == 'Kwa') $kwa_value = $kwaData->kwa;
                    else if ($kwaData->type == 'Psa') $psa_value = $kwaData->kwa;
                }
                
                // Get Package Price
                $packagePrice = 'Nan';
                if (!empty($row->package)) {
                    $abPackage = DB::table('webxl_ab_packages')->where('name', $row->package)->first();
                    if ($abPackage) $packagePrice = $abPackage->price;
                }
                
                // Assign User Name
                $assignUser = DB::table('webxl_user')->where('user_id', $row->assign_id)->first();
                $person = $assignUser ? $assignUser->name : $row->assign_id;
                
                if ($row->package != 'Kwa' && $row->package != 'Psa') {
                    $n++;
                    $totalAmount += $row->amount;
                    $extraTotalDiscount += $row->extra_discount;
                    $extraTotalDiscountab += $row->discount;
                    
                    $data[] = [
                        'id' => $n,
                        'member_id' => $row->user_id,
                        'company' => $row->company_name,
                        'package' => $row->package,
                        'kwa' => $kwa_value,
                        'psa' => $psa_value,
                        'package_amount' => $packagePrice,
                        'discount' => $row->discount,
                        'extra_discount' => $row->extra_discount,
                        'status' => $row->status,
                        'pay_date' => $pay_date,
                        'bv_submit_date' => $bvSubmit,
                        'bv_date' => $bvDate,
                        'person' => $person,
                        'rc_new' => $renwal,
                        'acc_disc_status' => $row->acc_disc_status,
                        'ceo_disc_status' => $row->ceo_disc_status,
                        'create_date' => $row->create_date ? date('d-m-Y', strtotime($row->create_date)) : '',
                        'amount' => $row->amount
                    ];
                }
            }
        }

        return [
            'data' => $data,
            'totals' => [
                'discount' => $extraTotalDiscountab,
                'extra_discount' => $extraTotalDiscount,
                'total_amount' => $totalAmount
            ]
        ];
    }

    private function getTarget($target_id)
    {
        return DB::table('webxl_terget')->where('terget_id', $target_id)->first();
    }

    private function userABtargetAchiveCountNumPay($user_id, $sDate, $eDate)
    {
        $result = DB::table('webxl_gmaccount')
            ->selectRaw('COUNT(webxl_gmaccount.id) AS TotalCountId')
            ->leftJoin('webxl_verify_gm', 'webxl_gmaccount.com_id', '=', 'webxl_verify_gm.com_id')
            ->where('webxl_verify_gm.renwal', 1)
            ->where('webxl_gmaccount.user_id', $user_id)
            ->whereDate('webxl_verify_gm.create_date', '>=', $sDate)
            ->whereDate('webxl_verify_gm.create_date', '<=', $eDate)
            ->first();
        return $result ? $result->TotalCountId : 0;
    }

    private function userABtargetAchiveCountNumTotalPayDate($sDate, $eDate)
    {
        $result = DB::table('webxl_verify_gm')
            ->selectRaw('COUNT(id) AS TotalCountId')
            ->where('renwal', 1)
            ->whereDate('create_date', '>=', $sDate)
            ->whereDate('create_date', '<=', $eDate)
            ->first();
        return $result ? $result->TotalCountId : 0;
    }

    private function DropoutTiltle($idNum)
    {
        if ($idNum == 1) return 'Basic Drop';
        if ($idNum == 2) return 'Basic Plus Drop';
        if ($idNum == 3) return 'Basic P/D';
        if ($idNum == 4) return 'Basic Plus P/D';
        if ($idNum == 5) return 'Pkg Update';
        return 'None';
    }

    /**
     * BV Report Logic (Replicating user_id_gm_bv_view exactly)
     */
    public function getBvReport($userId, $startDate, $endDate, $typeFilter)
    {
        $startData = date('Y-m-d', strtotime($startDate));
        $endData = date('Y-m-d', strtotime($endDate));
        $startDataLast = date('Y-m-d', strtotime($startData . ' -1 month'));
        $endDataLast = date('Y-m-31', strtotime($endData . ' -1 month'));
        
        $userABtargetAchiveCountNumPay = $this->userABtargetAchiveCountNumPay($userId, $startData, $endData);
        $userABtargetAchiveCountNumPayLastMonth = $this->userABtargetAchiveCountNumPay($userId, $startDataLast, $endDataLast);
        $userABtargetAchiveCountNumTotal = $this->userABtargetAchiveCountNumTotalPayDate($startData, $endData);

        $ttarget_number = 0;
        $tBvNum = 0;
        $n = 0;
        $Totalalibaba_conversion = 0;
        $Totaltreward = 0;
        $Totaltkwa = 0;
        $Totaltvas = 0;
        $TotalRenew = 0;
        $TotalExpre = 0;
        $target60PervalueTeamn = 0;
        $extra_discount = 0;
        
        $data = [];

        $quryu = DB::table('webxl_setterget')->where('terget_cat', 1)
            ->whereDate('start_date', '<=', $startData)
            ->whereDate('end_date', '>=', $endData);
            
        if ($userId !== 'All') {
            $quryu->where('user_id', $userId);
        }
        
        $settergets = $quryu->get();

        foreach ($settergets as $rowu) {
            $terget_user_id = $rowu->user_id;
            $getTarget = $this->getTarget($rowu->terget_id);
            if (!$getTarget) continue;
            
            $tpackage = $getTarget->package;
            $ttarget_number = $rowu->target_num;
            $tprice = $getTarget->price;
            
            // MONTH TARGET adjustment
            $d1 = new \DateTime($startData);
            $d2 = new \DateTime($endData);
            $Months = $d2->diff($d1);
            $howeverManyMonths = (($Months->y) * 12) + ($Months->m);
            $startDataMonth = date('m', strtotime($startData));
            $endDataMonth = date('m', strtotime($endData));
            if ($startDataMonth == $endDataMonth) {
                $howeverManyMonths = 1;
            }
            if ($howeverManyMonths == 1) {
                $ttarget_number = $rowu->target_num / 3;
            }
            
            $last_m = date('Y-m-d', strtotime($startData . "-8 month"));
            
            $query = DB::table('webxl_verify_gm')
                ->where('package', $tpackage)
                ->where('acc_disc_status', 'Approved')
                ->where('ceo_disc_status', 'Approved')
                ->whereDate('create_date', '>=', $last_m)
                ->whereDate('create_date', '<=', $endData)
                ->orderBy('id', 'desc');

            if ($userId == 'All') {
                $query->where('user_id', $terget_user_id);
            } else {
                $query->where('user_id', $userId);
            }
            if ($typeFilter !== 'All') {
                $query->where('renwal', $typeFilter);
            }
            
            $verifys = $query->get();

            foreach ($verifys as $row) {
                $year_day = $row->create_date;
                $t_c_d = date('Y-m-d', strtotime($year_day));
                
                $pay_date_val = '';
                if ($row->pay_date && $row->pay_date != '0000-00-00 00:00:00') {
                    $pay_date_val = date("Y-m-d", strtotime($row->pay_date));
                }
                
                $verfy_gm_user = $row->user_id;
                
                $comData = DB::table('webxl_company')->where('id', $row->com_id)->first();
                $comDatacname = $comData ? $comData->cname : '';
                $comDataAssign = $comData ? $comData->assignId : '';
                
                $droupout = $row->droupout;
                
                $queryG = DB::table('webxl_gmaccount')
                    ->where('com_id', $row->com_id);

                if ($userId != 'All') {
                    $queryG->where('user_id', $userId);
                }

                $queryG->whereRaw("DATE(bvDate) BETWEEN ? AND ?", [$startData, $endData]);
                
                $rowG = $queryG->orderBy('id', 'desc')->first();
                
                if ($rowG) {
                    $year_day0 = $rowG->bvDate;
                    $t_c_d0 = date('Y-m-d', strtotime($year_day0));
                    
                    if (($t_c_d0 >= $startData && $t_c_d0 <= $endData && $droupout != '0')) {
                        $n++;
                        $tBvNum++;
                        
                        $renwal = '';
                        $tconversion = $getTarget->conversion;
                        
                        if ($row->renwal == 1) {
                            $renwal = 'New';
                        }
                        if ($row->renwal == 0) {
                            $renwal = 'Rc';
                            $TotalRenew++;
                            $tconversion = 1000;
                            if ($row->package == 'Verified Supplier') {
                                $tconversion = $getTarget->conversion;
                            }
                        }
                        if ($row->renwal == 2) {
                            $renwal = 'Ec';
                            $TotalExpre++;
                            $tconversion = 1000;
                        }
                        
                        $Totaltreward += $getTarget->reward;
                        $Totaltkwa += $getTarget->kwa;
                        $Totaltvas += $getTarget->vas;
                        
                        $getUserData = DB::table('webxl_user')->where('user_id', $userId == 'All' ? $terget_user_id : $userId)->first();
                        $getUserDataRole = $getUserData ? explode(',', $getUserData->roleId) : [];
                        
                        if (!empty($getUserDataRole) && $getUserDataRole[0] == '2') {
                            if ($userABtargetAchiveCountNumTotal >= 60) $target60PervalueTeamn = 0;
                            if ($userABtargetAchiveCountNumTotal >= 75) $target60PervalueTeamn = 0;
                            if ($userABtargetAchiveCountNumTotal >= 95) $target60PervalueTeamn = 0;
                        }
                        
                        if ($row->package == 'Basic') {
                            $Totalalibaba_conversion += $getTarget->conversion;
                        } else if ($row->package == 'Basic Plus') {
                            $Totalalibaba_conversion += $getTarget->conversion + $getTarget->vas;
                        } else if (in_array($row->package, ['Basic Pro', 'Standard', 'Premium', 'Verified Supplier'])) {
                            $Totalalibaba_conversion += $getTarget->conversion + $getTarget->vas;
                        }

                        // Target Achievement Conditional Logic
                        if ($userABtargetAchiveCountNumPay < $ttarget_number) {
                            if ($row->package == 'Basic') {
                                $tconversion = 3000;
                                if ($row->renwal == 0 || $row->renwal == 2) {
                                    $tconversion = 1000;
                                    if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                    if ($row->droupout == 3) $tconversion = 3000;
                                    if ($row->droupout == 4) $tconversion = 5000;
                                    if ($row->droupout == 5) $tconversion = 6000;
                                }
                                if ($row->renwal == 1) {
                                    if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                    if ($row->droupout == 3) $tconversion = 3000;
                                    if ($row->droupout == 4) $tconversion = 5000;
                                    if ($row->droupout == 5) $tconversion = 6000;
                                }
                            } else if (in_array($row->package, ['GGS Digital', 'GGS Lite'])) {
                                $tconversion = 2500;
                                if ($row->renwal == 0 || $row->renwal == 2) {
                                    $tconversion = 1000;
                                    if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                    if ($row->droupout == 3) $tconversion = 3000;
                                    if ($row->droupout == 4) $tconversion = 5000;
                                    if ($row->droupout == 5) $tconversion = 6000;
                                }
                                if ($row->renwal == 1) {
                                    if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                    if ($row->droupout == 3) $tconversion = 3000;
                                    if ($row->droupout == 4) $tconversion = 5000;
                                    if ($row->droupout == 5) $tconversion = 6000;
                                }
                            } else if (in_array($row->package, ['Basic Plus', 'Standard'])) {
                                $tconversion = 5000;
                                if ($row->renwal == 0 || $row->renwal == 2) {
                                    $tconversion = 1000;
                                    if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                    if ($row->droupout == 3) $tconversion = 3000;
                                    if ($row->droupout == 4) $tconversion = 5000;
                                    if ($row->droupout == 5) $tconversion = 6000;
                                }
                                if ($row->renwal == 1) {
                                    if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                    if ($row->droupout == 3) $tconversion = 3000;
                                    if ($row->droupout == 4) $tconversion = 5000;
                                    if ($row->droupout == 5) $tconversion = 6000;
                                }
                            } else {
                                $tconversion = $getTarget->conversion;
                            }
                        } else if ($userABtargetAchiveCountNumPay >= $ttarget_number) {
                            $tconversion = $getTarget->conversion;
                            if ($row->renwal == 0 || $row->renwal == 2) {
                                $tconversion = 1000;
                                if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                if ($row->droupout == 3) $tconversion = 3000;
                                if ($row->droupout == 4) $tconversion = 5000;
                                if ($row->droupout == 5) $tconversion = 6000;
                                if ($row->package == 'Verified Supplier') $tconversion = $getTarget->conversion;
                            }
                            if ($row->renwal == 1) {
                                if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                if ($row->droupout == 3) $tconversion = 3000;
                                if ($row->droupout == 4) $tconversion = 5000;
                                if ($row->droupout == 5) $tconversion = 6000;
                            }
                            
                            // Check last month fallback inside the achieved condition
                            if ($userABtargetAchiveCountNumPayLastMonth < $ttarget_number && ($t_c_d >= $startDataLast && $t_c_d <= $endDataLast)) {
                                if ($row->package == 'Basic') {
                                    $tconversion = 3000;
                                    // (Same nested logic as before)
                                    if ($row->renwal == 0 || $row->renwal == 2) {
                                        $tconversion = 1000;
                                        if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                        if ($row->droupout == 3) $tconversion = 3000;
                                        if ($row->droupout == 4) $tconversion = 5000;
                                        if ($row->droupout == 5) $tconversion = 6000;
                                    }
                                    if ($row->renwal == 1) {
                                        if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                        if ($row->droupout == 3) $tconversion = 3000;
                                        if ($row->droupout == 4) $tconversion = 5000;
                                        if ($row->droupout == 5) $tconversion = 6000;
                                    }
                                } else if (in_array($row->package, ['GGS Digital', 'GGS Lite'])) {
                                    $tconversion = 2500;
                                    if ($row->renwal == 0 || $row->renwal == 2) {
                                        $tconversion = 1000;
                                        if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                        if ($row->droupout == 3) $tconversion = 3000;
                                        if ($row->droupout == 4) $tconversion = 5000;
                                        if ($row->droupout == 5) $tconversion = 6000;
                                    }
                                    if ($row->renwal == 1) {
                                        if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                        if ($row->droupout == 3) $tconversion = 3000;
                                        if ($row->droupout == 4) $tconversion = 5000;
                                        if ($row->droupout == 5) $tconversion = 6000;
                                    }
                                } else if (in_array($row->package, ['Basic Plus', 'Standard'])) {
                                    $tconversion = 5000;
                                    if ($row->renwal == 0 || $row->renwal == 2) {
                                        $tconversion = 1000;
                                        if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                        if ($row->droupout == 3) $tconversion = 3000;
                                        if ($row->droupout == 4) $tconversion = 5000;
                                        if ($row->droupout == 5) $tconversion = 6000;
                                    }
                                    if ($row->renwal == 1) {
                                        if (in_array($row->droupout, [1, 2])) $tconversion = 5000;
                                        if ($row->droupout == 3) $tconversion = 3000;
                                        if ($row->droupout == 4) $tconversion = 5000;
                                        if ($row->droupout == 5) $tconversion = 6000;
                                    }
                                }
                            }
                        }

                        $personName = $comDataAssign; // From query assign user name
                        $assignUser = DB::table('webxl_user')->where('user_id', $comDataAssign)->first();
                        if ($assignUser) $personName = $assignUser->name;

                        $bvSubmit = 'N/A';
                        $gmCom = DB::table('webxl_gmaccount')->where('com_id', $row->com_id)->first();
                        if ($gmCom && !empty($gmCom->startData) && $gmCom->startData !== '0000-00-00') {
                            $bvSubmit = date('d/m/Y', strtotime($gmCom->startData));
                        }

                        $data[] = [
                            'id' => $n,
                            'company' => $comDatacname,
                            'package' => $row->package,
                            'price' => $tprice,
                            'extra_disc' => $row->extra_discount,
                            'comm' => $tconversion,
                            'reward' => $getTarget->reward,
                            'vas' => $getTarget->vas,
                            'kwa' => $getTarget->kwa,
                            'method' => $row->status,
                            'person' => $personName,
                            'pay' => $pay_date_val,
                            'bv_submit' => $bvSubmit,
                            'bv' => date('Y-m-d', strtotime($year_day0)),
                            'rc_new' => $renwal,
                            'dropout' => $this->DropoutTiltle($row->droupout),
                            'type' => $row->renwal == 1 ? 'New' : ($row->renwal == 0 ? 'Renew' : 'Expire'),
                            'receive_date' => $row->create_date
                        ];

                        $Totalalibaba_conversion += $tconversion;
                        $Totaltreward += $getTarget->reward;
                        $Totaltvas += $getTarget->vas;
                        $Totaltkwa += $getTarget->kwa;
                        $extra_discount += $row->extra_discount;
                    }
                }
            }
        }
        
        $target60Pervalue = $ttarget_number > 0 ? round(($userABtargetAchiveCountNumPay * 100) / $ttarget_number, 0) : 0;
        $target60PervalueTeamn = 0; // Same as old logic, unless certain conditions

        // Verify status logic
        $vasMonth = date("m", strtotime($startData));
        $vasYear = date("Y", strtotime($startData));
        
        $verifyStatus = null;
        if ($userId !== 'All') {
            $verifyRecord = DB::table('webxl_vas_comm_final')
                ->where('user_id', $userId)
                ->where('comm_type', 'Ab')
                ->where('comm_month', $vasMonth)
                ->where('comm_year', $vasYear)
                ->orderBy('id', 'desc')
                ->first();

            if ($verifyRecord) {
                $verifyStatus = [
                    'status' => 'Already Created',
                    'reward' => $verifyRecord->reward,
                    'reward_comment' => $verifyRecord->rewardcomment
                ];
                
                if ($verifyRecord->hod_status === 'Approved' && $verifyRecord->user_status === 'Pending') {
                    // Similar to the legacy system logic
                    $verifyStatus['status'] = 'Sale Person Side Pending';
                    // Actually, if it's the current user, it shows the Verify button again, but we'll stick to 'Already Created' or similar for display.
                }
            }
        }

        // KWA History Table Logic
        $totalKwaPay = 0;
        $totalKwaADD = 0;
        $totalKwaReward = 0;
        $kwa_data = [];

        $query0 = DB::table('webxl_kwa_history')
            ->whereDate('pay_date', '>=', $startData)
            ->whereDate('pay_date', '<=', $endData);
            
        if ($userId != 'All') {
            $query0->where('user_id', $userId);
        }

        $kwa_history = $query0->orderBy('id', 'desc')->get();
        $kwa_n = 0;

        foreach ($kwa_history as $row0) {
            $kwa_n++;
            $row_kwa = DB::table('webxl_kwa')
                ->where('com_id', $row0->com_id)
                ->where('id', $row0->kwa_id)
                ->orderBy('id', 'desc')
                ->first();
                
            if ($row_kwa) {
                $totalKwaPay += $row0->pay;
                $totalKwaADD += $row_kwa->kwa;

                if ($row_kwa->kwa > 0 && $row_kwa->kwa <= 200) {
                    $kwaReward = 2400;
                } else if ($row_kwa->kwa > 200 && $row_kwa->kwa <= 500) {
                    $kwaReward = 6000;
                } else if ($row_kwa->kwa > 500 && $row_kwa->kwa <= 1000) {
                    $kwaReward = 12000;
                } else if ($row_kwa->kwa > 1000 && $row_kwa->kwa <= 1500) {
                    $kwaReward = 18000;
                } else if ($row_kwa->kwa > 1500 && $row_kwa->kwa <= 2000) {
                    $kwaReward = 24000;
                } else {
                    $kwaReward = 0;
                }

                if (isset($row0->type) && $row0->type == "Used") {
                    $kwaReward = $kwaReward / 2;
                }
                $totalKwaReward += $kwaReward;

                $kwa_data[] = [
                    'id' => $kwa_n,
                    'company' => DB::table('webxl_company')->where('id', $row_kwa->com_id)->value('cname') ?? '',
                    'sell_by' => DB::table('users')->where('id', $row_kwa->user_id)->value('name') ?? '',
                    'used_by' => DB::table('users')->where('id', $row0->user_id)->value('name') ?? '',
                    'kwa' => '$ ' . $row_kwa->kwa,
                    'type' => $row_kwa->type,
                    'detail' => $row_kwa->detail ?? '',
                    'remaning' => '$ ' . $row_kwa->remaning,
                    'used' => '$ ' . $row0->pay,
                    'reward' => $kwaReward,
                    'status' => $row0->type ?? '',
                    'create_date' => $row_kwa->create_at ? date('d-m-Y h:i:s A', strtotime($row_kwa->create_at)) : '',
                    'pay_date' => $row0->pay_date ? date('d-m-Y h:i:s A', strtotime($row0->pay_date)) : '',
                ];
            }
        }

        return [
            'data' => $data,
            'kwa_data' => $kwa_data,
            'totals' => [
                'total_conversion' => $Totalalibaba_conversion,
                'total_reward' => $Totaltreward,
                'total_kwa' => $Totaltkwa,
                'total_vas' => $Totaltvas,
                'total_renew' => $TotalRenew,
                'team_number' => $userABtargetAchiveCountNumTotal,
                'target_number' => round($ttarget_number, 1),
                'pay_number' => $userABtargetAchiveCountNumPay,
                'target_value_team' => $target60PervalueTeamn,
                'achieve_percent' => $target60Pervalue,
                'extra_discount' => $extra_discount,
                'verify_status' => $verifyStatus,
                'vas_month' => $vasMonth,
                'vas_year' => $vasYear,
            ],
            'kwa_totals' => [
                'total_kwa_pay' => $totalKwaPay,
                'total_kwa_add' => $totalKwaADD,
                'total_kwa_reward' => $totalKwaReward
            ]
        ];
    }
}
