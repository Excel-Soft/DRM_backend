<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\DayTarget;
use App\Models\Role;
use App\Models\Attribute;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DayTargetController extends Controller
{
    /**
     * Get data required for the Add Day Target Form
     */
    public function getFormData()
    {
        $roles = Role::all();
        $methods = Attribute::where('refId', 8)->get();
        
        return response()->json([
            'status' => 'success',
            'data' => [
                'roles' => $roles,
                'methods' => $methods
            ]
        ]);
    }

    /**
     * Display a listing of all day targets.
     */
    public function index()
    {
        // Fetch all day targets and manually map role names similar to the old implementation
        $dayTargets = DayTarget::orderBy('id', 'desc')->get();
        $roles = Role::all()->keyBy('id');

        $formattedData = $dayTargets->map(function ($item) use ($roles) {
            $roleName = isset($roles[$item->role]) ? $roles[$item->role]->name : 'Unknown';
            return [
                'id' => $item->id,
                'role_name' => $roleName,
                'method' => $item->method,
                'target' => $item->target,
                'create_date' => $item->create_date,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $formattedData
        ]);
    }

    /**
     * Store a newly created day target.
     */
    public function store(Request $request)
    {
        $request->validate([
            'role' => 'required|integer',
            'method' => 'required|string',
            'target' => 'required|integer',
        ]);

        $dayTarget = DayTarget::create([
            'role' => $request->role,
            'method' => $request->method,
            'target' => $request->target,
            'create_date' => Carbon::now()->toDateTimeString()
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Day Target created successfully',
            'data' => $dayTarget
        ], 201);
    }

    /**
     * Remove the specified day target.
     */
    public function destroy($id)
    {
        $dayTarget = DayTarget::find($id);
        
        if (!$dayTarget) {
            return response()->json(['status' => 'error', 'message' => 'Day Target not found'], 404);
        }

        $dayTarget->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Day Target deleted successfully'
        ]);
    }
}
