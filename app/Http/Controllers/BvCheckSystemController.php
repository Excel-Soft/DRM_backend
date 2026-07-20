<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\User;

class BvCheckSystemController extends Controller
{
    public function getRecords(Request $request)
    {
        try {
            $user = $request->user();
            
            $userId = $request->input('user_id', 'All');
            $startDate = $request->input('start_date');
            $endDate = $request->input('end_date');
            $typeFilter = $request->input('type_filter', 'All');
            $isPendingBv = $request->boolean('is_pending_bv', false);

            $records = [];
            $n = 0;

            // Build base query
            $query = DB::table('webxl_verify_gm as vg')
                ->where('vg.acc_disc_status', 'Approved')
                ->where('vg.ceo_disc_status', 'Approved')
                ->whereNotIn('vg.package', ['Kwa', 'Ai', 'Cat'])
                ->orderBy('vg.id', 'desc');

            if ($userId !== 'All') {
                $query->where('vg.user_id', $userId);
            }

            // Apply to base query ALWAYS, just like func.php
            if (!empty($startDate) && !empty($endDate)) {
                $query->whereDate('vg.create_date', '>=', $startDate)
                      ->whereDate('vg.create_date', '<=', $endDate);
            }

            $gmRecords = $query->get();

            foreach ($gmRecords as $row) {
                // Fetch company data and detail
                $comData = DB::table('webxl_company')->where('id', $row->com_id)->first();
                $comDetail = DB::table('webxl_com_detail')->where('com_id', $row->com_id)->first();
                
                $comDatacname = $comData->cname ?? 'N/A';
                $comDataAssign = $comData->assignId ?? '';
                $contact = $comData->contact ?? '';
                $phone = $comDetail->phone ?? '';
                
                // Get assigned user name
                $assignedUser = DB::table('webxl_user')->where('user_id', $comDataAssign)->first();
                $personName = $assignedUser ? $assignedUser->name : 'N/A';

                if ($isPendingBv) {
                    // Check if BV date is pending in gmaccount
                    $gaQuery = DB::table('webxl_gmaccount')
                        ->where('com_id', $row->com_id);
                    
                    if (!empty($startDate) && !empty($endDate)) {
                        $gaQuery->whereBetween('create_data', [$startDate, $endDate]);
                    }

                    $gaRow = $gaQuery->orderBy('id', 'desc')->first();

                    if ($gaRow && (empty($gaRow->bvDate) || $gaRow->bvDate === '0000-00-00')) {
                        // Apply Type Filter logic if any (optional based on screenshot, but let's implement basic renewal logic)
                        $renwal = 'Unknown';
                        if ($row->renwal == 0) $renwal = 'RC';
                        else if ($row->renwal == 1) $renwal = 'New';
                        else if ($row->renwal == 2) $renwal = 'EC';
                        else if ($row->renwal == 3) $renwal = 'RC/UP';

                        // Check type filter
                        if ($typeFilter !== 'All' && $row->renwal != $typeFilter) {
                            continue;
                        }

                        $n++;
                        $userBvDate = "N/A";
                        $userBvCheck = DB::table('webxl_gmaccount')->where('com_id', $row->com_id)->first();
                        if ($userBvCheck && !empty($userBvCheck->user_bv_date) && $userBvCheck->user_bv_date !== '0000-00-00') {
                            $userBvDate = date("d/m/Y", strtotime($userBvCheck->user_bv_date));
                        }

                        $records[] = [
                            'sr_no' => $n,
                            'com_id' => $row->com_id,
                            'company_name' => $comDatacname,
                            'mobile' => $contact . '/' . $phone,
                            'package' => $row->package,
                            'method' => $row->status ?? 'N/A', // status in webxl_verify_gm
                            'person' => $personName,
                            'bv_submit' => $userBvDate,
                            'bv_date' => 'Pending',
                            'rc_new' => $renwal,
                            'payment_received' => date('d-m-Y', strtotime($row->create_date)),
                            'ab_pay_date' => !empty($row->pay_date) ? date('d-m-Y', strtotime($row->pay_date)) : 'Pending'
                        ];
                    }
                } else {
                    // Regular Mode
                    $gaRow = DB::table('webxl_gmaccount')
                        ->where('com_id', $row->com_id)
                        ->where('user_id', $row->user_id)
                        ->first();

                    if ($gaRow && !empty($gaRow->bvDate) && $gaRow->bvDate !== '0000-00-00') {
                        $bvDateStr = date('Y-m-d', strtotime($gaRow->bvDate));
                        
                        if (empty($startDate) || empty($endDate) || ($bvDateStr >= $startDate && $bvDateStr <= $endDate)) {
                            $renwal = 'Unknown';
                            if ($row->renwal == 1) $renwal = 'New';
                            else if ($row->renwal == 0) $renwal = 'RC';
                            else if ($row->renwal == 2) $renwal = 'EC';
                            else if ($row->renwal == 3) $renwal = 'RC/UP';

                            if ($typeFilter !== 'All' && $row->renwal != $typeFilter) {
                                continue;
                            }

                            $n++;
                            $userBvDate = "N/A";
                            $userBvCheck = DB::table('webxl_gmaccount')->where('com_id', $row->com_id)->first();
                            if ($userBvCheck && !empty($userBvCheck->user_bv_date) && $userBvCheck->user_bv_date !== '0000-00-00') {
                                $userBvDate = date("d/m/Y", strtotime($userBvCheck->user_bv_date));
                            }

                            $records[] = [
                                'sr_no' => $n,
                                'com_id' => $row->com_id,
                                'company_name' => $comDatacname,
                                'mobile' => $contact . '/' . $phone,
                                'package' => $row->package,
                                'method' => $row->status ?? 'N/A',
                                'person' => $personName,
                                'bv_submit' => $userBvDate,
                                'bv_date' => date('d-m-Y', strtotime($gaRow->bvDate)),
                                'rc_new' => $renwal,
                                'payment_received' => date('d-m-Y', strtotime($row->create_date)),
                                'ab_pay_date' => !empty($row->pay_date) ? date('d-m-Y', strtotime($row->pay_date)) : 'Pending'
                            ];
                        }
                    }
                }
            }

            return response()->json([
                'success' => true,
                'data' => $records
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
