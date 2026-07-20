<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Company;
use App\Models\ServicePool;
use App\Models\VerifyGm;
use App\Models\GmAccount;
use App\Models\Payment;
use Carbon\Carbon;

class RelatedCustomerController extends Controller
{
    public function index(Request $request)
    {
        $query = Company::with(['assignee', 'lastFollowup', 'verifyGm', 'gmAccount', 'latestInvoice'])
            ->whereNull('disable');

        if ($request->has('search') && !empty($request->search)) {
            $searchTerm = $request->search;
            $query->where(function ($q) use ($searchTerm) {
                $q->where('cname', 'LIKE', $searchTerm . '%')
                  ->orWhere('com_id', 'LIKE', $searchTerm . '%');
            });
        }

        $companies = $query->orderBy('id', 'desc')->paginate(15);

        $companies->getCollection()->transform(function ($company) {
            $invoice = $company->latestInvoice;
            // Get payment for the latest invoice if it exists.
            $payment = null;
            if ($invoice) {
                $payment = Payment::where('invoice_id', $invoice->invoice_id)->orderBy('id', 'desc')->first();
            }

            return [
                'id' => $company->id,
                'com_id' => $company->com_id,
                'cname' => $company->cname,
                'person' => $company->assignee ? $company->assignee->name : 'N/A',
                'follow_up' => $company->lastFollowup ? 'Yes' : 'No',
                'invoice' => $invoice ? $invoice->invoice_id . '(' . $invoice->grand_total . ')' : 'N/A',
                'receipt' => $payment ? $payment->id . '(' . $payment->amount . ')' : 'N/A',
                'package' => $company->verifyGm ? $company->verifyGm->package . '(' . $company->verifyGm->price . ')' : 'N/A',
                'gm_date' => $company->verifyGm ? Carbon::parse($company->verifyGm->create_date)->format('Y-m-d H:i:s') : 'N/A',
                'pay_date' => $company->verifyGm && $company->verifyGm->pay_date && $company->verifyGm->pay_date != '0000-00-00' ? Carbon::parse($company->verifyGm->pay_date)->format('Y-m-d') : 'N/A',
                'bv_date' => $company->gmAccount && $company->gmAccount->startData && $company->gmAccount->startData != '0000-00-00' ? Carbon::parse($company->gmAccount->startData)->format('Y-m-d') : 'N/A',
            ];
        });

        return response()->json(['status' => 200, 'data' => $companies]);
    }

    public function searchCompanyNames(Request $request)
    {
        $search = $request->get('q');
        $query = Company::whereNull('disable')->select('id', 'com_id', 'cname');
        
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('cname', 'like', '%' . $search . '%')
                  ->orWhere('com_id', 'like', '%' . $search . '%');
            });
        }

        $companies = $query->limit(20)->get()->map(function($company) {
            return [
                'id' => $company->com_id, // Returning com_id as value to be used in Add GM
                'text' => $company->cname . ' (' . $company->com_id . ')'
            ];
        });

        return response()->json($companies);
    }

    public function addGm(Request $request)
    {
        $request->validate([
            'comid22' => 'required',
            'package_type' => 'required',
            'payment' => 'required',
            'acc_status' => 'required',
            'newGm' => 'required',
            'pay_date' => 'required|date',
            'bv_date' => 'required|date',
        ]);

        $comid = $request->comid22;
        $package_type = $request->package_type;
        $payment = $request->payment;
        $acc_status = $request->acc_status;
        $note = $request->note ?? '';
        $pay_date = $request->pay_date;
        $bv_date = $request->bv_date;
        $newEndingDate = Carbon::parse($bv_date)->addYear()->format('Y-m-d');
        
        $company = Company::where('com_id', $comid)->first();
        if (!$company) {
            return response()->json(['message' => 'Company not found'], 404);
        }
        $user = $company->assignId;
        $newGm = $request->newGm;
        $datetime = Carbon::now()->format('Y-m-d H:i:s');

        // Service Pool Logic
        $servicePool = ServicePool::where('com_id', $comid)->first();
        if ($servicePool) {
            $servicePool->note = $note;
            $servicePool->create_date = $datetime;
            $servicePool->save();
        } else {
            ServicePool::create([
                'user_id' => $user,
                'com_id' => $comid,
                'note' => $note,
                'create_date' => $datetime,
            ]);
        }

        // Verify GM & GM Account Logic
        if ($newGm == 1) {
            VerifyGm::insert([
                'package' => $package_type,
                'price' => $payment,
                'com_id' => $comid,
                'user_id' => $user,
                'status' => $acc_status,
                'coments' => $note,
                'renwal' => $newGm,
                'create_date' => $datetime,
                'alibaba' => 'Yes',
                'pay_date' => $pay_date,
            ]);

            GmAccount::insert([
                'com_id' => $comid,
                'user_id' => $user,
                'startData' => $bv_date,
                'endData' => $newEndingDate,
                'renwal' => 0,
            ]);
        } elseif ($newGm == 0 || $newGm == 2) {
            VerifyGm::insert([
                'package' => $package_type,
                'price' => $payment,
                'com_id' => $comid,
                'user_id' => $user,
                'status' => $acc_status,
                'coments' => $note,
                'renwal' => $newGm,
                'create_date' => $datetime,
                'alibaba' => 'Yes',
                'pay_date' => $pay_date,
            ]);

            $gmAccount = GmAccount::where('com_id', $comid)->first();
            if ($gmAccount) {
                GmAccount::where('com_id', $comid)->update([
                    'user_id' => $user,
                    'startData' => $bv_date,
                    'renwal' => $newGm,
                ]);
            } else {
                GmAccount::insert([
                    'com_id' => $comid,
                    'user_id' => $user,
                    'startData' => $bv_date,
                    'endData' => $newEndingDate,
                    'renwal' => 0,
                ]);
            }
        }

        return response()->json(['message' => 'GM added successfully', 'status' => 200]);
    }

    public function disableCompany($id)
    {
        $company = Company::find($id);
        if ($company) {
            $company->disable = 'Yes';
            $company->save();
            return response()->json(['message' => 'Company Disabled', 'status' => 200]);
        }
        return response()->json(['message' => 'Company not found'], 404);
    }
}
