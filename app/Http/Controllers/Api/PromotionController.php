<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PromotionController extends Controller
{
    public function index()
    {
        $promotions = DB::table('webxl_promotions')->orderBy('rank', 'asc')->get();
        return response()->json(['status' => 'success', 'data' => $promotions]);
    }

    public function getPackages()
    {
        // Equivalent of abServicesPackagesByType in old codebase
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
            'banners' => 'required|array',
            'banners.*.title' => 'required|string',
            'banners.*.package' => 'required|string',
            'banners.*.discount' => 'required|numeric',
            'banners.*.startDate' => 'required|date',
            'banners.*.endDate' => 'required|date',
            'banners.*.file' => 'required|file|mimes:jpg,jpeg,png,gif',
            'banners.*.message' => 'nullable|string'
        ]);

        $banners = $request->file('banners');
        $data = $request->input('banners');

        foreach ($data as $index => $item) {
            $file = $banners[$index]['file'];
            $picName = $item['title'] . "_" . time() . "_" . $index . "." . $file->getClientOriginalExtension();
            // Store file in public/assets/images/promotions
            $file->move(public_path('assets/images/promotions'), $picName);

            DB::table('webxl_promotions')->insert([
                'package' => $item['package'],
                'title' => $item['title'],
                'img' => $picName,
                'discount' => $item['discount'],
                'start_date' => $item['startDate'],
                'end_date' => $item['endDate'],
                'detail' => $item['message'] ?? '',
                'active' => 'active',
                'rank' => 0
            ]);
        }

        return response()->json(['status' => 'success', 'message' => 'Promotions added successfully']);
    }

    public function toggleStatus(Request $request, $id)
    {
        $request->validate(['status' => 'required|in:active,deactive']);
        
        DB::table('webxl_promotions')
            ->where('id', $id)
            ->update(['active' => $request->status]);

        return response()->json(['status' => 'success', 'message' => 'Status updated']);
    }

    public function updateRank(Request $request, $id)
    {
        $request->validate(['rank' => 'required|numeric']);

        DB::table('webxl_promotions')
            ->where('id', $id)
            ->update(['rank' => $request->rank]);

        return response()->json(['status' => 'success', 'message' => 'Rank updated']);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'title' => 'required|string',
            'package' => 'required|string',
            'discount' => 'required|numeric',
            'startDate' => 'required|date',
            'endDate' => 'required|date',
            'message' => 'nullable|string',
            'file' => 'nullable|file|mimes:jpg,jpeg,png,gif'
        ]);

        $updateData = [
            'title' => $request->title,
            'package' => $request->package,
            'discount' => $request->discount,
            'start_date' => $request->startDate,
            'end_date' => $request->endDate,
            'detail' => $request->message ?? ''
        ];

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $picName = $request->title . "_" . time() . "." . $file->getClientOriginalExtension();
            $file->move(public_path('assets/images/promotions'), $picName);
            $updateData['img'] = $picName;
        }

        DB::table('webxl_promotions')->where('id', $id)->update($updateData);

        return response()->json(['status' => 'success', 'message' => 'Promotion updated successfully']);
    }

    public function destroy($id)
    {
        DB::table('webxl_promotions')->where('id', $id)->delete();
        return response()->json(['status' => 'success', 'message' => 'Promotion deleted successfully']);
    }
}
