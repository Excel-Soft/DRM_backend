<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Invoice;
use App\Models\VerifyGm;

class HodDashboardController extends Controller
{
    public function stats(Request $request)
    {
        $timeFilter = $request->input('timeFilter', '1 DAY');

        $timeInterval = '1 DAY';
        switch ($timeFilter) {
            case '1 WEEK':
                $timeInterval = '7 DAY';
                break;
            case '1 MONTH':
                $timeInterval = '1 MONTH';
                break;
            case '3 MONTH':
                $timeInterval = '3 MONTH';
                break;
            case '1 YEAR':
                $timeInterval = '1 YEAR';
                break;
            case '1 DAY':
            default:
                $timeInterval = '1 DAY';
                break;
        }

        // Total Project
        $totalProject = DB::table('webxl_payments')
            ->leftJoin('webxl_status_hod', 'webxl_status_hod.invoice_id', '=', 'webxl_payments.invoice_id')
            ->where('webxl_status_hod.acc_status', 1)
            ->whereRaw("DATE(webxl_payments.create_date) >= DATE_SUB(CURDATE(), INTERVAL $timeInterval)")
            ->count('webxl_status_hod.id');

        // Verification
        $verification = DB::table('webxl_payments')
            ->leftJoin('webxl_status_hod', 'webxl_status_hod.invoice_id', '=', 'webxl_payments.invoice_id')
            ->where('webxl_status_hod.acc_status', 1)
            ->where('webxl_status_hod.hod_status', 1)
            ->whereRaw("DATE(webxl_payments.create_date) >= DATE_SUB(CURDATE(), INTERVAL $timeInterval)")
            ->count('webxl_status_hod.id');

        // Data Pending
        $dataPending = DB::table('webxl_create_project')
            ->leftJoin('webxl_project_status', 'webxl_create_project.pro_id', '=', 'webxl_project_status.pro_id')
            ->where('webxl_project_status.status', 'Documents Panding')
            ->where('webxl_project_status.link', 'dataUpload')
            ->count('webxl_project_status.id');

        // Free
        $free = DB::table('webxl_create_project')
            ->leftJoin('webxl_payments', 'webxl_create_project.com_id', '=', 'webxl_payments.com_id')
            ->leftJoin('webxl_project_status', 'webxl_create_project.pro_id', '=', 'webxl_project_status.pro_id')
            ->where('webxl_payments.method', 'Free')
            ->count('webxl_project_status.pro_id');

        // Fetch banners
        $banners = DB::table('webxl_promotions')->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'totalProject' => $totalProject,
                'verification' => $verification,
                'dataPending' => $dataPending,
                'free' => $free,
            ],
            'banners' => $banners
        ]);
    }

    public function pendingInvoices(Request $request)
    {
        $perPage = $request->input('per_page', 10);
        
        $invoices = DB::table('webxl_invoice')
            ->where('hod', 'Pending')
            ->orderBy('invoice_id', 'DESC')
            ->paginate($perPage);

        $invoices->getCollection()->transform(function ($invoice) {
            $company = DB::table('webxl_company')->where('id', $invoice->com_id)->first();
            $person = DB::table('webxl_user')->where('user_id', $invoice->user_id)->first();
            
            // Fix: ensure we don't trigger select user_id from webxl_invoice_item
            // by explicitly selecting what we need.
            $invoiceItem = DB::table('webxl_invoice_item')
                ->where('invoice_id', $invoice->invoice_id)
                ->select('*')
                ->first();
                
            $verifyGm = DB::table('webxl_verify_gm')->where('com_id', $invoice->com_id)->first();

            $renwal = 'Unknown';
            if ($verifyGm) {
                if ($verifyGm->renwal == 1) $renwal = 'NC';
                elseif ($verifyGm->renwal == 0) $renwal = 'RC';
                elseif ($verifyGm->renwal == 2) $renwal = 'EC';
            }

            return [
                'invoice_id' => $invoice->invoice_id,
                'com_id' => $invoice->com_id,
                'company_name' => $company ? $company->cname : 'Unknown',
                'renwal_type' => $renwal,
                'person_name' => $person ? $person->name : 'Unknown',
                'detail' => $invoiceItem ? $invoiceItem->detail : '',
                'grand_total' => $invoice->grand_total,
                'status' => $invoice->hod_status == 1 ? 'Approved' : 'Waiting',
                'is_auto' => $invoice->is_auto,
                'create_date' => $invoice->create_date,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $invoices
        ]);
    }

    public function pendingLeaves(Request $request)
    {
        $perPage = $request->input('per_page', 10);
        
        $leaves = DB::table('webxl_leave')
            ->where('dep', 'Approved')
            ->where('hod', 'Pending')
            ->orderBy('id', 'DESC')
            ->paginate($perPage);

        $leaves->getCollection()->transform(function ($leave) {
            $user = DB::table('webxl_user')->where('user_id', $leave->user_id)->first();
            $alternativeUser = DB::table('webxl_user')->where('user_id', $leave->alternative)->first();
            
            return [
                'id' => $leave->id,
                'user_name' => $user ? $user->name : 'Unknown',
                'purpose' => $leave->purpose,
                'leave_type' => $leave->leave_type,
                'alternative_name' => $alternativeUser ? $alternativeUser->name : 'Unknown',
                'detail' => $leave->detail,
                'day' => $leave->day,
                'time' => $leave->time,
                'st_date' => $leave->st_date,
                'end_date' => $leave->end_date,
                'manager_status' => $leave->dep,
                'create_date' => $leave->create_date,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $leaves
        ]);
    }

    public function gmApprovals(Request $request)
    {
        $perPage = $request->input('per_page', 10);

        $approvals = DB::table('webxl_verify_gm')
            ->where('acc_disc_status', 'Pending')
            ->where('ceo_disc_status', 'Pending')
            ->paginate($perPage);

        $approvals->getCollection()->transform(function ($item) {
            $company = DB::table('webxl_company')->where('id', $item->com_id)->first();
            $user = DB::table('webxl_user')->where('user_id', $item->user_id)->first();
            $addBy = DB::table('webxl_user')->where('user_id', $item->add_by)->first();
            $approvedBy = DB::table('webxl_user')->where('user_id', $item->approved_by)->first();

            $renwal = 'None';
            if ($item->renwal == 1) $renwal = 'New';
            elseif ($item->renwal == 0) $renwal = 'Rc';
            elseif ($item->renwal == 2) $renwal = 'Ec';

            $totalDiscount = $item->discount + $item->extra_discount;

            return [
                'id' => $item->id,
                'drm_id' => $company ? $company->com_id : 'Unknown',
                'company_name' => $company ? $company->cname : 'Unknown',
                'sale_person' => $user ? $user->name : 'Unknown',
                'service_person' => $addBy ? $addBy->name : 'Unknown',
                'package' => $item->package,
                'type' => $renwal,
                'dollar' => $item->price,
                'dollar_rate' => $item->dollar_rate,
                'pkr' => $item->amount,
                'discount' => $item->discount,
                'extra_discount' => $item->extra_discount,
                'total_discount' => $totalDiscount,
                'status' => $item->status,
                'create_date' => $item->create_request,
                'accountant' => $item->acc_disc_status,
                'webxl_behalf' => $item->webxl_behalf ?: 'Full GM',
                'approved_by' => $approvedBy ? $approvedBy->name : 'N/A',
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $approvals
        ]);
    }

    public function updateRequests(Request $request)
    {
        $perPage = $request->input('per_page', 10);

        $requests = DB::table('webxl_verify_gm')
            ->where('gm_update_status', 'Pending')
            ->paginate($perPage);

        $requests->getCollection()->transform(function ($item) {
            $company = DB::table('webxl_company')->where('id', $item->com_id)->first();
            $user = DB::table('webxl_user')->where('user_id', $item->user_id)->first();

            return [
                'id' => $item->id,
                'company_name' => $company ? $company->cname : 'Unknown',
                'sale_person' => $user ? $user->name : 'Unknown',
                'package' => $item->package,
                'gm_update_status' => $item->gm_update_status,
                // Add more fields if necessary
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $requests
        ]);
    }
}
