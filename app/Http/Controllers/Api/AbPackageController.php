<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AbPackageController extends Controller
{
    public function index()
    {
        // Get all packages
        $packages = DB::table('webxl_ab_packages')
            ->where('packag_service', 'package')
            ->orderBy('id', 'asc')
            ->get();
            
        return response()->json(['success' => true, 'data' => $packages]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'nullable|numeric'
        ]);

        $id = DB::table('webxl_ab_packages')->insertGetId([
            'name' => $request->name,
            'price' => $request->price ?? 0,
            'ref_id' => 0,
            'packag_service' => 'package'
        ]);

        $package = DB::table('webxl_ab_packages')->where('id', $id)->first();

        return response()->json([
            'success' => true,
            'message' => 'Package added successfully',
            'data' => $package
        ]);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'nullable|numeric'
        ]);

        DB::table('webxl_ab_packages')->where('id', $id)->update([
            'name' => $request->name,
            'price' => $request->price ?? 0
        ]);

        $package = DB::table('webxl_ab_packages')->where('id', $id)->first();

        return response()->json([
            'success' => true,
            'message' => 'Package updated successfully',
            'data' => $package
        ]);
    }

    public function destroy($id)
    {
        DB::table('webxl_ab_packages')->where('id', $id)->delete();
        
        return response()->json([
            'success' => true,
            'message' => 'Package deleted successfully'
        ]);
    }
}
