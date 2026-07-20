<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Target;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class TargetController extends Controller
{
    public function index()
    {
        $targets = Target::where('type', 'new')
                         ->orderBy('terget_id', 'desc')
                         ->get();
        return response()->json(['status' => 'success', 'data' => $targets]);
    }

    public function getPackages()
    {
        $packages = DB::table('webxl_ab_packages')
            ->where('packag_service', 'package')
            ->where('ref_id', 0)
            ->orderBy('id', 'asc')
            ->get();
            
        return response()->json(['status' => 'success', 'data' => $packages]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'tergetName' => 'required|string|max:100',
            'package' => 'required|string|max:100',
            'reward' => 'required|numeric',
            'bonus' => 'required|integer|in:0,1',
            'price' => 'required|numeric',
            'max_amount' => 'nullable|string',
            'kwa' => 'nullable|numeric',
            'bpvas' => 'nullable|numeric',
            'penalty' => 'required|numeric',
            'vas' => 'required|string',
        ]);

        $target = Target::create([
            'terget_name' => $request->tergetName,
            'target_number' => 0, // Using 0 as in old HTML template 'tergetNumber' default
            'package' => $request->package,
            'reward' => $request->reward,
            'bonus' => $request->bonus,
            'price' => $request->price,
            'max_amount' => $request->max_amount ?? 0,
            'kwa' => $request->kwa ?? 0,
            // the form submits 'bpvas' for vas and 'vas' for amount (maybe amount name)
            // in old php, 'vas' field is populated with amount name? Let's populate vas column with vas amount.
            // Wait, in old html:
            // bpvas label "VAS:" -> value goes to `vas` maybe? But `vas` column takes `vas`.
            // Let's just use what's passed
            'vas' => $request->bpvas ? (string)$request->bpvas : $request->vas, // or maybe concatenate
            'pleanty' => $request->penalty,
            'conversion' => 0,
            'type' => 'new',
            'start_date' => Carbon::now()->toDateString(),
            'create_data' => Carbon::now(),
        ]);

        return response()->json([
            'status' => 'success', 
            'message' => 'Target Created',
            'data' => $target
        ]);
    }
}
